<?php

namespace App\Http\Controllers;

use App\Http\Controllers\BaseController as BaseController;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\File;
// use Intervention\Image\Facades\Image;

class UploadController extends BaseController
{

    /**
     * index
     *
     * way to find personal access token, $token = hash('sha256', $token);
     * @return \Illuminate\Http\Response
     */
    public function index()
    {
        $this->jsonfalse();
    }

    /**
     * Upload Controller
     * @param String $path
     * @param String $file base64
     * @param String $code prefix file name
     *
     * @return array('success', 'message', 'path')
     * success bool
     * message string
     * path string
     */
    public function upload($path, $file, $code = '') {

        $res = array();
        $res['success'] = false;
        $res['path'] = '';
        $res['message'] = '';

        $allow_type = array(
            'image/png',
            'image/jpeg',
            'image/jpg',
            'image/webp',
            'image/apng',
            'image/avif',
            'image/gif',
            'image/svg+xml',
            'image/bmp',
            'image/x-icon',
            'image/tiff',
            'application/pdf',
            'application/octet-stream',
            'application/vnd.ms-excel', // xls
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', // xlsx
        );

        $encoded_file = $file;

        # 00 Clean up data uri from base64 string
        foreach ($allow_type as $k => $v) {
            $encoded_file = str_replace("data:$v;base64,", '', $encoded_file);
        }
        if (base64_decode($encoded_file, true) === false) {
            $res['message'] = 'Failed upload file, Not valid format  Base64-encoded string';
        }

        $decoded_file = base64_decode($encoded_file);
        $f = finfo_open();
        $file_type = finfo_buffer($f, $decoded_file, FILEINFO_MIME_TYPE);

		// Validate file size (2MB limit)
		$maxFileSize = 2 * 1024 * 1024; // 2MB in bytes
		if (strlen($decoded_file) > $maxFileSize) {
			$msg = "File size exceeds the 2MB limit. Please compress your file lower than 2MB and try again";
			$res['message'] = $msg;
			Log::info($msg);
			return $res;
		}

        # 01 validate allowed file type
        if (!in_array($file_type, $allow_type)) {
            $msg = "Failed upload file format $file_type doesn't support";
            $res['message'] = $msg;
            Log::info($msg);
            return $res;
        }

        # 02 validate file format
        $type = explode('/', $file_type);
        if (!isset($type[1])) {
            $msg = "Failed upload file format Empty";
            $res['message'] = $msg;
            Log::info($msg);
            return $res;
        }

        # 03 init unique file name
        $format = $type[1];
        $time = (int) round(microtime(true) * 1000000);
        $file_name = $path.$time;
        $file_path = "$file_name.$format";

        # 04 init unique using prefix $code
        if ($code) {
            if (!empty($code)) {
                $code = trim($code);
				$code = preg_replace('/[^a-zA-Z0-9_]+/', '_', $code);
                $file_path = $path.$code.'_'.$time.'.'.$format;
            }
        }
        # 05 check directory exists
        if (File::isDirectory($path)) {
            if (!file_exists($file_path)) {
                # 06 write file
                return $this->write_file($file_name, $format, $file_path, $decoded_file);
            } else {
                $msg = "Failed upload file $file_path is exist";
                $res['message'] = $msg;
                Log::info($msg);
                return $res;
            }
        } else {
            # 06 Create new directory
            $create_folder = File::makeDirectory($path, 0777, true);
            if (!$create_folder) {
                $msg = "Failed Create Folder $path";
                $res['message'] = $msg;
                Log::info($msg);
                return $res;
            } else {
                # 07 write file
                return $this->write_file($file_name, $format, $file_path, $decoded_file);
            }
        }
    }

    private function write_file($file_name, $format, $file_path, $content)
    {
        $res = array();
        $res['success'] = false;
        $res['path'] = '';
        $res['message'] = '';

        $write_file = File::put($file_path, $content);
        if ($write_file) {
            $res['success'] = true;
            $res['path'] = $file_path;
        } else {
            $msg = "Failed write uploaded file";
            $res['message'] = $msg;
            Log::info($msg);
        }
        return $res;
    }
}
