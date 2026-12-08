<?php

namespace App\Http\Controllers;

use App\Models\OpsiModel;
use App\Models\PertanyaanModel;
use App\Models\PesertaModel;
use App\Models\SoalDetailModel;
use App\Models\SoalModel;
use App\Models\TestTypeModel;
use App\Models\TrnPsikotes;
use Exception;
use Illuminate\Http\Request;
use PDO;

class SoalController extends BaseController
{
    public function index(Request $request)
    {
        $input = $request->all();

        $token = $request->bearerToken();
        $token_ = explode('|', $token);
        $id = $token_[0];

        // ambil peserta
        $peserta = PesertaModel::where("id", $id)->first();
        if (!isset($peserta)) {
            $res["message"] = "Peserta tidak valid";
            $this->jsonFalse($res);
        }

        // Cek apakah sudah pernah ujian?
        $trn_psikotes = TrnPsikotes::with('soal')->where('id_peserta', $id)->get();
        $jenis = array_unique($trn_psikotes->pluck('soal.kode_test')->toArray());
        
        if (in_array($input["test_type"], $jenis)) {
            $res["message"] = "Ujian ". $input["test_type"]. " telah selesai. Silahkan untuk memilih sub tes lainnya.";
            $this->jsonFalse($res);
        }

        $soal = TestTypeModel::with([
            'soal' => function ($query) {
                $query->with('pertanyaan')->with('soal_detail.opsi');
            },
        ])
        ->where('kode_test', 'LIKE', $input["test_type"])->first();

        if (!$soal) {
            $res["message"] = "Soal tidak ada silahkan hubungi tim HRD";
            $this->jsonFalse($res);
        }

        $res["data"] = [];

        $clean_soal = $soal->soal->map(function ($soal) {
            if ($soal->kode_test == "KPL" || $soal->kode_test == "IST-RA" || $soal->kode_test == "IST-ZR") {
                return [
                    "id_soal" => $soal->id,
                    "pertanyaan" => $soal->pertanyaan->type == "text" ? $soal->pertanyaan->pertanyaan : null,
                    "jawaban" => $soal->soal_detail->map(function ($soal_detail) {
                        return [
                            "id_soal_detail" => $soal_detail->id,
                            "kunci" => $soal_detail->kunci_jawaban
                        ];
                    }),
                ];
            }
            else {
                try {
                    $jawaban = array_count_values($soal->soal_detail->pluck('kunci_jawaban')->toArray())[1];
                    if ($jawaban == 0) {
                        $jawaban = 1;
                    }
                } catch (Exception $e) {
                    $jawaban = 1;
                }
    
                return [
                    "id_soal" => $soal->id,
                    "pertanyaan" => $soal->pertanyaan->type == "text" ? $soal->pertanyaan->pertanyaan : null,
                    "pertanyaan_base64" => $soal->pertanyaan->type == "image" ? $soal->pertanyaan->pertanyaan : null,
                    "opsi" => $soal->soal_detail->map(function ($opsi) use ($jawaban) {
                        return [
                            "id_soal_detail" => $opsi->id,
                            "opsi" => $opsi->opsi->jawaban
                        ];
                    })->shuffle(),
                    "is_example" => str_ends_with($soal->kode_test, '-EG') ? true : false,
                    "total_jawaban" => $jawaban
                ];
            }
        });

        if (str_starts_with($input["test_type"], "CFIT")) {
            $soal_contoh = TestTypeModel::with([
                'soal' => function ($query) {
                    $query->with('pertanyaan')->with('soal_detail.opsi');
                },
            ])
            ->where('kode_test', 'LIKE', $input["test_type"].'-EG')->first();
            
            $clean_soal_contoh = $soal_contoh->soal->map(function ($soal) {
                $jawaban = array_count_values($soal->soal_detail->pluck('kunci_jawaban')->toArray())[1];
                if ($soal->kode_test == "PAPI") {
                    $jawaban = 1;
                }
                return [
                    "id_soal" => $soal->id,
                    "pertanyaan" => $soal->pertanyaan->type == "text" ? $soal->pertanyaan->pertanyaan : null,
                    "pertanyaan_base64" => $soal->pertanyaan->type == "image" ? $soal->pertanyaan->pertanyaan : null,
                    "opsi" => $soal->soal_detail->map(function ($opsi) {
                        return [
                            "id_soal_detail" => $opsi->id,
                            "opsi" => $opsi->opsi->jawaban,
                            "kunci_jawaban" => $opsi->kunci_jawaban == "0" ? false : true
                        ];
                    }),
                    "is_example" => str_ends_with($soal->kode_test, '-EG') ? true : false,
                    "total_jawaban" => $jawaban,
                    "petunjuk" => $soal->petunjuk
                ];
            });
            
            $res["data"] = array_merge($res["data"], $clean_soal_contoh->toArray());

            if ($input["test_type"] != "CFIT4") {
                preg_match('/(\D+)(\d+)/', $input["test_type"], $matches);
                $prefix = $matches[1];
                $number = (int) $matches[2]+1;
                $res["next"] = $prefix.$number;
            }
            else {
                $res["next"] = null;
            }
        }
        else if ($input["test_type"] == "KPL") {

            $result = [];
            $each = [];
            $count = 0;

            foreach ($clean_soal as $c_soal) {

                $each[] = [
                    "id_soal" => $c_soal["id_soal"],
                    "pertanyaan" => $c_soal["pertanyaan"],
                    "id_soal_detail" => $c_soal["jawaban"]->pluck('id_soal_detail')->toArray(),
                    "jawaban" => count($c_soal["jawaban"]->pluck('id_soal_detail')->toArray())
                ];

                if ($c_soal["jawaban"][0]["kunci"] == '-') {
                    $result[] = [
                        "deskripsi" => "Baris ".$count += 1,
                        "detail" => $each
                    ];
                    $count += 1;
                    $each = [];
                }
            }

            $clean_soal = $result;

        }
        else if (isset($clean_soal[0]["jawaban"])) {
            $clean_soal = $clean_soal->map(function ($c_soal) {
                return [
                    "id_soal" => $c_soal["id_soal"],
                    "pertanyaan" => $c_soal["pertanyaan"],
                    "id_soal_detail" => $c_soal["jawaban"]->pluck('id_soal_detail')->toArray(),
                    "jawaban" => count($c_soal["jawaban"]->pluck('id_soal_detail')->toArray())
                ];
            });
        }

        if (isset($clean_soal["next"])) {
            $res["next"] = null;
        }

        $result = $clean_soal;
        $res["data"] = array_merge($res["data"], is_array($result) ? $result : $result->toArray());
        $res["waktu_ujian"] = $soal->duration;
        $this->jsonTrue($res);
        
    }

