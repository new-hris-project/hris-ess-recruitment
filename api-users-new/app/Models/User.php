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
use Illuminate\Database\Eloquent\Relations\HasOne;

class   User extends Authenticatable
{
    // protected $connection = 'hr_master_2024';

	public function __construct()
    {
        parent::__construct();
		// full-api: users live in hr_access_api (the default connection "access"), moved from hr_master_2026
		$this->table = 'users';
    }

    /**
     * users.is_password_changed sudah ada (SQL di docs/password.md). 0 = wajib ganti password saat login berikutnya
     * (user baru, atau setelah reset password), 1 = sudah ganti.
     */
    public static function has_password_flag(self $user): bool
    {
        return array_key_exists('is_password_changed', $user->getAttributes());
    }
}
