<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Http\Controllers\BaseController as BaseController;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Models\Biodata;
use App\Models\Pengguna;
use App\Models\PersonalAccessTokens;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class UserController extends BaseController
{

    protected $mc;
    protected $base;

    protected string $validation_field = 'Validasi gagal, Harap cek mandatory field';
    protected string $wrong_old_pass = 'Password lama tidak sesuai';

    protected string $email_not_setup = 'Email %s belum diatur pada sistem';
    protected string $wrong_format_email = 'Format E-Mail %s not valid';

    protected string $fail_expiring_token = 'Gagal saat menonaktifkan sesi lainnya, Silahkan coba lagi';
    protected string $fail_update_user = 'Gagal saat update data pengguna aplikasi talent acquisition';
    protected string $fail_update_send_mail = "Gagal Update Password untuk pengguna %s, tidak dapat mengirim email ke %s (%s)";
    protected string $fail_save_user = 'Gagal menyimpan pengguna';
    protected string $fail_reset_send_mail = "Gagal Reset Password untuk pengguna %s, tidak dapat mengirim email ke %s (%s)";

    protected string $success_update_pass = 'Berhasil Update Password, Please check information on %s';
    protected string $success_reset_pass = 'Berhasil Reset Password, Please check information on %s';
    protected string $success_save_user = 'Berhasil simpan pengguna %s';

	protected $data_filtered;

    public function __construct(Request $request)
    {
        $this->mc = new MailController($request);
        $this->base = new BaseController($request);
		$this->data_filtered = null;
    }


	public function check_token(Request $request)
	{
        $token = $request->bearerToken();
        // $accessToken = PersonalAccessTokens::find($token);

        // if (!$accessToken) {
        //     $this->jsonFalse("Request unauthorized, Invalid token");
        // } else {
        //     $app_name = $request->input('app_name');
        //     $username = auth()->user()->username;
        //     $token_credential = "$username - $app_name";
        //     if ($accessToken->name !== $token_credential) {
        //         $this->jsonFalse("Request unauthorized, You can't use token $accessToken->name for $token_credential");
        //     }
        // }

		// $this->jsonTrue(['user_id' => auth()->user()->id]);
	}

    /**
     * Display a listing of the User Resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function index(Request $request)
    {

		$input = $request->all();
		$dt = [];
		$data = $this->base->getUserData($input);
		if (count($data) > 0) {
			$dt = $data->map(fn($value) => new UserResource($value));
		}

		$limit = $this->base->defaultPerPagePagination;
		if (isset($input['limit'])) {
			$limit = $input['limit'];
		}
		$total_data = $this->data_filtered ? $this->data_filtered : count($data);
		$total_filtered_pages = ceil($total_data / $limit);

		$res['total_data'] = $total_data;
		$res['total_pages'] = $total_filtered_pages;

		$res['data'] = $dt;
		$res['message'] = "Berhasil menampilkan data user";
		$this->jsonTrue($res);
    }

	/**
     * Display a listing of the User Resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function show($id)
    {
        $user = User::find($id);
		if (!$user) $this->jsonFalse("User $id tidak terdaftar");

		$data = $this->base->getUserData([], $id);
		$data = new UserResource($data);
		$res['data'] = $data;
		$res['message'] = "Berhasil menampilkan data user $id";
		$this->jsonTrue($res);
    }

    /**
     * Create New User
     *
     * @return \Illuminate\Http\Response json
     */
    public function store(Request $request)
    {

        $this->jsonFalse("Create user role not yet implemented");

        $input = $request->all();

        $validator = Validator::make($input, [
			'nik' => 'required',
            'username' => 'required',
            'password' => 'required',
        ]);

        // $password = Hash::make($input['password']);
        $password = $input['password'];
        $password = bcrypt($input['password']);

        $input['password'] = $password;
        $input['last_ip'] = $request->ip();
		$nik = $input['nik'];
        $username = $input['username'];

        if($validator->fails()){
            $res['message'] = $this->validation_field;
            $res['data'] = $validator->errors()->getMessages();
            $this->jsonFalse($res);
        }

        $Biodata = new Biodata();
        $exist_bio = Biodata::find($nik);
        if (!$exist_bio) $this->jsonFalse(sprintf($Biodata->msg_not_exists, $nik));

		$dt_pengguna = [];
		$Pengguna = new Pengguna();
        $exist_pengguna = Pengguna::where('pengguna', $username)->first();
        if ($exist_pengguna) {
            if ($exist_pengguna->aktif == 1) {
                $this->jsonFalse(sprintf($Pengguna->username_exists_active, $username));
            } else {
				$dt_pengguna = [
					'aktif' => 1,
					'is_ta' => 1,
				];
			}
        } else {
			$dt_pengguna = [
				'pengguna' => $username,
				'nik' => $nik,
				'aktif' => 1,
				'is_ta' => 1,
			];
		}
        $nik = $exist_pengguna->nik;


        $UserModel = new User();
        $exist_nik = User::where('username', $username)->first();
        if ($exist_nik) $this->jsonFalse(sprintf($UserModel->user_not_exists, $username));

		// insert pengguna and user here

        $saveUser = User::create($input);
        if (!$saveUser) $this->jsonFalse($this->fail_save_user);

        $res['data'] = false;
        $res['message'] = sprintf($this->success_save_user, $username);
        $this->jsonTrue($res);
    }

    /**
     * Update User Password and send info to user email.
     *
     * @return \Illuminate\Http\Response json
     */
    public function updatePassword(Request $request, User $user)
    {
        $input = $request->all();
		$auth =  auth('sanctum')->user();
        $minPasswordLength = $this->base->minPasswordLength;

        $validator = Validator::make($input, [
            'old_password' => 'required',
            'new_password' => [
                'required',
                'string',
                "min:{$minPasswordLength}"
            ],
        ]);

        if($validator->fails()) {
            $message = $validator->errors()->first();
            $res['message'] = $message;
            $res['payload'] = $input;
            $res['data'] = [];
            $this->jsonFalse($res);
        }

        // 01 old Password check
        $valid = Hash::check($input['old_password'], $auth->password);
        if (!$valid) $this->jsonFalse($this->wrong_old_pass);

        $this->update_reset_password($request, $input['new_password'], 'Update Password', 'emails.password_reset', $auth->id, $auth);
    }

    /**
     * Reset User Password and send info to user email.
     *
     * @return \Illuminate\Http\Response json
     */
    public function resetPassword(Request $request)
    {
        $input = $request->all();

        $validator = Validator::make($input, [
            'username' => 'required',
        ]);

        if($validator->fails()) {
            $message = $validator->errors()->first();
            $res['message'] = $message;
            $res['data'] = [];
            $this->jsonFalse($res);
        }

        // 01 get user data
        $UserModel = new User();
        $user = User::where('username', $input['username'])->first();
        if (!$user) $this->jsonFalse(sprintf($UserModel->user_not_exists, $input['username']));

        $new_password = Str::random($this->base->minPasswordLength);

        $this->update_reset_password($request, $new_password, 'Reset Password', 'emails.password_reset', $user->id);

    }

    public function update_reset_password($request, $new_password, $subject, $view, $user_id, $auth = null)
    {
        // 02 get data employee for email
        $userdata = $this->base->getUserData([], $user_id);
        $bio = $userdata->pengguna->biodata ? $userdata->pengguna->biodata : null;
        if (!$bio) $this->jsonFalse("Biodata user is not found");

        // 03 validate  email
        $email = null;
        if (!empty($bio->email_pribadi)) $email = $bio->email_pribadi;
		if (!empty($bio->email_kantor)) $email = $bio->email_kantor;
        // if (!$email) $this->jsonFalse(sprintf($this->email_not_setup, $email));

        // 04 find user
        $UserModel = new User();
        $findUser = User::find($user_id);
        if (!$findUser) $this->jsonFalse(sprintf($UserModel->user_not_exists));

        // 05 begin Transaction
        DB::beginTransaction();

        // 06 expiring active token
        if ($auth) {
            $expiring_token = $this->expiringToken($auth);
            if (!$expiring_token) {
                DB::rollBack();
                $this->jsonFalse($this->fail_expiring_token);
            }
        }

        // 07 init & update user data
        $findUser->password = bcrypt($new_password);
        $findUser->remember_token = null;
        $findUser->last_changed_password = date('Y-m-d H:i:s');
        $findUser->last_changed_password_ip = $request->ip();
        $update_user = $findUser->save();
        if (!$update_user) {
            DB::rollBack();
            $this->jsonFalse(sprintf($UserModel->fail_update_data, $findUser->username));
        }

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            DB::commit();
            $res["message"] = "Password has been updated";
            $this->jsonTrue($res);
        }

        // 08 init mail data
        $nama = '';
        $send_email = false;
        $subject_email = $subject;
        $template_view_email = $view;
        $nik = $bio->nik;
        $nama = $bio->nama_lengkap;
        $mail_data = [
            'to' => $email,
            'subject' => $subject_email,
            'views' => $template_view_email,
            'nik' => $nik,
            'nama_lengkap' => $nama,
            'username' => $findUser->username,
            'password' => $new_password,
            // 'attachment' => [],
            // 'attachment' => [
            //     public_path('storage/test.png'),
            //     public_path('storage/test.pdf'),
            // ]
        ];

        // 09 send email to user
        $send_email = $this->mc->send_mail_password_update($mail_data);
        if ($send_email['success']) {
            // 10 commit if success send mail
            DB::commit();
            $this->jsonTrue(sprintf($this->success_update_pass, $email));
        } else {
            // 10 rollback if failed send mail
            DB::rollBack();
            $msg_mail = '';
            if (isset($send_email['message'])) $msg_mail = $send_email['message'];
            $this->jsonFalse(sprintf($this->fail_update_send_mail, $nik, $email, $msg_mail));
        };
    }

}
