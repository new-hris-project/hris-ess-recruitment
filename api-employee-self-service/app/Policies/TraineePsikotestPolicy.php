<?php

namespace App\Policies;

use App\Models\TraineePsikotest;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class TraineePsikotestPolicy
{

    /**
     * Determine whether the user can view the model.
     */
    public function view(User $user, TraineePsikotest $traineePsikotest): bool
    {
        return $user->hasPermission('read_talent_psikotest');
    }


	/**
	 * Determine whether the user can update the model.
	 */
	public function update(User $user, TraineePsikotest $traineePsikotest): bool
    {
        return $user->hasPermission('update_talent_psikotest');
    }

    /**
     * Determine whether the user can create models.
     */
    public function create(User $user): bool
    {
        return $user->hasPermission('create_talent_psikotest');
    }

    /**
     * Determine whether the user can delete the model.
     */
    public function delete(User $user, TraineePsikotest $traineePsikotest): bool
    {
        return $user->hasPermission('delete_talent_psikotest');
    }

}
