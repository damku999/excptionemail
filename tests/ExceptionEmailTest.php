<?php

namespace Webmonks\ExceptionEmail\Tests;

use Illuminate\Mail\Events\MessageSent;
use InvalidArgumentException;
use Orchestra\Testbench\TestCase;
use RuntimeException;
use Webmonks\ExceptionEmail\ExceptionEmailServiceProvider;

class ExceptionEmailTest extends TestCase
{
    private $subjects = [];
    private $bodies = [];

    protected function getPackageProviders($app)
    {
        return [ExceptionEmailServiceProvider::class];
    }

    protected function getEnvironmentSetUp($app)
    {
        $app['config']->set('mail.default', 'array');
        $app['config']->set('mail.from', ['address' => 'app@example.com', 'name' => 'App']);
        $app['config']->set('exceptionemail.capture', [RuntimeException::class]);
        $app['config']->set('exceptionemail.silent', false);
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->app['events']->listen(MessageSent::class, function ($event) {
            $this->subjects[] = $event->message->getSubject();
            $this->bodies[] = method_exists($event->message, 'getHtmlBody') ? $event->message->getHtmlBody() : $event->message->getBody();
        });
    }

    public function test_sends_captured_exceptions_only()
    {
        $this->app->make('exceptionemail')->captureException(new RuntimeException('Boom'), true);
        $this->app->make('exceptionemail')->captureException(new InvalidArgumentException('Other'), true);

        $this->assertCount(1, $this->subjects);
        $this->assertStringContainsString('RuntimeException', $this->subjects[0]);
        $this->assertSame(trim($this->subjects[0]), $this->subjects[0]);
    }

    public function test_sends_full_stack_trace()
    {
        $this->app['config']->set('exceptionemail.notify_only', false);
        $this->app->make('exceptionemail')->captureException(new RuntimeException('Boom'), true);

        $this->assertCount(1, $this->subjects);
    }

    public function test_silent_mode_sends_nothing()
    {
        $this->app['config']->set('exceptionemail.silent', true);
        $this->app->make('exceptionemail')->captureException(new RuntimeException('Boom'), true);

        $this->assertCount(0, $this->subjects);
    }

    public function test_same_error_is_sent_once_within_the_throttle_time()
    {
        $error = new RuntimeException('Boom');
        $this->app->make('exceptionemail')->captureException($error);
        $this->app->make('exceptionemail')->captureException($error);
        $this->assertCount(1, $this->subjects);

        $this->app->make('exceptionemail')->captureException(new RuntimeException('Another line'));
        $this->assertCount(2, $this->subjects);

        $this->app['config']->set('exceptionemail.throttle_minutes', 0);
        $this->app->make('exceptionemail')->captureException($error);
        $this->assertCount(3, $this->subjects);
    }

    private function report($error, $times = 1)
    {
        for ($i = 0; $i < $times; $i++) {
            $this->app->make('exceptionemail')->captureException($error);
        }
    }

    public function test_error_is_sent_after_it_happened_enough_times()
    {
        $this->app['config']->set('exceptionemail.report_after', 3);
        $error = new RuntimeException('Boom');

        $this->report($error, 2);
        $this->assertCount(0, $this->subjects);

        $this->report($error, 2);
        $this->assertCount(1, $this->subjects);
    }

    public function test_critical_errors_are_always_sent()
    {
        $this->app['config']->set('exceptionemail.report_after', 5);
        $this->app['config']->set('exceptionemail.critical_exception', [RuntimeException::class]);

        $this->report(new RuntimeException('Boom'), 3);
        $this->assertCount(3, $this->subjects);
    }

    public function test_next_email_says_how_many_were_held_back()
    {
        $error = new RuntimeException('Boom');
        $this->report($error, 4);
        $this->assertStringNotContainsString('since the last email', $this->bodies[0]);

        \Illuminate\Support\Carbon::setTestNow(\Illuminate\Support\Carbon::now()->addMinutes(6));
        $this->report($error);
        \Illuminate\Support\Carbon::setTestNow();

        $this->assertCount(2, $this->subjects);
        $this->assertStringContainsString('3 more times since the last email', $this->bodies[1]);
    }

