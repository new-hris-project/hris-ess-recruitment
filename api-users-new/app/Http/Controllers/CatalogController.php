<?php

namespace App\Http\Controllers;

use App\Models\MstAction;
use App\Models\MstApplication;
use App\Models\MstFeature;
use App\Models\MstModule;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

/**
 * Admin CRUD for the catalog tree (application > module > feature > action). One controller for the four levels:
 * the {level} route parameter is applications | modules | features | actions.
 * Guard: access.admin.catalog.manage (set on the route group).
 */
class CatalogController extends BaseController
{
	// per level: model, parent column + model (null for applications), child model + column (null for actions)
	private const LEVELS = [
		'applications' => ['model' => MstApplication::class, 'parent' => null, 'parent_model' => null, 'child' => MstModule::class, 'child_col' => 'application_id'],
		'modules' => ['model' => MstModule::class, 'parent' => 'application_id', 'parent_model' => MstApplication::class, 'child' => MstFeature::class, 'child_col' => 'module_id'],
		'features' => ['model' => MstFeature::class, 'parent' => 'module_id', 'parent_model' => MstModule::class, 'child' => MstAction::class, 'child_col' => 'feature_id'],
		'actions' => ['model' => MstAction::class, 'parent' => 'feature_id', 'parent_model' => MstFeature::class, 'child' => null, 'child_col' => null],
	];

	/** GET /access/catalog: the whole tree, inactive nodes included (the admin screen needs them). */
	public function tree()
	{
		$tree = MstApplication::with([
			'modules' => fn($q) => $q->orderBy('kode'),
			'modules.features' => fn($q) => $q->orderBy('kode'),
			'modules.features.actions' => fn($q) => $q->orderBy('kode'),
		])->orderBy('kode')->get();

		return $this->jsonTrue(['data' => $tree->toArray()]);
	}

	/** POST /access/{level} */
	public function store(Request $request, string $level)
	{
		$cfg = self::LEVELS[$level];
		$rules = [
			'kode' => ['required', 'string', 'max:50', 'regex:/^[a-z][a-z0-9_]*$/'],
			'nama' => ['required', 'string', 'max:150'],
		];
		if ($cfg['parent']) $rules[$cfg['parent']] = ['required', 'integer'];

		$validated = Validator::make($request->all(), $rules, [
			'kode.regex' => 'kode must be lowercase snake_case (a-z, 0-9, _), starting with a letter',
		]);
		if ($validated->fails()) return $this->validationError($validated);

		$data = ['kode' => $request->input('kode'), 'nama' => $request->input('nama'), 'aktif' => 1];
		if ($cfg['parent']) {
			$parentId = (int) $request->input($cfg['parent']);
			if (!$cfg['parent_model']::find($parentId)) return $this->jsonFalse("Parent not found ($cfg[parent])", 404);
			$data[$cfg['parent']] = $parentId;
		}

		$unique = $cfg['model']::where('kode', $data['kode']);
		if ($cfg['parent']) $unique->where($cfg['parent'], $data[$cfg['parent']]);
		if ($unique->exists()) return $this->jsonFalse("kode '{$data['kode']}' already exists here", 409);

		$node = $cfg['model']::create($data);

		return $this->jsonTrue(['message' => 'Created', 'data' => $node->toArray()]);
	}

	/** PATCH /access/{level}/{id}: nama and aktif only. kode is immutable (the keys are built from it). */
	public function update(Request $request, string $level, int $id)
	{
		$cfg = self::LEVELS[$level];
		$node = $cfg['model']::find($id);
		if (!$node) return $this->jsonFalse('Not found', 404);

		if ($request->has('kode') && $request->input('kode') !== $node->kode) {
			return $this->jsonFalse('kode cannot be changed after it is created', 400);
		}

		$validated = Validator::make($request->all(), [
			'nama' => ['sometimes', 'required', 'string', 'max:150'],
			'aktif' => ['sometimes', 'required', 'boolean'],
		]);
		if ($validated->fails()) return $this->validationError($validated);

		if ($request->has('nama')) $node->nama = $request->input('nama');
		if ($request->has('aktif')) $node->aktif = $request->boolean('aktif') ? 1 : 0;
		$node->save();

		return $this->jsonTrue(['message' => 'Updated', 'data' => $node->toArray()]);
	}

	/** DELETE /access/{level}/{id}: refused (409) while it has children or is granted; deactivate instead. */
	public function destroy(string $level, int $id)
	{
		$cfg = self::LEVELS[$level];
		$node = $cfg['model']::find($id);
		if (!$node) return $this->jsonFalse('Not found', 404);

		if ($cfg['child'] && $cfg['child']::where($cfg['child_col'], $id)->exists()) {
			return $this->jsonFalse('It still has children. Remove them first, or set aktif=false to retire it', 409);
		}
		if ($level === 'actions') {
			$granted = DB::connection('access')->table('trn_user_action')->where('action_id', $id)->exists()
				|| DB::connection('access')->table('trn_role_action')->where('action_id', $id)->exists();
			if ($granted) return $this->jsonFalse('This action is still granted to users or roles. Set aktif=false to retire it', 409);
		}

		$node->delete();

		return $this->jsonTrue('Deleted');
	}

	private function validationError($validator)
	{
		return $this->jsonFalse(['message' => $validator->errors()->first(), 'errors' => $validator->errors()], 400);
	}
}
