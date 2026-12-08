<?php

namespace App\Policies;

use App\Models\TraineePosting;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class TraineePostingPolicy
{

    /**
     * Determine whether the user can view the model.
     */
    public function view(User $user, TraineePosting $traineePosting): bool
    {
        return $user->hasPermission('read_trainee_posting');
    }

    /**
     * Determine whether the user can create models.
     */
    public function create(User $user): bool
    {
        return $user->hasPermission('create_trainee_posting');
    }

    /**
     * Determine whether the user can update the model.
     */
    public function update(User $user, TraineePosting $traineePosting): bool
    {
        return $user->hasPermission('update_trainee_posting');
    }

    /**
     * Determine whether the user can delete the model.
     */
    public function delete(User $user, TraineePosting $traineePosting): bool
    {
        return $user->hasPermission('delete_trainee_posting');
    }

}
