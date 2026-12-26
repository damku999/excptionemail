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

    public function test_command()
    {
        $this->artisan('exceptionemail:test')->assertExitCode(0)->run();

        $this->assertCount(1, $this->subjects);
    }
}
