<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class TrnTalentPoolModel extends ParentModel
{
	public function __construct()
	{
		parent::__construct();
		$this->table = $this->informance . 'trn_talent_pool';
	}

	public function getDataSync($id = false, $niks = false)
	{
		$builder = DB::table($this->table)->select('*')->whereNull('tgl_pengangkatan');
		$user = auth('sanctum')->user();
		$user = Pengguna::where('pengguna', $user->username)->first();
		$user_nik = $user->nik;
		$builder->where('employee_nik', '<>', $user_nik);

		if ($id) $builder->whereNotIn('id', $id);
		if ($niks) $builder->whereNotIn('employee_nik', $niks);
		$oneYearAgo = date('Y-m-d H:i:s', strtotime('-1 year'));
		$builder->where('created_at', '>=', $oneYearAgo);
		// $builder->where(
		//     function ($query) use ($oneYearAgo) {
		//         return $query
		//             ->where('created_at', '>=', $oneYearAgo)
		//             ->orWhereNull('created_at');
		//     }
		// );
		$data = $builder->orderBy('no_urut_tampilan', 'ASC')->get();
		return $data;
	}
}
