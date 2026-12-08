<?php

namespace App\Policies;

use App\Models\User;

class CandidatePolicy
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
        return $user->hasPermission('read_candidate');
    }

    public function update(User $user)
    {
        return $user->hasPermission('update_candidate');
    }

    public function create(User $user)
    {
        return $user->hasPermission('create_candidate');
    }

    public function delete(User $user)
    {
        return $user->hasPermission('delete_candidate');
    }
}
