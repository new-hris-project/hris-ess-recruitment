<?php


namespace App\Http\Controllers;


// use Illuminate\Http\Request;
use App\Http\Controllers\Controller as Controller;
use App\Models\Biodata;
// use Illuminate\Support\Facades\Auth;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Response;
use App\Models\User;
use App\Models\Pengguna;
use App\Models\PersonalAccessTokens;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use ZipArchive;
use App\Http\Controllers\UploadController;
use App\Http\Controllers\MailController;
use App\Http\Resources\LoginResource;
use App\Models\MstDetailPerusahaan;
use App\Models\TalentRequest;
use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

// use Illuminate\Support\Facades\Log;

class BaseController extends Controller
{

    protected $tz;
    public $db_prefix;
    public $db_hr_master;
    public $db_hr_transaksi;
    protected $utc_format;
    protected $utc_format_micro;
    protected $encoding;
    public $vtt_base_url;
    public $minimumJobLevel;
    public $defaultPassword;
	public $defaultPerPagePagination;
	protected $user_filtered;
    protected $allowed_app;
    public $minPasswordLength;


    public function __construct() {
        $this->encoding = 'utf-8';
        $this->utc_format = 'Y-m-d H:i:s\Z';
        $this->utc_format_micro = 'Y-m-d H:i:s.u\Z';
		$this->defaultPerPagePagination = 15;
		$this->user_filtered = null;
        $this->allowed_app = [
            'informance_mobile',
            'informance_web',
            'care_mobile',
            'care_web',
            'corpu_mobile',
            'corpu_web',
            'bsc_web',
            'bsc_fap_web'
        ];
        $this->minPasswordLength = 8;
    }

    public function jsonFalse($param = false, $code = false)
    {
        $res['success'] = false;
        if (is_string($param)) $res['message'] = $param;
        if (is_array($param)) $res = array_merge($res, $param);
        if (!$code) $code = 400;

        return $this->exit($res, $code, false);
    }

    public function jsonTrue($param = false)
    {
        $res['success'] = true;
        if (is_string($param)) $res['message'] = $param;
        if (is_array($param)) $res = array_merge($res, $param);

        // handle encrypt return
        $encrypt = false;
        // $userAgent = app('user_agent');
        $userAgent = resolve('user_agent');
        // $this->jsonFalse($userAgent);
        if (!empty($userAgent)) {
            if (stripos(strtolower($userAgent), 'postman') === false) {
                $encrypt = true;
            }
        }

        if (isset($param['is_encrypt'])) {
            if ($param['is_encrypt'] === true) {
                $encrypt = $param['is_encrypt'];
            } else if ($param['is_encrypt'] === false) {
                $encrypt = $param['is_encrypt'];
            }
        }

        // Log::info('Json True');
        // Log::info("encrypt: $encrypt");

        return $this->exit($res, 200, $encrypt);
    }

    public function exit($res, $code, $encrypt = false) {

        if (!defined('LARAVEL_START')) {
            define('LARAVEL_START', microtime(true));
        }

        $content = json_encode($res);
        $contentLength = strlen($content);
        $executionTime = microtime(true) - LARAVEL_START;

        //// encrypt return if parameter encrypt = true
        if ($encrypt === true) $content = $this->uencode($content);
        // the length of what is sent: the encrypted text is longer than the JSON, and a Content-Length of the JSON cut it short
        // (the response could not be decrypted behind php artisan serve, 09-12-2026)
        $contentLength = strlen($content);

        // Log::info("content:");
        // Log::info($content);
        // $headers = [
        //     'Access-Control-Allow-Origin' => '*',
        //     'Cache-Control'=> 'public, max-age=2592000',
        //     'Content-type' => 'application/json; charset=utf-8',
        //     'Content-Length'=> $contentLength,
        //     'X-Elapsed-Time', $executionTime
        // ];
        // return response($res, $code)->withHeaders($headers);
        // return Response::make($param, $code)->withHeaders($headers);

        /*Set response header*/
		header("Access-Control-Allow-Origin: *");
        // header("Cache-Control: public");
        // header("Cache-Control: max-age=2592000");
		header("Content-Type: application/json; charset=UTF-8");
		// header("Content-Type: application/octet-stream");
        header("Content-Length: $contentLength");
        header("X-Elapsed-Time: $executionTime");
        http_response_code($code);
        exit($content);
    }

