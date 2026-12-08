<?php

namespace Database\Seeders;

use App\Models\TrnIDPActualFileModel;
use App\Models\TrnIDPActualModel;
use App\Models\TrnIDPActualReviewModel;
use App\Models\TrnIDPModel;
use App\Models\TrnIDPTargetModel;
use App\Models\TrnTalentDevelopmentActualFileModel;
use App\Models\TrnTalentDevelopmentActualModel;
use App\Models\TrnTalentDevelopmentActualReviewModel;
use App\Models\TrnTalentDevelopmentModel;
use App\Models\TrnTalentDevelopmentTargetModel;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Dummy IDP / talent development data for testing the sync/idp_actual*, sync/talent_development_actual*
 * and sync/penilaian endpoints. Only writes to the talent_development schema.
 * Run: php artisan db:seed --class=IdpTalentDevelopmentActualSeeder
 *
 * Seeded rows use the fixed ids IDPDUMMY000x / TDVDUMMY000x, re-running replaces the previous seed.
 *
 * - LEADER is the leader, STAFF the staff and PIC the PIC of IDPDUMMY0001 / TDVDUMMY0001.
 * - IDPDUMMY0002 / TDVDUMMY0002 belong to OTHER, to test that the test users get "not found" / 403.
 * - No penilaian is seeded: talent_development_nilai has a FK to the old talent_acquisition.talent_development
 *   table, which does not contain the TDVDUMMY ids.
 */
class IdpTalentDevelopmentActualSeeder extends Seeder
{
	private const LEADER = '9900000002';
	private const STAFF = '2026100698';
	private const PIC = '9900000003';
	private const OTHER = '9900000004';

	private const NOW = '2026-10-12 09:00:00';

	public function run(): void
	{
		DB::transaction(function () {
			$this->clear();
			$this->seedIdp();
			$this->seedTalentDevelopment();
		});

		$this->command?->info('IDP: IDPDUMMY0001 (leader ' . self::LEADER . ', staff ' . self::STAFF . ', pic ' . self::PIC . '), IDPDUMMY0002 (' . self::OTHER . ')');
		$this->command?->info('TD : TDVDUMMY0001 (leader ' . self::LEADER . ', staff ' . self::STAFF . '), TDVDUMMY0002 (' . self::OTHER . ')');
	}

	private function clear(): void
	{
		// By target, so actuals posted to a dummy target with a generated (UUID) id are removed too
		$idp_actual_ids = DB::table((new TrnIDPActualModel())->getTable())->where('idp_target_id', 'like', 'IDPDUMMY%')->pluck('id');
		DB::table((new TrnIDPActualReviewModel())->getTable())->whereIn('idp_actual_id', $idp_actual_ids)->delete();
		DB::table((new TrnIDPActualFileModel())->getTable())->whereIn('idp_actual_id', $idp_actual_ids)->delete();
		DB::table((new TrnIDPActualModel())->getTable())->whereIn('id', $idp_actual_ids)->delete();
		DB::table((new TrnIDPTargetModel())->getTable())->where('idp_id', 'like', 'IDPDUMMY%')->delete();
		DB::table((new TrnIDPModel())->getTable())->where('id', 'like', 'IDPDUMMY%')->delete();

		$td_actual_ids = DB::table((new TrnTalentDevelopmentActualModel())->getTable())->where('talent_development_target_id', 'like', 'TDVDUMMY%')->pluck('id');
		DB::table((new TrnTalentDevelopmentActualReviewModel())->getTable())->whereIn('talent_development_actual_id', $td_actual_ids)->delete();
		DB::table((new TrnTalentDevelopmentActualFileModel())->getTable())->whereIn('talent_development_actual_id', $td_actual_ids)->delete();
		DB::table((new TrnTalentDevelopmentActualModel())->getTable())->whereIn('id', $td_actual_ids)->delete();
		DB::table((new TrnTalentDevelopmentTargetModel())->getTable())->where('talent_development_id', 'like', 'TDVDUMMY%')->delete();
		DB::table((new TrnTalentDevelopmentModel())->getTable())->where('id', 'like', 'TDVDUMMY%')->delete();
	}

