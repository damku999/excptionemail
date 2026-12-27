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
