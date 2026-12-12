# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## What this is

Laravel 10 / PHP 8.2 JSON API behind the Employee Self Service mobile app (leave, business trips, medical claims, attendance, approvals, push notifications, team views, IDP and talent development).

It works alongside sibling repos, usually checked out next to this one:

- `api-hris`: web admin API. It shares the Dinas code and holds the Dinas design spec.
- `api-users-new`: owns the access keys and who holds them.
- `mobile_employee_self_service`: the mobile client.

Domain terms in code and docs: `dinas` business trip, `cuti` leave, `izin` permit, `saldo` balance, `NIK` employee id, `atasan` / `superior` manager, `OM` Office Management, `PTK` talent request.

## Commands

```bash
php artisan serve                                   # routes in routes/api.php are served under /api
php artisan route:list --path=dinas_request

php artisan test --testsuite=Unit
php artisan test --filter=CheckAccessTest           # one class
php artisan test --filter=test_some_method_name     # one test
php artisan test tests/Feature/ApiLocaleTest.php    # one file

```

With Laravel Herd on Windows, `php` and `composer` are `.bat` shims: they work from PowerShell but not from Git Bash.

- **Dependencies:** `vendor/` is committed, so Composer changes also show up as `vendor/` diffs.

### Tests use the real configured database

`phpunit.xml` has no database override, so tests connect to whatever `.env` points at. The local `.env` currently points at a shared remote MySQL host, not localhost.

- `ApprovalEmailTest`, `DinasBookingRoundTest` and `DinasTransactionTest` read existing rows and wrap their writes in transactions they roll back. Any new database test must do the same on every connection it writes to.
- Never add `RefreshDatabase`. Never run `migrate`, `migrate:fresh`, `db:wipe` or `db:seed` against this database.

## Responses end the PHP process

`BaseController::jsonTrue()` and `jsonFalse()` call `exit()`, and so does the exception handler's `error_handler`. Most of the codebase's non-obvious behaviour follows from this:

- Code after `jsonTrue()` or `jsonFalse()` never runs, so send notifications before responding.
- Never call `jsonFalse()` inside a transaction. In Dinas code, throw `App\Services\DinasRefusal`; `DinasRequestController::in_transaction()` rolls back and answers with its message.
- Middleware code after `$next()` does not run for these responses, which is why `exit()` sets its own headers.
- An in-process feature test that reaches one of these calls kills PHPUnit with exit code 0 and no summary. **No `Tests: N passed` line means the run did not pass.** Existing tests either override `jsonFalse` in an anonymous controller subclass or go through a loopback server (`tests/Fixtures/`, `ApiLocalizationHttpTest`).

`jsonTrue()` encrypts the body (AES-256-CBC with `APP_SALT`) unless the `User-Agent` contains `postman` or the payload has `is_encrypt => false`. `jsonFalse()` never encrypts. Response shapes vary by endpoint, so do not assume one envelope.

## Request flow

```
SetApiLocale (global) -> api group -> corsAuth -> captureUA -> validateBearerToken -> access -> controller
```

- **Authentication:** `ValidateBearerToken` takes `Bearer <id>|<encrypted token>`, checks it against the `personal_access_tokens` row named `ess_mobile`, and puts the caller's NIK on the request. This repo has no login route. Take the caller's identity from the token (`getNik()` or the request attribute), never from the request body.
- **Authorization:** `CheckAccess` looks up `"<METHOD> <uri>"` in `config/access_routes.php`. A route missing from the map is refused, and the mode comes from `ACCESS_CHECK` (`off`, `log` or `enforce`). Controllers also do their own checks, such as `can_see_employee`. See `docs/access-check.md`.
- **Public routes:** `/approval/{token}` in `routes/web.php` is unauthenticated, and the emailed token is the proof of identity.

### Adding an API route

1. Add it to `routes/api.php` inside the authenticated group. The file declares the `App\Http\Controllers` namespace, so controllers need no imports.
2. Add it to `config/access_routes.php`. `CheckAccessTest` fails if a token route is unmapped, or if a map entry has no route. New keys must also exist in the catalog in api-users-new (see `docs/sql/2026-10-28-seed-ess-mobile-keys.sql`).
3. Add messages to both `lang/en` and `lang/id`. `TranslationCatalogTest` requires matching keys and placeholders.

## Databases

One MySQL server holds several databases, with `DB_PREFIX` prepended to each name.

- The default connection's name comes from `env('DB_HR_MASTER_DATABASE')`, so that value must match a connection key in `config/database.php` (currently `hr_master_2026`). Those keys carry the year.
- Models without `$connection` use the default. Dinas and other models set `protected $connection = 'ess_transaction'`.
- Transactions are per connection. `DB::beginTransaction()` does not cover `ess_transaction`, and nothing can be atomic across the two. `ApprovalLinkService` shows the pattern: claim the token first, then run the trip transaction.
- Raw cross-database SQL uses the qualified names from `ParentModel` (`$this->hr_mst`, `$this->ess_trn` and so on, which include the prefix and trailing dot) rather than hard-coded names.

