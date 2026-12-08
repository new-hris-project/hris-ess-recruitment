<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/**
 * Resolves what a NIK may do. Effective access = direct grants (trn_user_action) plus the actions of every role
 * assigned to the user (trn_user_role -> trn_role_action), minus the actions denied to this user
 * (trn_user_action_deny). An action only counts while it and its feature, module
 * and application are all active. Having an application, module or feature means holding at least one action under it.
 */
class Access
{
	/** ESS Super Admin: the role every ESS Mobile user gets at login. */
	private const DEFAULT_ESS_ROLE_ID = 4;

	/**
	 * One row per effective action, joined up to its application, ordered by key.
	 * Unknown or inactive NIKs simply have no grants, so they get an empty list.
	 */
	public static function rows(string $nik): array
	{
		$db = DB::connection('access');

		$rows = $db->table('mst_action as a')
			->join('mst_feature as f', 'f.id', '=', 'a.feature_id')
			->join('mst_module as m', 'm.id', '=', 'f.module_id')
			->join('mst_application as p', 'p.id', '=', 'm.application_id')
			->where('a.aktif', 1)->where('f.aktif', 1)->where('m.aktif', 1)->where('p.aktif', 1)
			->where(function ($q) use ($db, $nik) {
				$q->whereIn('a.id', $db->table('trn_user_action')->select('action_id')->where('nik', $nik))
					->orWhereIn('a.id', $db->table('trn_role_action as ra')
						->join('trn_user_role as ur', 'ur.role_id', '=', 'ra.role_id')
						->select('ra.action_id')->where('ur.nik', $nik));
			})
			// Outside the group above: a deny must remove the action whichever way it was granted.
			->whereNotIn('a.id', $db->table('trn_user_action_deny')->select('action_id')->where('nik', $nik))
			->orderBy('p.kode')->orderBy('m.kode')->orderBy('f.kode')->orderBy('a.kode')
			->get([
				'p.kode as application_kode', 'p.nama as application_nama',
				'm.kode as module_kode', 'm.nama as module_nama',
				'f.kode as feature_kode', 'f.nama as feature_nama',
				'a.id as action_id', 'a.kode as action_kode', 'a.nama as action_nama',
			]);

		return $rows->all();
	}

	/** Flat list of full keys (application.module.feature.action), for hiding buttons. */
	public static function keys(string $nik): array
	{
		return array_map(fn($r) => self::key($r), self::rows($nik));
	}

	/**
	 * application -> modules -> features -> actions, only nodes that hold at least one effective action.
	 * Every node has kode, nama and its key so far (application, application.module, ...).
	 */
	public static function tree(string $nik): array
	{
		$tree = [];
		foreach (self::rows($nik) as $r) {
			$a = $r->application_kode;
			$m = $a . '.' . $r->module_kode;
			$f = $m . '.' . $r->feature_kode;

			$tree[$a] ??= ['kode' => $a, 'nama' => $r->application_nama, 'key' => $a, 'modules' => []];
			$tree[$a]['modules'][$m] ??= ['kode' => $r->module_kode, 'nama' => $r->module_nama, 'key' => $m, 'features' => []];
			$tree[$a]['modules'][$m]['features'][$f] ??= ['kode' => $r->feature_kode, 'nama' => $r->feature_nama, 'key' => $f, 'actions' => []];
			$tree[$a]['modules'][$m]['features'][$f]['actions'][] = [
				'kode' => $r->action_kode, 'nama' => $r->action_nama, 'key' => $f . '.' . $r->action_kode,
			];
		}

		// drop the lookup keys so the JSON holds lists, not objects
		return array_values(array_map(function ($app) {
			$app['modules'] = array_values(array_map(function ($mod) {
				$mod['features'] = array_values($mod['features']);
				return $mod;
			}, $app['modules']));
			return $app;
		}, $tree));
	}

	/** What the FE gets: flat keys for button checks, tree for menus. */
	public static function summary(string $nik): array
	{
		return ['keys' => self::keys($nik), 'tree' => self::tree($nik)];
	}

	/** Does this full key exist in the catalog (active or not)? Used to log typos in access:<key> guards. */
	public static function keyExists(string $key): bool
	{
		$parts = explode('.', $key);
		if (count($parts) !== 4) return false;

		return DB::connection('access')->table('mst_action as a')
			->join('mst_feature as f', 'f.id', '=', 'a.feature_id')
			->join('mst_module as m', 'm.id', '=', 'f.module_id')
			->join('mst_application as p', 'p.id', '=', 'm.application_id')
			->where('p.kode', $parts[0])->where('m.kode', $parts[1])->where('f.kode', $parts[2])->where('a.kode', $parts[3])
			->exists();
	}

