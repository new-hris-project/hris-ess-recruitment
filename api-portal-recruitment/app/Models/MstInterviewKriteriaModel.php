<?php

namespace App\Models;

/** Table mst_interview_kriteria in the talent_recruitment database: shared library of interview criteria. */
class MstInterviewKriteriaModel extends ParentModel
{
	protected $fillable = ['header', 'subheader', 'deskripsi', 'aktif', 'created_by', 'updated_by'];

	protected $casts = [
		'aktif' => 'boolean',
	];

	protected $appends = ['opsional'];

	/**
	 * A criterion whose header or subheader says it only applies "apabila ..." (e.g. "Leadership (apabila memiliki
	 * subordinate)") may stay unscored: the form still counts as complete (user decision 10-12-2026).
	 */
	public const OPTIONAL_MARKER = '(apabila';

	public function __construct(array $attributes = [])
	{
		parent::__construct($attributes);
		$this->table = $this->talent_recruitment . 'mst_interview_kriteria';
	}

	public function getOpsionalAttribute(): bool
	{
		return self::isOptionalText(($this->header ?? '') . ' ' . ($this->subheader ?? ''));
	}

	public static function isOptionalText(string $text): bool
	{
		return str_contains(mb_strtolower($text), self::OPTIONAL_MARKER);
	}

	/** Ids of the criteria that may stay unscored. */
	public static function optionalIds(): array
	{
		return static::query()->where(fn ($q) => $q->where('header', 'like', '%' . self::OPTIONAL_MARKER . '%')
			->orWhere('subheader', 'like', '%' . self::OPTIONAL_MARKER . '%'))->pluck('id')->all();
	}

	/** Once any score uses this criterion its text is locked, so old results keep showing what was asked. */
	public function isUsed(): bool
	{
		return TrnInterviewScoreModel::where('kode_kriteria', $this->id)->exists();
	}
}
