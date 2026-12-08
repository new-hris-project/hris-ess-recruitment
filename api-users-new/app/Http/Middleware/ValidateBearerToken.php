<?php

namespace App\Http\Middleware;

use App\Models\PersonalAccessTokenModel;
use Carbon\Carbon;
use Closure;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Symfony\Component\HttpFoundation\Response;

/**
 * Checks the HR token issued by LoginController ("id|Crypt::encryptString(token)") and exposes the NIK as
 * $request->attributes 'nik'. Same checks as api-portal-recruitment's ValidateBearerToken, except the token's
 * name can be any login app_name (hris_web, ess_mobile, ...).
 */
class ValidateBearerToken
{
    public function handle(Request $request, Closure $next): Response
    {
        $token = $request->bearerToken();
        if (!$token) return $this->reject("Request token can't be empty", true);

        $parts = explode('|', $token);
        if (count($parts) != 2) return $this->reject('Token Invalid');

        // A token that cannot be decrypted, or an unknown token id, is invalid (401), not a server error
        try {
            $plain = Crypt::decryptString($parts[1]);
        } catch (DecryptException $e) {
            return $this->reject('Token Invalid');
        }

        $pat = PersonalAccessTokenModel::where('id', $parts[0])->first();
        if (!$pat || $pat->token != $plain) return $this->reject('Token Invalid');
        // ESS sessions do not expire, including tokens issued before this policy changed.
        if ($pat->name !== 'ess_mobile' && Carbon::parse($pat->expires_at)->lt(Carbon::now())) {
            return $this->reject('Token Expired, Please Re login', true);
        }

        $request->attributes->set('nik', $pat->nik);
        $request->attributes->set('token_app_name', $pat->name);

        return $next($request);
    }

    private function reject(string $message, bool $expired = false): JsonResponse
    {
        return response()->json([
            'success' => false,
            'expired_token' => $expired,
            'data' => [],
            'message' => $message,
        ], 401);
    }
}
