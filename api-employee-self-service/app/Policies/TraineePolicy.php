<?php

namespace App\Policies;

use App\Models\Trainee;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class TraineePolicy
{

    /**
     * Determine whether the user can view the model.
     */
    public function view(User $user, Trainee $trainee): bool
    {
        // return $user->hasPermission('read_trainee');
		return true;
    }

    /**
     * Determine whether the user can create models.
     */
    public function create(User $user): bool
    {
        return $user->hasPermission('create_trainee');
    }

    /**
     * Determine whether the user can update the model.
     */
    public function update(User $user, Trainee $trainee): bool
    {
        // return $user->hasPermission('update_trainee');
		return true;
    }

    /**
     * Determine whether the user can delete the model.
     */
    public function delete(User $user, Trainee $trainee): bool
    {
        return $user->hasPermission('delete_trainee');
    }

}
