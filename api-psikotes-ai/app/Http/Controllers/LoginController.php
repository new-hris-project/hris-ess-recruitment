<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Http\Controllers\BaseController as BaseController;
use App\Http\Requests\LoginRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Models\Pengguna;
use Carbon\Carbon;
use Illuminate\Auth\Events\Login;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\Hash;

class LoginController extends BaseController
{

    protected $base;
    protected string $validation_field = 'Validasi login gagal, Harap cek mandatory field';
    protected string $validation_wrong_pass = 'Password yang anda masukkan salah, Harap periksa kembali dan coba lagi';
    protected string $expiring_token_fail = 'Gagal Login saat menghapus sesi yang sedang aktif, Silahkan coba lagi';
    protected string $generate_token_fail = 'Gagal login saat generate token baru, Silahkan coba lagi';
    protected string $auth_not_match = 'Gagal login, Sistem tidak dapat menemukan Pengguna dan Password yang cocok dengan data yang anda masukkan, Silahkan Periksa kembali dan coba lagi';
    protected string $fail_update_user = 'Gagal login saat update data pengguna aplikasi talent acquisition';
    protected string $success_login = 'Berhasil login';

    public function __construct()
    {
        $this->base = new BaseController();
    }
    /**
     * Login api
     *
     * @param String username
     * @param String password
     * @param String notification_id_care
     * way to find personal access token, $token = hash('sha256', $token);
     * @return \Illuminate\Http\Response
     */
    public function index(LoginRequest $request)
    {

		// Throttle the login attempts…
		$this->middleware('throttle:1,1')->only('index');

        $input = $request->validated();

        $res = [];

        $username = strtolower($input['username']);
        $password = $input['password'];
        $app_name = $input['app_name'];

        // 01 username check
        $UserModel = new User();
        $user = User::where('username', $username)->first();
        if (!$user) $this->jsonFalse(sprintf($UserModel->user_not_exists, $username));
        // 02 Password check
        $valid = Hash::check($password, $user->password);
        if (!$valid) $this->jsonFalse($this->validation_wrong_pass);

        // 03 Attempt Username and Passwod to Auth proses
        if(Auth::attempt($request->only(['username', 'password']))) {

            $auth = auth('sanctum')->user();

            // 01 Pengguna Check
            $Pengguna = new Pengguna();
            $findPengguna = $Pengguna->find($username);
            if (!$findPengguna) $this->jsonFalse(sprintf($Pengguna->username_not_exists, $username));
            if ((int) $findPengguna['aktif'] == 0) $this->jsonFalse(sprintf($Pengguna->username_not_active, $username));

            //// ADD VALIDATE FOR APP NAME HERE
            if ($app_name == 'care_web') {
                if ((int) $findPengguna['is_ta'] == 0) $this->jsonFalse(sprintf($Pengguna->username_ta_not_active, $username));
                $user->notification_id_care_web = $input['notification_id'];
            } else if ($app_name == 'corpu_web') {
                if ((int) $findPengguna['is_corpu_web'] == 0) $this->jsonFalse(sprintf($Pengguna->username_corpu_web_not_active, $username));
                $user->notification_id_corpu_web = $input['notification_id'];
            } else if ($app_name == 'informance_mobile') {
                if ((int) $findPengguna['is_informance'] == 0) $this->jsonFalse(sprintf($Pengguna->username_informance_mobile_not_active, $username));
                $user->notification_id_informance_mobile = $input['notification_id'];
            } else if ($app_name == 'bsc_web') {
                if ((int) $findPengguna['is_bsc'] == 0) $this->jsonFalse(sprintf($Pengguna->username_bsc_web_not_active, $username));
                $user->notification_id_informance_mobile = $input['notification_id'];
            } else if ($app_name == 'bsc_fap_web') {
                if ((int) $findPengguna['is_bsc_fap'] == 0) $this->jsonFalse(sprintf($Pengguna->username_bsc_fap_web_not_active, $username));
                $user->notification_id_informance_mobile = $input['notification_id'];
            }
            else {
                $this->jsonFalse("Apss $app_name doesn't register from whitelist API user, please check again your app name");
            }

            // 02 expiring token
            $expiring_token = $this->expiringToken($auth);
            if (!$expiring_token) $this->jsonFalse($this->expiring_token_fail);

            // 03 generate new token
            $token = $this->GenerateNewToken($auth, "$username - $app_name");
            if (!$token) $this->jsonFalse($this->generate_token_fail);

            // 04 set & update users
            $user->last_login = date('Y-m-d H:i:s');
            $user->last_login_ip = $request->ip();
            $user->remember_token = $token;
            $save = $user->save();
            if (!$save) $this->jsonFalse($this->fail_update_user);

            $data = $this->base->getUserData([], $user->id);

			$expirationMinutes = config('sanctum.expiration');
        	$token_expired_datetime = Carbon::now()->addMinutes($expirationMinutes);
			$token_expired_datetime = $token_expired_datetime->toDateTimeString();

            $res['data'] = new UserResource($data);
			$res['token_expired_datetime'] = $token_expired_datetime;
            $res['remember_token'] = $token;
            $res['message'] = $this->success_login;
            $this->jsonTrue($res);

        } else {
            $this->jsonFalse($this->auth_not_match);
        }

    }
}
