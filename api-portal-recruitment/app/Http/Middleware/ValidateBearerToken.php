<?php

namespace App\Http\Middleware;

use App\Models\PersonalAccessTokenModel;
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
        // HRIS 3200 calls for its signed-in user (server to server): the internal key and the NIK; HRIS checks the menu rights itself
        $key = (string) config('recruitment.internal_api_key');
        if ($key !== '' && $request->hasHeader('X-Internal-Key')) {
            $nik = trim((string) $request->header('X-Nik'));
            if (!hash_equals($key, (string) $request->header('X-Internal-Key')) || $nik === '' || strlen($nik) > 20) return $this->token_rejected();
            $request->attributes->set('nik', $nik);
            $request->attributes->set('via_hris', true);
            // the rights of the HRIS user (its menus and buttons in User Group), as keys of this app without hris_web.recruitment.
            $keys = array_filter(array_map('trim', explode(',', (string) $request->header('X-Hris-Keys'))), fn($k) => preg_match('/^[a-z_]+\.[a-z_]+$/', $k) === 1);
            $request->attributes->set('hris_keys', array_values($keys));
            return $next($request);
        }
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
        if (!$pat || $pat->token != $token_login || Carbon::parse($pat->expires_at)->lt(Carbon::now()) || $pat->name != config('app.token_app_name')) return $this->token_rejected();

        // controllers read the logged-in NIK from here (BaseController::nik) instead of looking the token up again
        $request->attributes->set('nik', $pat->nik);

        return $next($request);
    }

    private function failed_auth($response = null)
    {

        if ($response !== null) {
            // Get the response body if the request failed
            $errorResponse = $response->json();
            return response()->json($errorResponse, 401);

        } else {
            $res = [
                "success" => false,
                "expired_token" => true,
                "data" => [],
                "message" => "Request token can't be empty"
            ];
            return response()->json($res, 401);
        }

    }

    private function token_rejected($response = null)
    {

        if ($response !== null) {
            // Get the response body if the request failed
            $errorResponse = $response->json();
            return response()->json($errorResponse, 401);

        } else {
            $res = [
                "success" => false,
                "expired_token" => false,
                "data" => [],
                "message" => "Token Invalid"
            ];
            return response()->json($res, 401);
        }

    }
}
