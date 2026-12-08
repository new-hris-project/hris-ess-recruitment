<?php

namespace App\Support;

use Illuminate\Support\Facades\Log;

class UpstreamAuthMessage
{
    public static function localize(mixed $payload): mixed
    {
        if (is_array($payload) && array_key_exists('message', $payload)) {
            $payload['message'] = self::message($payload['message']);
        }

        return $payload;
    }

    private static function message(mixed $message): mixed
    {
        if (is_array($message)) {
            return array_map(self::message(...), $message);
        }
        if (! is_string($message)) {
            return $message;
        }

        foreach (['auth.token_required', 'auth.invalid_token', 'auth.expired_token', 'auth.failed', 'errors.session_expired', 'errors.unauthorized'] as $key) {
            foreach (['en', 'id'] as $locale) {
                if ($message === __("messages.$key", [], $locale)) {
                    return __("messages.$key");
                }
            }
        }

        // Keep opaque diagnostics out of API prose without logging the rest of the auth payload.
        Log::warning('Unmapped upstream authentication message', ['message' => $message]);

        return __('messages.auth.failed');
    }
}
