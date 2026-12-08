<?php

namespace App\Http\Controllers;

use App\Models\PesertaModel;
use App\Models\TrnPsikotes;
use App\Models\TrnPsikotesIsi;
use Carbon\Carbon;
use Illuminate\Support\Facades\Validator;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;


class PesertaController extends BaseController
{

    private function generateRandomStrings($length) {

        $characters = '0123456789abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ!?|';
        $charactersLength = strlen($characters);
    
        $randomString = '';
        for ($j = 0; $j < $length; $j++) {
            $randomString .= $characters[random_int(0, $charactersLength - 1)];
        }
    
        return $randomString;
    }

    public function register(Request $request)
    {
        $input = $request->all();

        $validator = Validator::make($input, [
            'email' => 'required|email|unique:mst_peserta,email',
            'nama_lengkap' => 'required'
        ], [
            'email.required' => 'Email harus dimasukkan',
            'email.email' => 'Format yang diisi harus berformat email',
            'email.unique' => 'Email harus unique',
            'nama_lengkap' => 'Nama lengkap peserta harus diisikan'
        ]);

        if ($validator->fails()) {
            $res["message"] = $validator->errors()->first();
            $this->jsonFalse($res);
        }

        $nama_parts = explode(" ", $input["nama_lengkap"]);
        if (count($nama_parts) > 0) {
            $res["message"] = "Nama yang diinput tidak valid";
            $this->jsonFalse($res);
        }

        $password = $this->generateRandomStrings(10);
        $peserta = new PesertaModel();
        $peserta->email = $input["email"];
        $peserta->password = Crypt::encryptString($password);
        $peserta->nama_lengkap = $input["nama_lengkap"];  
        $peserta->save();

        $res["id"] = $peserta->id;
        $res["password"] = $password;
        $res["message"] = "Peserta telah didaftarkan, silahkan simpan password secara manual ".$password;
        $this->jsonTrue($res);
    }

    public function login (Request $request) 
    {

        $this->middleware('throttle:1,1')->only('login');

        $input = $request->all();

        $validator = Validator::make($input, [
            // 'email' => 'required|email',
            'password' => 'required'
        ], [
            // 'email.required' => 'Email harus diisi',
            // 'email.email' => 'Format yang diisi harus berformat email',
            // 'email.exists' => 'email belum terdaftarkan',
            'password' => 'Password harus diisi'
        ]);

        if ($validator->fails()) {
            $res["message"] = $validator->errors()->first();
            $this->jsonFalse($res);
        }

        $email = $input["email"];
        $password = $input["password"];

        $peserta = PesertaModel::with('batch')->where('email', $email)->first();

        if (!$peserta) {
            $res["message"] = "User tidak ditemukan";
            $this->jsonFalse($res);
        }

        if ($peserta->login_chances <= 0) {
            $res["message"] = "Kesempatan login sudah mencapai batas, silahkan hubungi tim HR";
            $this->jsonFalse($res);
        }
        
        if (Carbon::now()->lt($peserta->setting()->tanggal_awal)) {
            $res["message"] = "Tidak bisa login, ujian belum dimulai";
            $peserta->deskripsi = "Tidak bisa login, ujian belum dimulai";
            $this->jsonFalse($res);
        }

        if (isset($peserta->setting()->tanggal_akhir) && Carbon::parse(Carbon::now())->gt($peserta->setting()->tanggal_akhir)) {
            $res["message"] = "Tidak bisa login, ujian telah selesai";
            $peserta->deskripsi = "Tidak bisa login, ujian telah selesai";
            $this->jsonFalse($res);
        }

        if (Crypt::decryptString($peserta->password) != $password) {
            $res["message"] = "Email/password tidak ditemukan";
            $this->jsonFalse($res);
        }

        $token = hash('sha256', Str::random(60));

        $peserta->token = $peserta->id.'|'.$token;
        $peserta->login_at = now();
        $peserta->save();

        // the latest attempt's progress (a retest starts with nothing done)
        $data_diri = $peserta->dataDiriFilled();
        $codes = $peserta->answeredCodes();
        $papi = in_array("PAPI", $codes);
        $cfit1 = in_array("CFIT1", $codes);
        $cfit2 = in_array("CFIT2", $codes);
        $cfit3 = in_array("CFIT3", $codes);
        $cfit4 = in_array("CFIT4", $codes);
        $kpl = in_array("KPL", $codes);
        $istra = in_array("IST-RA", $codes);
        $istzr = in_array("IST-ZR", $codes);

        $peserta->login_chances = $peserta->login_chances - 1;
        $peserta->save();

        if ($peserta->login_chances == 0) {
            $res["message"] = "Sukses Untuk Login. Ini adalah batas akhir login anda.\nMohon untuk perhatikan kamera, mikrofon, dan internet anda.";
        }
        else {
            $res["message"] = "Sukses Untuk Login. Sisa kesempatan login sebanyak ".$peserta->login_chances. " kesempatan";
        }
        
        $res["data"] = [
            "id_peserta" => $peserta->id,
            "token" => $peserta->token,
            "nama_lengkap" => $peserta->nama_lengkap,
            "data_diri" => $data_diri,
            "papi" => $papi,
            "cfit1" => $cfit1,
            "cfit2" => $cfit2,
            "cfit3" => $cfit3,
            "cfit4" => $cfit4,
            "kpl" => $kpl,
            "istra" => $istra,
            "istzr" => $istzr,
            "is_cfit" => (string) $peserta->setting()->is_cfit,
            "is_papi" => (string) $peserta->setting()->is_papi,
            "is_kraeplin" => (string) $peserta->setting()->is_kraeplin,
            "is_ist_ra" => (string) $peserta->setting()->is_ist_ra,
            "is_ist_zr" => (string) $peserta->setting()->is_ist_zr,
            "preview_camera" => $peserta->login_chances + 1 == 3 ? true : false
        ];
        $this->jsonTrue($res);
    }