    public function test_ignore_lists()
    {
        $config = $this->app['config'];
        $config->set('exceptionemail.capture', ['*']);
        $config->set('exceptionemail.throttle_minutes', 0);
        $this->app->instance('request', \Illuminate\Http\Request::create('/webhooks/stripe'));
        $notFound = new \Symfony\Component\HttpKernel\Exception\NotFoundHttpException('Gone');

        foreach ([
            'ignored_exception' => [\Symfony\Component\HttpKernel\Exception\HttpException::class],
            'ignored_status_codes' => ['404'],
            'ignored_messages' => ['Go*'],
            'ignored_urls' => ['webhooks/*'],
            'ignored_environments' => ['testing'],
        ] as $list => $value) {
            $config->set("exceptionemail.{$list}", $value);
            $this->report($notFound);
            $this->assertCount(0, $this->subjects, $list);
            $config->set("exceptionemail.{$list}", []);
        }

        \Webmonks\ExceptionEmail\ExceptionEmail::skipWhen(function ($e) {
            return $e->getMessage() === 'Gone';
        });
        $this->report($notFound);
        $this->assertCount(0, $this->subjects);

        \Webmonks\ExceptionEmail\ExceptionEmail::skipWhen(null);
        $this->report($notFound);
        $this->assertCount(1, $this->subjects);
    }

    public function test_addresses_can_be_a_comma_separated_string()
    {
        \Illuminate\Support\Facades\Mail::fake();
        $this->app['config']->set('exceptionemail.to', 'a@example.com, b@example.com');
        $this->app['config']->set('exceptionemail.cc', 'c@example.com');

        $this->app->make(\Webmonks\ExceptionEmail\ExceptionEmail::class)->captureException(new RuntimeException('Boom'), true);

        $sent = \Illuminate\Support\Facades\Mail::queued(\Webmonks\ExceptionEmail\ErrorMailer::class);
        $this->assertTrue($sent[0]->hasTo('a@example.com') && $sent[0]->hasTo('b@example.com') && $sent[0]->hasCc('c@example.com'));
    }

    public function test_a_broken_cache_does_not_hide_the_error()
    {
        $this->app['config']->set('cache.default', 'missing-store');
        $this->app->make('exceptionemail')->captureException(new RuntimeException('Boom'));

        $this->assertCount(1, $this->subjects);
    }

    public function test_secrets_are_not_emailed()
    {
        $request = \Illuminate\Http\Request::create('/pay', 'POST', [
            'city' => 'Surat',
            'user' => ['Password' => 'hunter2', 'api_token' => 'tok-123'],
        ]);
        $request->headers->set('Authorization', 'Bearer abc-987');
        $request->headers->set('Cookie', 'session=cookie-555');
        $this->app->instance('request', $request);

        $this->app->make('exceptionemail')->captureException(new RuntimeException('Boom'));

        $this->assertStringContainsString('Surat', $this->bodies[0]);
        foreach (['hunter2', 'tok-123', 'abc-987', 'cookie-555'] as $secret) {
            $this->assertStringNotContainsString($secret, $this->bodies[0]);
        }
    }

    public function test_recipient_and_sender_can_be_chosen()
    {
        \Illuminate\Support\Facades\Mail::fake();
        $this->app->forgetInstance('exceptionemail');
        $this->app['config']->set('exceptionemail.to_by_exception', [\UnexpectedValueException::class => ['data@example.com']]);
        $this->app['config']->set('exceptionemail.from', 'errors@example.com');

        $email = $this->app->make(\Webmonks\ExceptionEmail\ExceptionEmail::class);
        $email->captureException(new \UnexpectedValueException('Bad data'), true);
        $email->captureException(new RuntimeException('Boom'), true);

        $sent = \Illuminate\Support\Facades\Mail::queued(\Webmonks\ExceptionEmail\ErrorMailer::class);
        $this->assertTrue($sent[0]->hasTo('data@example.com'));
        $this->assertTrue($sent[0]->hasFrom('errors@example.com'));
        $this->assertTrue($sent[1]->hasTo('hello@example.com'));
    }

    public function test_queue_name_can_be_set()
    {
        \Illuminate\Support\Facades\Queue::fake();
        $this->app['config']->set('exceptionemail.queue.name', 'errors');
        $this->app->make('exceptionemail')->captureException(new RuntimeException('Boom'));

        \Illuminate\Support\Facades\Queue::assertPushedOn('errors', \Illuminate\Mail\SendQueuedMailable::class);
    }

    public function test_command()
    {
        $this->artisan('exceptionemail:test')->assertExitCode(0)->run();

        $this->assertCount(1, $this->subjects);
    }
}
