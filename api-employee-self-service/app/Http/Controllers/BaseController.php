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
use App\Http\Resources\UserResource;
use App\Http\Controllers\UploadController;
use App\Http\Controllers\MailController;
use App\Http\Resources\LoginResource;
use App\Models\MstDetailPerusahaan;
use App\Models\PersonalAccessTokenModel;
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


    public function __construct() {
        $this->encoding = 'utf-8';
        $this->utc_format = 'Y-m-d H:i:s\Z';
        $this->utc_format_micro = 'Y-m-d H:i:s.u\Z';
		$this->defaultPerPagePagination = 15;
    }

    public function jsonFalse($param = false, $code = false)
    {
        $res['success'] = false;
        if (is_string($param)) $res['message'] = $param;
        if (is_array($param)) $res = array_merge($res, $param);
        if (!$code) $code = 400;

        return $this->exit($res, $code, false);
    }

    /** Optional fields go out as null instead of "" (and not as "0000-00-00"). */
    protected function null_if_empty($value): ?string
    {
        $value = (string)$value;
        return $value === '' || str_starts_with($value, '0000-00-00') ? null : $value;
    }

    /**
     * Every NIK below [nik] in the superior chain (mst_biodata.nik_superior_01 / nik_superior_02, any depth):
     * the user's subordinates "in their branch". Remembered for the rest of the request.
     */
    public function subordinate_niks(string $nik): array
    {
        static $cache = [];
        if (!isset($cache[$nik])) {
            // full-api, option 2: asked from HRIS level by level (superior_1 / superior_2), a loop in the data stops
            $cache[$nik] = array_values(array_diff(app(\App\Hris\HrisLive::class)->loadTeam($nik), [$nik]));
        }
        return $cache[$nik];
    }

    /** The user may open [nik]'s data: themselves, a subordinate in their branch, or anyone for super admin (roles_00_employee). */
    protected function can_see_employee(string $user_nik, string $nik): bool
    {
        if ($user_nik === '' || $nik === '') return false;
        if ($nik === $user_nik) return true;
        if (app(\App\Services\ViewAllRoles::class)->employees((string) $user_nik)) return true;
        return in_array($nik, $this->subordinate_niks($user_nik), true);
    }

    /**
     * One review of an IDP or talent development entry (needs created_nik). review is one of the quality
     * texts, or null / "Empty" for a comment only.
     */
    protected function actual_review_row($review): array
    {
        return [
            "id" => (string)$review->id,
            "creator_nik" => (string)$review->created_by,
            "creator_name" => (string)($review->created_nik->nama ?? ""),
            "review" => $this->null_if_empty($review->review),
            "people_comment" => $this->null_if_empty($review->people_comment),
            "created_at" => (string)$review->created_at,
        ];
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
        if (stripos(strtolower($userAgent), 'postman') === false) {
            $encrypt = true;
        }
        // the HRIS server asking on behalf of an employee (HrisOnBehalf) and the portal server (PortalService) read plain JSON;
        // the encryption is for the app
        if (request()?->attributes->has(\App\Http\Middleware\HrisOnBehalf::NIK) || request()?->attributes->has(\App\Http\Middleware\HrisOnBehalf::SERVICE)
            || request()?->attributes->has(\App\Http\Middleware\PortalService::SERVICE)) {
            $encrypt = false;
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
        $executionTime = microtime(true) - LARAVEL_START;

        //// encrypt return if parameter encrypt = true
        if ($encrypt === true) $content = $this->uencode($content);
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


	public function validate_date_range(array $input)
	{
		if (isset($input['start_date']) && isset($input['end_date'])) {
			$start_date = Carbon::createFromFormat('Y-m-d', $input['start_date'], resolve('app_timezone'));
			$end_date = Carbon::createFromFormat('Y-m-d', $input['end_date'], resolve('app_timezone'));
			if ($start_date !== false && $end_date !== false) {
				$yearDiff = (int) abs($start_date->diffInDays($end_date));
				if ($yearDiff > 365) {
					$this->jsonFalse(__('messages.shared.date_filter_limit'));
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

	public function getUserId()
	{
		$user_id = null;
		$user = auth('sanctum')->user();
		if ($user) $user_id = $user->id;
		return $user_id;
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
        $selectEnum = DB::connection('talent_acquisition')->select("SHOW COLUMNS FROM $tableName WHERE Field = '$fieldName'")[0]->Type;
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
    public function validate_upload_path($base64File, $namaFile, $storageName)
    {
        $y = date('Y');
        $m = date('m');
        // folder from .env (FILE_STORAGE_PATH); the database keeps the path relative to it, so the files can move to another server
        $path = \App\Support\FileStorage::path("$storageName/$y/$m/");

        $uc = new UploadController();
        $upload = $uc->upload($path, $base64File, $namaFile);
        if ($upload['success'] && $upload['path']) {
            return \App\Support\FileStorage::relative($upload['path']);
        } else {
            $res['message'] = __('messages.shared.upload_failed', ['storage' => $storageName]);
            if (isset($upload['message'])) $res['message'] .= $upload['message'];
            $this->jsonFalse($res);
        }
    }

	/**
	 * Path file yang tersimpan di database → path absolut yang aman dibaca, atau null.
	 * Path absolut (upload mobile) dan path relatif (upload web: booking / tiket dari api-hris)
	 * hanya boleh di dalam storage api-employee-self-service atau storage api-hris.
	 */
	public function resolve_storage_file(string $file_path): ?string
	{
		return (new \App\Services\DinasFileAvailability)->resolve($file_path);
	}

	public function copy_file($old_file_path, $new_dir, $new_file_path) : bool
	{
		try {
			// Ensure the new directory exists
			if (!File::isDirectory($new_dir)) {
				// Create the directory if it doesn't exist
				$create_folder = File::makeDirectory($new_dir, 0777, true);
				if (!$create_folder) {
					$msg = __('messages.shared.copy_folder_failed', ['directory' => $new_dir]);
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
     * Nama karyawan untuk nik di kolom [fields] (approved_by, rejected_by, ...) dari semua [items], satu query: [nik => nama].
     * Dipakai endpoint riwayat lewat by_names() supaya mobile bisa menampilkan siapa yang approve / reject.
     */
    public function names_by($items, array $fields): array
    {
        $niks = collect($items)->flatMap(fn($item) => collect($fields)->map(fn($field) => $item->{$field} ?? null))
            ->filter()->map(fn($nik) => (string) $nik)->unique()->values()->all();

        if (empty($niks)) {
            return [];
        }

        return \App\Models\BiodataModel::whereIn('nik', $niks)->get(['nik', 'nama'])
            ->mapWithKeys(fn($biodata) => [(string) $biodata->nik => trim((string) $biodata->nama)])->all();
    }

    /**
     * Pesan bentrok tanggal yang menyebut apa yang sudah diajukan di tanggal itu, contoh:
     * "You already have Cuti Menikah (Pending) on Mon 5 Oct 2026 and Sakit (Approved) on Tue 6 Oct 2026. Cancel the
     * pending request or choose other dates."
     * [items]: list ["name" => nama activity / dinas, "dates" => ["Y-m-d", ...], "status" => "Pending" / null], boleh dari
     * beberapa sumber sekaligus (trn_activity, cuti, izin, dinas): nama + status yang sama digabung, tanggal ganda dibuang.
     * Lebih dari 2 tanggal ditulis sebagai rentang "Mon 5 Oct 2026 – Fri 9 Oct 2026 (5 days)".
     * Kosong = null (tidak bentrok).
     */
    public function conflict_message($items): ?string
    {
        $items = collect($items);
        if ($items->isEmpty()) {
            return null;
        }

        $fmt = fn($d) => Carbon::parse($d)->format('D j M Y');

        $parts = $items->groupBy(fn($i) => trim((string) $i["name"]) . "|" . ($i["status"] ?? ""))->map(function ($group) use ($fmt) {
            $first = $group->first();
            $dates = $group->flatMap(fn($i) => $i["dates"])->map(fn($d) => Carbon::parse($d)->format('Y-m-d'))->unique()->sort()->values();
            $when = $dates->count() > 2
                ? __('messages.shared.conflict.date_range', ['start' => $fmt($dates->first()), 'end' => $fmt($dates->last()), 'count' => $dates->count()])
                : $dates->map($fmt)->implode(__('messages.shared.conflict.and'));

            return [$dates->first(), __('messages.shared.conflict.item', ['name' => trim((string) $first["name"]), 'status' => isset($first["status"]) ? " (" . $first["status"] . ")" : "", 'dates' => $when])];
        })->sortBy(fn($part) => $part[0])->map(fn($part) => $part[1])->values();

        $list = $parts->count() > 1 ? $parts->slice(0, -1)->implode(', ') . __('messages.shared.conflict.and') . $parts->last() : $parts->first();

        // Pending masih bisa dibatalkan sendiri; yang sudah approved hanya lewat HRIS
        $hint = $items->contains(fn($i) => ($i["status"] ?? null) == "Pending")
            ? __('messages.shared.conflict.pending_hint')
            : __('messages.shared.conflict.final_hint');

        return __('messages.shared.conflict.message', ['items' => $list, 'hint' => $hint]);
    }

    /** "<kolom>_name" untuk tiap kolom [fields] milik [item], dari hasil names_by(). */
    public function by_names($item, array $fields, array $names): array
    {
        return collect($fields)->mapWithKeys(fn($field) => [$field . '_name' => $names[(string) ($item->{$field} ?? '')] ?? null])->all();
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
        // an encrypted value ends with a 16-byte iv; a plain text of 25+ letters/digits (a reset token, a long password) is not encrypted (17-12-2026)
        if (strlen(base64_decode(substr($value, -24))) !== 16) return $value;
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
                $this->jsonFalse(__('messages.shared.create_folder_failed', ['directory' => $dir]));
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
            $this->jsonFalse(__('messages.shared.write_file_failed', ['filename' => $fileName]));
        }
    }

    public function responseFile($param) {
        $param = json_decode($param);
        $param = json_decode(json_encode($param), true);
        if (!defined('LARAVEL_START')) {
            define('LARAVEL_START', microtime(true));
        }
        if (!is_array($param)) {
            return response()->json(['success' => false, 'message' => __('messages.files.path_not_set')], 401);
        }
        if (!isset($content['file_path'])) {
            return response()->json(['success' => false, 'message' => __('messages.files.path_not_set')], 401);
        }
        if (empty($param['file_path'])) {
            return response()->json(['success' => false, 'message' => __('messages.files.path_empty')], 401);
        }
        if (!file_exists($param['file_path'])) {
            return response()->json(['success' => false, 'message' => __('messages.files.not_found')], 401);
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
    public function generateNewToken($auth, $device_name) {
        return $auth->createToken($device_name, array_values($this->getTokenAbility()))->plainTextToken;
    }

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
        if (!$exist_table) $this->jsonFalse(__('messages.shared.generate_id_table_missing', ['table' => $table]));

        // get len of field
        $exist_field = DB::table("information_schema.COLUMNS")
            ->selectRaw("CHARACTER_MAXIMUM_LENGTH AS len")
            ->where('TABLE_SCHEMA', $db_default)
            ->where('TABLE_NAME', $table)
            ->where('COLUMN_NAME', 'id')
            ->first();
        if (!$exist_field) $this->jsonFalse(__('messages.shared.generate_id_field_missing', ['table' => $table]));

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
            $res['message'] = __('messages.shared.module_validation_failed', ['module' => $module]);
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
            $path = \App\Support\FileStorage::path("$dir/$nik.$val");
            if (file_exists($path)) {
                $file_path = $path;
                break;
            }
        }
        return $file_path;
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

    protected function generateRandomStrings($length) {

        $characters = '0123456789abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ!?|';
        $charactersLength = strlen($characters);
    
        $randomString = '';
        for ($j = 0; $j < $length; $j++) {
            $randomString .= $characters[random_int(0, $charactersLength - 1)];
        }
    
        return $randomString;
    }

    public function getNik($token)
    {
        // HRIS on behalf of an employee (HrisOnBehalf, Request Leave): the NIK HRIS sent with its service key, not a token
        $on_behalf = request()?->attributes->get(\App\Http\Middleware\HrisOnBehalf::NIK);
        if (is_string($on_behalf) && $on_behalf !== '') return $on_behalf;

        $token_seperate = explode("|", $token);

        $pat = PersonalAccessTokenModel::where('id', $token_seperate[0])->first();

        if (!isset($pat)) {
            return null;
        }
        else {
            return $pat->nik;
        }
    }

	/**
	 * U-22 (keputusan pengguna 19-12-2026): karyawan tanpa atasan tidak bisa mengajukan atau meminta pembatalan apa pun, karena tidak
	 * ada yang menyetujui. [message] = kunci lang/domain.php yang meminta karyawan menghubungi HRD; code dibaca mobile.
	 */
	protected function superiorMissing(string $message)
	{
		$this->jsonFalse([
			"message" => __('domain.' . $message),
			"code" => "superior_missing"
		]);
	}
}
