<?php

/*
 * The fuse between this application and a paid model.
 *
 * It fails closed: with AI_ENABLED unset, or any price or limit missing, no
 * request leaves the server. Every limit is checked before a request is sent,
 * against the most that request could cost (see App\Services\AiBudget).
 *
 * A queue worker reads this once, when it starts. After changing `.env`, run
 * `php artisan config:clear` (or `config:cache`) and `php artisan queue:restart`.
 * To stop AI at once, without any restart, create the stop file below.
 */
return [
    'enabled' => env('AI_ENABLED', false),

    // USD, counted in UTC days and calendar months. The report limit covers
    // everything ever spent on one report, regenerations included.
    'monthly_usd' => env('AI_MONTHLY_USD'),
    'daily_usd' => env('AI_DAILY_USD'),
    'report_usd' => env('AI_REPORT_USD'),

    // USD per million tokens for the model in config/services.php: the highest
    // rate the provider lists for it (no cache discount, peak hours). Must be
    // changed together with the model.
    'price_input' => env('AI_PRICE_INPUT'),
    'price_output' => env('AI_PRICE_OUTPUT'),

    // Independent of money, so a wrong price cannot open the door.
    'calls_per_day' => env('AI_CALLS_PER_DAY', 60),
    'calls_per_report_per_day' => env('AI_CALLS_PER_REPORT_PER_DAY', 12),

    // Thinking tokens count against this too, so it is a ceiling for a runaway
    // answer and not a target length. An answer that hits it is a failure.
    'max_output_tokens' => env('AI_MAX_OUTPUT_TOKENS', 32000),

    // After this many failures in a row nothing is sent for the cooldown, then
    // one trial request decides whether to carry on.
    'failures_in_a_row' => env('AI_FAILURES_IN_A_ROW', 3),
    'cooldown_minutes' => env('AI_COOLDOWN_MINUTES', 60),

    // While this file exists nothing is sent. It can be created over FTP.
    'stop_file' => storage_path('app/AI_STOP'),
];
