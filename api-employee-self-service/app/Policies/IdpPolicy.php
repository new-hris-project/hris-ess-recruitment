<?php

namespace App\Policies;

use App\Models\User;

class IdpPolicy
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
        return $user->hasPermission('read_idp');
    }

    public function update(User $user)
    {
        return $user->hasPermission('update_idp');
    }

    public function create(User $user)
    {
        return $user->hasPermission('create_idp');
    }

    public function delete(User $user)
    {
        return $user->hasPermission('delete_idp');
    }
}