	/**
	 * Function check created_by user id before update, prevent other user can update data created by other, except user has role admin
	 * this function can't be use in the table created_by with NIK
	 * @param mixed $created_by is compare to user id
	 */
	public function check_creator_before_update($created_by)
	{
		$is_admin = false;
		$user = auth('sanctum')->user();
		if ($user->roles) {
			$roles = $user->roles->first();
			if ($roles->name == 'admin') $is_admin = true;
		}
		if (!$is_admin) {
			if ($created_by != $user->id) $this->jsonFalse("Anda tidak diizinkan mengubah data yang dibuat oleh orang lain");
		}
	}

	public function validate_date_range(array $input)
	{
		if (isset($input['start_date']) && isset($input['end_date'])) {
			$start_date = Carbon::createFromFormat('Y-m-d', $input['start_date'], resolve('app_timezone'));
			$end_date = Carbon::createFromFormat('Y-m-d', $input['end_date'], resolve('app_timezone'));
			if ($start_date !== false && $end_date !== false) {
				$yearDiff = (int) abs($start_date->diffInDays($end_date));
				if ($yearDiff > 365) {
					$this->jsonFalse("Filter tidak boleh melebihi 1 tahun");
				} else {
					return true;
				}
			} else {
				return false;
			}
		} else {
			return false;
		}
	}

    public function get_allowed_app():array
    {
        return $this->allowed_app;
    }

	public function getUserId()
	{
		$user_id = null;
		$user = auth('sanctum')->user();
		if ($user) $user_id = $user->id;
		return $user_id;
	}


	public function getUserData($input = [], $id = null)
	{
		$page = isset($input['page']) ? $input['page'] : null;
		$limit = isset($input['limit']) ? $input['limit'] : $this->defaultPerPagePagination;
		$text = isset($input['text']) ? $input['text'] : null;
		$job = resolve('db_prefix') . resolve('db_hr_transaksi'). 'trn_riwayat_pekerjaan';
		$owp = resolve('db_prefix') . resolve('db_hr_transaksi'). 'trn_original_work_place';

        $builder = User::with([
			'pengguna' => function ($query) use ($job, $owp) {
				$query->with([
					'biodata' => function ($query) use ($job, $owp) {
						$query->with([
							'riwayatPekerjaan' => function ($query) use ($job) {
								$query->from("$job")
									->with('organisasi')
									->where('tgl_akhir', '>=', date('Y-m-d'));
							},
							'originalWorkPlace' => function ($query) use ($owp) {
								$query->from("$owp")
									->where('tgl_akhir', '>=', date('Y-m-d'));
							},
						])->where(function ($query) {
							$query->whereNull('tgl_resign')->orWhere('tgl_resign', '0000-00-00');
						});
					}
				])
				;
			}
		])
		->whereHas('pengguna')
		->whereHas('pengguna.biodata')
		->whereHas('pengguna.biodata', function ($subquery) use ($job, $owp) {
			$subquery->where(function ($query) {
				$query->whereNull('tgl_resign')->orWhere('tgl_resign', '0000-00-00');
			});
			$subquery->where(function ($subquery) use ($job, $owp) {
				$subquery->whereHas('riwayatPekerjaan', function ($subquery) use ($job) {
					$subquery->from("$job")
						->where('tgl_akhir', '>=', date('Y-m-d'));
				});
				$subquery->orWhereHas('originalWorkPlace', function ($subquery) use ($owp) {
					$subquery->from("$owp")
						->where('tgl_akhir', '>=', date('Y-m-d'));
				});
			});
		});

		$raw_sql = $builder->toRawSql();
		// $this->jsonFalse([$raw_sql]);

		if ($id) {
			$data = $builder->where('users.id', $id)->first();
		} else {

			if ($text) {
				$builder = $builder->where(function ($query) use ($text) {
					$query->whereHas('pengguna', function ($subquery) use ($text) {
						$subquery->whereHas('biodata', function ($subquery) use ($text) {
							$subquery->where('nama_lengkap', 'like', "%$text%");
						});
					});
				});
			}

			$this->user_filtered = $builder->count();

			if ($page){
				$data = $builder->paginate($limit);
			} else {
				$data = $builder->get();
			}
		}
		// $this->jsonFalse([$id, $data]);

		return $data;
	}

