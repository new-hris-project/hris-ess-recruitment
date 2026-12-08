<?php

namespace App\Policies;

use App\Models\TraineeMcu;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class TraineeMcuPolicy
{
    /**
     * Determine whether the user can view the model.
     */
    public function view(User $user, TraineeMcu $traineeMcu): bool
    {
        return $user->hasPermission('read_trainee_mcu');
    }

	/**
	 * Determine whether the user can update the model.
	 */
	public function update(User $user, TraineeMcu $traineeMcu): bool
	{
		return $user->hasPermission('update_trainee_mcu');
	}

    /**
     * Determine whether the user can create models.
     */
    public function create(User $user): bool
    {
        return $user->hasPermission('create_trainee_mcu');
    }

    /**
     * Determine whether the user can delete the model.
     */
    public function delete(User $user, TraineeMcu $traineeMcu): bool
    {
        return $user->hasPermission('delete_trainee_mcu');
    }

}
