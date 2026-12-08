<?php

namespace App\Http\Controllers;

use App\Models\PesertaModel;
use App\Models\SoalModel;
use App\Models\TrnPsikotes;
use App\Models\TrnPsikotesDetailIsi;
use App\Models\TrnPsikotesDetailModel;
use App\Models\TrnPsikotesIsi;
use Carbon\Carbon;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class TrnSoalController extends BaseController
{
    public function store(Request $request)
    {
        $input = $request->all();

        $token = $request->bearerToken();
        $token_ = explode('|', $token);
        $id = $token_[0];
        $mengisi = 0;

        $peserta = PesertaModel::where('id', $id)->first();
        // the answers belong to the latest attempt (null for an account from before the attempts)
        $attempt = $peserta->attempt();

        DB::beginTransaction();

        try {

            $kode = SoalModel::where('id', ((object) $input["data"][0])->id_soal)->first();

            if ($kode->kode_test == "KPL" || explode('-', $kode->kode_test)[0] == "IST") {
                $mengisi = 1;
            }

            foreach ($input["data"] as $soal) {
            
                $soal = (object) $soal;
                
                if ($mengisi == 1) {

                    $trn_psikotes = new TrnPsikotesIsi();
                    $trn_psikotes->id_peserta = $id;
                    $trn_psikotes->id_sesi = $attempt?->id;
                    $trn_psikotes->id_soal = $soal->id_soal;
                    $trn_psikotes->save();

                }
                else {
                    $trn_psikotes = new TrnPsikotes();
                    $trn_psikotes->id_peserta = $id;
                    $trn_psikotes->id_sesi = $attempt?->id;
                    $trn_psikotes->id_soal = $soal->id_soal;
                    $trn_psikotes->save();
                }
                
    
                foreach ($soal->jawaban as $jawaban) {
    
                    $jawaban = (object) $jawaban;

                    if ($mengisi == 1) {

                        $trn_psikotes_detail = new TrnPsikotesDetailIsi();
                        $trn_psikotes_detail->id_trn_psikotes = $trn_psikotes->id;
                        $trn_psikotes_detail->id_soal_detail = $jawaban->id_soal_detail;
                        $trn_psikotes_detail->jawaban = $jawaban->jawaban;
                        $trn_psikotes_detail->save();

                    }
                    else {

                        $trn_psikotes_detail = new TrnPsikotesDetailModel();
                        $trn_psikotes_detail->id_trn_psikotes = $trn_psikotes->id;
                        $trn_psikotes_detail->id_soal_detail = $jawaban->id_soal_detail;
                        $trn_psikotes_detail->save();
                    }
                    
                }
    
            }
    
            foreach ($input["image_base64"] as $index => $image) {
                if ($attempt) {
                    // psikotes_foto/{attempt folder}/{test}/{test}_{time}_..., read by api-portal-recruitment
                    $this->save_photo($image, config('psikotes.photo_path').'/'.$attempt->photoFolder().'/'.$kode->kode_test.'/', $kode->kode_test.'_'.Carbon::now());
                }
                else {
                    $this->validate_upload_path($image, $kode->kode_test.'_'.Carbon::now(),"saveImage", $peserta->email);
                }
            }
            

            DB::commit();

        } catch (Exception $e) {
            DB::rollBack();
            $res["message"] = "Kesalahan telah terjadi, silahkan hubungi tim HR";
            $this->jsonFalse($res);
        }

        $res["message"] = "Hasil telah Disimpan";
        $this->jsonTrue($res);
    }
}
