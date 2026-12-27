<?php

namespace Webmonks\ExceptionEmail;

use Psr\Log\LoggerInterface;
use Illuminate\Contracts\Mail\Mailer;
use Illuminate\Config\Repository;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

class ExceptionEmail
{
    /**
     * Your own rule. Return true to skip the email.
     *
     * @var callable|null
     */
    private static $skipWhen;

    /**
     * How many repeats were held back since the last email.
     *
     * @var int
     */
    private $held = 0;

    /**
     * Set your own rule, for example in a service provider. Pass null to remove it.
     *
     * @param  callable|null $rule receives the exception, returns true to skip the email
     * @return void
     */
    public static function skipWhen(?callable $rule)
    {
        static::$skipWhen = $rule;
    }

    /**
     * The config implementation.
     *
     * @var \Illuminate\Config\Repository
     */
    private $config;

    /**
     * The exception handler implementation.
     *
     * @var \Webmonks\ExceptionEmail\ErrorHandler
     */
    private $handler;

    /**
     * The mailer instance.
     *
     * @var \Illuminate\Contracts\Mail\Mailer
     */
    private $mailer;

    /**
     * The log writer implementation.
     *
     * @var \Psr\Log\LoggerInterface
     */
    private $logger;

    /**
     * Create a new exceptionemail instance.
     *
     * @param  \Illuminate\Config\Repository $config
     * @param  \Webmonks\ExceptionEmail\ErrorHandler $handler
     * @param  \Illuminate\Contracts\Mail\Mailer $mailer
     * @param  \Psr\Log\LoggerInterface $logger
     * @return void
     */
    public function __construct(
        Repository $config,
        ErrorHandler $handler,
        Mailer $mailer,
        LoggerInterface $logger
    )
    {
        $this->config = $config;

        $this->handler = $handler;

        $this->mailer = $mailer;

        $this->logger = $logger;
    }

    /**
     * Checks an exception which should be tracked and captures it if applicable.
     *
     * @param  Throwable|\Exception $exception
     * @return void
     */
    public function captureException($exception, $testing = false)
    {
        try {
            if ($this->isSilent()) {
                return;
            }

            if ($this->isExceptionFromBot()) {
                return;
            }
            if (! $testing && $this->isExcluded($exception)) {
                return;
            }
            if ($this->shouldCapture($exception) && ($testing || $this->isDue($exception))) {
                $this->capture($exception);
            }
        } catch (Throwable $e) {
            $this->logger->error(sprintf(
                'Exception thrown in ExceptionEmail when capturing an exception (%s: %s)',
                get_class($e),
                $e->getMessage()
            ));

            $this->logger->error($e);

            if ($testing) {
                throw $e;
            }
        }
    }

    /**
     * Capture an exception.
     *
     * @param  \Exception|Throwable $exception
     * @return void
     */
    private function capture($exception)
    {
        $recipients = $this->addresses($this->recipientsFor($exception));

        if (! $recipients) {
            return;
        }

        $subject = $this->handler->convertExceptionToString($exception);

        $body = $this->handler->convertExceptionToHtml($exception, $this->held);
        $this->held = 0;

        $mail = new ErrorMailer($subject, $body);
        $mail->onConnection($this->config->get('exceptionemail.queue.connection'));
        $mail->onQueue($this->config->get('exceptionemail.queue.name'));

        if ($from = $this->config->get('exceptionemail.from')) {
            $mail->from($from);
        }

        if ($cc = $this->addresses($this->config->get('exceptionemail.cc'))) {
            $mail->cc($cc);
        }

        $this->mailer->to($recipients)->send($mail);
    }

    /**
     * Get the addresses for this error: the first matching type, or the default list.
     *
     * @param  Throwable|\Exception $exception
     * @return array|string
     */
    private function recipientsFor($exception)
    {
        foreach ((array) $this->config->get('exceptionemail.to_by_exception', []) as $type => $addresses) {
            if ($exception instanceof $type) {
                return $addresses;
            }
        }

        return $this->config->get('exceptionemail.to');
    }

