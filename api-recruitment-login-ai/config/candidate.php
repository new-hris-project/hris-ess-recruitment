<?php

/*
|--------------------------------------------------------------------------
| Candidate login (Portal 2)
|--------------------------------------------------------------------------
|
| password_key must be the same value in api-portal-recruitment, which generates the passwords. It is not
| APP_KEY: each project keeps its own APP_KEY. Format: "base64:" + 32 random bytes, base64-encoded.
|
*/

return [

    'password_key' => env('CANDIDATE_PASSWORD_KEY'),

    // a login token lasts this long, or until the account expires if that comes sooner
    'token_hours' => 24,

    // failed logins allowed per email before it is locked for lockout_minutes
    'max_attempts' => 5,
    'lockout_minutes' => 15,

    // forgot password: the link opens the career site's reset page (?token=id|token), works once, for reset_minutes;
    // at most reset_max_requests links per email per reset_window_minutes
    'reset_url' => env('CANDIDATE_RESET_URL', 'http://localhost:3000/portal/reset-password'),
    'reset_minutes' => 60,
    'reset_max_requests' => 3,
    'reset_window_minutes' => 15,

    // the secret of POST /cron/run (header X-Cron-Key), curled every minute by the host's cron; empty = the URL is off (404)
    'cron_key' => (string) env('CRON_KEY', ''),

];
