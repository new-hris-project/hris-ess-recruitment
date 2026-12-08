<?php

namespace App\Policies;

use App\Models\TraineeScreening;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class TraineeScreeningPolicy
{
    /**
     * Determine whether the user can view the model.
     */
    public function view(User $user, TraineeScreening $traineeScreening): bool
    {
        return $user->hasPermission('read_talent_screening');
    }

    /**
     * Determine whether the user can create models.
     */
    public function create(User $user): bool
    {
        return $user->hasPermission('create_talent_screening');
    }

    /**
     * Determine whether the user can update the model.
     */
    public function update(User $user, TraineeScreening $traineeScreening): bool
    {
        return $user->hasPermission('update_talent_screening');
    }

    /**
     * Determine whether the user can delete the model.
     */
    public function delete(User $user, TraineeScreening $traineeScreening): bool
    {
        return $user->hasPermission('delete_talent_screening');
    }

}
