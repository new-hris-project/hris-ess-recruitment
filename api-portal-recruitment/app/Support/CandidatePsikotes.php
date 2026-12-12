<?php

namespace App\Support;

use App\Models\TrnCandidateModel;
use App\Models\TrnCandidatePsikotesModel;
use Illuminate\Support\Collection;

/**
 * A candidate's psikotes (the user's call, 2026-10-29): the account is the person's (by email), the candidate's Psychotest step uses
 * one attempt (trn_candidate_psikotes): one made for it, or the email's latest attempt from another PTK / batch. The attempts of
 * the email are its psikotes history, each with where it was taken (PTK / batch), when, and who ran it (PIC).
 * full-api (12-12-2026): the accounts and attempts are read through api-psikotes (PsikotesApi), not its database.
 */
class CandidatePsikotes
{
	/** The psikotes account of the candidate's email, or null. */
	public static function account(TrnCandidateModel $candidate): ?PsikotesAccount
	{
		return PsikotesApi::account($candidate->email)['account'];
	}

	/** The latest attempt of the candidate's email, or null. */
	public static function latest(TrnCandidateModel $candidate): ?PsikotesAttempt
	{
		return PsikotesApi::account($candidate->email)['latest'];
	}

	/** The attempt the candidate's Psychotest step uses, or null. */
	public static function attempt(TrnCandidateModel $candidate): ?PsikotesAttempt
	{
		return PsikotesApi::attempt(TrnCandidatePsikotesModel::find($candidate->kode)?->id_sesi);
	}

	/** The attempt the step uses is one made for this candidate (not used from another PTK / batch). */
	public static function own(PsikotesAttempt $sesi, TrnCandidateModel $candidate): bool
	{
		return $sesi->kode_candidate === $candidate->kode;
	}

	/** The step uses $sesi from now on. */
	public static function choose(TrnCandidateModel $candidate, PsikotesAttempt $sesi, ?string $nik): void
	{
		$row = TrnCandidatePsikotesModel::find($candidate->kode) ?? new TrnCandidatePsikotesModel(['kode_candidate' => $candidate->kode, 'created_by' => $nik]);
		$previous = $row->exists && (int) $row->id_sesi !== (int) $sesi->id ? $row->id_sesi : $row->id_sesi_sebelumnya;
		$row->fill([
			'id_sesi' => $sesi->id, 'id_sesi_sebelumnya' => $previous, 'digunakan_ulang' => !self::own($sesi, $candidate), 'updated_by' => $nik,
		])->save();
	}

	/**
	 * The attempts as the HR screen shows them, newest first: {id, ke, source: ptk|batch, kode_candidate, kode_ptk, position, batch,
	 * tests, progress, complete, running, tanggal_awal, tanggal_akhir, tested_at, pic, created_at, latest, used, own}.
	 *
	 * @param Collection<PsikotesAttempt> $attempts
	 */
	public static function present(Collection $attempts, TrnCandidateModel $candidate, ?PsikotesAttempt $used = null): array
	{
		if ($attempts->isEmpty()) return [];
		$lowongan = TalentRequest::lowongan($attempts->pluck('kode_ptk')->all());
		$names = collect(HrisPeople::names($attempts->pluck('created_by')->filter()->unique()->values()->all()));

		return $attempts->sortByDesc('ke')->values()->map(function (PsikotesAttempt $sesi) use ($candidate, $used, $lowongan, $names) {
			$progress = $sesi->testProgress();
			$ptk = $sesi->kode_ptk ? ($lowongan[$sesi->kode_ptk] ?? null) : null;
			// who ran it: the recruiter who set the attempt up, else the PTK's recruiter (attempts made before this was kept)
			$pic = $sesi->created_by
				? ['nik' => $sesi->created_by, 'nama' => $names[$sesi->created_by] ?? null]
				: $ptk['recruiter'] ?? null;

			return [
				'id' => $sesi->id,
				'ke' => (int) $sesi->ke,
				'source' => $sesi->id_batch_peserta ? 'batch' : 'ptk',
				'kode_candidate' => $sesi->kode_candidate,
				'kode_ptk' => $sesi->kode_ptk,
				'position' => $ptk['posisi']['nama'] ?? null,
				'batch' => $sesi->batch?->nama,
				'tests' => $sesi->givenTests(),
				'progress' => $progress,
				'complete' => $progress && !in_array(false, $progress, true),
				'running' => $sesi->running(),
				'tanggal_awal' => $sesi->start()?->format('Y-m-d H:i:s'),
				'tanggal_akhir' => $sesi->end()?->format('Y-m-d H:i:s'),
				'tested_at' => $sesi->testedAt(),
				'pic' => $pic,
				'created_at' => $sesi->created_at?->format('Y-m-d H:i:s'),
				'latest' => $sesi->isLatest(),
				'used' => $used?->id === $sesi->id,
				'own' => self::own($sesi, $candidate),
			];
		})->all();
	}

	/** One attempt as present() shows it, or null. */
	public static function presentOne(?PsikotesAttempt $sesi, TrnCandidateModel $candidate, ?PsikotesAttempt $used = null): ?array
	{
		return $sesi ? self::present(collect([$sesi]), $candidate, $used)[0] : null;
	}

	/** Why a new attempt cannot start now: the latest attempt is still running (its next answers would go to the new one). */
	public static function blockedByRunning(PsikotesAccount $account, TrnCandidateModel $candidate): ?string
	{
		$latest = self::latest($candidate);
		if (!$latest || !$latest->running()) return null;

		$until = $latest->end()?->format('d M Y H:i') ?? 'no end';
		if (self::own($latest, $candidate)) {
			return "Attempt {$latest->ke} of this candidate is still running (until $until) and not every test is done. Wait for it to end, or end it earlier with Edit Schedule, before a retest.";
		}
		$where = $latest->id_batch_peserta
			? 'psikotes batch ' . ($latest->batch?->nama ?? $latest->id_batch_peserta)
			: 'PTK ' . ($latest->kode_ptk ?? '-') . ' (candidate ' . ($latest->kode_candidate ?? '-') . ')';
		$pic = self::presentOne($latest, $candidate)['pic']['nama'] ?? null;

		return "This email is taking a psikotes in $where until $until" . ($pic ? ", PIC $pic" : '') . '. A new psikotes can start once it ends or every test is done.';
	}
}