	/**
	 * get enum from table
	 *
	 * @param String $tableName
	 * @param String $fieldName
	 * @return Array
	 */
	public function getEnum(string $tableName, string $fieldName) : Array
	{
		// INIT LEVEL KATEGORI FROM DB
        $enumData = [];
        $selectEnum = DB::connection('corpu')->select("SHOW COLUMNS FROM $tableName WHERE Field = '$fieldName'")[0]->Type;
        preg_match('/^enum\((.*)\)$/', $selectEnum, $matches);
        foreach (explode(',', $matches[1]) as $value) {
            $enumData[] = trim($value, "'");
        }
		return $enumData;
	}

	/** Function validate upload
     * @param $base64File
     * @param $namaFile
     * @param $storageName
     * @return string|\Illuminate\Http\Response
     */
    public function validate_upload_path($base64File, $namaFile, $storageName, $email)
    {
        $y = date('Y');
        $m = date('m');
        $path = storage_path("$storageName/$y/$email/");

        $uc = new UploadController();
        $upload = $uc->upload($path, $base64File, $email."_".$namaFile);
        if ($upload['success'] && $upload['path']) {
            // init data 02 file perjanjian
            return $upload['path'];
        } else {
            $res['message'] = "Gagal simpan data saat upload file $storageName, silahkan coba lagi \n";
            if (isset($upload['message'])) $res['message'] .= $upload['message'];
            $this->jsonFalse($res);
        }
    }

    /** Saves one camera photo (base64) in $path (made when missing) as {$namaFile}_{time}.{ext}; stops the request on failure. */
    public function save_photo($base64File, $path, $namaFile)
    {
        $uc = new UploadController();
        $upload = $uc->upload($path, $base64File, $namaFile);
        if ($upload['success'] && $upload['path']) {
            return $upload['path'];
        }
        $res['message'] = "Gagal simpan foto, silahkan coba lagi \n";
        if (isset($upload['message'])) $res['message'] .= $upload['message'];
        $this->jsonFalse($res);
    }

	public function copy_file($old_file_path, $new_dir, $new_file_path) : bool
	{
		try {
			// Ensure the new directory exists
			if (!File::isDirectory($new_dir)) {
				// Create the directory if it doesn't exist
				$create_folder = File::makeDirectory($new_dir, 0777, true);
				if (!$create_folder) {
					$msg = "Failed to process your request when Create Folder $new_dir, please try again later";
					$res['message'] = $msg;
					Log::info($msg);
					$this->jsonFalse($res);
				}
			}

			// Check if the new file already exists
			if (!Storage::exists($old_file_path)) {
				// Copy the file to the new location
				$copy = File::copy($old_file_path, $new_file_path);
				return $copy;
			} else {
				// File already exists in the destination
				return false;
			}
		} catch (\Throwable $th) {
			//throw $th;
			$msg = $th->getMessage();
			Log::info($msg);
			return false;
		}
	}