	private function seedIdp(): void
	{
		$stamp = fn(string $by) => ['created_at' => self::NOW, 'created_by' => $by, 'updated_at' => self::NOW, 'updated_by' => $by];

		DB::table((new TrnIDPModel())->getTable())->insert([
			['id' => 'IDPDUMMY0001', 'nik_leader' => self::LEADER, 'nik_staff' => self::STAFF, 'tgl_mulai' => '2026-10-01', 'tgl_selesai' => '2027-03-31',
				'tipe_idp' => 'High Potential', 'keterangan_idp' => 'Dummy IDP for testing'] + $stamp(self::LEADER),
			['id' => 'IDPDUMMY0002', 'nik_leader' => self::OTHER, 'nik_staff' => self::OTHER, 'tgl_mulai' => '2026-10-01', 'tgl_selesai' => '2027-03-31',
				'tipe_idp' => 'Training', 'keterangan_idp' => 'Dummy IDP not owned by the test users'] + $stamp(self::OTHER),
		]);

		$target = fn(string $id, string $idp_id, string $kompetensi, string $development, string $pic, string $text) => [
			'id' => $id, 'idp_id' => $idp_id, 'kode_kompetensi' => $kompetensi, 'kode_development' => $development, 'nik_pic' => $pic,
			'target' => $text, 'quantity' => 4, 'uom' => 'kali', 'due_date' => '2027-03-31', 'keterangan_target' => $text, 'periode' => 'monthly',
			'allow_mentor' => 1, 'allow_mentee' => 1, 'allow_pic' => 1,
		] + $stamp(self::LEADER);

		DB::table((new TrnIDPTargetModel())->getTable())->insert([
			$target('IDPDUMMY0001-T01', 'IDPDUMMY0001', 'ANL', 'COACHING', self::PIC, 'Coaching analisa data penjualan'),
			$target('IDPDUMMY0001-T02', 'IDPDUMMY0001', 'ITG', 'JOB ASSIGNMENT', self::LEADER, 'Memimpin audit internal'),
			$target('IDPDUMMY0002-T01', 'IDPDUMMY0002', 'ANL', 'COACHING', self::OTHER, 'Target milik karyawan lain'),
		]);

		$actual = fn(string $id, string $target_id, string $date, string $text, string $by) => [
			'id' => $id, 'idp_target_id' => $target_id, 'actual_date' => $date, 'actual_value' => 1, 'keterangan_actual' => $text, 'last_ip_address' => '127.0.0.1',
		] + $stamp($by);

		DB::table((new TrnIDPActualModel())->getTable())->insert([
			$actual('IDPDUMMY0001-A01', 'IDPDUMMY0001-T01', '2026-10-05', 'Sesi coaching pertama', self::STAFF),
			$actual('IDPDUMMY0001-A02', 'IDPDUMMY0001-T01', '2026-10-09', 'Sesi coaching kedua', self::STAFF),
			$actual('IDPDUMMY0001-A03', 'IDPDUMMY0001-T02', '2026-10-10', 'Kick-off audit internal', self::STAFF),
			$actual('IDPDUMMY0002-A01', 'IDPDUMMY0002-T01', '2026-10-06', 'Actual milik karyawan lain', self::OTHER),
		]);

		$review = fn(string $actual_id, string $comment, string $review, string $by) => [
			'idp_actual_id' => $actual_id, 'people_comment' => $comment, 'review' => $review, 'last_ip_address' => '127.0.0.1',
		] + $stamp($by);

		DB::table((new TrnIDPActualReviewModel())->getTable())->insert([
			$review('IDPDUMMY0001-A01', 'Sudah bagus, lanjutkan', 'Memuaskan', self::LEADER),
			$review('IDPDUMMY0001-A01', 'Perlu lebih detail di bagian analisa', 'Kurang Memuaskan', self::PIC),
			$review('IDPDUMMY0002-A01', 'Review milik karyawan lain', 'Memuaskan', self::OTHER),
		]);
	}

	private function seedTalentDevelopment(): void
	{
		$stamp = fn(string $by) => ['created_at' => self::NOW, 'created_by' => $by, 'updated_at' => self::NOW, 'updated_by' => $by];

		DB::table((new TrnTalentDevelopmentModel())->getTable())->insert([
			['id' => 'TDVDUMMY0001', 'nik_leader' => self::LEADER, 'nik_staff' => self::STAFF, 'deskripsi' => 'Dummy talent development for testing'] + $stamp(self::LEADER),
			['id' => 'TDVDUMMY0002', 'nik_leader' => self::OTHER, 'nik_staff' => self::OTHER, 'deskripsi' => 'Dummy talent development not owned by the test users'] + $stamp(self::OTHER),
		]);

		DB::table((new TrnTalentDevelopmentTargetModel())->getTable())->insert([
			['id' => 'TDVDUMMY0001-T01', 'talent_development_id' => 'TDVDUMMY0001', 'target' => 'Presentasi bulanan ke manajemen',
				'deskripsi' => 'Presentasi hasil kerja tiap bulan', 'periode' => 'monthly', 'due_date' => '2027-03-31'] + $stamp(self::LEADER),
			['id' => 'TDVDUMMY0002-T01', 'talent_development_id' => 'TDVDUMMY0002', 'target' => 'Target milik karyawan lain',
				'deskripsi' => 'Target milik karyawan lain', 'periode' => 'monthly', 'due_date' => '2027-03-31'] + $stamp(self::OTHER),
		]);

		DB::table((new TrnTalentDevelopmentActualModel())->getTable())->insert([
			['id' => 'TDVDUMMY0001-A01', 'talent_development_target_id' => 'TDVDUMMY0001-T01', 'actual_date' => '2026-10-07', 'deskripsi' => 'Presentasi bulan Oktober'] + $stamp(self::STAFF),
			['id' => 'TDVDUMMY0001-A02', 'talent_development_target_id' => 'TDVDUMMY0001-T01', 'actual_date' => '2026-10-11', 'deskripsi' => 'Revisi presentasi'] + $stamp(self::STAFF),
			['id' => 'TDVDUMMY0002-A01', 'talent_development_target_id' => 'TDVDUMMY0002-T01', 'actual_date' => '2026-10-06', 'deskripsi' => 'Actual milik karyawan lain'] + $stamp(self::OTHER),
		]);

		DB::table((new TrnTalentDevelopmentActualReviewModel())->getTable())->insert([
			['talent_development_actual_id' => 'TDVDUMMY0001-A01', 'people_comment' => 'Materi jelas', 'review' => 'Sangat Memuaskan', 'last_ip_address' => '127.0.0.1'] + $stamp(self::LEADER),
			['talent_development_actual_id' => 'TDVDUMMY0002-A01', 'people_comment' => 'Review milik karyawan lain', 'review' => 'Memuaskan', 'last_ip_address' => '127.0.0.1'] + $stamp(self::OTHER),
		]);
	}
}