	/** id, key and name of the given actions (active or not), ordered by key. */
	public static function describeActions(array $actionIds): array
	{
		if (!$actionIds) return [];

		$rows = DB::connection('access')->table('mst_action as a')
			->join('mst_feature as f', 'f.id', '=', 'a.feature_id')
			->join('mst_module as m', 'm.id', '=', 'f.module_id')
			->join('mst_application as p', 'p.id', '=', 'm.application_id')
			->whereIn('a.id', $actionIds)
			->orderBy('p.kode')->orderBy('m.kode')->orderBy('f.kode')->orderBy('a.kode')
			->get(['a.id', 'a.nama', 'a.aktif', 'p.kode as application_kode', 'm.kode as module_kode', 'f.kode as feature_kode', 'a.kode as action_kode']);

		return $rows->map(fn($r) => [
			'id' => $r->id,
			'key' => implode('.', [$r->application_kode, $r->module_kode, $r->feature_kode, $r->action_kode]),
			'nama' => $r->nama,
			'aktif' => (int) $r->aktif,
		])->all();
	}

	/**
	 * Actions the NIK gets through its roles (active or not), one entry per action with every role that grants it,
	 * ordered by key. For admin screens that show role grants ticked and greyed out.
	 */
	public static function inheritedActions(string $nik): array
	{
		$rows = DB::connection('access')->table('trn_user_role as ur')
			->join('mst_role as r', 'r.id', '=', 'ur.role_id')
			->join('trn_role_action as ra', 'ra.role_id', '=', 'ur.role_id')
			->join('mst_action as a', 'a.id', '=', 'ra.action_id')
			->join('mst_feature as f', 'f.id', '=', 'a.feature_id')
			->join('mst_module as m', 'm.id', '=', 'f.module_id')
			->join('mst_application as p', 'p.id', '=', 'm.application_id')
			->where('ur.nik', $nik)
			->orderBy('p.kode')->orderBy('m.kode')->orderBy('f.kode')->orderBy('a.kode')->orderBy('r.nama')
			->get(['a.id', 'a.nama', 'a.aktif', 'p.kode as application_kode', 'm.kode as module_kode', 'f.kode as feature_kode', 'a.kode as action_kode', 'r.id as role_id', 'r.nama as role_nama']);

		$actions = [];
		foreach ($rows as $r) {
			$actions[$r->id] ??= ['id' => $r->id, 'key' => self::key($r), 'nama' => $r->nama, 'aktif' => (int) $r->aktif, 'roles' => []];
			$actions[$r->id]['roles'][] = ['id' => $r->role_id, 'nama' => $r->role_nama];
		}

		return array_values($actions);
	}

	/** Ids of the role actions taken away from this NIK (trn_user_action_deny). */
	public static function deniedActionIds(string $nik): array
	{
		return DB::connection('access')->table('trn_user_action_deny')->where('nik', $nik)->pluck('action_id')->all();
	}

	/**
	 * Deletes the deny rows of these NIKs that no role they still hold gives. Call it inside the transaction that
	 * changed their roles, so an old deny cannot come back unseen if the role is given again later.
	 */
	public static function pruneDenies(array $niks): void
	{
		if (!$niks) return;

		$db = DB::connection('access');
		// No table alias: DELETE ... AS alias is not accepted by every MariaDB / SQLite version.
		$db->table('trn_user_action_deny')->whereIn('nik', $niks)
			->whereNotExists(function ($q) {
				$q->select(DB::raw(1))->from('trn_role_action as ra')
					->join('trn_user_role as ur', 'ur.role_id', '=', 'ra.role_id')
					->whereColumn('ur.nik', 'trn_user_action_deny.nik')
					->whereColumn('ra.action_id', 'trn_user_action_deny.action_id');
			})->delete();
	}

	public static function has(string $nik, string $key): bool
	{
		return in_array($key, self::keys($nik), true);
	}

	/** Gives the user the default ESS role. Nothing changes if they already hold it. */
	public static function grantDefaultEssRole(string $nik): void
	{
		DB::connection('access')->table('trn_user_role')->insertOrIgnore([
			'nik' => $nik, 'role_id' => self::DEFAULT_ESS_ROLE_ID, 'created_at' => now(), 'created_by' => 'system',
		]);
	}

	private static function key(object $r): string
	{
		return implode('.', [$r->application_kode, $r->module_kode, $r->feature_kode, $r->action_kode]);
	}
}
