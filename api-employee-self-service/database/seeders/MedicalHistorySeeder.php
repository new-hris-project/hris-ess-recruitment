<?php

namespace Database\Seeders;

use App\Models\BiodataModel;
use App\Models\TrnMedicalDetailModel;
use App\Models\TrnMedicalModel;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Dummy medical claims for testing the approval history timeline.
 * Run: php artisan db:seed --class=MedicalHistorySeeder
 *
 * Seeded rows are identified by their fixed nik + created_at, re-running replaces the previous seed.
 */
class MedicalHistorySeeder extends Seeder
{
	private const SUPERIOR = '9900000002';

	public function run(): void
	{
		$bio = (new BiodataModel())->getTable();
		$trn = (new TrnMedicalModel())->getTable();
		$det = (new TrnMedicalDetailModel())->getTable();
		$claims = $this->claims();

		// Assign the dummy employee as a junior, only if it has no superior yet
		DB::table($bio)->where('nik', '2026100698')
			->where(fn($q) => $q->whereNull('nik_superior_01')->orWhere('nik_superior_01', ''))
			->update(['nik_superior_01' => self::SUPERIOR]);

		$ess_trn_db = DB::connection('ess_transaction')->getDatabaseName();

		DB::transaction(function () use ($trn, $det, $claims, $ess_trn_db) {
			// Remove the previous seed
			$old_ids = DB::table($trn)->where(function ($query) use ($claims) {
				foreach ($claims as $claim) {
					$query->orWhere(fn($q) => $q->where('nik', $claim['nik'])->where('created_at', $claim['created_at']));
				}
			})->pluck('id');
			DB::table($det)->whereIn('id_trn_medical', $old_ids)->delete();
			DB::table($trn)->whereIn('id', $old_ids)->delete();

			foreach ($claims as $claim) {
				$details = $claim['details'];
				unset($claim['details']);

				// Same ID generator as MedicalController, called on this connection so it sees rows inserted in this transaction
				$id = DB::selectOne("SELECT `$ess_trn_db`.generate_id_medical(?) as id", [$claim['kode_format']])->id;
				unset($claim['kode_format']);

				$total = array_sum(array_column($details, 'jumlah_klaim'));

				// created_by / updated_by have FK to mst_biodata
				DB::table($trn)->insert(array_merge([
					'id' => $id,
					'id_keluarga' => null,
					'pembayaran_muka' => 'Employee',
					'hari' => 1,
					'actual_biaya_kamar' => 0,
					'klaim_total' => $total,
					'klaim_total_penyesuaian' => $total,
					'created_by' => $claim['nik'],
					'updated_by' => $claim['approved_superior_by'] ?? $claim['rejected_superior_by'] ?? $claim['nik'],
				], $claim));

				foreach ($details as $detail) {
					DB::table($det)->insert(array_merge($detail, [
						'id_trn_medical' => $id,
						'created_at' => $claim['created_at'],
						'updated_at' => $claim['created_at'],
						'created_by' => $claim['nik'],
						'updated_by' => $claim['nik'],
					]));
				}

				$this->command?->info("$id {$claim['nik']} {$claim['diagnosa']}");
			}
		});
	}