    /**
     * Function to encrypt string using openssl encrypt
     *
     * @param String $value
     * @return String encrypted
     */
    public function uencode(string $value) :string
    {
        if(!$value) return $value;
        $iv_size = openssl_cipher_iv_length('aes-256-cbc');
        $iv = openssl_random_pseudo_bytes($iv_size);
        $secretKey = resolve('app_salt');
        $crypttext = openssl_encrypt($value, 'aes-256-cbc', $secretKey, 0, $iv);

        //// evan aplicable on flutter
        $iv_base64 = base64_encode($iv);
        $encrypted = "$crypttext$iv_base64";
        return $encrypted;
    }

    /**
     * Function to decrypt string using openssl decrypt
     *
     * @param String $value
     * @return String decrypted
     */
    public function udecode($value) : ?string
    {

        // return $value if value = false
        if (!$value) return $value;
        // dd($value);

        // return real value if the string is <= iv size
        if (strlen($value) <= 24) return $value;
        // dd($value);

        // return real value string start after iv size is not base64
        if (!$this->isBase64(substr($value, -24))) return $value;
        // dd($value);

        //// evan aplicable method on flutter and web
        $iv_size = -24; //// iv base64 encoded size always -24 len of string
        $iv = substr($value, $iv_size);
        $encryptedText = str_replace($iv, '', $value);
        $iv = base64_decode($iv);
        if(!$encryptedText) return false;
        // dd($value);

        $secretKey = resolve('app_salt');
        $decrypttext = openssl_decrypt($encryptedText, 'aes-256-cbc', $secretKey, 0, $iv);
        // dd($decrypttext);
        return $decrypttext;
    }

    public function formatNumber($value, $length = 2)
    {
        return number_format($value, $length, '.' , '');
    }

    /**
     * Function Check Path Old Base64 or File Path
     * @param String $id
     * @param String $path
     *
     * @return String of base64 File or empty string if file is not exists on the path
     */
    public function base64Image(string $path) :string
    {
        $base64Image = '';
        if (file_exists($path)) {
            $base64Image = base64_encode(file_get_contents($path));
        }
        return $base64Image;
    }

    /**
     * Function Check string is base 64 or not
     *
     * @param String $string required
     * @return Boolean true or false
     */
    public function isBase64(string $string) :bool
    {
        return base64_encode(base64_decode($string, true)) === $string;
    }

    /**
     * Function Check string is json or not
     *
     * @param String $string required
     * @return Boolean true or false
     */
    public function isJson($string) :bool
    {
        json_decode($string);
        return json_last_error() === JSON_ERROR_NONE;
    }

    public function is_for(&$recs) :bool
    {
        return (bool) isset($recs) && (is_array($recs) && count($recs));
    }

    public function setFilePath($res)
    {
        $fileContent = json_encode($res); // Replace with the content of your file
        $microtime = microtime();
        $microtime = str_replace(".","", $microtime);
        $microtime = str_replace(" ","_", $microtime);
        $format_file = "json";
        $fileName = "response_$microtime.$format_file"; // Replace with the desired filename

        $dir = storage_path('response'); // Replace with the desired directory path

        $file_path = "$dir/$fileName";

        if (!File::exists($dir)) {
            $create_dir = File::makeDirectory($dir, 0777, true);
            if (!$create_dir) {
                $this->jsonFalse("Failed create folder $dir");
            }
        }

        $write_file = false;

        if (strtolower($format_file) === 'zip') {
            $zip = new ZipArchive();
            $write_file = $zip->open($file_path, ZipArchive::CREATE | ZipArchive::OVERWRITE) === true;
        } else {
            $write_file = File::put($file_path, $fileContent);
        }

        if ($write_file) {
            if (strtolower($format_file) === 'zip') {
                //// Add the JSON file to the ZIP archive
                $zip->addFromString($fileName, $fileContent);
                //// Close the ZIP archive
                $zip->close();
            }
            return $file_path;
        } else {
            $this->jsonFalse("Failed Write file $fileName");
        }
    }

