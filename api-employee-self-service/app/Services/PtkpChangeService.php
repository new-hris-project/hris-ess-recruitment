<?php

namespace App\Services;

use App\Support\HrisApi;

/**
 * PTKP change asked by the employee in mobile ESS (the user, 16-12-2026): the proof is required, the family data may go along,
 * no approval by the leader; HR approves and posts it in HRIS > Personal Data Change. Nothing is kept here: the request goes to
 * the HRIS API v1 (personal-data-changes) and the history is read from there.
 *
 * The rules of HRIS: the new PTKP counts from 1 January of the next year, once per tax year, one waiting request at a time.
 * Refusals are PtkpChangeException; HRIS not reachable is a RuntimeException.
 */
class PtkpChangeService
{
	/** the codes of HRIS (config/hris_new_employee.php); TK = not married, K = married, the number = dependants */
	public const CODES = ['TK/0', 'TK/1', 'TK/2', 'TK/3', 'K/0', 'K/1', 'K/2', 'K/3'];

	public const MAX_FILES = 3;
	public const MAX_MB = 2;
	private const FILE_TYPES = ['application/pdf', 'image/jpeg', 'image/png'];
	private const MAX_FAMILY = 10;

	/** field of mobile ESS => field of the family form of HRIS */
	private const FAMILY = ['relation' => 'rel', 'name' => 'nama', 'gender' => 'jk', 'birth_place' => 'tmp', 'birth_date' => 'tgl',
		'marital_status' => 'kawin', 'dependant' => 'tanggungan'];

	public function __construct(private string $nik)
	{
	}

	/** Everything the menu shows: the PTKP now, the choices, the family members and the requests of this employee. */
	public function overview(): array
	{
		$requests = HrisApi::get('personal-data-changes', ['employee_no' => $this->nik])['data'] ?? [];
		$history = [];
		$pending = null;
		$taken = null;
		foreach ($requests as $r) {
			$ptkp = $this->ptkp($r);
			$waiting = in_array($r['status'], ['Open', 'Approved'], true);
			// HRIS takes no change at all while a request is approved and not posted, and no second PTKP while one waits
			if ($waiting && $pending === null && ($ptkp !== null || $r['status'] === 'Approved')) {
				$pending = ['number' => $r['number'], 'status' => $r['status'], 'is_ptkp' => $ptkp !== null];
			}
			if ($ptkp === null) {
				continue;
			}
			$row = $this->row($r, $ptkp);
			if (($ptkp['menu'] ?? '') === 'ESS') {
				$history[] = $row;
			}
			// the change of next year is already in HRIS: a second one would be refused after the whole form is filled
			if ($r['status'] === 'Posted' && $row['effective_date'] === $this->effectiveDate()) {
				$taken = substr($row['effective_date'], 0, 4);
			}
		}

		return [
			'current_ptkp' => $this->current(),
			'effective_date' => $this->effectiveDate(),
			'options' => self::CODES,
			'relations' => $this->names('family-relations'),
			'marital_statuses' => $this->names('marital-statuses'),
			'family' => array_values(array_map(fn ($f) => ['id' => (int) $f['id']] + $this->shown($f), $this->family())),
			'pending' => $pending,
			'changed_for_year' => $taken,
			'history' => $history,
			'max_files' => self::MAX_FILES,
			'max_file_mb' => self::MAX_MB,
		];
	}

	/** @return array{number: string, status: string} */
	public function send(array $in): array
	{
		$code = is_string($in['ptkp_code'] ?? null) ? trim($in['ptkp_code']) : '';
		if (!in_array($code, self::CODES, true)) {
			$this->refuse('ptkp_change_code_required');
		}
		if ($code === $this->current()) {
			$this->refuse('ptkp_change_same_code');
		}
		$files = $this->files($in['attachments'] ?? null);
		$changes = [['section' => 'ptkp', 'action' => 'add', 'row' => ['code' => $code]], ...$this->familyChanges($in['family'] ?? [])];
		$note = is_string($in['note'] ?? null) ? mb_substr(trim($in['note']), 0, 150) : '';

		$res = HrisApi::send('personal-data-changes', array_filter(['employee_no' => $this->nik, 'requested_by' => $this->nik, 'note' => $note ?: null,
			'changes' => $changes, 'attachments' => $files], fn ($v) => $v !== null));
		if ($res->successful()) {
			return ['number' => (string) $res->json('number'), 'status' => (string) $res->json('status')];
		}
		$error = (array) $res->json('error');
		if (!in_array($res->status(), [404, 409, 422], true) || !is_string($error['message'] ?? null)) {
			throw new \RuntimeException('HRIS answered ' . $res->status() . ' for personal-data-changes.');
		}
		if (($error['code'] ?? '') === 'PENDING') {
			$number = preg_match('#PDR/\d{4}/\d+#', $error['message'], $m) ? $m[0] : '';
			$this->refuse('ptkp_change_pending', ['number' => $number], 409);
		}
		// the reason per field when HRIS gives one, else its message
		$reasons = [];
		$fields = (array) ($error['fields'] ?? []);
		array_walk_recursive($fields, function ($m) use (&$reasons) {
			$reasons[] = (string) $m;
		});
		$text = implode(' ', array_unique($reasons)) ?: $error['message'];
		if (str_contains($text, 'only once a year')) {
			$this->refuse('ptkp_change_once_a_year', ['year' => substr($this->effectiveDate(), 0, 4)], 409);
		}
		throw new PtkpChangeException($text, $res->status());
	}

	/** 1 January of the next year in Jakarta, as HRIS counts it */
	public function effectiveDate(): string
	{
		return (now('Asia/Jakarta')->year + 1) . '-01-01';
	}

