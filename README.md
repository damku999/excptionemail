# Exception Email

Emails you when your Laravel app throws an exception, with the request details and stack trace.

[![Version](https://img.shields.io/packagist/v/darshan/exceptionemail.svg?style=flat-square)](https://packagist.org/packages/darshan/exceptionemail)
[![Downloads](https://img.shields.io/packagist/dt/darshan/exceptionemail.svg?style=flat-square)](https://packagist.org/packages/darshan/exceptionemail)
[![Stars](https://img.shields.io/github/stars/damku999/excptionemail?style=flat-square&label=stars)](https://github.com/damku999/excptionemail)
![Laravel](https://img.shields.io/badge/Laravel-8%20to%2013-ff2d20?style=flat-square)
![PHP](https://img.shields.io/badge/PHP-%3E%3D7.4-777bb4?style=flat-square)

**[Open the interactive guide](https://damku999.github.io/excptionemail/)** to pick your Laravel version and copy the matching steps.

![Email with full details turned on](docs/email.png)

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
'to'      => ['dev@example.com'],
'capture' => ['*'],   // the default captures fatal errors only
```

### 5. Send a test email

```bash
php artisan exceptionemail:test
```

## Usage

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
<summary><strong>Ignore some exceptions</strong></summary>

```php
'ignored_exception' => [
    Illuminate\Validation\ValidationException::class,
],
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

## About WebMonks Technologies

<a href="https://webmonks.in"><img src="docs/webmonks-technologies.png" alt="WebMonks Technologies" height="48"></a>

[WebMonks Technologies](https://webmonks.in) has built web apps, mobile apps and SaaS products since 2012, from Ahmedabad, India. Need help with a Laravel project? [Get in touch](https://webmonks.in) or email [info@webmonks.in](mailto:info@webmonks.in).

Our other Laravel packages: [Laravel Log Viewer](https://github.com/damku999/LaraLogViewer), [Exception Notifier](https://github.com/damku999/exception-notifier), [Laravel Odoo](https://github.com/damku999/laravelodoo), [Webmonks Support](https://github.com/damku999/support), [Laravel 2FA](https://github.com/webmonks-technologies/laravel-2fa), [Laravel API Modules](https://github.com/damku999/laravel-api-modules).

## License

MIT. See [LICENSE.md](LICENSE.md).
