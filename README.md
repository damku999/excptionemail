# Exception Email

Emails you when your Laravel app throws an exception, with the request details and stack trace.

[![Version](https://img.shields.io/packagist/v/darshan/exceptionemail.svg?style=flat-square)](https://packagist.org/packages/darshan/exceptionemail)
[![Downloads](https://img.shields.io/packagist/dt/darshan/exceptionemail.svg?style=flat-square)](https://packagist.org/packages/darshan/exceptionemail)
[![Stars](https://img.shields.io/github/stars/damku999/excptionemail?style=flat-square&label=stars)](https://github.com/damku999/excptionemail)
![Laravel](https://img.shields.io/badge/Laravel-8%20to%2013-ff2d20?style=flat-square)
![PHP](https://img.shields.io/badge/PHP-%3E%3D7.4-777bb4?style=flat-square)

**[Open the interactive guide](https://damku999.github.io/excptionemail/)** to pick your Laravel version and copy the matching steps.

![Email with full details turned on](docs/email.png)

## Why this package

The original stops at Laravel 7. We needed the same simple error email on newer Laravel versions, with enough control that a busy site does not fill an inbox.

| | squareboat/sneaker | This package |
|---|---|---|
| Laravel versions | 5.3 to 7 | 8 to 13 |
| Same error many times | One email each time | One email per 5 minutes, or the time you set |
| Recipients | One list | One list, plus separate addresses per error type |
| Sender, queue name and connection | Not in its config | One setting for each |
| Wait until an error repeats | No | `report_after`, for example the 5th time in an hour |
| Errors that must always arrive | No | `critical_exception` list |
| Repeats that were held back | Not counted | The next email says how many |
| Ignore some errors | No ignore list | By class, status code, message, URL, environment or your own rule |
| Request details in the email | Page address | Page address, user, IP, headers and form fields, with secrets hidden |

For Laravel 7 or older, use the original.

## Versions

| Laravel | PHP that Laravel supports | This package |
|---|---|---|
| 13 | 8.3 to 8.5 | Tested on PHP 8.5 |
| 12 | 8.2 to 8.5 | Tested on PHP 8.4 |
| 11 | 8.2 to 8.4 | Tested on PHP 8.2 |
| 10 | 8.1 to 8.3 | Tested on PHP 8.1 |
| 9 | 8.0 to 8.2 | Tested on PHP 8.0 |
| 8 | 7.3 to 8.1 | Tested on PHP 7.4 |

Package PHP requirement: `>=7.4`. The package tests pass on every version marked as tested.

## Setup

### 1. Install

```bash
composer require darshan/exceptionemail
php artisan vendor:publish --provider="Webmonks\ExceptionEmail\ExceptionEmailServiceProvider"
```

### 2. Report exceptions (Laravel 11 to 13)

```php
// bootstrap/app.php
->withExceptions(function (Exceptions $exceptions) {
    $exceptions->report(function (Throwable $e) {
        app('exceptionemail')->captureException($e);
    });
})
```

### 3. Report exceptions (Laravel 8 to 10)

```php
// app/Exceptions/Handler.php
public function report(Throwable $e)
{
    if ($this->shouldReport($e)) {
        app('exceptionemail')->captureException($e);
    }

    parent::report($e);
}
```

### 4. Choose recipients and exceptions

```php
// config/exceptionemail.php
'to'      => ['dev@example.com'],   // or EXCEPTION_EMAIL_TO=a@example.com,b@example.com
'cc'      => [],
'capture' => ['*'],                 // the default captures fatal errors only
```

### 5. Send a test email

```bash
php artisan exceptionemail:test
```

## Usage

<details>
<summary><strong>Email only errors that keep happening</strong></summary>

This sends the first email when the same error has happened 5 times within 60 minutes. Critical errors skip this and are always sent.

```php
# .env
EXCEPTION_EMAIL_REPORT_AFTER=5
EXCEPTION_EMAIL_REPORT_WITHIN_MINUTES=60

// config/exceptionemail.php
'critical_exception' => [Illuminate\Database\QueryException::class],
```

</details>

<details>
<summary><strong>Ignore errors</strong></summary>

Ignored errors never send an email, even when they are critical. In messages and URLs, `*` matches any text.

```php
// config/exceptionemail.php
'ignored_exception'    => [Illuminate\Validation\ValidationException::class],
'ignored_status_codes' => [404, 419, 429],
'ignored_messages'     => ['*Connection reset by peer*'],
'ignored_urls'         => ['health', 'webhooks/*'],
'ignored_environments' => ['local', 'testing'],

// Your own rule, in AppServiceProvider::boot()
use Webmonks\ExceptionEmail\ExceptionEmail;

ExceptionEmail::skipWhen(fn ($error) => now()->isWeekend());
```

</details>

<details>
<summary><strong>Limit repeated errors</strong></summary>

The same error (class, file and line) is emailed once per 5 minutes, and the next email says how many repeats were held back. Use `0` to email every one.

```env
EXCEPTION_EMAIL_THROTTLE_MINUTES=30
```

</details>

<details>
<summary><strong>Send some errors to other people</strong></summary>

The first matching class wins. Everything else goes to the `to` list.

```php
// config/exceptionemail.php
'to_by_exception' => [
    Illuminate\Database\QueryException::class => ['database@example.com'],
],
```

</details>

<details>
<summary><strong>Hide more fields</strong></summary>

Passwords, tokens, cookies, API keys and card numbers already show as `[hidden]`. The list you write replaces the default one, so keep the entries you need. It covers headers and form fields, not the text of the error itself.

```php
// config/exceptionemail.php
'hidden_fields' => ['*password*', '*token*', '*cookie*', '*authorization*', 'aadhaar', 'pan'],
```

</details>

<details>
<summary><strong>Choose the sender and queue</strong></summary>

```env
EXCEPTION_EMAIL_FROM=errors@example.com
EXCEPTION_EMAIL_QUEUE=errors
EXCEPTION_EMAIL_QUEUE_CONNECTION=redis
```

</details>

<details>
<summary><strong>Turn emails off locally</strong></summary>

```env
IS_EXCEPTION_EMAIL_SILENT=true
```

</details>

<details>
<summary><strong>Include request details and the stack trace</strong></summary>

By default the email has only the exception message. Full details include request headers and form input, which can contain passwords, cookies and tokens.

```env
IS_EXCEPTION_EMAIL_NOTIFY=false
```

</details>

<details>
<summary><strong>Change the email</strong></summary>

The publish step in Setup copies the subject and body views here.

```text
resources/views/vendor/exceptionemail/email
```

</details>

## Good to know

- On Laravel 11 and newer, `Event::listen(Throwable::class, ...)` does not work, because Laravel does not send exceptions as events. Use `withExceptions` as shown.
- Requests from the crawlers listed in `ignored_bots` never send an email.
- If sending fails, the package writes the mail error to your log.
- Upgrading from 1.1 or older with published views? Version 1.2 hides passwords, tokens and cookies in `body.blade.php`. Publish the views again with `--tag=views --force`, or your old copy keeps emailing them.

## Credits

Based on [Sneaker](https://github.com/squareboat/sneaker) by SquareBoat (MIT). WebMonks maintains this version and added the points in the table above.

## About WebMonks Technologies

<a href="https://webmonks.in"><img src="docs/webmonks-technologies.png" alt="WebMonks Technologies" height="48"></a>

[WebMonks Technologies](https://webmonks.in) has built web apps, mobile apps and SaaS products since 2015, from Ahmedabad, India. Need help with a Laravel project? [Get in touch](https://webmonks.in) or email [info@webmonks.in](mailto:info@webmonks.in).

Our other Laravel packages: [Laravel Log Viewer](https://github.com/damku999/LaraLogViewer), [Exception Notifier](https://github.com/damku999/exception-notifier), [Laravel Odoo](https://github.com/damku999/laravelodoo), [Webmonks Support](https://github.com/damku999/support), [Laravel 2FA](https://github.com/webmonks-technologies/laravel-2fa), [Laravel API Modules](https://github.com/damku999/laravel-api-modules), [India Toolkit](https://github.com/webmonks-technologies/india-toolkit), [Laravel Document Numbers](https://github.com/webmonks-technologies/laravel-document-numbers), [Laravel Activity Log](https://github.com/webmonks-technologies/laravel-activitylog), [Laravel Encrypted API Logs](https://github.com/webmonks-technologies/laravel-encrypted-api-logs).

This package also exists for [Go](https://github.com/webmonks-technologies/laravel-exception-email-go) and [Rust](https://github.com/webmonks-technologies/laravel-exception-email-rust).

## License

MIT. See [LICENSE.md](LICENSE.md).