    public function responseFile($param) {
        $param = json_decode($param);
        $param = json_decode(json_encode($param), true);
        if (!defined('LARAVEL_START')) {
            define('LARAVEL_START', microtime(true));
        }
        if (!is_array($param)) {
            return response()->json(['success' => false, 'message' => 'File path not set'], 401);
        }
        if (!isset($content['file_path'])) {
            return response()->json(['success' => false, 'message' => 'File path not set'], 401);
        }
        if (empty($param['file_path'])) {
            return response()->json(['success' => false, 'message' => 'File path empty'], 401);
        }
        if (!file_exists($param['file_path'])) {
            return response()->json(['success' => false, 'message' => 'File not found'], 401);
        }

        $file_path = $param['file_path'];
        $microtime = microtime();
        $microtime = str_replace(".","", $microtime);
        $microtime = str_replace(" ","_", $microtime);
        $file_type = pathinfo(strtolower($file_path), PATHINFO_EXTENSION);
        $file_name = $microtime.'.'.$file_type;
        $content_type = mime_content_type($file_path);
        // $content_type = 'application/octet-stream';
        $executionTime = microtime(true) - LARAVEL_START;

        $headers = [
            "Access-Control-Allow-Origin" => "*",
            "Cache-Control" => "public; max-age=2592000",
            "Content-Type" => "$content_type; charset=UTF-8",
            "Content-Disposition" => "attachment; filename=$file_name",
            "Content-Length" => filesize($file_path),
            "X-Elapsed-Time" => "$executionTime",
        ];
        return Response::make($param, 200)->withHeaders($headers);
    }


    /**
     * Update all token of user to expire
     * @param mixed $auth
     * 1 get current access token
     * 2 set default return $update
     * 3 check if token can update
     * 4 check if current access token is not empty
     * 5 if single device mode & auth->id = update all active token of user id to expired
     * 5 else multi device mode update current active token to expired
     *
     * @return bool of expiring token
     */
    // public function expiringToken($auth) {
    //     // default env app_token_setting = single
    //     // if env not set app_token_setting = multiple
    //     $app_token_setting = resolve('app_token_setting');
    //     $currentAccessToken = json_decode( json_encode($auth->currentAccessToken()), true);
    //     $update = true;
    //     if($auth->tokenCan("update")) {
    //         if ($currentAccessToken) {
    //             if (trim(strtolower($app_token_setting)) == 'single') {
    //                 /**
    //                  * update all token to expired
    //                  */
    //                 if ($auth->id) {
    //                     $findUpdate = PersonalAccessTokens::where('tokenable_id', $auth->id)->whereNull('expires_at')->update(['expires_at' => now(resolve('app_timezone'))]);
    //                     if ($findUpdate > 0) $update = $findUpdate;
    //                 }
    //             } else {
    //                 /**
    //                  * set Current Active Token expires  now
    //                  */
    //                 $tokenId = $currentAccessToken['id'];
    //                 $find = PersonalAccessTokens::find($tokenId);
    //                 if ($find) {
    //                     $find->expires_at = now(resolve('app_timezone'));
    //                     $update = $find->save();
    //                 }
    //             }
    //         }
    //     }
    //     return $update;
    // }

    // public function expiringTokenByUserIDandToken($userId, $rememberToken) {
    //     // default env app_token_setting = single
    //     // if env not set app_token_setting = multiple
    //     $app_token_setting = resolve('app_token_setting');
    //     $update = true;
    //     if (trim(strtolower($app_token_setting)) == 'single') {
    //         /**
    //          * update all token to expired
    //          */
    //         $find = PersonalAccessTokens::where('tokenable_id', $userId)->whereNull('expires_at')->first();
    //         if ($find) {
    //             $find->expires_at = now(resolve('app_timezone'));
    //             $update = $find->update();
    //         }
    //     } else {
    //         /**
    //          * set Current Active Token expires  now
    //          */
    //         $find = stripos($rememberToken, '|');
    //         if ($find) {
    //             $tokens = explode('|', $rememberToken);
    //             $tokenId = $tokens[0];
    //             $tokenHashed = hash('sha256', $tokens[1]);
    //             $exist = PersonalAccessTokens::find($tokenId);
    //             if ($exist) {
    //                 $exist->expires_at = now(resolve('app_timezone'));
    //                 $update = $exist->save();
    //             }
    //         }
    //     }
    //     return $update;
    // }