	private function current(): ?string
	{
		return (HrisApi::post('employees/ptkp', ['employee_no' => [$this->nik]])['data'][0]['ptkp_code'] ?? '') ?: null;
	}

	/** @return list<string> the names of the active records of a master */
	private function names(string $master): array
	{
		return array_values(array_map(fn ($m) => (string) $m['name'], array_filter(HrisApi::all('masters/' . $master), fn ($m) => ($m['active'] ?? true) !== false)));
	}

	/** id => row of HRIS */
	private function family(): array
	{
		return array_column(HrisApi::post('employees/details', ['employee_no' => [$this->nik], 'type' => 'family'])['data'] ?? [], null, 'id');
	}

	private function shown(array $row): array
	{
		$a = $row['attributes'] ?? [];

		return array_map(fn ($field) => ($v = trim((string) ($a[$field] ?? ''))) === '' ? null : $v, self::FAMILY);
	}

	/** The proof: 1 to 3 files of at most 2 MB, checked by their content. */
	private function files(mixed $files): array
	{
		if (!is_array($files) || $files === []) {
			$this->refuse('ptkp_change_attachment_required');
		}
		if (count($files) > self::MAX_FILES) {
			$this->refuse('ptkp_change_too_many_files', ['max' => self::MAX_FILES]);
		}
		$out = [];
		foreach (array_values($files) as $i => $f) {
			$content = is_array($f) && is_string($f['content'] ?? null) ? base64_decode($f['content'], true) : false;
			if ($content === false || $content === '' || !in_array((new \finfo(FILEINFO_MIME_TYPE))->buffer($content), self::FILE_TYPES, true)) {
				$this->refuse('ptkp_change_file_type');
			}
			if (strlen($content) > self::MAX_MB * 1024 * 1024) {
				$this->refuse('ptkp_change_file_size', ['max' => self::MAX_MB]);
			}
			$name = is_string($f['name'] ?? null) ? mb_substr(trim($f['name']), -150) : '';
			$out[] = ['name' => $name === '' ? 'file_' . ($i + 1) : $name, 'content' => $f['content']];
		}

		return $out;
	}

	/** New members and changed ones; of a changed member only the fields that differ are sent. */
	private function familyChanges(mixed $rows): array
	{
		if (!is_array($rows) || $rows === []) {
			return [];
		}
		if (count($rows) > self::MAX_FAMILY) {
			$this->refuse('ptkp_change_family_invalid');
		}
		$have = $this->family();
		$out = [];
		foreach ($rows as $row) {
			if (!is_array($row)) {
				$this->refuse('ptkp_change_family_invalid');
			}
			$data = [];
			foreach (self::FAMILY as $key => $field) {
				if (array_key_exists($key, $row)) {
					$data[$field] = is_scalar($row[$key]) ? trim((string) $row[$key]) : '';
				}
			}
			if (empty($row['id'])) {
				foreach (['rel', 'nama', 'jk', 'tgl'] as $field) {
					if (($data[$field] ?? '') === '') {
						$this->refuse('ptkp_change_family_incomplete');
					}
				}
				$out[] = ['section' => 'family', 'action' => 'add', 'row' => array_filter($data, fn ($v) => $v !== '') + ['hidup' => 'Yes']];
				continue;
			}
			$now = $have[(int) $row['id']] ?? null;
			if ($now === null) {
				$this->refuse('ptkp_change_family_not_found');
			}
			if (($data['rel'] ?? 'x') === '' || ($data['nama'] ?? 'x') === '') {
				$this->refuse('ptkp_change_family_incomplete');
			}
			$diff = array_filter($data, fn ($v, $field) => $v !== trim((string) ($now['attributes'][$field] ?? '')), ARRAY_FILTER_USE_BOTH);
			if ($diff !== []) {
				$out[] = ['section' => 'family', 'action' => 'edit', 'row_id' => (int) $row['id'], 'row' => $diff];
			}
		}

		return $out;
	}

	/** the PTKP change of a request, null when it has none */
	private function ptkp(array $request): ?array
	{
		foreach ($request['changes'] ?? [] as $c) {
			if (($c['kind'] ?? '') === 'PTKP') {
				return $c;
			}
		}

		return null;
	}

	private function row(array $r, array $ptkp): array
	{
		$code = fn ($v) => preg_match('#\b(TK|K)/\d#', (string) $v, $m) ? $m[0] : null;
		$family = array_values(array_filter($r['changes'], fn ($c) => ($c['section'] ?? '') === 'family' && ($c['menu'] ?? '') === 'ESS'));
		// "Changed in ESS by <NIK> (app api-ess): <note>"
		$note = preg_match('/^Changed in ESS by \S+ \(app [^)]*\): (.+)$/s', (string) ($r['reason'] ?? ''), $m) ? $m[1] : null;

		return ['number' => $r['number'], 'status' => $r['status'], 'request_date' => $r['request_date'], 'from' => $code($ptkp['from'] ?? null), 'to' => $code($ptkp['to'] ?? null),
			'effective_date' => preg_match('/\d{4}-\d{2}-\d{2}/', (string) ($ptkp['to'] ?? ''), $d) ? $d[0] : ((int) substr((string) $r['request_date'], 0, 4) + 1) . '-01-01',
			'family_added' => count(array_filter($family, fn ($c) => ($c['op'] ?? '') === 'add')), 'family_changed' => count(array_filter($family, fn ($c) => ($c['op'] ?? '') === 'edit')),
			'documents' => $r['documents'] ?? [], 'note' => $note];
	}

	private function refuse(string $key, array $replace = [], int $status = 422): never
	{
		throw new PtkpChangeException(__('domain.' . $key, $replace), $status);
	}
}
