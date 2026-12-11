<?php

namespace App\Http\Controllers;

use App\Support\HrisApi;

use App\Models\MstAction;
use App\Models\MstRole;
use App\Support\Access;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

/**
 * What is granted to one user directly (actions) and through roles. Guard: access.admin.user_access.manage
 * (set on the route group). This is the stored grants, not the effective access; for that see AccessController.
 */
class UserGrantController extends BaseController
{
	/**
	 * GET /access/users?page=&limit=&text=&role_id=: everyone with at least one role or direct action, with their
	 * roles and the number of direct actions. text matches NIK or name, role_id keeps only holders of that role.
	 */
	public function index(Request $request)
	{
		$validated = Validator::make($request->all(), [
			'page' => ['nullable', 'integer', 'min:1'],
			'limit' => ['nullable', 'integer', 'min:1', 'max:100'],
			'text' => ['nullable', 'string'],
			'role_id' => ['nullable', 'integer'],
		]);
		if ($validated->fails()) {
			return $this->jsonFalse(['message' => $validated->errors()->first(), 'errors' => $validated->errors()], 400);
		}

		$page = (int) ($request->input('page') ?: 1);
		$limit = (int) ($request->input('limit') ?: 10);
		$text = trim((string) $request->input('text'));
		$roleId = $request->input('role_id');

		$db = DB::connection('access');
		// full-api: names come from the HRIS API v1 (before: a join to hr_master_2026.mst_biodata on the same server).
		// A search text matches the NIK here, or the name through GET employees?q= (NIKs, then filtered here).
		$grantees = $db->table('trn_user_role')->select('nik')->union($db->table('trn_user_action')->select('nik'));
		try {
			$byName = $text !== '' ? HrisApi::searchNiks($text) : [];
		} catch (\RuntimeException $e) {
			return $this->jsonFalse(['message' => 'HRIS is not available, please try again later'], 503);
		}

		$query = $db->query()->fromSub($grantees, 'g')
			->when($text !== '', fn($q) => $q->where(fn($w) => $w->where('g.nik', 'like', "%$text%")->when($byName, fn($o) => $o->orWhereIn('g.nik', $byName))))
			->when($roleId, fn($q) => $q->whereIn('g.nik', $db->table('trn_user_role')->select('nik')->where('role_id', $roleId)));

		$total = (clone $query)->count();
		$rows = $query->orderBy('g.nik')->offset(($page - 1) * $limit)->limit($limit)->get(['g.nik']);
		$niks = $rows->pluck('nik')->all();
		try {
			$names = HrisApi::names($niks);
		} catch (\RuntimeException $e) {
			$names = [];
		}

		$roles = $db->table('trn_user_role as ur')->join('mst_role as r', 'r.id', '=', 'ur.role_id')
			->whereIn('ur.nik', $niks)->orderBy('r.nama')->get(['ur.nik', 'r.id', 'r.nama'])->groupBy('nik');
		$actions = $db->table('trn_user_action')->whereIn('nik', $niks)
			->selectRaw('nik, COUNT(*) as jumlah')->groupBy('nik')->pluck('jumlah', 'nik');
		$denied = $db->table('trn_user_action_deny')->whereIn('nik', $niks)
			->selectRaw('nik, COUNT(*) as jumlah')->groupBy('nik')->pluck('jumlah', 'nik');

		$data = $rows->map(fn($row) => [
			'nik' => $row->nik,
			'nama' => $names[(string) $row->nik] ?? '',
			'roles' => ($roles[$row->nik] ?? collect())->map(fn($r) => ['id' => $r->id, 'nama' => $r->nama])->values()->all(),
			'jumlah_action' => (int) ($actions[$row->nik] ?? 0),
			'jumlah_denied' => (int) ($denied[$row->nik] ?? 0),
		])->all();

		return $this->jsonTrue([
			'total_page' => (int) ceil($total / $limit),
			'current_page' => $page,
			'data' => $data,
		]);
	}

