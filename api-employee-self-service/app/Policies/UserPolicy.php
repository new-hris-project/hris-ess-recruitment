<?php

namespace App\Policies;

use App\Models\User;

class UserPolicy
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
        return $user->hasPermission('read_users');
    }

    public function update(User $user)
    {
        return $user->hasPermission('update_users');
    }

    public function create(User $user)
    {
        return $user->hasPermission('create_users');
    }

    public function delete(User $user)
    {
        return $user->hasPermission('delete_users');
    }
}