	private function claims(): array
	{
		return [
			// approved by superior and HR -> approved_hr
			[
				'nik' => '9900000003',
				'kode_medical_type' => 'MT001',
				'kode_format' => 'RJ',
				'tgl_dokumen' => '2026-09-30',
				'diagnosa' => 'Radang tenggorokan',
				'created_at' => '2026-10-01 09:15:00',
				'approved_superior_at' => '2026-10-02 10:00:00',
				'approved_superior_by' => self::SUPERIOR,
				'approved_hrd_at' => '2026-10-03 14:30:00',
				'updated_at' => '2026-10-03 14:30:00',
				'details' => [
					['kode_expense' => 'EXP009', 'jumlah_klaim' => 200000, 'deskripsi' => 'Dokter spesialis THT'],
					['kode_expense' => 'EXP001', 'jumlah_klaim' => 150000, 'deskripsi' => 'Obat'],
				],
			],
			// approved by superior, rejected by HR -> rejected_hr
			[
				'nik' => '9900000003',
				'kode_medical_type' => 'MT004',
				'kode_format' => 'FL',
				'tgl_dokumen' => '2026-10-02',
				'diagnosa' => 'Minus bertambah',
				'created_at' => '2026-10-03 08:40:00',
				'approved_superior_at' => '2026-10-05 09:10:00',
				'approved_superior_by' => self::SUPERIOR,
				'rejected_hrd_at' => '2026-10-06 13:20:00',
				'rejected_hrd_reason' => 'Lens claim is limited to once every 2 years',
				'updated_at' => '2026-10-06 13:20:00',
				'details' => [
					['kode_expense' => 'EXP004', 'jumlah_klaim' => 750000, 'deskripsi' => 'Lensa'],
				],
			],
			// rejected by superior -> rejected
			[
				'nik' => '9900000003',
				'kode_medical_type' => 'MT001',
				'kode_format' => 'RJ',
				'tgl_dokumen' => '2026-10-06',
				'diagnosa' => 'Sakit gigi',
				'created_at' => '2026-10-07 11:05:00',
				'rejected_superior_at' => '2026-10-08 16:45:00',
				'rejected_superior_by' => self::SUPERIOR,
				'rejected_superior_reason' => 'Please attach the doctor receipt',
				'updated_at' => '2026-10-08 16:45:00',
				'details' => [
					['kode_expense' => 'EXP015', 'jumlah_klaim' => 400000, 'deskripsi' => 'Tambal gigi'],
				],
			],
			// approved by superior, waiting for HR -> approved
			[
				'nik' => '2026100698',
				'kode_medical_type' => 'MT002',
				'kode_format' => 'RI',
				'tgl_dokumen' => '2026-10-01',
				'diagnosa' => 'Demam berdarah',
				'hari' => 3,
				'actual_biaya_kamar' => 600000,
				'created_at' => '2026-10-02 07:30:00',
				'approved_superior_at' => '2026-10-04 10:15:00',
				'approved_superior_by' => self::SUPERIOR,
				'updated_at' => '2026-10-04 10:15:00',
				'details' => [
					['kode_expense' => 'EXP002', 'jumlah_klaim' => 4500000, 'deskripsi' => 'Rawat inap 3 hari'],
				],
			],
			// canceled by the employee -> canceled
			[
				'nik' => '2026100698',
				'kode_medical_type' => 'MT001',
				'kode_format' => 'RJ',
				'tgl_dokumen' => '2026-10-05',
				'diagnosa' => 'Batuk pilek',
				'created_at' => '2026-10-06 09:00:00',
				'canceled_at' => '2026-10-06 09:30:00',
				// canceled_by FK points to hr_master_2024 where this NIK doesn't exist
				'canceled_by' => null,
				'canceled_reason' => 'Wrong claim amount',
				'updated_at' => '2026-10-06 09:30:00',
				'details' => [
					['kode_expense' => 'EXP010', 'jumlah_klaim' => 150000, 'deskripsi' => 'Dokter umum'],
				],
			],
			// still pending -> only shows in the approval list, not in history
			[
				'nik' => '2026100698',
				'kode_medical_type' => 'MT001',
				'kode_format' => 'RJ',
				'tgl_dokumen' => '2026-10-10',
				'diagnosa' => 'Maag',
				'created_at' => '2026-10-11 08:20:00',
				'updated_at' => '2026-10-11 08:20:00',
				'details' => [
					['kode_expense' => 'EXP001', 'jumlah_klaim' => 275000, 'deskripsi' => 'Obat lambung'],
				],
			],
		];
	}
}
