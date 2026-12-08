<?php

namespace App\Models;

use App\Traits\HasRolesCare;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class User extends Authenticatable
{

    use HasApiTokens, HasFactory, Notifiable, HasRolesCare;

    /**
     * @property string $username
	 * @property string $password
	 * @property string $remember_token
     * @property string $notification_id
     * @property string $notification_id_informance
     * @property integer $active
     * @property string $last_login
     * @property string $last_login_ip
     * @property string $last_changed_password
     * @property string $last_changed_password_ip
     * @property string $created_by
     * @property string $created_at
     * @property string $updated_by
     * @property string $updated_at
    */
    protected $fillable = [
        'username',
        'password',
        'remember_token',
        'notification_id',
        'notification_id_informance',
        'notification_id_web',
        'notification_id_mobile',
        'notification_id_informance_web',
        'notification_id_informance_mobile',
        'notification_id_corpu_web',
        'notification_id_corpu_mobile',
        'notification_id_bsc_web',
        'active',
        'last_login',
        'last_login_ip',
        'last_changed_password',
        'last_changed_password_ip',
        'created_by',
        'created_at',
        'updated_by',
        'updated_at',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var array<int, string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * The attributes that should be cast.
     *
     * @var array<string, string>
     */
    protected $casts = [
        // 'email_verified_at' => 'datetime',
    ];


    public string $user_not_exists = 'User %s belum terdaftar di sistem';
    public string $user_exists = 'User %s sudah terdaftar di sistem';
    public string $user_not_active = 'User %s tidak aktif';
    public string $fail_update_data = 'Gagal update data user %s';

	public function __construct()
    {
        parent::__construct();
		$this->table = resolve('db_prefix') . resolve('db_hr_master') . 'users';
    }

    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(RoleCare::class, 'role_user_app_care', 'user_id', 'role_id');
    }

	public function pengguna()
    {
        return $this->belongsTo(Pengguna::class, 'username', 'pengguna');
    }

	public function getAllPermissionsCare()
    {
        return $this->roles->flatMap->permissions->pluck('name')->toArray();
    }
}