    // public function setRememberTokenExpire($rememberToken) {
    //     $find = stripos($rememberToken, '|');
    //     if ($find) {
    //         $tokens = explode('|', $rememberToken);
    //         $token = hash('sha256', $tokens[1]);
    //         $update = PersonalAccessTokens::where('token', $token)->update(['expires_at' => date('Y-m-d H:i:s')]);
    //         return $update ?? false;
    //     }
    //     return false;
    // }

    public function getTokenAbility() {
        $app_token_setting = resolve('app_token_setting');
        if ($app_token_setting == 'single') {
            $defaut_setting_ability = resolve('token_ability_single');
        } else {
            $defaut_setting_ability = resolve('token_ability_multiple');
        }
        return is_array($defaut_setting_ability) ? $defaut_setting_ability : (array) json_decode($defaut_setting_ability) ;
    }


    /**
     * Update all token to expired of user and then generate new token
     * @param mixed $auth
     * @param string $device_name
     *
     * @return string of New Token
     */
    public function expireAndGenerateToken($auth, $device_name) {
        return $this->generateNewToken($auth, $device_name);
    }

    /**
     * generate new token
     * @param mixed $auth
     * @param string $device_name
     *
     * @return string of New Token
     */
    // public function generateNewToken($auth, $device_name) {
    //     return $auth->createToken($device_name, array_values($this->getTokenAbility()))->plainTextToken;
    // }

        /**
     * Get current access token
     * @param mixed $auth
     *
     * @return string of current access token
     */
    public function getCurrentAccessToken($auth) {
        return json_decode( json_encode($auth->currentAccessToken()), true);
    }

    function sort_the_array_object(&$arr, $col, $dir = SORT_ASC)
    {
        $args = func_get_args();
        $data = array_shift($args);
        foreach ($args as $n => $field) {
            if (is_string($field)) {
                $tmp = array();
                foreach ($data as $key => $row)
                    $tmp[$key] = $row->$field;
                $args[$n] = $tmp;
            }
        }
        $args[] = &$data;
        call_user_func_array('array_multisort', $args);
        return array_pop($args);
    }

    function generateStringInSql($dt, $field = '')
    {
        $str_in = '';
        if (count($dt) > 0) {
            $x = 1;
            foreach ($dt as $k => $v) {
                if ($field) {
                    $str_in.= $v->$field;
                } else {
                    $str_in.= $v;
                }
                $x = $k + 1;
                if (isset($dt[$x])) $str_in.="','";
            }
        }
        return $str_in;
    }

    /**
     * Function Generator ID
     * @param String $table
     * @param String $kode
     * @return String or False
     */
    public function generateId(string $table, string $kodefikasi)
    {
        $prefix = resolve('db_prefix');
        $db_default = $prefix.resolve('db_default');
        $year_month = date('Ym');
        $kode = $kodefikasi.$year_month;
        $lenOfKode = strlen($kode);
        $start = $lenOfKode + 1;
        $lenOfIncrement = 4;
        $defaultIncrement = '0001';

        // check table is exsit
        $exist_table = DB::table("information_schema.TABLES")
            ->selectRaw("TABLE_NAME")
            ->where('TABLE_SCHEMA', $db_default)
            ->where('TABLE_NAME', $table)
            ->first();
        if (!$exist_table) $this->jsonFalse("Failed generate ID $table, Table $table doesn't exist");

        // get len of field
        $exist_field = DB::table("information_schema.COLUMNS")
            ->selectRaw("CHARACTER_MAXIMUM_LENGTH AS len")
            ->where('TABLE_SCHEMA', $db_default)
            ->where('TABLE_NAME', $table)
            ->where('COLUMN_NAME', 'id')
            ->first();
        if (!$exist_field) $this->jsonFalse("Failed generate ID $table, Field ID doesn't exist");

        $lenOfField = $exist_field->len;

        $id = DB::table($table)
            ->selectRaw("IFNULL(
                UPPER(
                    CONCAT(
                        SUBSTRING(id, 1, $lenOfKode),
                        LPAD(
                            MAX(SUBSTRING(id, $start, $lenOfField)) + 1,
                            $lenOfIncrement,
                            '0'
                        )
                    )
                ),
                CONCAT('$kode', '$defaultIncrement')
            ) kode")
            ->whereRaw("LEFT(id, $lenOfKode) = '$kode'")
            ->first();

        return $id ? $id->kode : false;
    }


