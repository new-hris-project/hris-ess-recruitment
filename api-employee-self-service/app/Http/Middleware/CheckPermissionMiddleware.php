<?php

namespace App\Http\Middleware;

use App\Models\PersonalAccessTokens;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class CheckPermissionMiddleware
{
    /**
     * Handle an incoming request.
     *
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     */
    public function handle(Request $request, Closure $next, ...$permission)
    {
        $token = $request->bearerToken();
        if (!$token) return $this->failed_auth();

        $token_split = explode('|', $token);
        
        if (count($token_split) != 2) {
            return response([
                "success" => "false",
                "message" => __('messages.permissions.invalid_token_format')
            ], 400, [$request->header('Content-Type')]);
        }

        $pa_token = PersonalAccessTokens::where('id', $token_split[0])->first();

        $user = User::with('pengguna.biodata.permissions.feature')->where('id', $pa_token->tokenable_id)->first();
        if (!$user) {
            return response([
                "success" => "false",
                "message" => __('messages.permissions.user_not_found')
            ], 401, [$request->header('Content-Type')]);
        }

        $permission_split = explode('|', $permission[0]);

        $permissions = $user->pengguna->biodata->permissions;
        $permission_check = $permissions->where('feature.feature', $permission_split[0])->first();

        if (!$permission_check) {
            return response([
                "success" => "false",
                "message" => __('messages.permissions.feature_not_allowed')
            ], 403, [$request->header('Content-Type')]);
        }

        foreach ($permission_split as $index => $p) {

            if ($index == 0) {
                continue;
            }

            if ($permission_check->{$p} != 1) {
                return response([
                    "success" => "false",
                    "message" => __('messages.permissions.feature_not_allowed')
                ], 403, [$request->header('Content-Type')]);
            }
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
}