**Schema changes do not use migrations.** `database/migrations` holds only old generated files from February 2024. Changes are hand-written SQL in `docs/sql/`, which the owner reviews and runs.

## Code layout

Most business logic lives in large controllers that extend `BaseController` (responses, encryption, file helpers, ID generation, superior-chain checks). Newer flows put logic in `app/Services`.

- **Approvals:** the `GeneralController` inbox and `trn_approved` / `trn_rejected` handle several request types through a `type` input.
- **Dinas, current flow (`trn_dinas_new`):**
  - `DinasRequestController` has subclasses `...EditController`, `...ApprovalController` and `...LifecycleController`, with rules and booking in `Dinas*Service`.
  - The manager's approval is final as of 2026-11-03. The section "Persetujuan final atasan" at the top of `docs/api/dinas.md` supersedes any OM approval step described further down.
  - The full design is in `api-hris/docs/superpowers/specs/2026-10-31-dinas-flow-baru-design.md`.
- **Dinas, legacy:** `DinasController` and `trn_dinas` are still readable, but their create endpoints are closed.
- **Files shared with api-hris:** a `// Keep in sync with api-hris/...` header marks a hand-copied file (37 Dinas models and services). Make the same change in both repos.
- **Notifications:** `TransactionNotificationService` (texts and recipients) calls `NotificationService` (inbox), which calls `PushNotificationService` (FCM). Use `NotificationService` as the entry point for anything new. These services and email sending must never break the request that triggered them.
- **Approval email:** `ApprovalEmailService` sends after commit, and `ApprovalLinkController` with `ApprovalLinkService` handle the link. Mail is sent synchronously. Design: `docs/superpowers/specs/2026-11-03-approval-request-email-design.md`.
- **Door attendance:** the scheduled `door:sync` command polls ZKBioSecurity when `ESS_DOOR_SYNC_ENABLED` is true. See `docs/door-attendance.md` and `docs/lateness-and-shift.md`.
- **Localization:** `Accept-Language` picks `id` or `en` for API messages, with `id` as the fallback. Email and push content is not localized. Never branch on translated text. See `docs/api/message-localization.md`.

## Docs

- `docs/README.md`: index of the whole folder. Start there.
- `docs/api/`: endpoint contracts per module, some with Postman collections.
- `docs/superpowers/`: design specs, and the few plans that still have open work.
- `docs/sql/`: hand-written schema scripts. Do not delete old ones; see `docs/sql/README.md`.
- Handover notes, finished plans and test-run evidence are deleted once delivered. Read them from git history if needed. The Dinas target-access contract lives in `api-hris/docs/dinas-target-access.md`.

# Audit trail

Every POST/PUT/PATCH/DELETE (plus API exports and login) is logged automatically by `app/Audit` into
`hr_access.trn_audit_trail`, shown in HRIS web under User Access > Audit Trail (HRIS Super Admin only).

- A new endpoint needs nothing: the actor comes from the token, modul/aksi from the URL or access key.
- The row is saved after the response is sent and every error is caught: the audit never changes a response.
  `AUDIT_TRAIL=off` in `.env` turns it off.
- Keep `app/Audit/*` identical to the other APIs; per-API settings are in `config/audit.php`.
- Only a new kind of token (not from api-users-new, api-recruitment-login or api-psikotes) needs a resolver in
  `app/Audit/AuditActor.php`. Routes that must not be logged go in `config('audit.except')`.
- Full description: api-hris `docs/audit-trail.md`.

## Keputusan production lokal vs publik (11-12-2026, wajib dibaca)

Web HRIS = lokal (kantor); mobile ESS, web-career, web psikotes = publik. **API untuk aplikasi publik dibuat di API aplikasinya sendiri** (mobile ESS → api-employee-self-service, web-career → api-portal-recruitment + api-recruitment-login, psikotes → api-psikotes), bukan di hris-backend. hris-backend hanya menyediakan data HRIS umum lewat API v1 (`/hris-api/v1`); logika khusus aplikasi ada di sini. Data HRIS diambil dari API HRIS v1 saat dibutuhkan, tanpa salinan dan tanpa cache (opsi 2, keputusan 12-12-2026: koneksi `hrisv1`, `app/Hris/HrisLive`), **tidak pernah** dari database HRIS / database lama. Jaringan: hanya API HRIS yang dibuka ke IP server publik (pilihan 1). Detail: `hris-backend/CLAUDE.md` bagian 1.