    /**
     * Function Generator ID Increment for test
     * @param String $kodefikasi
     * @param Int $increment
     * @return String or False
     */
    public function generateIdIncrement(string $kodefikasi, int $increment)
    {
        $year_month = date('Ym');
        $kode = $kodefikasi.$year_month;
        $defaultIncrement = '0001';
        if (strlen($increment) == 1) {
            $defaultIncrement = "000$increment";
        } else if (strlen($increment) == 2) {
            $defaultIncrement = "00$increment";
        } else if (strlen($increment) == 3) {
            $defaultIncrement = "0$increment";
        } else if (strlen($increment) == 4) {
            $defaultIncrement = "$increment";
        }
        return $kode.$defaultIncrement;
    }

    public function db_now()
    {
        return date('Y-m-d H:i:s');
    }

    public function datetimeToUTC($str, $microtime = false)
    {
        return $microtime ? "$str.000000Z" : "$str.Z";
    }

    /**
     * Function Validation field request
     * @param String $module
     * @param Array $input of all request
     * @param Array $required_field rules
     */
    public function fieldValidation(string $module, array $input, array $required_field)
    {
        $validator = Validator::make($input, $required_field);
        if($validator->fails()){
            $res['message'] = "$module validation failed.";
            $res['data'] = $validator->errors()->getMessages();
            $this->jsonFalse($res);
        }
    }


    /**
     * Find file path for employee photo
     *
     * @return string of file path if exist
     */
    public function file_exists_check(string $nik, string $dir) {
        $file_path = '';
        $format = ['jpg','png','jpeg', 'JPG','PNG','JPEG'];
        foreach ($format as $key => $val) {
            $path = storage_path("/$dir/$nik.$val");
            if (file_exists($path)) {
                $file_path = $path;
                break;
            }
        }
        return $file_path;
    }

    /**
     * Get user notif id
     *
     * @param String $nik
     * @return String of notif id
     */
    public function getIdNotifByNik(string $nik)
    {
        if (!$nik) return '';

        $exist_user = User::where('nik', $nik)->first();
        if (!$exist_user) return '';

        $notif_id = $exist_user->notification_id_care;

        return $notif_id;
    }

