<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class PermissionSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
		$recruiter_staff_modules = [
			'users' => ['read'],
			'talent_request' => ['create', 'read', 'update'],
			'talent_posting' => ['create', 'read', 'update', 'delete'],
			'talent_selection' => ['create', 'read', 'update'],
			'talent_screening' => ['create', 'read', 'update'],
			'talent_interview' => ['create', 'read', 'update'],
			'talent_psikotest' => ['create', 'read', 'update'],
			'talent_offering' => ['create', 'read', 'update'],
			'talent_mcu' => ['create', 'read', 'update'],
			'talent_welcome' => ['create', 'read', 'update'],
			'talent_rating' => ['create', 'read', 'update'],
			'talent_pool' => ['create', 'read', 'update'],
			'candidate' => ['create', 'read', 'update'],
		];
		$recruiter_manager_modules = $recruiter_staff_modules;
		$recruiter_manager_modules['talent_request_assignment'] = ['update'];
		$recruiter_manager_modules['idp'] = ['create', 'read', 'update'];

		$lnd_staff_modules = [
			'users' => ['read'],
			'idp' => ['create', 'read', 'update'],
			'trainee_request' => ['create', 'read', 'update'],
			'trainee_posting' => ['create', 'read', 'update', 'delete'],
			'trainee_selection' => ['create', 'read', 'update'],
			'trainee' => ['create', 'read', 'update'],
			'trainee_screening' => ['create', 'read', 'update'],
			'trainee_psikotest' => ['create', 'read', 'update'],
			'trainee_interview' => ['create', 'read', 'update'],
			'trainee_mcu' => ['create', 'read', 'update'],
			'trainee_welcome' => ['create', 'read', 'update'],
		];
		$lnd_manager_modules = $lnd_staff_modules;
		$lnd_head_modules = $lnd_manager_modules;

		$strategic_manager_modules = array_merge($lnd_manager_modules, $recruiter_manager_modules);

		$roles = Role::all();
		if (count($roles) > 0) {
			foreach ($roles as $k => $role) {
				// delete first
				Permission::where('role_id', $role->id)->delete();
				$modules = [];
				$role_name = $role->name;
				if ($role_name == 'requester' || $role_name == 'requester_ptk') {
					$modules = [
						'users' => ['read'],
						'talent_request' => ['create', 'read', 'update'],
						'candidate' => ['read'],
					];
				} else if ($role_name == 'recruiter_staff') {
					$modules = $recruiter_staff_modules;
				} else if ($role_name == 'recruiter_manager') {
					$modules = $recruiter_manager_modules;
				} else if ($role_name == 'lnd_staff') {
					$modules = $lnd_staff_modules;
				} else if ($role_name == 'lnd_manager') {
					$modules = $lnd_manager_modules;
				} else if ($role_name == 'lnd_head') {
					$modules = $lnd_head_modules;
				} else if ($role_name == 'strategic_manager') {
					$modules = $strategic_manager_modules;
				}
				if (count($modules) > 0) {
					foreach ($modules as $module => $cruds) {
						foreach ($cruds as $idx => $crud) {
							$dt = [
								'role_id' => $role->id,
								'name' => $crud.'_'.$module,
							];
							$exists = Permission::where($dt)->first();
							if (!$exists) Permission::create($dt);
						}
					}
				}
			}
		} else {
			dd("Data Roles is Empty");
		}
    }
}
