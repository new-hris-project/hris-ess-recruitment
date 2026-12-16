<?php

namespace App\Http\Controllers;

use App\Support\Access;
use App\Support\HrisApi;
use App\Support\LoginProfile;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use App\Models\PersonalAccessTokenModel;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

class LoginController extends BaseController
{
    public function index(Request $request): JsonResponse
    {
        $validated = Validator::make($request->all(), [
            "nik" => "required",
            "password" => "required",
            "app_name" => "required",
        ], [
            "nik.required" => "NIK is required",
            "password.required" => "Password is required",
            "app_name.required" => "App name is required"
        ]);

        if ($validated->fails()) {
            return response()->json([
                "success" => false,
                "message" => "Validation error",
                "errors" => $validated->errors()
            ], 422);
        }

        $input = $request->all();

        // brute force (pentest 13-12-2026): 5 tries per NIK and address, 30 per address, each in 5 minutes; a good login clears its NIK counter.
        // The answer is the same for a known and an unknown NIK, so it does not tell which NIKs exist.
        $byNik = 'login:'.sha1((string) $input['nik']).'|'.$request->ip();
        $byIp = 'login-ip:'.$request->ip();
        if (RateLimiter::tooManyAttempts($byNik, 5) || RateLimiter::tooManyAttempts($byIp, 30)) {
            return $this->jsonFalse(['message' => 'Too many login attempts, please try again in a few minutes'], 429);
        }
        RateLimiter::hit($byNik, 300);
        RateLimiter::hit($byIp, 300);

        $user = User::where('nik', $input["nik"])->first();

        if (!isset($user)) {
            $res["message"] = "NIK or password doesn't match, please contact HRIS for more information";
            $this->jsonFalse($res);
        }

        // full-api: HRIS decides who may log in (GET employees/{nik}/status: active, or resigned and still before
        // 00:00 of the day after the resign date). Before, approved trn_terminasi rows with tanggal_efektif < now.
        try {
            $status = HrisApi::status((string) $input["nik"]);
        } catch (\RuntimeException $e) {
            $res['message'] = "HRIS is not available, please try again later";
            return $this->jsonFalse($res);
        }

        if (!$status) {
            $res['message'] = "Employee data not found, please contact HRIS for more information";
            return $this->jsonFalse($res);
        }

        if (!$status['can_login']) {
            $res['message'] = "Employee terminated";
            return $this->jsonFalse($res);
        }

        // a password stored with another APP_KEY cannot be read: the login is refused as a wrong password instead of a 500 ("Server error")
        try {
            $password = Crypt::decryptString($user->password);
        } catch (DecryptException $e) {
            Log::warning('Login refused: the stored password of this account was encrypted with another APP_KEY', ['nik' => $user->nik]);
            $password = null;
        }

        if ($password !== null && $password == $input["password"]) {
            RateLimiter::clear($byNik);

            if ($input["app_name"] == "ess_mobile") {
                if ($user->is_ess_mobile == 0) {
                    $res["message"] = "ESS Mobile is not available, please contact HRIS for more information";
                    $this->jsonFalse($res);
                }
            } else if ($input["app_name"] == "hris_web") {
                if ($user->is_hris_web == 0) {
                    $res["message"] = "Web HRIS is not available, please contact HRIS for more information";
                    $this->jsonFalse($res);
                }
            } else if ($input["app_name"] == "informance_mobile") {
                if ($user->is_informance_mobile == 0) {
                    $res["message"] = "Informance mobile is not available, please contact HRIS for more information";
                    $this->jsonFalse($res);
                }
            } else {
                $res["message"] = "Application name not found";
                $this->jsonFalse($res);
            }

            // personal_access_token.token is varchar(100): an encrypted notification_id is longer and was cut,
            // so the bearer token of a mobile login never matched. Device ids live in personal_access_token_details.
            $token = Str::random(60);

            if (!isset($token)) {
                $res["message"] = "Failed generate token";
                $this->jsonFalse($res);
            }

            try {
                $employee = HrisApi::employee((string) $input["nik"]);
                $data = $employee ? LoginProfile::build($employee, $input["notification_id"] ?? null) : null;
            } catch (\RuntimeException $e) {
                $data = null;
            }
            if ($data === null) {
                $res['message'] = "HRIS is not available, please try again later";
                return $this->jsonFalse($res);
            }

            $token_expired_datetime = $input['app_name'] === 'ess_mobile'
                ? null
                : Carbon::now()->addMinutes(1440);

            $pat = new PersonalAccessTokenModel();
            $pat->name = $input["app_name"];
            $pat->nik = $input["nik"];
            $pat->token = $token;
            $pat->expires_at = $token_expired_datetime;
            $pat->created_at = Carbon::now();
            $pat->updated_at = Carbon::now();
            $pat->save();

            $user->last_login_at = Carbon::now();
            $user->last_login_ip = $request->ip();
            $user->remember_token = $pat->id . "|" . Crypt::encryptString($token);
            $user->save();

            // Wajib ganti password dulu (user baru / setelah reset password). Disimpan di users.is_password_changed
            // supaya install ulang aplikasi tidak meminta lagi. Kolom belum ada (SQL belum dijalankan) = tidak wajib.
            $data['must_change_password'] = User::has_password_flag($user) && (int)$user->is_password_changed === 0;

            $res['data'] = $data;
            // Default ESS role, granted on every ESS login, so removing it only lasts until the next login.
            // Before the summary so the response already includes it. Login must not fail because of it.
            if ($input["app_name"] == "ess_mobile") {
                try {
                    Access::grantDefaultEssRole((string)$input["nik"]);
                } catch (\Throwable $e) {
                    Log::warning('Login: could not grant default ESS role: ' . $e->getMessage());
                }
            }
            // Effective access for every application (keys + tree). Login must not fail because of it.
            try {
                $res['access'] = Access::summary((string)$input["nik"]);
            } catch (\Throwable $e) {
                Log::warning('Login: could not load user access: ' . $e->getMessage());
                $res['access'] = ['keys' => [], 'tree' => []];
            }
            $res['token_expired_datetime'] = $token_expired_datetime?->format('Y-m-d H:i:s');
            $res['remember_token'] = $user->remember_token;
            $res['message'] = "Login success";
            return $this->jsonTrue($res);
        } else {
            $res["message"] = "NIK or password doesn't match, please contact HRIS for more information";
            return $this->jsonFalse($res);
        }
    }
}
