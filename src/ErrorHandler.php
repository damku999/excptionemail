<?php

namespace Webmonks\ExceptionEmail;

use Illuminate\View\Factory;
use Symfony\Component\ErrorHandler\ErrorRenderer\HtmlErrorRenderer;
use Symfony\Component\ErrorHandler\Exception\FlattenException;
use Illuminate\Config\Repository;
use Illuminate\Support\Str;


class ErrorHandler
{
    /**
     * The view factory implementation.
     * 
     * @var \Illuminate\View\Factory
     */
    private $view;

    /**
     * The config implementation.
     *
     * @var \Illuminate\Config\Repository
     */
    private $config;

    /**
     * Create a new exception handler instance.
     *
     * @param  \Illuminate\View\Factory $view
     * @param  \Illuminate\Config\Repository $config
     * @return void
     */

    public function __construct(Factory $view, Repository $config)
    {
        $this->view = $view;
        $this->config = $config;
    }

    /**
     * Create a string for the given exception.
     * 
     * @param  \Exception $exception
     * @return string
     */
    public function convertExceptionToString($exception)
    {
        // A subject is a single header line.
        return trim(preg_replace('/\s+/', ' ', $this->view->make('exceptionemail::email.subject', compact('exception'))->render()));
    }

    /**
     * Create a html for the given exception.
     *
     * @param  \Exception $exception
     * @param  int $held repeats held back since the last email
     * @return string
     */
    public function convertExceptionToHtml($exception, $held = 0)
    {
        $flat = $this->getFlattenedException($exception);
        $renderer = new HtmlErrorRenderer(true);
        if (!$this->isNotifyOnly()) {
            $content =  $renderer->getBody($flat);
        } else {
            $content = !empty($exception->getMessage()) ? $exception->getMessage() : 'Some errors on the server please check log file for more information';
        }

        return $this->decorate($content, $renderer->getStylesheet($flat), $flat, $held);
    }

    /**
     * Checks if exceptionemail is silent.
     *
     * @return boolean
     */
    private function isNotifyOnly()
    {
        return $this->config->get('exceptionemail.notify_only', false);
    }

    /**
     * Converts the Exception in a PHP Exception to be able to serialize it.
     *
     * @param $exception
     * @return FlattenException
     */
    private function getFlattenedException($exception)
    {
        if (!$exception instanceof FlattenException) {
            $exception = FlattenException::createFromThrowable($exception);
        }

        return $exception;
    }

    /**
     * Get the html response content.
     *
     * @param  string $content
     * @param  string $css
     * @return string
     */
    private function decorate($content, $css, $exception, $held)
    {
        if (!$this->isNotifyOnly()) {
            $content = $this->removeTitle($content);
        }
        $headers = $this->hideSecrets(request()->headers->all());
        $input = $this->hideSecrets(request()->all());
        // The name only: options can hold passwords.
        $command = app()->runningInConsole() ? ($_SERVER['argv'][1] ?? null) : null;

        return $this->view->make('exceptionemail::email.body', compact('content', 'css', 'exception', 'headers', 'input', 'held', 'command'))->render();
    }

    /**
     * Replace the value of every field that matches the "hidden_fields" list.
     *
     * @param  array $data
     * @return array
     */
    private function hideSecrets(array $data)
    {
        $patterns = (array) $this->config->get('exceptionemail.hidden_fields', []);

        foreach ($data as $key => $value) {
            if (Str::is($patterns, strtolower((string) $key))) {
                $data[$key] = '[hidden]';
            } elseif (is_array($value)) {
                $data[$key] = $this->hideSecrets($value);
            }
        }

        return $data;
    }

    /**
     * Removes title from content as it is same for all exceptions and has no real value.
     * 
     * @param  string $content
     * @return string
     */
    private function removeTitle($content)
    {
        $titles = [
            'Whoops, looks like something went wrong.',
            'Sorry, the page you are looking for could not be found.',
        ];

        foreach ($titles as $title) {
            $content = str_replace("<h1>{$title}</h1>", '', $content);
        }

        return $content;
    }
}