    /**
     * send notif
     *
     * @param String $nik
     * @param Array $headings
     * @param String $push_name
     * @param Array $contents
     * @param Array $notif_ids
     * @param String $mobile_route
     * @return Boolean
     */
    public function send_notif($headings, $push_name, $contents, $notif_ids, $mobile_route = '', $sender_nik='', $sender_date='', $employee_nik='')
    {

        $PUSH_APP_ID = resolve('PUSH_APP_ID');
        $PUSH_TOKEN = resolve('PUSH_TOKEN');
        $PUSH_URL = resolve('PUSH_URL');
        $APP_URL = resolve('APP_URL');

        $notif_ids = $this->_clear_player_id($notif_ids);

        if ($contents !== false && count($notif_ids) > 0) {
            $fields = array(
                'app_id' => $PUSH_APP_ID,
                'include_player_ids' => $notif_ids, //// send msg to specified user
                'channel_for_external_user_ids' => 'push',
                'data' => array(
                    'sender_nik' => $sender_nik,
                    'sender_date' => $sender_date,
                    'employee_nik' => $employee_nik,
                    'mobile_route' => $mobile_route,
                ),
                'name' => $sender_nik ? "$push_name - $sender_nik" : "$push_name",
                'headings' => $headings,
                'contents' => $contents,
                'small_icon' => 'app_icon', ////resouce name only, call resource in res/drawable, small left icon
                'buttons' => array(0 => (object) array("id" => "open-app-button", "text" => "Click to Open HI", "icon" => "app_icon")),
                'priority' => 10, //// 10 is imprtant 6 is normal
            );

            if ($sender_nik) {
                $user =  auth('sanctum')->user();
                if ($user->remember_token) {
                    $fields['large_icon'] = "$APP_URL/public/V1/getPhotoByNik/$sender_nik/$user->remember_token";
                }
            }

            $fields = json_encode($fields);
            $ch = curl_init();
            curl_setopt($ch, CURLOPT_URL, $PUSH_URL);
            curl_setopt($ch, CURLOPT_HTTPHEADER, array(
                'Content-Type: application/json; charset=utf-8',
                "Authorization: Basic $PUSH_TOKEN"
            ));
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, TRUE);
            curl_setopt($ch, CURLOPT_HEADER, FALSE);
            curl_setopt($ch, CURLOPT_POST, TRUE);
            curl_setopt($ch, CURLOPT_POSTFIELDS, $fields);
            curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, FALSE);

            $response = curl_exec($ch);
            curl_close($ch);
            $data = json_decode($response, true);
            if (isset($data['errors']) && count($data['errors']) > 0) {
                // print_r($data['errors']);
                return false;
            } else {
                return true;
            }
        } else {
            return false;
        }
    }

    private function _clear_player_id($arr) {
        $player_ids_clear = $arr;
        if (count($player_ids_clear) > 0) {
            $unique_ids = array_unique($player_ids_clear);
            $idx_emmpty = array_search('', $unique_ids);
            if ($idx_emmpty !== false) {
                unset($unique_ids[$idx_emmpty]);
                $player_ids_clear = $unique_ids;
            }
        }
        return array_values($player_ids_clear);
    }

    /**
     * Function clean up unnecessary request field into fillable field
     * @param Array $request
     * @param Array $fillable
     * @return Array fillable field
     */
    public function requestToFillable($request, $fillable)
    {
        $data = [];
        foreach ($fillable as $key => $value) {
            $data[$value] = isset($request[$value]) ? $request[$value] : null;
        }
        return $data;
    }

    /**
     * Function Validation employee job level to prevent demotion employee access >= employee level
     *
     * @param String $module
     * @param String $employee_nik
     * @param String $user_nik
     */
    public function jobLevelCheck(string $module, string $employee_nik, string $user_nik)
    {
        $bio = new Biodata();
        $current_job_employee = $bio->getCurrentJob($employee_nik);
        if (!$current_job_employee) {
            $this->jsonFalse("Fail $module, Can't find current job employee $employee_nik");
        }
        $current_job_user = $bio->getCurrentJob($user_nik);
        if (!$current_job_user) {
            $this->jsonFalse("Fail $module, Can't find current job user $user_nik");
        }

        $employee_job_level = $current_job_employee->kode_tingkat_jabatan;
        $employee_job_level_susbtr = substr($employee_job_level, 0, 1);
        $user_job_level = $current_job_user->kode_tingkat_jabatan;
        $user_job_level_substr = substr($user_job_level, 0, 1);

        if ($employee_job_level_susbtr >= $user_job_level_substr) {
            $this->jsonFalse("Fail $module, User $user_nik with current job level $user_job_level can't access employee $employee_nik with current job level $employee_job_level, Please sycronize data");
        }
    }

}
