<?php

namespace App\Policies;

use App\Models\TraineeWelcome;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class TraineeWelcomePolicy
{

    /**
     * Determine whether the user can view the model.
     */
    public function view(User $user, TraineeWelcome $traineeWelcome): bool
    {
        return $user->hasPermission('read_trainee_welcome');
    }

	/**
	 * Determine whether the user can update the model.
	 */
	public function update(User $user, TraineeWelcome $traineeWelcome): bool
	{
		return $user->hasPermission('update_trainee_welcome');
	}

    /**
     * Determine whether the user can create models.
     */
    public function create(User $user): bool
    {
        return $user->hasPermission('create_trainee_welcome');
    }

    /**
     * Determine whether the user can delete the model.
     */
    public function delete(User $user, TraineeWelcome $traineeWelcome): bool
    {
        return $user->hasPermission('delete_trainee_welcome');
    }

}
