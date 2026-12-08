# End-to-end suites

Scripts that walk candidates through the whole recruitment flow over HTTP and check every answer. They are not
PHPUnit tests: they need a running API and the real databases.

**They write to whatever database the API points at** (the shared dummy server), and leave candidates, applicants,
talent pool rows, reasons and uploaded files behind on every run. Each suite creates new candidates, so runs don't
collide.

## Run

1. Start the API with emails written to the log instead of sent (the suites generate Portal 2 accounts for
   `@example.com` addresses): in PowerShell, `$env:MAIL_MAILER='log'; php artisan serve --port=8123 --no-reload`.
   Without `--no-reload`, serve drops the variable and real emails go out.
   Start the candidate login service too, from `../api-recruitment-login`: `php artisan serve --port=8124`.
   Every suite logs its candidates in through it (`portalLogin()` in `bootstrap.php`).
   Start each server **once**: on Windows a second `artisan serve` on the same port starts without an error, and when the first
   one stops the port is dead for a few seconds until the second takes over. A suite running then fails at random (seen
   2026-10-25: suite 01 lost Sari's account generation, 3 checks). Check with
   `Get-NetTCPConnection -LocalPort 8123,8124 -State Listen` (one process per port).
2. Log in through `api-users-new` and save the whole JSON response to a file outside the repo, e.g. `login.json`:
   `POST {api-users-new}/api/login {"nik": "...", "password": "...", "app_name": "hris_web", "notification_id": ""}`.
   The suites read `remember_token` from it. Never commit this file.
3. Run a suite: `php tests/e2e/04_offering.php login.json`. It prints PASS/FAIL per check and
   `RESULT: n passed, m failed`, and exits 1 when anything failed.

**Suite 30 (the email queue)** also needs two servers that queue emails, each in its own PowerShell window, besides 8123 and 8124
(the other suites keep running on `sync`, as `.env` has it):

```powershell
# 8126: the queue, emails to the log
$env:QUEUE_CONNECTION='database'; $env:DB_QUEUE='e2e'; $env:MAIL_MAILER='log'; $env:CRON_KEY='e2e-cron-key'; php artisan serve --port=8126 --no-reload
# 8127: the queue, a mailer that cannot connect
$env:QUEUE_CONNECTION='database'; $env:DB_QUEUE='e2e-fail'; $env:MAIL_MAILER='smtp'; $env:MAIL_HOST='127.0.0.1'; $env:MAIL_PORT='1'; php artisan serve --port=8127 --no-reload
```

Each server uses its own queue name (`DB_QUEUE`), so none sends another's jobs (the `jobs` table is on the shared dummy DB).
`php artisan serve` has no `fastcgi_finish_request`, so there the answer waits for the send; the suite only checks the outcome.

**Since the recruitment templates (2026-10-22).** The dummy data was reset that day (`php artisan recruitment:reset-dummy`): every
candidate, applicant, PTK (`PTK2026100001`–`06` included), vacancy, talent pool row and uploaded file is gone, and a general
template `RTP001` "Umum" is linked. `pick($name, $steps)` in `bootstrap.php` now files its own PTK: an E2E template with the steps
in stage 1 (parallel) and onboarding in stage 2, linked to slot 77 from today, a PTK filed on slot 77 and approved with SQL (needs
`fixtures/ptk_approvers.sql` and `fixtures/approval_chain.sql`). So "every step passed" now waits at onboarding instead of
`completed`. Run with `E2E_HR_NIK` set to the NIK in `login.json` (e.g. `$env:E2E_HR_NIK='9900000002'`), or the technical tests
answer 403.

Rewritten and passing on 2026-10-22: 01, 02, 03, 04, 13, 14, 23, 24. **Not refreshed yet** (they still pick with the old step list,
expect the old `tahap` values, or read the deleted fixture PTKs / `CAND2026100005`): 05–12 and 15–22. Refresh one when you need it.

| suite | covers | checks (last run) |
|---|---|---|
| `01_steps_technical_test.php` | step list from the template (`tahapan` refused, `PUT /steps` gone), interview pass with the application form confirmed, technical test, withdraw, release (waits ~20 s for a deadline) | 69 |
| `02_mcu.php` | MCU, second opinions, corrections, reopen rules (waits ~20 s for a test deadline) | 89 |
| `03_document_administration.php` | master, uploads, stale-review guard; the administration form (on screening) following the requests: confirmed, not_started again, rejected without failing the candidate; withdraw | 103 |
| `04_offering.php` | C&B form, versions, VP HR, late negotiation, signed letter, bad endings | 130 |
| `37_cnb_proposal_calc.php` | the C&B proposal versions (spec `2026-11-12-cnb-proposal-versions-design.md`): prefill, empty history, options, the checks on the body, the stateless calculate (nothing saved) with the BPJS / TER figures and the sheet, saving (half done keeps the inputs, a full body is calculated and stored), the stored reads, submit locking a version (`PUT` 409), the offer letter submit guard (`cnb` missing, `409`, the link), duplicate into version 2, the history. Writes nothing to `payroll_2026`. Needs the migrations `2026_11_12_000002` and `_000003`, the access keys `hris_web.recruitment.recruitment_cnb_proposal.*` on the login, the API started with `USERS_API_URL` (and `INTERNAL_API_KEY`): start it with PHP's built-in server from `public/` (`php -S 127.0.0.1:8123 <vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php>`), because `artisan serve` does not pass shell variables on | 68 |
| `40_onboarding_bulk_pkwtt.php` | `GET /onboardings`, Accept on the join date (`join_date_not_reached`, `ptk_already_has_posted`, `can_accept`), the bulk PKWTT (generated number, PTK closes, HRIS step failing keeps the letter and the PTK, PKWT / draft / unknown id skipped, a re-run skips what is done, over the cap 422, not the recruiter), cancel refused after the HRIS send (spec `2026-11-21-onboarding-bulk-pkwtt-design.md`). Since 2026-11-22 the letter needs a basic salary (`letter_incomplete`), so the suite seeds an offer with SQL (`e2eSeedOffer()`), and it gives the login a recruiter slot for the run when it has none (`e2eEnsureRecruiterSlot()`). `PKWTT_NOTICE_DAYS` is 30 by default. No migration; not run since | ~36 |
| `41_pkwtt_letter_content.php` | what the PKWTT letter says, for the template "PKWTT - Trainee to Permanent": 422 `gaji_pokok` (typed terms, empty salary), then `kompensasi` («BS», «TP»), `pemberitahuan_resign` (days + words), `alamat_ktp` vs `alamat`, `jabatan` / `grade` apart, the join date, the superior, «Tempat», the signer = the current holder of the VP HR slot looked up by position `JD003001` in the DB; a PKWT has no notice clause and a null TP. The notice days default to 30 (set `E2E_NOTICE_DAYS` if the server has another number). No migration; offers made with SQL; not run yet | ~20 |
| `39_candidate_database.php` | the Candidate Database (spec `2026-11-21-candidate-database-design.md`): one row per person (shortlisted applicant, saved to the pool, picked candidate with detail / family / job experience, a manual pool person), stage, source type, the flat fields, the CV path, nested parts only on the detail endpoint, `last_updated` moving when only a family row changes, search (name, phone, KTP), source / education / date filters, sort, paging, 400/422 on bad filters, 404. Read only, no migration; not run yet | ~48 |
| `05_candidate_login.php` | Generate, login, forced password change, sessions, Extend, expiry, one account per email, deletion countdown, purge, lockout | 73 |
| `06_master_lab.php` | lab master (seed, generated codes, inactive labs), MCUs by lab, paginated + dropdown lists of lab, alasan, interview kriteria | 55 |
| `07_interview_template.php` | slot dropdown, interview templates and the default, pre-filled interviewers, reschedule copies, deleting criteria in templates | 56 |
| `08_position_location_dropdowns.php` | position, location, employee, PTK, superiors (approval) and interviewer, vacant-slot and kind-of-hire dropdowns (read-only, writes nothing; the superiors need `fixtures/approval_chain.sql`; the vacant-slot check expects slot 25 (budget 2) full, slots 22 and 1 empty) | 56 |
| `09_talent_request_vacancy.php` | PTK list/detail with the derived status and counts, companies, recruiter assignment, posting (the posting date; the kind of hire is read from the PTK and cannot be set on the vacancy) and editing a vacancy, the vacancy list, a PTK cancelled in ESS after posting, MHS shown as Magang, 403 for a non-holder of the Talent Management Manager slot (needs the migrations `2026_10_20_000007_add_form_fields_to_trn_talent_request` and `2026_10_20_000008_move_kode_tipe_karyawan_to_trn_talent_request` and `fixtures/talent_management_manager.sql`) | 71 |
| `17_hris_transfer.php` | transfer of a posted onboarding to the dummy HRIS: the 409/404/422 checks, the profile filled by HR, HRIS accepting the draft, `dilewati`, the status read, a second transfer, then the draft is cancelled in HRIS again (needs the migration `..._000009`, `HRIS_API_URL`, `fixtures/approval_chain.sql`; creates a draft on the shared HRIS server) | 22 |
| `18_public_jobs.php` | the public vacancies of the career site, `GET /jobs` and `GET /jobs/{jobId}` without a token: plain JSON for a browser, only the public keys, confidential / not-advertised / closed / cancelled ones left out of the list, closed and cancelled still readable by job id, 404s; seeds its own PTKs and vacancies with SQL and closes the open one again at the end (needs the migration `..._000007_add_form_fields_to_trn_talent_request` and `fixtures/approval_chain.sql`; the token in `login.json` is not used) | 17 |
| `19_apply_profile.php` | the public application with the whole Candidate Profile Form: `GET /provinsi`, `GET /source-info` and the required `kode_sumber_kandidat` (needs the migration `..._000003_add_portal_flag_to_mst_sumber_kandidat` too), the rules of the new `POST /apply` fields (birth date 17–65, last education enum, position required unless fresh graduate) and what is stored (needs the migration `..._000010_add_profile_fields_to_trn_applied_candidate`; the token in `login.json` is not used) | 20 |
| `20_ptk_create.php` | filing a PTK: `GET /talent-requests/prefill` (texts from `mst_posisi_detail`, nulls for a position without text, replacement by NIK), `POST /talent-requests` (400 rules, full slot / no approvers / pending PTK, approvers snapshot, texts stored as edited, headcount fixed at 1, languages optional, replacement slot from the person leaving, no replacement details on a new position) and the new fields on the detail; cancels its pending PTKs with SQL so it can run again (needs `fixtures/ptk_approvers.sql` and `fixtures/approval_chain.sql`; writes PTKs to the shared dummy server; the fixture needs NIKs that also exist in `hr_master_2024`) | 47 |
| `21_ptk_flags.php` | `PATCH /talent-requests/{kode}/flags`: 400/404, 403 for anyone but the Talent Management Manager (ends the login's slot-17 assignment for a moment, like suite 09), the correction, one history row per changed field, no row when nothing changes, `updated_by`, 409 for a cancelled PTK and a posted vacancy (needs the migration `..._000002_create_trn_talent_request_history`, `fixtures/approval_chain.sql`, `fixtures/talent_management_manager.sql`; inserts and posts PTKs on the shared dummy server) | 29 |
| `22_candidate_source_and_stage_time.php` | `sumber` (career_portal) and `tahap_at` on the candidate detail and list: set on pick, moved forward when the stage changes, left alone when it does not (needs the migration `..._000003_add_sumber_and_tahap_at_to_trn_candidate`; picks a candidate on the shared dummy server). Suite 21 also covers `can_edit_flags`, `recruiter.assigned_*` and `GET …/history` (needs `..._000004_add_assignment_to_trn_job_vacancy`) | 9 |
| `23_recruitment_template.php` | recruitment process templates: the rules (onboarding last and alone, a form once, no document-administration step, stages compacted), generated kodes (RTP/RTS/RTF/RTL), slot links by `tanggal_efektif` (no past date, one per slot and date, the general fallback, a future link not applied yet, only a future link can be cancelled), the slot picker, the preview, a PTK getting and keeping its template, the frozen template, duplicate, delete rules (needs the migration `2026_10_22_000001_create_recruitment_template`, `fixtures/ptk_approvers.sql` and `fixtures/approval_chain.sql`; files a PTK on slot 77 and links slots 1, 77 and the general template; removes its links and cancels its PTK at the end; the "no general template" checks are skipped when one is already linked). Since this migration, `POST /talent-requests` answers 422 until a template applies to the slot, so suite 20 needs a general template linked | 65 (59 when a general template is already linked) |
| `24_candidate_process.php` | the candidate's process from the template: the pick copies it (`tahapan` refused), the stage gate (`409 {missing}`) on interview, psychotest, documents, offering, onboarding, MCU not in the process, screening needing its forms confirmed, HR's form review (stale guard, reject with catatan, confirm, the queue), Portal 2's view (later forms hidden) and resubmit, the application form rejected and unlocked, the interview + psychotest stage in parallel, the administration form through the document review, the C&B form confirmed before a proposal, a failed screening, the PTK closing on Posting (history rows, applying refused) (needs the migrations `2026_10_22_000001` and `..._000002`, `fixtures/ptk_approvers.sql`, `fixtures/approval_chain.sql` and the candidate login service on 8124; files and approves two PTKs on slot 77 with SQL, cancels them and removes its slot links at the end; also the `data.reason` of the submit 409s) | 99 |
| `25_portal_candidate_endpoints.php` | the five Portal 2 endpoints web-career reads: `/portal/status` (keys, lowongan, steps with urutan, stages, safe interview fields, mode), `/portal/notifications` (whitelist, newest first), `/portal/masters` and `/masters/{kota\|institusi}` (search, limit cap, kode), the MCU letter for the candidate (`has_letter`, 404 before issue / cancelled / another candidate), `POST /portal/withdraw` (400, 409, timeline note by the candidate, deletion countdown) `POST /portal/submit` without the form in the process (`reason: not_in_process`) (marks an MCU letter as issued with SQL; needs the login service on 8124) | 44 |
| `28_e2e_backend_fixes.php` | the fixes from the web-hris / web-career e2e logs: `POST /apply` limited to 5 an hour per email (refused requests count, case ignored, `429` with `Retry-After`; the 30-a-minute IP limit is not driven), the offer suggestion's position from the PTK slot, company from the posted vacancy (null before it: slot 77's location has 16 companies), employee type and duration from the PTK, a generated NIK moving past the NIKs onboardings hold (and a typed taken one refused) (files a PTK on slot 77 and posts its vacancy with `R03`; posts two onboardings; needs the login service on 8124). Since this change `call()` waits out a `429` whose `Retry-After` is at most 70 s and tries once more, so long runs pass the IP limit slowly | 28 |
| `31_screening_user_approval.php` | screening approved by the PTK users in MSS (spec `2026-11-04-screening-user-approval-design.md`): Pass sends the CV (pending, status unchanged, screening in progress), HR's Pass / Fail refused while waiting, the `/internal/screening-reviews` routes (404 without the key, 400 without a nik, 403 for someone else, list, detail, CV), approve opens the interview and a second decision is refused, a reject needs a reason and fails the candidate without the "process ended" email, a withdraw cancels the approval, a template edit dropping screening asks first (`cancel_pending_reviews`). Needs the migration `2026_11_04_000001`, the server started with `INTERNAL_API_KEY` = `E2E_INTERNAL_KEY` (default `e2e-internal-key`) and `ESS_API_URL` empty, the login service on 8124. **Since this change every suite that passes screening approves it through `/internal/*` (`passScreening()` in `bootstrap.php`), so start 8123 with `INTERNAL_API_KEY` too.** | ~35 |
| `30_email_queue.php` | the email queue (spec `2026-10-26-email-queue-design.md`): `POST /cron/run` (404 without / with a wrong key, the schedule run inside the request), Generate answering `email_status: queued` and the email sent right after the answer (no job left), no password in `jobs` / `failed_jobs`, an interview email, an address that can never work failing at once without retries, a mailer that cannot connect retried by `queue:work` run by the suite (what the cron's `schedule:run` does; 3 tries, `available_at` moved back with SQL) then `failed` with the job in `failed_jobs`, the psikotes invitations queued. Needs the migrations `2026_10_26_000001` and `..._000002` and **two more servers** (see "Suite 30" below) | ~30 |
| `29_profile_fields_for_hris.php` | the profile fields HRIS needs: the KTP address (`alamat_ktp_sama`, `alamat_ktp`, cleared when the same), a family member's gender (set by the API for ayah/ibu/suami/istri, follows a relation change) and marital status (required for the five HRIS relations, SP001 for suami/istri) and still living, job experience months (`YYYY-MM` in and out, stored as the 1st, not in the future, end after start, `periode` refused, title required), the same rules on HR's routes, the submit `422 {missing}` with old-style rows made with SQL (needs the migrations `2026_10_25_000001` and `..._000002` and the login service on 8124). The transfer of the new sections is in suite 17 | 41 |
| `16_job_description.php` | job description and requirements of the position (`mst_posisi_detail`): the key on the PTK detail, recruiter, post and edit responses and the vacancy list (not the PTK list), the vacancy description filled from the master when posting, kept when HR sends one, blanks count as none, a clear on edit, the PTK's own tasks added under "Tugas tambahan:", confidential and not-advertised PTKs refused with 409 (inserts its own PTKs on slot 77 = position `JD000` and slot 22 into `talent_recruitment`; needs `fixtures/approval_chain.sql`) | 22 |
| `15_mcu_letter.php` | the MCU letter and `/surat-perusahaan`: company details (save, patch, 404/400), issue, reissue (same number, revision up, new schedule), the next number, 409 after a result or a cancel, 422 without a company, timeline; removes the B01 entry again if the run made it (needs the migration `create_mcu_letter` and the candidate login service on 8124) | 38 |
| `14_onboarding.php` | onboarding: gate on the offering (onboarding is the last stage: an open offering answers 409 {missing}; no offering step = screening then the terms typed on the onboarding); the three candidates of one PTK are picked first, because Posting closes the PTK, draft, typed NIK (format, taken), Posting (typed or `generate_nik()`, which may answer 422 on the dummy server), PKWT/PKWTT letter (typed number, dates, reissue), cancel a draft, no-show after Posting, step removal blocked (needs the migration `trn_onboarding` and the candidate login service on 8124; `generate_nik()` computes from `mst_biodata`, so a second generated Posting is refused with 422 until a NIK is typed or an earlier test row is removed) | 73 |
| `13_process_list.php` | the recruitment list: `tahap` for every tab (screening, interview, technical_test, psychotest, offering, mcu, onboarding, hired, closed: the first unfinished step of the current stage, a reopened candidate, hired after Posting), `tahap_count`, the filters `tahap` and `job_id`, `lowongan` of a posted vacancy, the detail (needs the migration that adds `trn_candidate.tahap`, `fixtures/approval_chain.sql` and the candidate login service on 8124) | 94 |
| `12_interview_report.php` | the written part of an interviewer's report (four texts, only after the interview is done, shown in the result; needs the migration that adds them) | 18 |
| `11_candidate_timeline.php` | the timeline (`GET /candidates/{kode}/history`): the HR, candidate and system entries of the pick, steps, account, profile, interview, technical test, release, withdraw, MCU and document request (needs the migration `trn_candidate_history` and the candidate login service on 8124; the offering's entries are covered by suite 04 not breaking) | 66 |
| `10_identity_check.php` | duplicate and blacklist check by KTP number + birth date, release with blacklist, a blacklist that follows the person, talent pool rows by hand, saving a candidate's detail with a blacklisted pair (needs the migration on `trn_talent_pool` and the candidate login service on 8124) | 55 |
`fixtures/approval_chain.sql` is plain SQL, already run on the dummy server and kept there on purpose: employees
`2099200001` (requester, superior 1 = `2099200002`, superior 2 = `2099200003`), `2099200002`, `2099200003` in
`hr_master_2026.mst_biodata`, and `PTK2026100006` filed by the requester (open, so it also shows in `/talent-requests/dropdown`). It
has no org-structure assignments: those FKs point to `hr_master_2024`. The file lists the delete statements.

`09_talent_request_vacancy.php` needs the migration `trn_job_vacancy` and `fixtures/approval_chain.sql`. It writes plain SQL into
`talent_recruitment` (new PTKs `PTKE<time><n>` and their approver rows, filed by dummy employee 2099200001; ESS code is
never touched) and adds the resigned dummy employee 2099200004 (`created_by = 'CLAUDE-E2E'`) to `hr_master_2026`
once. Every run leaves four new PTKs, two job vacancies and one applicant behind. It also reads the dummy PTKs
`PTK2026100001` to `PTK2026100005` (waiting, waiting, approved, cancelled, approved with `aktif = 0`) and the company
`B01`/`R01` of location `OF01-01`.

`08_position_location_dropdowns.php` uses the masters `JD000`, `JD000001` and `DR01` of `hr_master_2026`.

`07_interview_template.php` needs slots 1 and 2 (`E2E_TALENT_REQUEST`, and `E2E_TALENT_REQUEST_B`, default
`PTK2026100002`) to have no template, and stops if one does. It marks its own default template and restores the
previous default at the end.

`05_candidate_login.php` also writes to the database directly (`trn_candidate_account`, with this project's `.env`) to
move expiry and deletion dates into the past, and runs `php artisan candidate-accounts:purge` in the login project.
Its lockout check leaves one email locked for 15 minutes.

## Settings (environment variables, defaults are the dummy server's)

| variable | default | what |
|---|---|---|
| `E2E_BASE_URL` | `http://127.0.0.1:8123/api` | the API |
| `E2E_LOGIN_URL` | `http://127.0.0.1:8124/api` | the candidate login service (api-recruitment-login) |
| `E2E_LOGIN_PROJECT` | `../api-recruitment-login` | its folder, for the purge command (suite 05) |
| `E2E_TALENT_REQUEST` | `PTK2026100001` | an open talent request to apply to |
| `E2E_PROVINSI` | `MAKKAH` | a `mst_provinsi.kode` |
| `E2E_HR_NIK` | `9900000004` | the NIK you log in with (also the assessor); last run: `9900000002` |
| `E2E_USER_NIK` | `9900000010` | another NIK, used as the user interviewer |

A few checks also use dummy-server data directly: `CAND2026100005` (a candidate whose steps are interview and
technical test only), and the masters `JD000`, `A1`, `DR01`, `B01`, `CON`, `PMN`, `K/1`, `TK/0`, and the seeded labs
`LAB001`–`LAB006` (they must stay active).

The suites assume the offering role settings (`config/recruitment.php`) are empty, so the logged-in NIK may act as C&B
and VP HR. Once they are set, `04_offering.php` needs those NIKs.

`32_recruitment_cost.php` (not run yet): the recruitment cost master, amounts on a step (open, above 0, locked once passed), a required item blocking Pass with `missing: ['recruitment_cost']`. Needs `2026_11_05_000002`.

`33_ptk_cancel_close.php` (not run yet): the recruiter's PTK cancel, Post only by the recruiter, the close failing the other candidates, a failed onboarding opening the PTK again. Needs `2026_11_05_000003`.

Since 2026-11-06 Posting needs the join date reached and sets no NIK: `13`, `14`, `17`, `24`, `27`, `28` and `33` were changed for it and not run yet. `17` still posts and transfers, but the transfer has no NIK now (it is to be redesigned with the Pass sending to HRIS).

`34_one_ptk_per_person.php` (not run yet): an applicant whose person is in process for another PTK is listed with `diproses_di` and refused at the pick (`409 in_process_elsewhere`) until they fail there. No migration.

`35_recruitment_dashboard.php` (not run yet): the dashboard's shape and filters, the SLA list and edit. Needs `2026_11_06_000001`.
