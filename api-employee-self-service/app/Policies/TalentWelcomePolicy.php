<?php

namespace App\Policies;

use App\Models\User;

class TalentWelcomePolicy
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
        return $user->hasPermission('read_talent_welcome');
    }

    public function update(User $user)
    {
        return $user->hasPermission('update_talent_welcome');
    }

    public function create(User $user)
    {
        return $user->hasPermission('create_talent_welcome');
    }

    public function delete(User $user)
    {
        return $user->hasPermission('delete_talent_welcome');
    }
}
