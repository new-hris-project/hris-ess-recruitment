<?php

namespace App\Policies;

use App\Models\TraineeRequest;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class TraineeRequestPolicy
{

    /**
     * Determine whether the user can view the model.
     */
    public function view(User $user, TraineeRequest $traineeRequest): bool
    {
        return $user->hasPermission('read_trainee_request');
    }

    /**
     * Determine whether the user can create models.
     */
    public function create(User $user): bool
    {
        return $user->hasPermission('create_trainee_request');
    }

    /**
     * Determine whether the user can update the model.
     */
    public function update(User $user, TraineeRequest $traineeRequest): bool
    {
        return $user->hasPermission('update_trainee_request');
    }

    /**
     * Determine whether the user can delete the model.
     */
    public function delete(User $user, TraineeRequest $traineeRequest): bool
    {
        return $user->hasPermission('delete_trainee_request');
    }

}
