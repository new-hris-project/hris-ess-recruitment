<?php

namespace App\Policies;

use App\Models\TraineeSelection;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class TraineeSelectionPolicy
{

    /**
     * Determine whether the user can view the model.
     */
    public function view(User $user, TraineeSelection $traineeSelection): bool
    {
        return $user->hasPermission('read_trainee_selection');
    }

    /**
     * Determine whether the user can create models.
     */
    public function create(User $user): bool
    {
        return $user->hasPermission('create_trainee_selection');
    }

    /**
     * Determine whether the user can update the model.
     */
    public function update(User $user, TraineeSelection $traineeSelection): bool
    {
        return $user->hasPermission('update_trainee_selection');
    }

    /**
     * Determine whether the user can delete the model.
     */
    public function delete(User $user, TraineeSelection $traineeSelection): bool
    {
        return $user->hasPermission('delete_trainee_selection');
    }

}