	/** GET /access/users/{nik}/grants */
	public function show(string $nik)
	{
		return $this->jsonTrue(['data' => $this->detail($nik)]);
	}

	/** PUT /access/users/{nik}/grants: replaces the user's direct actions and roles with the two lists. */
	public function update(Request $request, string $nik)
	{
		if ($nik === (string) $this->nik($request)) {
			return $this->jsonFalse('You cannot edit your own access', 403);
		}

		$validated = Validator::make($request->all(), [
			'action_ids' => ['present', 'array'],
			'action_ids.*' => ['integer'],
			'role_ids' => ['present', 'array'],
			'role_ids.*' => ['integer'],
			'denied_action_ids' => ['nullable', 'array'],
			'denied_action_ids.*' => ['integer'],
		]);
		if ($validated->fails()) {
			return $this->jsonFalse(['message' => $validated->errors()->first(), 'errors' => $validated->errors()], 400);
		}

		$actionIds = array_values(array_unique(array_map('intval', $request->input('action_ids'))));
		$roleIds = array_values(array_unique(array_map('intval', $request->input('role_ids'))));

		if ($actionIds && MstAction::whereIn('id', $actionIds)->count() !== count($actionIds)) {
			return $this->jsonFalse('One or more action_ids do not exist', 400);
		}
		if ($roleIds && MstRole::whereIn('id', $roleIds)->count() !== count($roleIds)) {
			return $this->jsonFalse('One or more role_ids do not exist', 400);
		}

		// Missing or null: older client, keep the stored denies. Present (even []): replace them, like the other lists.
		$replaceDenies = is_array($request->input('denied_action_ids'));
		$deniedIds = array_values(array_unique(array_map('intval', $replaceDenies ? $request->input('denied_action_ids') : Access::deniedActionIds($nik))));

		// Only role actions can be denied: keep the ids that one of the new roles gives.
		$fromRoles = $deniedIds && $roleIds
			? array_map('intval', DB::connection('access')->table('trn_role_action')
				->whereIn('role_id', $roleIds)->whereIn('action_id', $deniedIds)->distinct()->pluck('action_id')->all())
			: [];
		if ($replaceDenies && count($fromRoles) !== count($deniedIds)) {
			return $this->jsonFalse("One or more denied_action_ids are not given by the user's roles", 400);
		}
		// Stored denies whose role is gone are dropped; the transaction below deletes them.
		$deniedIds = $fromRoles;
		if (array_intersect($actionIds, $deniedIds)) {
			return $this->jsonFalse('An action cannot be both added and denied', 400);
		}

		$by = (string) $this->nik($request);
		$db = DB::connection('access');
		$db->transaction(function () use ($db, $nik, $actionIds, $roleIds, $deniedIds, $by) {
			$db->table('trn_user_action')->where('nik', $nik)->delete();
			$db->table('trn_user_role')->where('nik', $nik)->delete();
			$db->table('trn_user_action_deny')->where('nik', $nik)->delete();
			$db->table('trn_user_action')->insert(array_map(fn($a) => ['nik' => $nik, 'action_id' => $a, 'created_at' => now(), 'created_by' => $by], $actionIds));
			$db->table('trn_user_role')->insert(array_map(fn($r) => ['nik' => $nik, 'role_id' => $r, 'created_at' => now(), 'created_by' => $by], $roleIds));
			$db->table('trn_user_action_deny')->insert(array_map(fn($a) => ['nik' => $nik, 'action_id' => $a, 'created_at' => now(), 'created_by' => $by], $deniedIds));
		});

		return $this->jsonTrue(['message' => 'Updated', 'data' => $this->detail($nik)]);
	}

