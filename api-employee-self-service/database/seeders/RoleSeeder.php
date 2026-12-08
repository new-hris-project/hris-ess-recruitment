<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class RoleSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
		$roles = [
			'admin', 'requester_ptk', 'lnd_staff', 'lnd_manager', 'lnd_head', 'strategic_manager', 'default_user',
		];
		foreach ($roles as $key => $value) {
			$dt = ['name' => "$value"];
			$exists = Role::where($dt)->first();
			if (!$exists) {
				$create = Role::create($dt);
				if (!$create) dd("failed create role $value");
			}
		}
    }
}
