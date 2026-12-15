<?php

namespace App\Support;

use App\Models\TrnCandidateModel;
use App\Models\TrnOnboardingModel;
use Illuminate\Http\Client\ConnectionException;

/**
 * What HRIS still misses for the placement of a C&B proposal (the user, 15-12-2026): asked while payroll picks the company, payroll
 * location, level and salary template (shown as a warning) and again at Send to VP HR (refused). HRIS answers with its New Employee
 * rules (hris-bridge/recruitment_placement_check), so a gap no longer comes out only at Pass Onboarding.
 */
class CnbPlacementCheck
{
	/**
	 * @return array{ran: bool, message: ?string, problems: array<int, array{kode: string, bagian: string, pesan: string, menu: ?string}>}
	 *     ran false: HRIS could not be asked (message says why)
	 */
	public static function run(TrnCandidateModel $candidate, ?string $date, string $token): array
	{
		if (!config('recruitment.hris_api_url')) return self::failed('HRIS is not configured (HRIS_API_URL is empty).');
		try {
			[$code, $json] = HrisTransfer::send('POST', '/recruitment_placement_check', self::body($candidate, CnbProposalSheet::ptkInfo($candidate), $date), $token);
		} catch (ConnectionException) {
			return self::failed('HRIS could not be reached.');
		}
		if ($code !== 200 || !is_array($json['data']['problems'] ?? null)) {
			return self::failed(is_string($json['message'] ?? null) ? $json['message'] : "HRIS answered with an unexpected status ($code).");
		}

		return ['ran' => true, 'message' => null, 'problems' => $json['data']['problems']];
	}

	/** Pure: what HRIS is asked. A permanent candidate may join on probation, so both employment types are sent. */
	public static function body(TrnCandidateModel $candidate, array $ptk, ?string $date): array
	{
		$type = $ptk['tipe_karyawan']['kode'] ?? null;

		return [
			'kode_perusahaan' => $candidate->kode_perusahaan, 'kode_lokasi_payroll' => $candidate->kode_lokasi_payroll,
			'kode_tingkat_jabatan' => $candidate->kode_tingkat_jabatan, 'kode_template_gaji' => $candidate->kode_template_gaji,
			'tanggal_berlaku' => $date ?? now(resolve('app_timezone'))->format('Y-m-d'),
			'kode_lokasi' => $ptk['lokasi_fisik']['kode'] ?? null, 'kode_department' => $ptk['department']['kode'] ?? null, 'kode_posisi' => $ptk['posisi']['kode'] ?? null,
			'kode_tipe_karyawan' => match ($type) { null => [], 'PMN' => ['PMN', TrnOnboardingModel::PROBATION], default => [$type] },
		];
	}

	/** Whether everything the check needs is picked. */
	public static function ready(TrnCandidateModel $candidate): bool
	{
		return filled($candidate->kode_perusahaan) && filled($candidate->kode_lokasi_payroll) && filled($candidate->kode_tingkat_jabatan) && filled($candidate->kode_template_gaji);
	}

	private static function failed(string $message): array
	{
		return ['ran' => false, 'message' => $message, 'problems' => []];
	}
}
