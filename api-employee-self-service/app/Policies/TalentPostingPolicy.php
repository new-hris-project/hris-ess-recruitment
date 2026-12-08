<?php

namespace App\Policies;

use App\Models\User;

class TalentPostingPolicy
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
        return $user->hasPermission('read_talent_posting');
    }

    public function update(User $user)
    {
        return $user->hasPermission('update_talent_posting');
    }

    public function create(User $user)
    {
        return $user->hasPermission('create_talent_posting');
    }

    public function delete(User $user)
    {
        return $user->hasPermission('delete_talent_posting');
    }
}
