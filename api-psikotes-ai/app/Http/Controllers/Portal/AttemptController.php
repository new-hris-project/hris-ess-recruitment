<?php

namespace App\Http\Controllers\Portal;

use App\Models\Portal\PesertaPsikotesModel;
use App\Models\Portal\PsikotesSesiModel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * full-api (12-12-2026): the psikotes accounts and attempts of recruitment candidates, for the portal (CandidatePsikotes,
 * CandidatePsikotesController, SendPsikotesInvitation, StepChecklist). The portal keeps its rules (the candidate, the step, the
 * retest approval) and the candidate's chosen attempt (trn_candidate_psikotes); this API keeps the accounts, attempts and answers.
 * The rules here are the ones the portal ran on these tables before.
 */
class AttemptController extends InternalController
{
	/** An attempt as the portal reads it: its columns and what the portal's PsikotesSesiModel computed from the answers. */
	public static function present(PsikotesSesiModel $sesi): array
	{
		$latest = PsikotesSesiModel::latestOf((int) $sesi->id_peserta);
		$start = $sesi->start();
		$end = $sesi->end();

		return [
			'id' => (int) $sesi->id,
			'ke' => (int) $sesi->ke,
			'id_peserta' => (int) $sesi->id_peserta,
			'email' => $sesi->peserta?->email,
			'kode_candidate' => $sesi->kode_candidate,
			'kode_ptk' => $sesi->kode_ptk,
			'id_batch_peserta' => $sesi->id_batch_peserta ? (int) $sesi->id_batch_peserta : null,
			'batch' => $sesi->id_batch_peserta ? $sesi->batch?->nama : null,
			'created_by' => $sesi->created_by,
			'created_at' => $sesi->created_at?->format('Y-m-d H:i:s'),
			'tanggal_tes' => $sesi->tanggal_tes,
			'tests' => $sesi->givenTests(),
			'progress' => $sesi->testProgress(),
			'complete' => $sesi->complete(),
			'running' => $sesi->running(),
			'start' => $start?->format('Y-m-d H:i:s'),
			'end' => $end?->format('Y-m-d H:i:s'),
			'answered_at' => (object) $sesi->answeredAt(),
			'tested_at' => $sesi->testedAt(),
			'latest_id' => $latest ? (int) $latest->id : null,
		];
	}

	private function account(string $email): ?PesertaPsikotesModel
	{
		return $email !== '' ? PesertaPsikotesModel::where('email', $email)->first() : null;
	}

	/** GET account?email= — {account: {id, email, login_chances, login_at, created_at} | null, latest: attempt | null, attempts_count} */
	public function show(Request $request)
	{
		$account = $this->account((string) $request->query('email', ''));
		$latest = $account ? PsikotesSesiModel::latestOf($account->id) : null;

		$this->jsonTrue(['data' => [
			'account' => $account ? [
				'id' => (int) $account->id,
				'email' => $account->email,
				'login_chances' => (int) $account->login_chances,
				'login_at' => $account->login_at?->format('Y-m-d H:i:s'),
				'created_at' => $account->created_at?->format('Y-m-d H:i:s'),
			] : null,
			'latest' => $latest ? self::present($latest) : null,
			'attempts_count' => $account ? PsikotesSesiModel::where('id_peserta', $account->id)->count() : 0,
		]]);
	}

	/** GET attempts?email= — every attempt of the email's account, oldest first (the account's attempts()) */
	public function index(Request $request)
	{
		$account = $this->account((string) $request->query('email', ''));
		$this->jsonTrue(['data' => $account ? $account->attempts()->get()->map(fn($s) => self::present($s))->values()->all() : []]);
	}

	/** GET attempts/{id}?id_peserta= — one attempt (of that account when id_peserta is sent), 404 when there is none */
	public function one(Request $request, $id)
	{
		$sesi = PsikotesSesiModel::query()
			->when($request->query('id_peserta'), fn($q, $peserta) => $q->where('id_peserta', (int) $peserta))
			->find((int) $id);
		if (!$sesi) $this->jsonFalse('Psikotes attempt not found.', 404);

		$this->jsonTrue(['data' => self::present($sesi)]);
	}

