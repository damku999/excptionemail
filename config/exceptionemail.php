<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Sends an email on Exception or be silent
    |--------------------------------------------------------------------------
    |
    | Should we email error traces?
    |
    */
    'silent' => env('IS_EXCEPTION_EMAIL_SILENT', false),

    /*
    |--------------------------------------------------------------------------
    | Sends with details logs or not
    |--------------------------------------------------------------------------
    |
    | Should we email error traces with all logs then please set it to false?
    |
    */
    'notify_only' => env('IS_EXCEPTION_EMAIL_NOTIFY', true),

    /*
    |--------------------------------------------------------------------------
    | A list of the exception types that should be captured.
    |--------------------------------------------------------------------------
    |
    | For which exception class emails should be sent?
    |
    | You can also use '*' in the array which will in turn captures every
    | exception.
    |
    */
    'capture' => [
        \Symfony\Component\ErrorHandler\Error\FatalError::class,
    ],

    /*
    |--------------------------------------------------------------------------
    | A list of the exception types that should be captured.
    |--------------------------------------------------------------------------
    |
    | For which exception class emails should not be sent?
    |
    */

    'ignored_exception' => [
        // Webmonks\ExceptionEmail\Exceptions\DummyException::class,
    ],

    /*
    |--------------------------------------------------------------------------
    | More ways to ignore errors
    |--------------------------------------------------------------------------
    |
    | "*" matches any text in messages and URLs. For anything else, call
    | ExceptionEmail::skipWhen() with your own rule.
    |
    */
    'ignored_status_codes' => [], // [404, 419, 429]
    'ignored_messages' => [],     // ['*Connection reset by peer*']
    'ignored_urls' => [],         // ['health', 'webhooks/*']
    'ignored_environments' => [], // ['local', 'testing']

    /*
    |--------------------------------------------------------------------------
    | Critical errors
    |--------------------------------------------------------------------------
    |
    | Emailed every time. They skip "report_after" and "throttle_minutes".
    |
    */
    'critical_exception' => [
        // \Illuminate\Database\QueryException::class,
    ],

    /*
    |--------------------------------------------------------------------------
    | Report after
    |--------------------------------------------------------------------------
    |
    | Email an error only when it has happened this many times within the
    | given minutes. 1 emails it the first time.
    |
    */
    'report_after' => env('EXCEPTION_EMAIL_REPORT_AFTER', 1),
    'report_within_minutes' => env('EXCEPTION_EMAIL_REPORT_WITHIN_MINUTES', 60),

    /*
    |--------------------------------------------------------------------------
    | Error email recipients
    |--------------------------------------------------------------------------
    |
    | Email stack traces to these addresses. Use an array, or a string with
    | commas between the addresses.
    |
    */

    'to' => env('EXCEPTION_EMAIL_TO', 'hello@example.com'),

    'cc' => env('EXCEPTION_EMAIL_CC'),

    /*
    |--------------------------------------------------------------------------
    | Recipients by exception type
    |--------------------------------------------------------------------------
    |
    | Send some errors to other people. The first matching class wins, and
    | everything else goes to the "to" list above.
    |
    */
    'to_by_exception' => [
        // \Illuminate\Database\QueryException::class => ['database@example.com'],
    ],

    /*
    |--------------------------------------------------------------------------
    | Sender address
    |--------------------------------------------------------------------------
    |
    | Leave empty to use the "from" address of your mail config.
    |
    */
    'from' => env('EXCEPTION_EMAIL_FROM'),

    /*
    |--------------------------------------------------------------------------
    | Ignore Crawler Bots
    |--------------------------------------------------------------------------
    |
    | For which bots should we NOT send error emails?
    |
    */
    'ignored_bots' => [
        'yandexbot',// YandexBot
        'googlebot',// Googlebot
        'bingbot',// Microsoft Bingbot
        'slurp',// Yahoo! Slurp
        'ia_archiver',// Alexa
    ],

    /*
    |--------------------------------------------------------------------------
    | Repeated errors
    |--------------------------------------------------------------------------
    |
    | The same error (class, file and line) is emailed once in this many
    | minutes. Set it to 0 to email every occurrence. The next email says how
    | many repeats were held back.
    |
    */
    'throttle_minutes' => env('EXCEPTION_EMAIL_THROTTLE_MINUTES', 5),

    /*
    |--------------------------------------------------------------------------
    | Hidden fields
    |--------------------------------------------------------------------------
    |
    | Request headers and form fields with these names are shown as [hidden].
    | Use lower case. "*" matches any text.
    |
    */
    'hidden_fields' => [
        '*password*', '*passwd*', '*secret*', '*token*', '*authorization*', '*cookie*',
        '*api_key*', '*api-key*', '*apikey*', 'php-auth-*', '*card_number*', 'cvv', 'cvc', 'otp', 'pin',
    ],

    /*
    |--------------------------------------------------------------------------
    | Queue
    |--------------------------------------------------------------------------
    |
    | Leave empty to use your default queue connection and queue name.
    |
    */
    'queue' => [
        'connection' => env('EXCEPTION_EMAIL_QUEUE_CONNECTION'),
        'name' => env('EXCEPTION_EMAIL_QUEUE'),
    ],
];
