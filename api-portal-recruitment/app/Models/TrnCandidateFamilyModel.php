<?php

namespace App\Models;

use App\Enums\Gender;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Table trn_candidate_family in the talent_recruitment database. */
class TrnCandidateFamilyModel extends ParentModel
{
	protected $fillable = ['kode_candidate', 'nama', 'kode_hubungan', 'jenis_kelamin', 'kode_status_pernikahan', 'tanggal_lahir', 'masih_hidup', 'pekerjaan', 'created_by', 'updated_by'];

	protected $casts = [
		'jenis_kelamin' => Gender::class,
		'tanggal_lahir' => 'date:Y-m-d',
		'masih_hidup' => 'boolean',
	];

	/** mst_hubungan codes whose gender is known (ayah, suami: L; ibu, istri: P): the API sets it, whatever was sent. */
	public const GENDER_OF_RELATION = ['HB01' => 'L', 'HB02' => 'P', 'HB03' => 'L', 'HB04' => 'P'];

	/**
	 * Spouses are married: the API sets their marital status, whatever was sent. The value is a placeholder: the code is the HRIS master's
	 * "Nikah" (marriedCode(), MS004 today). It was the fixed code SP001 until 12-12-2026, which the master does not have, so HRIS refused
	 * the family row of every husband / wife at Pass.
	 */
	public const STATUS_OF_RELATION = ['HB03' => 'married', 'HB04' => 'married'];

	/** The HRIS master marital status that means married (by its name: Nikah / Kawin / Menikah / Married), null when it has none. */
	public static function marriedCode(): ?string
	{
		$row = \App\Support\HrisMasters::rows('mst_status_pernikahan')
			->first(fn($r) => in_array(strtolower(trim((string) ($r->nama ?? ''))), ['nikah', 'kawin', 'menikah', 'married'], true));

		return $row?->kode;
	}

	/** The marital status to send for this row: a spouse's is always the master's married code (older rows hold SP001 or nothing). */
	public function maritalCode(): ?string
	{
		return isset(self::STATUS_OF_RELATION[$this->kode_hubungan]) ? (self::marriedCode() ?? $this->kode_status_pernikahan) : $this->kode_status_pernikahan;
	}

	/** Whether the marital status means never married (its name in the HRIS master: Belum Nikah). Duda and Janda are not. */
	public static function isUnmarried(?string $code): bool
	{
		return filled($code) && in_array(strtolower(trim((string) \App\Support\HrisMasters::value('mst_status_pernikahan', $code))),
			['belum nikah', 'belum menikah', 'belum kawin'], true);
	}

	/** mst_hubungan code -> HRIS's family relation (api-hris takes only these five, each with a marital status). */
	public const HRIS_RELATION = ['HB01' => 'ayah', 'HB02' => 'ibu', 'HB03' => 'suami', 'HB04' => 'istri', 'HB05' => 'anak'];

	protected static function booted(): void
	{
		static::saving(function (self $row) {
			if ($gender = self::GENDER_OF_RELATION[$row->kode_hubungan] ?? null) $row->jenis_kelamin = $gender;
			if (isset(self::STATUS_OF_RELATION[$row->kode_hubungan]) && ($status = self::marriedCode())) $row->kode_status_pernikahan = $status;
		});
	}

	public function __construct(array $attributes = [])
	{
		parent::__construct($attributes);
		$this->table = $this->talent_recruitment . 'trn_candidate_family';
	}

	public function hubungan(): BelongsTo
	{
		return $this->belongsTo(MstHubunganModel::class, 'kode_hubungan', 'kode');
	}
}
