<?php

namespace App\Policies;

use App\Models\TraineeInterview;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class TraineeInterviewPolicy
{
    /**
     * Determine whether the user can view the model.
     */
    public function view(User $user, TraineeInterview $traineeInterview): bool
    {
        return $user->hasPermission('read_trainee_interview');
    }

	/**
	 * Determine whether the user can update the model.
	 */
	public function update(User $user, TraineeInterview $traineeInterview): bool
	{
		return $user->hasPermission('update_trainee_interview');
	}

    /**
     * Determine whether the user can create models.
     */
    public function create(User $user): bool
    {
        return $user->hasPermission('create_trainee_interview');
    }

    /**
     * Determine whether the user can delete the model.
     */
    public function delete(User $user, TraineeInterview $traineeInterview): bool
    {
        return $user->hasPermission('delete_trainee_interview');
    }
}
