<?php

namespace App\Http\Controllers;

use App\Support\HrisApi;

use App\Mail\ESSEmail;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

class UserController extends BaseController
{
    public function reset_password(Request $request)
    {
        $token = $request->bearerToken();
        $nik = $this->getNik($token);
        $input = $request->all();

        $this->reset_for($input["nik"], $nik);
    }

    /** POST /access/users/{nik}/reset-password: admin resets a user's password; the temporary one is only emailed to the user. */
    public function admin_reset_password(Request $request, string $nik)
    {
        $admin = $this->nik($request);
        Log::info("Admin $admin reset password of nik $nik");

        $this->reset_for($nik, $admin);
    }

    /** Resets the password of $target_nik and emails the temporary one. $by = NIK doing it (null = forgot password, no token). */
    private function reset_for($target_nik, $by)
    {
        $user = User::where('nik', $target_nik)->first();
        if (!isset($user)) {
            $res["message"] = "User not found";
            $this->jsonFalse($res);
        }

        // full-api: name and email from the HRIS API v1 (before: hr_master_2026.mst_biodata)
        try {
            $employee = HrisApi::employee((string) $user->nik);
        } catch (\RuntimeException $e) {
            $res["message"] = "HRIS is not available, please try again later";
            return $this->jsonFalse($res);
        }
        $address = $employee['office_email'] ?? null;
        if (empty($address)) $address = $employee['personal_email'] ?? null;
        if (empty($address)) {
            $res["message"] = "No email registered, please contact HR";
            $this->jsonFalse($res);
        }

        $new_password = Str::random();
        $old_password = $user->password;
        $has_flag = User::has_password_flag($user);
        $old_flag = $has_flag ? $user->is_password_changed : null;

        $user->password = Crypt::encryptString($new_password);
        // Password sementara dari email: wajib diganti saat login berikutnya
        if ($has_flag) $user->is_password_changed = 0;
        $user->updated_at = Carbon::now()->format('Y-m-d H:i:s');
        $user->updated_by = $by ?? $user->nik; // forgot password: belum login, tanpa token
        $user->save();

        $employee_nik = (string) $user->nik;
        try {
            Mail::to($address)->send(new ESSEmail(
                body: 'Your password has been reset. Please change it after logging in.',
                subjectLine: 'Reset Password',
                recipientName: $employee['full_name'] ?? null,
                details: ['NIK' => $employee_nik, 'Username' => $employee_nik, 'Email' => $address, 'Temporary Password' => $new_password],
            ));
        } catch (\Throwable $e) {
            Log::error("Failed send reset password email to $address (nik: $employee_nik): " . $e->getMessage());
            // the employee never got the new password, restore the old one so they are not locked out
            $user->password = $old_password;
            if ($has_flag) $user->is_password_changed = $old_flag;
            $user->save();
            $res["message"] = "Failed to send the reset password email, password was not changed. Please try again later";
            $this->jsonFalse($res);
        }

        $res["message"] = "Successfuly reset password";
        $this->jsonTrue($res);
    }

    public function update_password(Request $request) 
    {
        $input = $request->all();

        if (!isset($input["old_password"])) {
            $res["message"] = "Old password hasn't been inputted";
            $this->jsonFalse($res);
        }

        if (!isset($input["new_password"])) {
            $res["message"] = "New password hasn't been inputted";
            $this->jsonFalse($res);
        }

        $token = $request->bearerToken();
        $nik = $this->getNik($token);

        $user = User::where('nik', $nik)->first();
        if (!isset($user)) {
            $res["message"] = "User not found";
            $this->jsonFalse($res);
        }

        if (Crypt::decryptString($user->password) != $input["old_password"]) {
            $res["message"] = "Wrong password please input the correct password";
            $this->jsonFalse($res);
        }

        $user->password = Crypt::encryptString($input["new_password"]);
        if (User::has_password_flag($user)) $user->is_password_changed = 1; // sudah ganti, tidak diminta lagi
        $user->updated_at = Carbon::now()->format('Y-m-d H:i:s');
        $user->updated_by = $nik;
        $user->save();

        $res["message"] = "Successfuly update password";
        $this->jsonTrue($res);
    }
}