    /**
     * Decide if this occurrence is emailed now: "report_after" first, then the repeat limit.
     *
     * @param  Throwable|\Exception $exception
     * @return boolean
     */
    private function isDue($exception)
    {
        if ($this->matches($exception, 'critical_exception')) {
            return true;
        }

        $key = 'exceptionemail:'.sha1(get_class($exception).$exception->getFile().$exception->getLine());

        try {
            $after = (int) $this->config->get('exceptionemail.report_after', 1);

            if ($after > 1 && $this->count("{$key}:seen", 60 * (int) $this->config->get('exceptionemail.report_within_minutes', 60)) < $after) {
                return false;
            }

            $minutes = (int) $this->config->get('exceptionemail.throttle_minutes', 0);

            if ($minutes > 0 && ! Cache::add($key, true, $minutes * 60)) {
                $this->count("{$key}:held", 86400);

                return false;
            }

            $this->held = (int) Cache::pull("{$key}:held", 0);
        } catch (Throwable $e) {
            // A broken cache must not hide the error itself.
        }

        return true;
    }

    /**
     * Add one to a counter that expires.
     *
     * @param  string $key
     * @param  int    $seconds
     * @return int
     */
    private function count($key, $seconds)
    {
        Cache::add($key, 0, max(60, $seconds));

        return (int) Cache::increment($key);
    }

    /**
     * Determine if the exception is one of the classes in a config list.
     *
     * @param  Throwable|\Exception $exception
     * @param  string $list
     * @return boolean
     */
    private function matches($exception, $list)
    {
        foreach ((array) $this->config->get("exceptionemail.{$list}", []) as $type) {
            if ($exception instanceof $type) {
                return true;
            }
        }

        return false;
    }

    /**
     * Determine if a skip rule or an "ignored_*" setting excludes this error.
     *
     * @param  Throwable|\Exception $exception
     * @return boolean
     */
    private function isExcluded($exception)
    {
        $status = $exception instanceof HttpExceptionInterface ? $exception->getStatusCode() : null;
        $rule = static::$skipWhen;

        return $this->matches($exception, 'ignored_exception')
            || in_array(app()->environment(), (array) $this->config->get('exceptionemail.ignored_environments', []), true)
            || ($status !== null && in_array($status, array_map('intval', (array) $this->config->get('exceptionemail.ignored_status_codes', [])), true))
            || Str::is((array) $this->config->get('exceptionemail.ignored_messages', []), $exception->getMessage())
            || request()->is(...array_values((array) $this->config->get('exceptionemail.ignored_urls', [])))
            || ($rule && $rule($exception));
    }

    /**
     * Turn an array or a comma separated string into a list of addresses.
     *
     * @param  array|string|null $addresses
     * @return array
     */
    private function addresses($addresses)
    {
        $addresses = is_string($addresses) ? explode(',', $addresses) : (array) $addresses;

        return array_values(array_filter(array_map('trim', $addresses)));
    }

    /**
     * Checks if exceptionemail is silent.
     *
     * @return boolean
     */
    private function isSilent()
    {
        return $this->config->get('exceptionemail.silent', false);
    }

    /**
     * Determine if the exception is in the "capture" list.
     *
     * @param  Throwable|\Exception $exception
     * @return boolean
     */
    private function shouldCapture($exception)
    {
        $capture = $this->config->get('exceptionemail.capture');

        if (! is_array($capture)) {
            return false;
        }

        if (in_array('*', $capture)) {
            return true;
        }

        foreach ($capture as $type) {
            if ($exception instanceof $type) {
                return true;
            }
        }

        return false;
    }

    /**
     * Determine if the exception is from the bot.
     *
     * @return boolean
     */
    private function isExceptionFromBot()
    {
        $ignored_bots = $this->config->get('exceptionemail.ignored_bots');

        $agent = array_key_exists('HTTP_USER_AGENT', $_SERVER)
                    ? strtolower($_SERVER['HTTP_USER_AGENT'])
                    : null;

        if (is_null($agent)) {
            return false;
        }

        foreach ((array) $ignored_bots as $bot) {
            if ((strpos($agent, $bot) !== false)) {
                return true;
            }
        }

        return false;
    }
}
