<?php

namespace App\Support;

/**
 * The inbox in English (U-22, 19-12-2026). TransactionNotificationService and DoorAttendanceService write their texts in
 * Indonesian, once, for every reader; GET /notification turns them into English when the app runs in English. Only those known
 * sentences are translated: any other text (a broadcast, a text that is already English) is returned as it is. The push on the
 * phone stays as written, the server does not know the reader's language there. Change a text there = change its pattern here.
 */
class NotificationEnglish
{
	const LABELS = [
		'cuti' => 'leave', 'izin' => 'permission', 'dinas' => 'business trip', 'medical' => 'medical claim',
		'kehadiran' => 'attendance', 'transport' => 'transport', 'akomodasi' => 'hotel',
	];

	const MONTHS = ['Mei' => 'May', 'Agu' => 'Aug', 'Okt' => 'Oct', 'Des' => 'Dec'];

	/** title after the label, e.g. "Cuti Disetujui" */
	const DECIDED = [
		'Disetujui' => 'Approved', 'Disetujui Atasan' => 'Approved by Superior', 'Disetujui Otomatis' => 'Approved Automatically',
		'Ditolak' => 'Rejected', 'Dikoreksi' => 'Corrected', 'Dikonfirmasi' => 'Confirmed',
		'Pembatalan Disetujui' => 'Cancellation Approved', 'Pembatalan Ditolak' => 'Cancellation Rejected',
	];

	/** title before the label, e.g. "Pengajuan Cuti" */
	const ASKED = [
		'Pengajuan' => 'Request', 'Pembatalan' => 'Canceled', 'Permintaan Pembatalan' => 'Cancellation Request', 'Perubahan' => 'Changed',
	];

	const DID = ['mengajukan' => 'requested', 'membatalkan' => 'canceled', 'meminta pembatalan' => 'asked to cancel', 'mengubah' => 'changed'];

	const WAS = [
		'disetujui otomatis (golden ticket)' => 'was approved automatically (golden ticket)',
		'tetap berlaku, pembatalan ditolak' => 'stays valid, the cancellation was rejected',
		'disetujui' => 'was approved', 'ditolak' => 'was rejected', 'dikoreksi' => 'was corrected',
		'dikonfirmasi' => 'was confirmed', 'dibatalkan' => 'was canceled',
	];

	public static function title(string $text): string
	{
		if (!self::english()) return $text;
		$label = self::any(array_map('ucfirst', array_keys(self::LABELS)));

		if ($text === 'Check-in tercatat') return 'Check-in recorded';
		if (preg_match("/^Approval ($label) Potong Gaji$/u", $text, $m)) return 'Unpaid ' . self::label($m[1], true) . ' Approval';
		if (preg_match('/^(' . self::any(array_keys(self::ASKED)) . ") ($label)$/u", $text, $m)) return self::label($m[2], true) . ' ' . self::ASKED[$m[1]];
		if (preg_match("/^($label) (" . self::any(array_keys(self::DECIDED)) . ')$/u', $text, $m)) return self::label($m[1], true) . ' ' . self::DECIDED[$m[2]];

		return $text;
	}

	public static function subtitle(string $text): string
	{
		if (!self::english()) return $text;
		$label = self::any(array_keys(self::LABELS));
		$dates = '(?: ((?:\d+ hari, )?\d.*?\d{4}))?';

		if (preg_match('/^Absen masuk Anda tercatat pukul (\d{2}:\d{2})$/u', $text, $m)) return "Your check-in was recorded at $m[1]";

		if (preg_match("/^Pengajuan ($label)$dates (" . self::any(array_keys(self::WAS)) . ')(?: oleh (.+?))?(?:, (menunggu approval|dibayar|total menjadi) (.+))?$/u', $text, $m)) {
			$tail = match ($m[5] ?? '') {
				'menunggu approval' => ', waiting for ' . ($m[6] === 'potong gaji' ? 'unpaid leave' : $m[6]) . ' approval',
				'dibayar' => ', paid ' . str_replace(' dari ', ' of ', $m[6]),
				'total menjadi' => ", the total is now $m[6]",
				default => '',
			};
			return 'Your ' . self::label($m[1]) . ' request' . self::dates($m[2]) . ' ' . self::WAS[$m[3]] . (($m[4] ?? '') !== '' ? " by $m[4]" : '') . $tail;
		}

		if (preg_match('/^(.+?) (' . self::any(array_keys(self::DID)) . ") ($label)$dates(, perlu approval ulang|, perlu approval|, sudah disetujui atasan)?$/u", $text, $m)) {
			$tail = match ($m[5] ?? '') {
				', perlu approval ulang' => ', your approval is needed again',
				', perlu approval' => ', your approval is needed',
				', sudah disetujui atasan' => ', approved by the superior',
				default => '',
			};
			return "$m[1] " . self::DID[$m[2]] . ' ' . self::label($m[3]) . self::dates($m[4] ?? '') . $tail;
		}

		return $text;
	}

	public static function description(?string $text): ?string
	{
		return self::english() && $text !== null && str_starts_with($text, 'Alasan: ') ? 'Reason: ' . substr($text, 8) : $text;
	}

	private static function english(): bool
	{
		return app()->getLocale() === 'en';
	}

	private static function label(string $indonesian, bool $title = false): string
	{
		$label = self::LABELS[mb_strtolower($indonesian)];
		return $title ? ucwords($label) : $label;
	}

	private static function dates(string $dates): string
	{
		return $dates === '' ? '' : ' ' . strtr($dates, self::MONTHS + [' hari,' => ' days,']);
	}

	/** Alternatives of a pattern, longest first so "disetujui otomatis" wins from "disetujui". */
	private static function any(array $words): string
	{
		usort($words, fn($a, $b) => strlen($b) <=> strlen($a));
		return implode('|', array_map(fn($w) => preg_quote($w, '/'), $words));
	}
}
