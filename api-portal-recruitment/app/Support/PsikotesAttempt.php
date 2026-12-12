<?php

namespace App\Support;

use Illuminate\Support\Carbon;

/**
 * full-api (12-12-2026): one psikotes attempt as api-psikotes answers it (was PsikotesSesiModel read in the psikotes database). The
 * same names the portal used: ke, id_peserta, kode_candidate, kode_ptk, id_batch_peserta, created_by, created_at, batch->nama,
 * peserta->email, givenTests(), testProgress(), complete(), running(), start(), end(), answeredAt(), testedAt().
 */
class PsikotesAttempt
{
	public int $id;
	public int $ke;
	public int $id_peserta;
	public ?string $kode_candidate;
	public ?string $kode_ptk;
	public ?int $id_batch_peserta;
	public ?string $created_by;
	public ?Carbon $created_at;
	public ?object $batch;
	public object $peserta;
	/** the id of the latest attempt of the same account */
	public ?int $latest_id;
	private array $a;

	public function __construct(array $a)
	{
		$this->a = $a;
		$this->id = (int) $a['id'];
		$this->ke = (int) $a['ke'];
		$this->id_peserta = (int) $a['id_peserta'];
		$this->kode_candidate = $a['kode_candidate'] ?? null;
		$this->kode_ptk = $a['kode_ptk'] ?? null;
		$this->id_batch_peserta = isset($a['id_batch_peserta']) ? (int) $a['id_batch_peserta'] : null;
		$this->created_by = $a['created_by'] ?? null;
		$this->created_at = !empty($a['created_at']) ? Carbon::parse($a['created_at']) : null;
		$this->batch = $this->id_batch_peserta ? (object) ['nama' => $a['batch'] ?? null] : null;
		$this->peserta = (object) ['email' => $a['email'] ?? null];
		$this->latest_id = isset($a['latest_id']) ? (int) $a['latest_id'] : null;
	}

	public function givenTests(): array
	{
		return $this->a['tests'] ?? [];
	}

	public function testProgress(): array
	{
		return $this->a['progress'] ?? [];
	}

	public function complete(): bool
	{
		return (bool) ($this->a['complete'] ?? false);
	}

	public function running(): bool
	{
		return (bool) ($this->a['running'] ?? false);
	}

	public function start(): ?Carbon
	{
		return !empty($this->a['start']) ? Carbon::parse($this->a['start']) : null;
	}

	public function end(): ?Carbon
	{
		return !empty($this->a['end']) ? Carbon::parse($this->a['end']) : null;
	}

	public function answeredAt(): array
	{
		return (array) ($this->a['answered_at'] ?? []);
	}

	public function testedAt(): ?string
	{
		return $this->a['tested_at'] ?? null;
	}

	/** This attempt is the latest of its account. */
	public function isLatest(): bool
	{
		return $this->latest_id === $this->id;
	}
}
