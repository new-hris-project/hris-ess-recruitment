<?php

return [
	// Buttons shown in ESS emails; a button is left out when its URL is empty.
	'hris_web_url' => env('HRIS_WEB_URL', 'https://example.invalid/#/login'),
	'mobile_url' => env('ESS_MOBILE_URL'),

	// Approve / Reject links in approval request emails (App\Services\ApprovalEmailService): public base URL of this app (the
	// link is {base}/approval/{token}, a web route, so it is NOT under /api; the default is APP_URL without a trailing /api) and
	// how long a link works. Set ESS_APPROVAL_LINK_BASE explicitly in every environment.
	'approval_link_base' => env('ESS_APPROVAL_LINK_BASE', preg_replace('#/api/?$#', '', (string) env('APP_URL'))),
	'approval_link_ttl_hours' => (int) env('ESS_APPROVAL_LINK_TTL_HOURS', 72),

	// Daily push to approvers with requests waiting (App\Services\ApprovalReminderService, command reminders:pending-approvals,
	// 01:00). On by default; set ESS_APPROVAL_REMINDER_ENABLED=false to stop it without a deploy.
	'approval_reminder' => [
		'enabled' => filter_var(env('ESS_APPROVAL_REMINDER_ENABLED', true), FILTER_VALIDATE_BOOLEAN),
		// The same reminder by email next to the push. Its own switch: ESS_APPROVAL_REMINDER_EMAIL_ENABLED=false stops only the email.
		'email_enabled' => filter_var(env('ESS_APPROVAL_REMINDER_EMAIL_ENABLED', true), FILTER_VALIDATE_BOOLEAN),
	],

	// Door attendance sync from ZKBioSecurity (polled by a scheduled command). Off by default.
	'door' => [
		'enabled' => env('ESS_DOOR_SYNC_ENABLED', false),
		'base_url' => env('ZK_BASE_URL', 'http://192.0.2.10:8098'),
		'token' => env('ZK_TOKEN'),
		'lookback_minutes' => 10,
		// An error is logged when no run has fully succeeded for this long (door API down, token expired, ...).
		'stale_minutes' => 15,
		// The first check-in push is skipped for a scan older than this, so a catch-up after downtime does not announce old scans.
		'push_max_age_minutes' => 15,

		// Direction is read from the device name in ZKBioSecurity (GET /api/device/accList).
		// 'in' = outside reader (entering), 'out' = inside reader (leaving).
		// Case-sensitive on purpose so "Pintu"/"Finance" don't match; names matching neither are ignored.
		// e.g. Agronomy-IN, PintuKacaIn-Lt10PKU, Receptionist-InBPN / Pantry-Out, PintuKayuOut-Lt1-PKU.
		'in_pattern' => '/(In|IN)(?![a-z])/',
		'out_pattern' => '/(Out|OUT)(?![a-z])/',
	],
];
