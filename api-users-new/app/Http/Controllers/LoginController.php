<?php

namespace App\Http\Controllers;

use App\Models\BiodataModel;
use App\Models\TrnTerminasiModel;
use App\Support\Access;
use App\Support\PositionName;
use Illuminate\Support\Facades\Log;
use App\Models\PersonalAccessTokenModel;
use App\Models\User;
use Carbon\Carbon;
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

        $user = User::where('nik', $input["nik"])->first();

        if (!isset($user)) {
            $res["message"] = "NIK or password doesn't match, please contact HRIS for more information";
            $this->jsonFalse($res);
        }

        $terminated = TrnTerminasiModel::where('nik', $input["nik"])
            ->whereNotNull('approved_at')
            ->whereNull('canceled_at')
            ->whereNull('rejected_at')
            ->where('tanggal_efektif', '<', Carbon::now())
            ->exists();

        if ($terminated) {
            $res['message'] = "Employee terminated";
            $this->jsonFalse($res);
        }

        $password = Crypt::decryptString($user->password);

        if ($password == $input["password"]) {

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

            $biodata = BiodataModel::with([
                'riwayat_detail_perusahaan.detail_perusahaan' => function ($query) {
                    $query->with([
                        'perusahaan'
                    ]);
                },
                'riwayat_posisi' => function ($query) {
                    $query->with([
                        "trn_posisi" => function ($query) {
                            $query->with([
                                "posisi",
                                "trn_department" => function ($query) {
                                    $query->with([
                                        'department',
                                        'lokasi'
                                    ]);
                                }
                            ]);
                        }
                    ]);
                },
                'riwayat_tingkat_jabatan.tingkat_jabatan'
            ])->where('nik', $input["nik"])->first();

            $data = [
                "nik" => $biodata->nik,
                "nama" => $biodata->nama,
                "email" => isset($biodata->email_kantor) ? $biodata->email_kantor : (isset($biodata->email_pribadi) ? $biodata->email_pribadi : ""),
                "no_telp" => isset($biodata->no_telp_01) ? $biodata->no_telp_01 : (isset($biodata->no_telp_02) ? $biodata->no_telp_02 : ""),
                "photo" => "",
                "tgl_bergabung" => $biodata->tanggal_bergabung,
                "notification_id" => $input["notification_id"],

                'kode_group_perusahaan' => isset($biodata->riwayat_detail_perusahaan->detail_perusahaan->perusahaan) ? $biodata->riwayat_detail_perusahaan->detail_perusahaan->perusahaan->kode_grup_bisnis : "",
                'kode_wilayah_perusahaan' => isset($biodata->riwayat_posisi->trn_posisi->trn_department->lokasi) ? $biodata->riwayat_posisi->trn_posisi->trn_department->lokasi->kode_lokasi_grup : "",

                'kode_perusahaan' => isset($biodata->riwayat_detail_perusahaan->detail_perusahaan->perusahaan) ? $biodata->riwayat_detail_perusahaan->detail_perusahaan->perusahaan->kode : "",
                'nama_perusahaan' => isset($biodata->riwayat_detail_perusahaan->detail_perusahaan->perusahaan) ? $biodata->riwayat_detail_perusahaan->detail_perusahaan->perusahaan->nama : "",
                'group_department' => isset($biodata->riwayat_posisi->trn_posisi->trn_department->department) ? $biodata->riwayat_posisi->trn_posisi->trn_department->department->tipe_organisasi->nama : "",
                'kode_department' => isset($biodata->riwayat_posisi->trn_posisi->trn_department->department) ? $biodata->riwayat_posisi->trn_posisi->trn_department->department->kode : "",
                'nama_department' => isset($biodata->riwayat_posisi->trn_posisi->trn_department->department) ? $biodata->riwayat_posisi->trn_posisi->trn_department->department->nama : "",
                "kode_tingkat_jabatan" => isset($biodata->riwayat_tingkat_jabatan) ? $biodata->riwayat_tingkat_jabatan->tingkat_jabatan->kode : "",
                "nama_tingkat_jabatan" => isset($biodata->riwayat_tingkat_jabatan) ? $biodata->riwayat_tingkat_jabatan->tingkat_jabatan->nama : "",
                "kode_posisi" => isset($biodata->riwayat_posisi->trn_posisi->posisi) ? $biodata->riwayat_posisi->trn_posisi->posisi->kode : "",
                "nama_posisi" => isset($biodata->riwayat_posisi->trn_posisi->posisi)
                    ? (PositionName::aliasOf((string)$biodata->nik, (int)$biodata->riwayat_posisi->trn_posisi->id) ?? $biodata->riwayat_posisi->trn_posisi->posisi->nama)
                    : "",
                'kode_lokasi' => isset($biodata->riwayat_posisi->trn_posisi->trn_department->department) ? $biodata->riwayat_posisi->trn_posisi->trn_department->lokasi->kode : "",
                'nama_lokasi' => isset($biodata->riwayat_posisi->trn_posisi->trn_department->department) ? $biodata->riwayat_posisi->trn_posisi->trn_department->lokasi->nama : "",
            ];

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
