<?php

namespace App\Policies;

use App\Models\User;

class TalentOfferingPolicy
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
        return $user->hasPermission('read_talent_offering');
    }

    public function update(User $user)
    {
        return $user->hasPermission('update_talent_offering');
    }

    public function create(User $user)
    {
        return $user->hasPermission('create_talent_offering');
    }

    public function delete(User $user)
    {
        return $user->hasPermission('delete_talent_offering');
    }
}
