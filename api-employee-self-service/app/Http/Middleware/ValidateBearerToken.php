<?php

namespace App\Http\Middleware;

use App\Models\PersonalAccessTokenModel;
use App\Services\HrisAccess;
use Carbon\Carbon;
use Closure;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Http\Request;

class ValidateBearerToken
{
    public function handle(Request $request, Closure $next)
    {
        $token = $request->bearerToken();
        if (!$token) return $this->failed_auth();

        $token_seperate = explode("|", $token);
        if (count($token_seperate) != 2) return $this->token_rejected();

        // A token that cannot be decrypted, or an unknown token id, is invalid (401), not a server error
        try {
            $token_login = Crypt::decryptString($token_seperate[1]);
        } catch (DecryptException $e) {
            return $this->token_rejected();
        }

        $pat = PersonalAccessTokenModel::where('id', $token_seperate[0])->first();
        if (!$pat || $pat->token != $token_login || $pat->name != "ess_mobile") return $this->token_rejected();

        // CheckAccess needs the caller's NIK; it must come from the validated token, never from the request body
        $request->attributes->set('nik', $pat->nik);

        // HRIS 3200 decides whether the employee may still use ESS (a leaver is refused the day after the last day)
        $access = HrisAccess::check($token, (string) $pat->id);
        if ($access === HrisAccess::LEFT) {
            return response()->json(["success" => false, "expired_token" => true, "data" => [], "message" => __('messages.auth.employee_left')], 401);
        }
        if ($access === HrisAccess::UNAVAILABLE) {
            return response()->json(["success" => false, "expired_token" => false, "data" => [], "message" => __('messages.auth.hris_unavailable')], 503);
        }

        return $next($request);
    }

    private function failed_auth($response = null)
    {

        if ($response !== null) {
            // Get the response body if the request failed
            $errorResponse = \App\Support\UpstreamAuthMessage::localize($response->json());
            return response()->json($errorResponse, 401);

        } else {
            $res = [
                "success" => false,
                "expired_token" => true,
                "data" => [],
                "message" => __('messages.auth.token_required')
            ];
            return response()->json($res, 401);
        }

    }

    private function token_rejected($response = null)
    {

        if ($response !== null) {
            // Get the response body if the request failed
            $errorResponse = \App\Support\UpstreamAuthMessage::localize($response->json());
            return response()->json($errorResponse, 401);

        } else {
            $res = [
                "success" => false,
                "expired_token" => false,
                "data" => [],
                "message" => __('messages.auth.invalid_token')
            ];
            return response()->json($res, 401);
        }

    }
}