    public function getInfo(Request $request)
    {
        $token = $request->bearerToken();
        $token_ = explode('|', $token);
        $id = $token_[0];

        $peserta = PesertaModel::where('id', $id)->first();

        if (!$peserta) {
            $res["message"] = "User tidak ditemukan";
            $this->jsonFalse($res);
        }

        // the latest attempt's progress (a retest starts with nothing done)
        $data_diri = $peserta->dataDiriFilled();
        $codes = $peserta->answeredCodes();
        $papi = in_array("PAPI", $codes);
        $cfit1 = in_array("CFIT1", $codes);
        $cfit2 = in_array("CFIT2", $codes);
        $cfit3 = in_array("CFIT3", $codes);
        $cfit4 = in_array("CFIT4", $codes);
        $kpl = in_array("KPL", $codes);
        $istra = in_array("IST-RA", $codes);
        $istzr = in_array("IST-ZR", $codes);

        $res["message"] = "Sukses Untuk Login";
        $res["data"] = [
            "id_peserta" => $peserta->id,
            "nama_lengkap" => $peserta->nama_lengkap,
            "data_diri" => $data_diri,
            "papi" => $papi,
            "cfit1" => $cfit1,
            "cfit2" => $cfit2,
            "cfit3" => $cfit3,
            "cfit4" => $cfit4,
            "kpl" => $kpl,
            "istra" => $istra,
            "istzr" => $istzr
        ];
        $this->jsonTrue($res);
    }

    public function update_peserta(Request $request) 
    {
        $input = $request->all();

        $validator = Validator::make($input, [
            'nama_lengkap' => 'required',
            'tanggal_tes' => 'required',
            'tanggal_lahir' => 'required',
            'umur' => 'required',
            'gender' => 'required',
            'level_edukasi' => 'required',
            'status_pernikahan' => 'required',
            'posisi' => 'required',
            'poh' => 'required'
        ], [
            'nama_lengkap.required' => 'Nama lengkap harus diisi',
            'tanggal_tes.required' => 'Tanggal tes harus diisi',
            'tanggal_lahir.required' => 'Tanggal lahir harus diisi',
            'umur.required' => 'Umur harus diisi',
            'gender.required' => 'Gender harus diisi',
            'level_edukasi.required' => 'Level edukasi harus diisi',
            'status_pernikahan.required' => 'Status pernikahan harus diisi',
            'posisi.required' => 'Posisi harus diisi',
            'posisi.required' => ' harus diisi'
        ]);

        if ($validator->fails()) {
            $res["message"] = $validator->errors()->first();
            $this->jsonFalse($res);
        }

        $input = $request->all();

        $token = $request->bearerToken();
        $token_ = explode('|', $token);
        $id = $token_[0];

        $nama_parts = explode(" ", $input["nama_lengkap"]);

        if (count($nama_parts) <= 0) {
            $res["message"] = "Nama yang diinput tidak valid";
            $this->jsonFalse($res);
        }

        $peserta = PesertaModel::where('id', $id)->first();
        $peserta->nama_lengkap = ucwords($input["nama_lengkap"]);
        $peserta->tanggal_tes = $input["tanggal_tes"];
        $peserta->tanggal_lahir = $input["tanggal_lahir"];
        $peserta->umur = $input["umur"];
        $peserta->gender = $input["gender"];
        $peserta->level_edukasi = $input["level_edukasi"];
        $peserta->status_pernikahan = $input["status_pernikahan"];
        $peserta->posisi = $input["posisi"];
        $peserta->poh = $input["poh"];
        $peserta->save();

        // the data diri of this attempt (the report of an attempt shows its own test date, age, position, ...)
        $peserta->attempt()?->update([
            'tanggal_tes' => $input["tanggal_tes"],
            'umur' => $input["umur"],
            'level_edukasi' => $input["level_edukasi"],
            'status_pernikahan' => $input["status_pernikahan"],
            'posisi' => $input["posisi"],
            'poh' => $input["poh"],
        ]);

        $res["message"] = "Data telah ditambahkan";
        $this->jsonTrue($res);
    }

    // public function saveFile(Request $request) {

    //     $input = $request->all();

    //     $validator = Validator::make($input, [
    //         'image_base64' => 'required',
    //     ], [
    //         'image_base64.required' => 'Email harus diisi',
    //     ]);

    //     if ($validator->fails()) {
    //         $res["message"] = $validator->errors()->first();
    //         $this->jsonFalse($res);
    //     }

    //     $input = $request->all();

    //     $token = $request->bearerToken();
    //     $token_ = explode('|', $token);
    //     $id = $token_[0];

        

    //     $res["message"] = "Success save image";
    //     $this->jsonTrue($res);
        
    // }
}