	/**
	 * POST attempts {email, nama_lengkap, kode_candidate, kode_ptk, tests[], tanggal_awal, tanggal_akhir, created_by} — the new attempt
	 * of a candidate: the account the first time (generated password), else an account of the old paths gets its attempt 1 first and
	 * its login is reset; then the attempt (ke = latest + 1) with the tests and the schedule.
	 */
	public function store(Request $request)
	{
		$data = $request->validate([
			'email' => ['required', 'email'], 'nama_lengkap' => ['nullable', 'string'], 'kode_candidate' => ['required', 'string'],
			'kode_ptk' => ['nullable', 'string'], 'tests' => ['required', 'array', 'min:1'],
			'tests.*' => ['in:' . implode(',', array_keys(PesertaPsikotesModel::TESTS))],
			'tanggal_awal' => ['required', 'date_format:Y-m-d H:i:s'], 'tanggal_akhir' => ['required', 'date_format:Y-m-d H:i:s'],
			'created_by' => ['nullable', 'string'],
		]);
		$sesi = DB::transaction(function () use ($data) {
			$account = $this->account($data['email']);
			if ($account) {
				// an account of the old paths without attempts gets its attempt 1 (its old answers) before the new one; not an
				// account whose only attempt was cancelled (that made an empty attempt 1, bug 09-12-2026)
				if ($account->hasLegacyAttempt()) $account->latestAttempt();
				$account->update(['token' => null, 'login_chances' => 3]);
			} else {
				$account = PesertaPsikotesModel::create([
					'email' => $data['email'],
					'password' => Crypt::encryptString($this->generateRandomStrings(10)),
					'nama_lengkap' => $data['nama_lengkap'] ?? null,
					'id_batch_peserta' => null,
					'kode_candidate' => $data['kode_candidate'],
				]);
			}

			return PsikotesSesiModel::create([
				'id_peserta' => $account->id,
				'ke' => PsikotesSesiModel::nextKe($account->id),
				'kode_candidate' => $data['kode_candidate'],
				'kode_ptk' => $data['kode_ptk'] ?? null,
				...array_map(fn($column) => 0, array_flip(PesertaPsikotesModel::TESTS)),
				...array_fill_keys(array_map(fn($test) => PesertaPsikotesModel::TESTS[$test], $data['tests']), 1),
				'tanggal_awal' => $data['tanggal_awal'],
				'tanggal_akhir' => $data['tanggal_akhir'],
				'created_by' => $data['created_by'] ?? null,
			]);
		});

		$this->jsonTrue(['data' => self::present($sesi->fresh())]);
	}

	/** PATCH attempts/{id} {tanggal_awal, tanggal_akhir} — moves the schedule (the portal checked the rules) */
	public function update(Request $request, $id)
	{
		$data = $request->validate(['tanggal_awal' => ['required', 'date_format:Y-m-d H:i:s'], 'tanggal_akhir' => ['required', 'date_format:Y-m-d H:i:s']]);
		$sesi = PsikotesSesiModel::find((int) $id);
		if (!$sesi) $this->jsonFalse('Psikotes attempt not found.', 404);
		$sesi->update($data);

		$this->jsonTrue(['data' => self::present($sesi->fresh())]);
	}

	/** DELETE attempts/{id} — removes an attempt without answers; an open psikotes login of its account ends. 409 once answered. */
	public function destroy($id)
	{
		$sesi = PsikotesSesiModel::find((int) $id);
		if (!$sesi) $this->jsonFalse('Psikotes attempt not found.', 404);
		if ($sesi->answeredAt()) $this->jsonFalse('The attempt already has answers.', 409);
		DB::transaction(function () use ($sesi) {
			$sesi->peserta?->update(['token' => null]);
			$sesi->delete();
		});

		$this->jsonTrue(['message' => 'deleted']);
	}

	/** POST account/reset-login {email} — the account can log in again (3 chances, the old session ends) */
	public function resetLogin(Request $request)
	{
		$account = $this->account((string) $request->input('email', ''));
		if (!$account) $this->jsonFalse('Akun Psikotes tidak ada', 404);
		$account->update(['token' => null, 'login_chances' => 3]);

		$this->jsonTrue(['message' => 'reset']);
	}

	/**
	 * GET invitation?email= — what the invitation email needs: {found, password (decrypted here; null when it cannot be), start, end}
	 * of the attempt the participant takes now (the latest; an account of the old paths gets its attempt 1 first, as before).
	 */
	public function invitation(Request $request)
	{
		$email = (string) $request->query('email', '');
		$peserta = PesertaPsikotesModel::where('email', $email)->get()->first(fn($p) => strtolower($p->email) === strtolower($email));
		if (!$peserta) $this->jsonTrue(['data' => ['found' => false]]);
		try {
			$password = Crypt::decryptString($peserta->password);
		} catch (Throwable) {
			$password = null;
		}
		$attempt = $password !== null ? $peserta->latestAttempt() : null;

		$this->jsonTrue(['data' => ['found' => true, 'password' => $password,
			'start' => $attempt?->start()?->format('Y-m-d H:i:s'), 'end' => $attempt?->end()?->format('Y-m-d H:i:s')]]);
	}
}