    public function store(Request $request)
    {
        $input = $request->all();
        
        $test_type = TestTypeModel::where('kode_test', $input["kode_test"])->first();

        if (!$test_type) {
            $res["message"] = "Kode test tidak valid";
            $this->jsonFalse($res);
        }

        foreach ($input["data"] as $new_soal) {
            if (isset($new_soal["pertanyaan"]["id_pertanyaan"])) {
                $pertanyaan = PertanyaanModel::where('id', $new_soal["pertanyaan"]["id_pertanyaan"])->first();
            }
            else {
                $pertanyaan = new PertanyaanModel();
                $pertanyaan->pertanyaan = $new_soal["pertanyaan"]["isi"];
                $pertanyaan->type = $new_soal["pertanyaan"]["type"];
                $pertanyaan->save();
            }
    
            $soal = new SoalModel();
            $soal->kode_test = $input["kode_test"];
            $soal->id_pertanyaan = $pertanyaan->id;
            $soal->save();
            
            if (count($new_soal["opsi"]) <= 0) {
                $soal_detail = new SoalDetailModel();
                $soal_detail->id_soal = $soal->id;
                $soal_detail->id_opsi = null;
                $soal_detail->kunci_jawaban = $new_soal["kunci"];
                $soal_detail->save();
            }
            else {
                for($idx=0; $idx<count($new_soal["opsi"]); $idx++) {
    
                    if (isset($new_soal["opsi"][$idx]["id_opsi"])) {
                        $opsi = OpsiModel::where('id', $new_soal["opsi"][$idx]["id_opsi"])->first();
                    }
                    else {
                        $opsi = new OpsiModel();
                        $opsi->jawaban = $new_soal["opsi"][$idx]["isi"];
                        $opsi->type = $new_soal["opsi"][$idx]["type"];
                        $opsi->save();
                    }
        
                    $soal_detail = new SoalDetailModel();
                    $soal_detail->id_soal = $soal->id;
                    $soal_detail->id_opsi = $opsi->id;
                    $soal_detail->kunci_jawaban = $new_soal["opsi"][$idx]["kunci"];
                    $soal_detail->save();
                }
            }
        } 

        $res["message"] = "Semua pertanyaan dan opsi telah dimasukkan";
        $this->jsonTrue($res);
    }
}
