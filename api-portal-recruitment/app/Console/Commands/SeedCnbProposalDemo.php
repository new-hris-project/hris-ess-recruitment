<?php

namespace App\Console\Commands;

use App\Models\TrnCandidateModel;
use App\Models\TrnCnbProposalModel;
use App\Models\TrnOfferingModel;
use App\Support\CnbProposalSheet;
use App\Support\PayrollRates;
use Illuminate\Console\Command;

/**
 * Saves a demo C&B proposal version (spec 2026-11-12-cnb-proposal-versions-design.md) for one candidate, so web-hris has a calculated
 * version to show: GET /candidates/{kode}/cnb-proposals/latest. It goes through the same service as POST /cnb-proposals
 * (CnbProposalSheet::store), so the figures are the real ones. It uses a candidate that already exists (made by the e2e suites or by
 * hand) and creates no candidates; a candidate needs no offering. Every run adds the next version. It writes only to the portal's own
 * tables, never to payroll_2026, and refuses production. --pretend only shows the plan. Without --force it asks first.
 */
class SeedCnbProposalDemo extends Command
{
	protected $signature = 'recruitment:seed-cnb-proposal-demo
		{candidate? : candidate kode; default: the candidate of the newest offering}
		{--template=TG001 : salary template (it must exist in payroll)}
		{--bpjs-tk=ESTATE : BPJS TK type (a "Salary Template" type)}
		{--bpjs-kes=BK001 : BPJS Kesehatan type}
		{--pretend : only show the plan}
		{--force : do not ask}';

	protected $description = 'Save a demo C&B proposal version for a candidate (test data)';

	/** The demo lines: payroll code, side, amount, basis, periode, peran. */
	private const LINES = [
		['I01', 'current', 12000000, 'gross', 'bulanan', null],
		['I01', 'proposal', 15000000, 'gross', 'bulanan', null],
		['I19', 'proposal', 2000000, 'gross', 'bulanan', null],
		['I14', 'proposal', 300000, 'nett', 'bulanan', null],
		['I57', 'proposal', 15000000, 'gross', 'tahunan', 'thr'],
		['I70', 'proposal', 2000000, 'gross', 'tahunan', 'bpc'],
	];

	private function candidate(): ?TrnCandidateModel
	{
		$kode = $this->argument('candidate');
		if ($kode) return TrnCandidateModel::find($kode);

		return TrnOfferingModel::query()->orderByDesc('id')->first()?->candidate;
	}

	public function handle(): int
	{
		if (app()->environment('production')) {
			$this->error('Refused: this writes demo data and never runs on production.');
			return self::FAILURE;
		}

		$candidate = $this->candidate();
		if (!$candidate) {
			$this->error('No candidate found. Pass a candidate kode, or start an offering for one and run this again.');
			return self::FAILURE;
		}

		$template = (string) $this->option('template');
		foreach (['mst_template_gaji' => $template, 'mst_bpjs_tk' => (string) $this->option('bpjs-tk'), 'mst_bpjs_kes' => (string) $this->option('bpjs-kes')] as $master => $kode) {
			if (!PayrollRates::knows($master, $kode)) {
				$this->error("Payroll has no $kode in $master. This API never writes to payroll_2026; pick another with --template, --bpjs-tk or --bpjs-kes.");
				return self::FAILURE;
			}
		}

		// the effective date: the join date of the candidate's latest letter version, else in 30 days (the rates depend on it)
		$letter = $candidate->offerings()->orderByDesc('id')->first()?->latestProposal();
		$date = $letter?->tanggal_bergabung?->format('Y-m-d') ?? now(resolve('app_timezone'))->addDays(30)->toDateString();
		$next = (int) TrnCnbProposalModel::query()->where('kode_candidate', $candidate->kode)->max('versi') + 1;
		$taxStatus = $candidate->cnb?->kode_tipe_ptkp ?? 'TK/0';

		$input = [
			'tanggal_berlaku' => $date, 'kode_template_gaji' => $template, 'kode_bpjs_tk' => (string) $this->option('bpjs-tk'),
			'kode_bpjs_kes' => (string) $this->option('bpjs-kes'), 'kode_tipe_ptkp' => $taxStatus,
			'lines' => array_map(fn(array $l): array => [
				'kode_komponen_gaji' => $l[0], 'sisi' => $l[1], 'jumlah' => $l[2], 'basis' => $l[3], 'periode' => $l[4], 'peran' => $l[5],
			], self::LINES),
			'benefits' => [[
				'nama' => 'Demo benefit', 'cnb_isian' => 'teks', 'nilai_current' => ['keterangan' => 'Demo: sesuai kebijakan perusahaan lama'],
				'nilai_proposal' => ['keterangan' => 'Demo: Rp 25 juta / tahun'], 'keterangan' => null,
			]],
		];

		$this->line("Candidate {$candidate->kode}: a new C&B proposal version $next, effective $date, tax status $taxStatus");
		$this->line("Template $template, BPJS TK {$input['kode_bpjs_tk']}, BPJS Kes {$input['kode_bpjs_kes']}");
		$this->line('Lines: ' . implode(', ', array_map(fn(array $l): string => "{$l[1]} {$l[0]} " . number_format($l[2]), self::LINES)));

		if ($this->option('pretend')) {
			$this->info('--pretend: nothing was written.');
			return self::SUCCESS;
		}
		if (!$this->option('force') && !$this->confirm('Write this demo version to the database above?')) {
			$this->line('Cancelled.');
			return self::SUCCESS;
		}

		$proposal = CnbProposalSheet::store($candidate->kode, $input, null);
		$missing = $proposal->hasil['missing'] ?? [];
		if ($missing) {
			$this->error("Version {$proposal->versi} saved, but it could not be calculated: " . implode(', ', $missing));
			return self::FAILURE;
		}

		$hasil = $proposal->hasil;
		$this->info("Demo version {$proposal->versi} written and calculated.");
		$this->line('PROPOSAL JHT ' . number_format($hasil['proposal']['bpjs']['jht']['jumlah']) . ', JP ' . number_format($hasil['proposal']['bpjs']['jp']['jumlah'])
			. ', Kes ' . number_format($hasil['proposal']['bpjs']['kes']['jumlah']) . ', nett per year ' . number_format($hasil['proposal']['total']['nett_tahunan']));
		$this->line("Try: GET /api/candidates/{$candidate->kode}/cnb-proposals/{$proposal->versi}   or   .../latest");

		return self::SUCCESS;
	}
}
