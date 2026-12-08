# api-recruitment-login

Candidate login for First Resources' recruitment portal (**Portal 2**). Laravel 10, PHP 8.2+.

- **Portal 1** (applying) needs no login: `POST {api-portal-recruitment}/api/apply`.
- **Portal 2** (the candidate's recruitment pages) lives in `api-portal-recruitment` under `/api/portal/...` and
  accepts the token issued here.
- **Portal 3** (HR) logs in through `api-users-new`, not here.

HR creates the account in `api-portal-recruitment` (`POST /candidates/{kode}/account`, "Generate"): the username is
the candidate's email and the password is generated and emailed. The candidate logs in here and must change it.
Design: `api-portal-recruitment/docs/superpowers/specs/2026-10-19-candidate-login-design.md`.

## Endpoints (`/api/candidate`)

| | | |
|---|---|---|
| `POST /login {email, password}` | public | `{token: "id\|token", expires_at, must_change_password, candidate}`. 401 with one message for every failure; 429 after 5 failed attempts per email for 15 minutes |
| `POST /change-password {old_password, new_password, new_password_confirmation}` | token | at least 8 characters, letters and digits; ends the other sessions |
| `POST /logout` | token | ends this session |
| `GET /me` | token | the account and the current candidate |
| `POST /forgot-password {email}` | public | always the same 200 answer; emails a one-time link (60 minutes) to `CANDIDATE_RESET_URL?token=id\|token` for an account that can still log in; at most 3 per email per 15 minutes |
| `POST /reset-password {token, new_password, new_password_confirmation}` | public | 400 for a wrong, used or expired link; sets the password (no longer temporary) and ends every session |

Request and response bodies are encrypted like the other projects (`Decrypt`, `BaseController::jsonTrue`) unless the
`User-Agent` contains `postman`.

## Tables (`talent_recruitment`)

Migration: `database/migrations/2026_10_19_000001_create_candidate_account_tables.php`.
- `trn_candidate_account`: one per email; `kode_candidate` = the current candidate; password encrypted with
  `CANDIDATE_PASSWORD_KEY`; `is_password_temporary`; `expired_at` (Generate/Extend = now + 14 days); `delete_at`
  (set by `api-portal-recruitment` 7 days after the candidate fails or withdraws).
- `trn_candidate_password_reset` (migration `2026_10_21_000001_create_trn_candidate_password_reset.php`): forgot-password
  links; the email holds `id|token`, only `sha256(token)` is stored; `used_at` makes a link work once.
- `trn_candidate_personal_access_token`: the client holds `id|token`; only `sha256(token)` is stored, so
  `api-portal-recruitment` checks tokens without a shared key. A token lasts 24 hours or until the account expires.

## Keys (`.env`)

| key | shared with `api-portal-recruitment`? | why |
|---|---|---|
| `APP_KEY` | **no**, this project's own | Laravel's own encryption |
| `APP_SALT` | **yes** | request/response encryption of the Portal 2 front end |
| `CANDIDATE_PASSWORD_KEY` | **yes** | the portal encrypts the passwords HR generates, this service decrypts them at login |
| `CANDIDATE_RESET_URL` | no | the career site's reset page the forgot-password email links to (default `http://localhost:3000/portal/reset-password`) |

The rest of `.env` (database server, prefix, database names) is the same as `api-portal-recruitment`.

## Scheduler

`candidate-accounts:purge` runs daily at 01:00 (`app/Console/Kernel.php`): it deletes accounts past `delete_at`, with
their tokens, and removes expired tokens. The server needs the usual cron line:
`* * * * * cd /path/to/api-recruitment-login && php artisan schedule:run >> /dev/null 2>&1`.

## Run locally

`php artisan serve --port=8124`. The end-to-end suites in `api-portal-recruitment/tests/e2e` expect it there.

## Rules

- Never run migrations against the shared dummy database without a dry run: `php artisan migrate --pretend --path=...`,
  then `php artisan migrate --path=...`.
- `db:wipe`, `migrate:fresh`, `migrate:refresh` and `migrate:reset` refuse to run on MySQL (`AppServiceProvider`).
- The migration has cross-database foreign keys (to `hr_master_2026.mst_biodata`), like `api-portal-recruitment`, so
  the PHPUnit/SQLite suite can't run it; test end to end instead.
