<?php

namespace App\Http\Controllers;

use App\Models\MstAction;
use App\Models\MstRole;
use App\Support\Access;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

/**
 * Admin CRUD for roles (a named list of actions). Guard: access.admin.catalog.manage (set on the route group).
 */
class RoleController extends BaseController
{
	/** GET /access/roles */
	public function index()
	{
		$roles = MstRole::orderBy('nama')->get()->map(function ($role) {
			$row = $role->toArray();
			$row['jumlah_action'] = DB::connection('access')->table('trn_role_action')->where('role_id', $role->id)->count();
			$row['jumlah_user'] = DB::connection('access')->table('trn_user_role')->where('role_id', $role->id)->count();
			return $row;
		});

		return $this->jsonTrue(['data' => $roles->all()]);
	}

	/** GET /access/roles/{id}: the role with its actions (id, key, nama). */
	public function show(int $id)
	{
		$role = MstRole::find($id);
		if (!$role) return $this->jsonFalse('Not found', 404);

		return $this->jsonTrue(['data' => $this->detail($role)]);
	}

	/** POST /access/roles */
	public function store(Request $request)
	{
		$validated = Validator::make($request->all(), [
			'nama' => ['required', 'string', 'max:100'],
			'keterangan' => ['nullable', 'string', 'max:255'],
		]);
		if ($validated->fails()) return $this->validationError($validated);

		if (MstRole::where('nama', $request->input('nama'))->exists()) return $this->jsonFalse('A role with this name already exists', 409);

		$role = MstRole::create(['nama' => $request->input('nama'), 'keterangan' => $request->input('keterangan')]);

		return $this->jsonTrue(['message' => 'Created', 'data' => $this->detail($role)]);
	}

	/** PATCH /access/roles/{id} */
	public function update(Request $request, int $id)
	{
		$role = MstRole::find($id);
		if (!$role) return $this->jsonFalse('Not found', 404);

		$validated = Validator::make($request->all(), [
			'nama' => ['sometimes', 'required', 'string', 'max:100'],
			'keterangan' => ['sometimes', 'nullable', 'string', 'max:255'],
		]);
		if ($validated->fails()) return $this->validationError($validated);

		if ($request->has('nama')) {
			if (MstRole::where('nama', $request->input('nama'))->where('id', '!=', $id)->exists()) {
				return $this->jsonFalse('A role with this name already exists', 409);
			}
			$role->nama = $request->input('nama');
		}
		if ($request->has('keterangan')) $role->keterangan = $request->input('keterangan');
		$role->save();

		return $this->jsonTrue(['message' => 'Updated', 'data' => $this->detail($role)]);
	}

	/** DELETE /access/roles/{id}: refused (409) while users still hold the role; its action list goes with it. */
	public function destroy(int $id)
	{
		$role = MstRole::find($id);
		if (!$role) return $this->jsonFalse('Not found', 404);

		$db = DB::connection('access');
		if ($db->table('trn_user_role')->where('role_id', $id)->exists()) {
			return $this->jsonFalse('This role is still assigned to users. Remove it from them first', 409);
		}

		$db->transaction(function () use ($db, $role, $id) {
			$db->table('trn_role_action')->where('role_id', $id)->delete();
			$role->delete();
		});

		return $this->jsonTrue('Deleted');
	}

	/** PUT /access/roles/{id}/actions: replaces the role's whole action list with action_ids. */
	public function setActions(Request $request, int $id)
	{
		$role = MstRole::find($id);
		if (!$role) return $this->jsonFalse('Not found', 404);

		$validated = Validator::make($request->all(), [
			'action_ids' => ['present', 'array'],
			'action_ids.*' => ['integer'],
		]);
		if ($validated->fails()) return $this->validationError($validated);

		$ids = array_values(array_unique(array_map('intval', $request->input('action_ids'))));
		if ($ids && MstAction::whereIn('id', $ids)->count() !== count($ids)) {
			return $this->jsonFalse('One or more action_ids do not exist', 400);
		}

		$db = DB::connection('access');
		$db->transaction(function () use ($db, $id, $ids) {
			$db->table('trn_role_action')->where('role_id', $id)->delete();
			$db->table('trn_role_action')->insert(array_map(fn($a) => ['role_id' => $id, 'action_id' => $a, 'created_at' => now()], $ids));
		});

		return $this->jsonTrue(['message' => 'Updated', 'data' => $this->detail($role)]);
	}

	private function detail(MstRole $role): array
	{
		$ids = DB::connection('access')->table('trn_role_action')->where('role_id', $role->id)->pluck('action_id')->all();
		return array_merge($role->toArray(), ['actions' => Access::describeActions($ids)]);
	}

	private function validationError($validator)
	{
		return $this->jsonFalse(['message' => $validator->errors()->first(), 'errors' => $validator->errors()], 400);
	}
}
