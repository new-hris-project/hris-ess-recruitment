<?php

namespace App\Policies;

use App\Models\User;

class TalentPsikotestPolicy
{
    /**
     * Create a new policy instance.
     */
    public function __construct()
    {
        //
    }

	public function view(User $user)
    {
        return $user->hasPermission('read_talent_psikotest');
		// return true;
    }

    public function update(User $user)
    {
        return $user->hasPermission('update_talent_psikotest');
    }

    public function create(User $user)
    {
        return $user->hasPermission('create_talent_psikotest');
    }

    public function delete(User $user)
    {
        return $user->hasPermission('delete_talent_psikotest');
    }
}