	/**
	 * POST /access/roles/{id}/users: add or remove one role for many users. Only that role's trn_user_role rows
	 * change; other roles and direct actions stay. NIKs that cannot change are skipped with a reason: self,
	 * no_access (no grant at all), already_has_role / not_has_role, last_grant (remove would leave them with nothing).
	 */
	public function assignRole(Request $request, int $id)
	{
		if (!MstRole::find($id)) return $this->jsonFalse('Role not found', 404);

		$validated = Validator::make($request->all(), [
			'niks' => ['required', 'array', 'min:1', 'max:500'],
			'niks.*' => ['string'],
			'mode' => ['required', 'in:add,remove'],
		]);
		if ($validated->fails()) {
			return $this->jsonFalse(['message' => $validated->errors()->first(), 'errors' => $validated->errors()], 400);
		}

		$self = (string) $this->nik($request);
		$add = $request->input('mode') === 'add';
		$niks = array_values(array_unique($request->input('niks')));

		$db = DB::connection('access');
		[$changed, $skipped] = $db->transaction(function () use ($db, $id, $niks, $self, $add) {
			// Locked so a parallel edit cannot change these users' grants between the checks and the write.
			$roleRows = $db->table('trn_user_role')->whereIn('nik', $niks)->lockForUpdate()->get(['nik', 'role_id']);
			$actionNiks = array_flip($db->table('trn_user_action')->whereIn('nik', $niks)->lockForUpdate()->pluck('nik')->all());

			$roleCount = [];
			$hasRole = [];
			foreach ($roleRows as $row) {
				$roleCount[$row->nik] = ($roleCount[$row->nik] ?? 0) + 1;
				if ((int) $row->role_id === $id) $hasRole[$row->nik] = true;
			}

			$todo = [];
			$skipped = [];
			foreach ($niks as $nik) {
				if ($nik === $self) $reason = 'self';
				elseif (!isset($roleCount[$nik]) && !isset($actionNiks[$nik])) $reason = 'no_access';
				elseif ($add && isset($hasRole[$nik])) $reason = 'already_has_role';
				elseif (!$add && !isset($hasRole[$nik])) $reason = 'not_has_role';
				elseif (!$add && $roleCount[$nik] === 1 && !isset($actionNiks[$nik])) $reason = 'last_grant';
				else $reason = null;

				if ($reason) $skipped[] = ['nik' => $nik, 'reason' => $reason];
				else $todo[] = $nik;
			}

			if (!$todo) return [0, $skipped];
			if ($add) {
				$changed = $db->table('trn_user_role')->insertOrIgnore(array_map(
					fn($n) => ['nik' => $n, 'role_id' => $id, 'created_at' => now(), 'created_by' => $self], $todo));
			} else {
				$changed = $db->table('trn_user_role')->where('role_id', $id)->whereIn('nik', $todo)->delete();
				// Denies that only this role gave would otherwise come back unseen if the role is given again.
				Access::pruneDenies($todo);
			}
			return [$changed, $skipped];
		});

		$message = 'Role ' . ($add ? 'added to' : 'removed from') . " $changed users";
		if ($skipped) $message .= ', ' . count($skipped) . ' skipped';

		return $this->jsonTrue(['message' => $message, 'data' => ['changed' => $changed, 'skipped' => $skipped]]);
	}

	private function detail(string $nik): array
	{
		$db = DB::connection('access');
		$actionIds = $db->table('trn_user_action')->where('nik', $nik)->pluck('action_id')->all();
		$roles = $db->table('trn_user_role as ur')->join('mst_role as r', 'r.id', '=', 'ur.role_id')
			->where('ur.nik', $nik)->orderBy('r.nama')->get(['r.id', 'r.nama'])->map(fn($r) => (array) $r)->all();

		return [
			'nik' => $nik,
			'actions' => Access::describeActions($actionIds),
			'roles' => $roles,
			'inherited' => Access::inheritedActions($nik),
			'denied_actions' => Access::describeActions(Access::deniedActionIds($nik)),
		];
	}
}
