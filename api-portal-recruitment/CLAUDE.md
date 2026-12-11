# api-portal-recruitment

Laravel 10 API for First Resources' recruitment portal (HRIS). It follows the flowchart "Flow Recruitment
FR-Recruitment Process". Portal 1: candidates apply publicly, no login. Portal 2: after the HR interview, HR presses
"Generate" and the candidate logs in (email + password) through the sibling project `api-recruitment-login`.
Portal 3: HR users log in through the sibling project `api-users-new`.

## The brief (source of truth)

`docs/brief/` holds what the user received from the business:
- `flowcharts/`: three swimlane flowcharts. `Flow Recruitment FR-Recruitment Process.png` is the one this API follows
  (lanes: HR/Recruiter, User, System, HR Manager C&B, VP HR). It is 2740×9661 px: crop it into ~800 px slices
  (e.g. with PIL) to read it; at full size the text is unreadable.
- `forms/`: the field lists for every form (application, C&B, offer letter, MCU letter, PKWTT, PTK, ...).
  `List Form.txt` is the business's checklist. Specs quote these; when a spec and a form disagree, ask the user.

## Working rules (from the user — follow them)

- **Stay on `main`, and commit or branch only when asked.** Commits follow `.claude/rules/commit-messages.md` and
  `.claude/rules/changelog.md` (also in `AGENTS.md`): a Conventional Commit subject, a short bullet list, no
  `Co-Authored-By` line, and the changelog updated in the same commit.
- **Never run migrations against the shared dummy DB.** Dry-run with `--pretend`, then give the user the exact
  `! php artisan migrate --path=database/migrations/<file>.php` command and wait.
- **Design before code.** Each new step: question the user in numbered rounds with a recommended answer each (they
  like `/grill-me` + `/brainstorming`), write a spec in `docs/superpowers/specs/YYYY-MM-DD-<topic>-design.md` (mark
  "My calls" vs "Decided by the user"), have a fresh subagent read it as a builder, bring back only the questions only
  the user can answer, then build after approval.
- **Test every step end to end** with a suite in `tests/e2e/` (see its README) after the user migrates. Report
  failures honestly, and say when a failure is the test script's fault.
- Don't hardcode things the user hasn't confirmed (e.g. org-structure ids); leave a setting with a `TODO`.

## Environment

- `.env` points at the shared dummy MySQL server (prefix `u1043214_`). Databases used: `talent_recruitment` (ours,
  migrations live here), `hr_master_2026` (biodata, masters: posisi, perusahaan, lokasi, tingkat_jabatan,
  tipe_karyawan, tipe_ptkp, status_pernikahan, struktur_organisasi[_detail]), `hr_transaksi_2026` (trn_posisi,
  trn_department, trn_struktur_organisasi = NIK ↔ position), `talent_recruitment` also holds the PTK (`trn_talent_request` + `trn_talent_request_approver`, moved from
  `ess_transaction` on 2026-10-20; read via `App\Support\TalentRequest::table()`).
  `hr_transaksi_2024` has the fuller org assignments; the user chose **2026** as the source.
  `psikotes` (`DB_PSIKOTES_DATABASE`, `resolve('db_psikotes')`, models `*PsikotesModel`/`BatchPesertaModel`): the psikotes site's
  batches, participants (`mst_peserta`, by email) and answers; shared with the site, which is not ours.
- HR login is deployed at `https://example.invalid/api-users-new/public/api/login` (test NIK `9900000002`; the user
  gives the password). Since 2026-10-19 the local `.env` has the deployed api-users-new `APP_KEY`, so its
  `remember_token` works directly as the bearer here (the e2e suites take the login response as is). The portal
  needs that same `APP_KEY` in every environment. The psikotes passwords (`mst_peserta.password`, `Crypt`) also use it (the
  user's choice, 2026-10-23); nothing else does (responses use `APP_SALT`, candidate passwords `CANDIDATE_PASSWORD_KEY`).
- Login: `POST {api-users-new}/api/login {nik, password, app_name: "hris_web", notification_id: ""}` →
  `remember_token`. Token format `id|Crypt::encryptString(token)` (decrypted with `APP_KEY`, see above).
- **Email**: Gmail SMTP as `corp.example.invalid@gmail.com`, sender "First Resources Recruitment", the same app password as
  api-employee-self-service (copied 2026-10-22; the old one was refused). Every candidate email is `App\Mail\RecruitmentEmail` +
  `emails.recruitment` (ESS's `ESSEmail` layout, Indonesian, logo in `resources/images/logo.png`), except the psikotes invitation
  (`App\Mail\PsikotesInvitationEmail` + `emails.psikotes-invitation`, the source's text). Both use the layout
  `emails.layouts.recruitment` and the partials `emails.partials.details` / `.button`. api-recruitment-login has the same class
  for forgot password, its view still one file without the layout. **Queued** since 2026-10-26 (spec
  `2026-10-26-email-queue-design.md`): jobs `SendCandidateEmail` (every candidate email, the account email of Generate
  included, by timeline entry id) and `SendPsikotesInvitation`; no job holds a password. On the servers
  (`QUEUE_CONNECTION=database`) they are sent right after the answer (`App\Support\AfterResponse`, a shutdown function after
  `litespeed_finish_request`), 3 tries a minute apart; the leftovers are sent by `Console\Kernel::schedule()`'s `queue:work`
  (every minute, stop when empty, max 50 s, no overlap), run by the host's cron curling `POST /cron/run` (`X-Cron-Key` =
  `CRON_KEY`) every minute, which runs `schedule:run` inside the request (`docs/cron-setup.md`; api-recruitment-login has the
  same URL for its purge). **Scheduled tasks must be closures** (`$schedule->call`), never `->command()`: inside a web request
  that would start a separate `php` process. Locally and on the e2e servers
  `QUEUE_CONNECTION=sync`: sent inside the request as before. A failure is logged and written on the entry. One Gmail SMTP login
  takes ~3 s (measured 2026-10-26). The e2e servers run with `MAIL_MAILER=log`. `PORTAL2_LOGIN_URL` (the button of the account
  email) is not set yet.
- **Payroll (full-api, 12-12-2026):** `payroll_2026` is not read any more. `App\Support\PayrollRates` reads the HRIS API v1 payroll masters and the C&B Proposal Settings (`cnb-*` masters, HRIS Recruitment › Configuration) through `HrisPayroll`; Salary by Criteria = `POST payroll/criteria-amounts`, cut-off = `GET payroll/cutoff`. Contract: hris-backend `docs/KONTRAK-API-FULL-API.md` 7.2–7.3.
- PHP CLI defaults to UTC: set `Asia/Jakarta` in scripts (the app uses `resolve('app_timezone')`).
- The PHPUnit/SQLite suite can't run our migrations (cross-database FKs); use `tests/e2e/` instead.
- `../api-recruitment-login`: candidate login (owns `trn_candidate_account` and `trn_candidate_personal_access_token`
  and their migration, daily `candidate-accounts:purge`). Own `APP_KEY`; shares `APP_SALT` and
  `CANDIDATE_PASSWORD_KEY` with this project. Not a git repo yet. Run on port 8124 for the e2e suites.
- Sibling projects: `../api-users-new` (HR login; HR uses `app_name: hris_web`, which needs `is_hris_web`), `../api-employee-self-service`
  (PTK/talent requests; `MSSController::talentRequestApprovers()` is the "current position holder" query we copied).

## Code conventions

- Tabs in PHP (migrations use 4 spaces, like the existing ones). Indonesian column names, English code and comments.
- Models extend `ParentModel` and set `$this->table = $this->talent_recruitment . 'name'` (cross-DB prefixes:
  `hr_mst`, `hr_trn`, `ess_trn`). Raw queries use `resolve('db_prefix') . resolve('db_hr_master')` etc.
- Requests extend `ApiRequest` (errors → `400 {success:false, message, data}`; `requiredOnCreate()`; POST = create).
- Controllers extend `BaseController`: `jsonTrue` (body encrypted unless User-Agent contains "postman"),
  `jsonFalse($msg, $code)`, `nik($request)`, `downloadFrom($disk, $path, $notFound, $headers, $name)`,
  `deleteOrConflict`. 409 = not allowed in this state, 422 = incomplete (`{missing: [...]}`), 403 = wrong person.
- Files: private disks per feature (`cv`, `technical_test`, `mcu`, `document_administration`, `offering`), served only
  via download endpoints. The `cv` disk lives in api-hris's shared storage (`candidate_cv`, like ESS's attachments; 2026-10-28:
  `HRIS_STORAGE_PATH`, else `../api-hris/storage`, else `storage/cv` locally); store new file → write in a transaction → delete the new file on failure, the old on success.
- Multipart edits: send `POST` with `_method=PATCH`.
- "Stale review guard": approving an upload requires the `uploaded_at` HR looked at (409 if the candidate replaced it).

## The domain model

- `trn_applied_candidate` (applicant, CV) → HR shortlists → `trn_candidate` (HR's pick, with a step list).
- `trn_candidate.status` = interview stage; `status_rekrutmen` = summary: `in_process`, `failed`, `withdrawn`,
  `completed`. `TrnCandidateModel::recalculateRecruitmentStatus()` runs inside every transaction that changes a step.
- **Recruitment templates** (`mst_recruitment_template` + `_step`, `_step_form`, `_so_detail`; kode PKs RTP/RTS/RTF/RTL via
  `GeneratesSequentialKode`): steps in stages (`urutan`; the same number = parallel), forms per step, linked to org-structure slots
  from a `tanggal_efektif` (no slot = the general template). Since 2026-10-27 (the user's call): a PTK has no template
  (`trn_talent_request.kode_recruitment_template` dropped); the pick copies the template of the PTK's recruiter now (else the
  default, `MstRecruitmentTemplateModel::forRecruiter`), and a template can always be edited or deleted (not the default). Spec
  `2026-10-22-recruitment-process-template-design.md` (older).
- **Steps** (`trn_candidate_step`, copied from the recruiter's template at the pick; HR no longer chooses them): screening, interview,
  technical_test, psychotest, offering, mcu, onboarding (always the last stage, alone). Document administration is a form now.
  Own progress comes from each step's own table (`ownStepProgress()`); screening and psychotest are HR's pass/fail on the step
  row; HR may also accept (= confirmed by user) or reject the interview on its step row. An interview session invites
  `users` (employees, emailed by `InterviewerEmails`) and one `pengisi_form` user fills the user form (built later); the PTK's
  recruiter joins as the HR interviewer and fills the HR form in HRIS. Only form fillers have score rows. A step passes only when its own result passed and HR confirmed all its forms (`stepProgress()`, `stages()`). A stage
  opens when every earlier stage passed; starting a step earlier is `409 {missing}` (`BaseController::stepNotOpen`). Any
  failed step → failed; all passed → completed.
- **Forms** (`trn_candidate_form`, `CandidateForm`): profile form (from the application), application form
  (`POST /portal/submit`), C&B form (offering step only), administration form (the document requests). HR confirms or
  rejects by hand (`CandidateFormController`, stale guard on `submitted_at`); a rejection sends it back to the candidate.
- `tahap` = the first unfinished step of the current stage, or hired / closed. Accept (`post`) is for the PTK's recruiter only, from the join
  date on, one candidate per PTK, and sets no NIK (HRIS gives it). Since 2026-11-21 Accept no longer closes the PTK: the bulk PKWTT
  (`POST /onboardings/pkwtt`, `OnboardingFinalizer`; spec `2026-11-21-onboarding-bulk-pkwtt-design.md`) issues the PKWTT letter, then closes the
  PTK (`closed_at`, `aktif` and `is_diiklankan` 0, with PTK history rows, its other candidates in process fail), then sends to HRIS. Failing a
  posted onboarding opens the PTK again (refused once it was sent to HRIS). The recruiter's cancel needs a reason and no candidate in process
  (`2026-11-05-ptk-cancel-and-close-design.md`).
- Portal 2 (`/portal/...`, no candidate id in the URL): `ResolvePortalCandidate` checks the candidate login token
  (`id|token`, sha256 in the DB), refuses a temporary password (403), and puts the account's candidate first among the
  route parameters; `portalCandidate:unlocked` lets a route group ignore the profile form's submit lock (step routes).
- Candidate accounts: one per email, pointing at one current candidate (`CandidateAccountController`: Generate,
  Extend, show password). Passwords are reversible (`App\Support\CandidatePassword`, `CANDIDATE_PASSWORD_KEY`).
  `TrnCandidateModel`'s `saved` hook sets `delete_at` = +7 days on failed/withdrawn and clears it otherwise.
- Reasons: `mst_alasan` with `kategori` `umum`/`offering`.

## Where things are

- **Specs** (why, and the user's decisions): `docs/superpowers/specs/README.md` is the index (topic, e2e suite, what superseded what).
  The `Status:` line inside a spec is often stale: trust the suite and the code.
- **Endpoints**: `docs/api-endpoints.md`; Postman: `docs/postman/portal-recruitment.postman_collection.json`.
- **Tests**: `tests/e2e/README.md` (suites, check counts, how to start the servers). Run suites one at a time with `E2E_HR_NIK` = the
  login's NIK; there has been no run of all suites together since 2026-10-19.
- **Front end to-do lists** (breaking changes for web-career / web-hris): `docs/handoff/`.
- **What was built when**: `git log` and `CHANGELOG.md`.

## Open items

- **C&B proposal versions (2026-11-13)**: payroll must fill `payroll_2026.trn_template_gaji_perusahaan` per company (it exists but is
  empty, so the template dropdown is empty; saving and calculating still work). `USERS_API_URL` must be set in every environment, or
  every `/cnb-proposals` and `/cnb-benefits` route answers 503 (the access check). web-hris must move from the removed `calc` endpoints
  to `/candidates/{kode}/cnb-proposals` (`docs/handoff/2026-11-13-cnb-proposal-versions.md`). Suite 17 passes (22/22, 2026-11-13). Suite 27 passes
  (142, 2026-11-13) but its stages 3-6 (technical test through onboarding) were cut: they need the interview passed, which now takes the user
  interview form flow (`passInterview()` in `bootstrap.php` is stale too).
- **Email queue on the host (2026-10-26)**: before it works on dev, the server needs `QUEUE_CONNECTION=database` in its `.env`
  (the migrations already ran on the shared DB) and a `CRON_KEY` in both projects' `.env`, the new `public/.htaccess`
  (`noabort`), and the two hPanel cron lines (`docs/cron-setup.md`: curl `POST /cron/run` of this project and of
  api-recruitment-login, which finally runs its daily purge).
  Check once that Generate answers in ~1 s on the server (else `litespeed_finish_request` is missing and HR waits for the send
  as before). Slowness that is local only: ~40 ms per query to the dummy DB; the list `GET /candidates` makes 3–5 queries per
  row (eager loading later).
- **Psychotest**: a step HR passes / fails; scheduling and a result file are not designed. The psikotes scores are not linked to the
  `psychotest` step (later spec).
- **Psikotes accounts**: the portal keeps the `trn_candidate` account; psikotes keeps its own `mst_peserta` account, linked by
  email only (loosely coupled, decided by the business 2026-10-24). HR copies a candidate into a batch with
  `POST /candidates/{candidate}/psikotes {id_batch}` (`registerCandidate`). The old `register` (`POST /psikotes/candidates`) is not
  used any more and always fails (no batch, `id_batch_peserta` NOT NULL); left as is. Tested by hand in Postman (folder
  "13. Psikotes"), no suite (the user's choice).
- **Psikotes**: `PSIKOTES_IMAGE_PATH` is empty (`TODO`): the answer images are saved by the psikotes site's backend in
  `api-talent-acquisition/storage/saveImage/` on its server; that folder must be reachable from wherever this portal runs. If
  `APP_KEY` differs from the key that encrypted the existing `mst_peserta` passwords or the one the psikotes site checks logins
  with, invitations to old participants fail (decrypt) and new ones can't log in.
- **Onboarding emails** (next): the posting, the PKWT/PKWTT letter and the transfer to HRIS are built. What is left from the
  flowchart is the e-mails: to IT, the user, HRD and office management 1 week before the join date, and the first-day
  notice (with the other emails/reminders, see "Not in scope yet"). Start with questions.
- **MCU letter**: built (the API returns the letter's content, no PDF). Not in scope yet: a PDF/file, the candidate
  seeing it in Portal 2, numbering per company, a header logo, e-mailing it. HR fills in each company's address,
  contact number, header and recruitment manager through `/surat-perusahaan`; nothing is seeded.
- **Vacancy posting role**: only the holder of slot 17 (Talent Management Manager, `config/recruitment.php` `posting_so_detail_id`) may post or edit a vacancy; the e2e login holds it through `tests/e2e/fixtures/talent_management_manager.sql` (dummy data, 2026 only).
- **Offering roles TODO**: `RECRUITMENT_CNB_SO_ID` is empty, so any HR login may draft. The user will find the right id (dummy
  server: C&B department 4). The VP HR is no longer an id in `.env` (2026-11-22, the user's call): `OfferingRoles::vpHrSlot()` finds
  its slot in the structure by the position code `recruitment.vp_hr_kode_posisi` (`JD003001`, slot 3 on the dummy server). The
  role checks are untested.
- Not in scope yet: emails/reminders (later, a scheduler reading the statuses), letter generation from templates,
  steps per job position, hiding C&B figures from recruiters.
- `storage/cv`, `storage/technical_test`, `storage/mcu`, `storage/document_administration`, `storage/offering` have no
  `.gitignore`: never `git add .`; candidates' files would be committed.
- **Dummy server data**: it holds e2e test data (candidates, PTKs on slot 77, "E2E ..." templates, files in `storage/`).
  `php artisan recruitment:reset-dummy --pretend` shows what it would delete (the user allowed one real reset on 2026-10-22; the
  general template `RTP001` "Umum" is linked).
- **Masters on the dummy server (2026-10-25)**: the e2e leftovers ("Sim …", "Claude test …", "Lab Sim …": 108 criteria, 34 reasons,
  8 labs) are **deactivated, not deleted** (the user's call; e2e records still point at some). Sample data added through the API:
  9 interview criteria (ids 116–124: Kompetensi Inti / Teknis / Kepemimpinan) and 6 offering reasons (AO01–AO06); HR replaces them
  with real ones. The suites reuse fixed rows (`e2eKriteria()`, `e2eAlasan()` in `bootstrap.php`: "[E2E] Kriteria", E2EOFA/E2EOFB)
  and suites 06/07 deactivate what they create. `hr_master.mst_institusi_pendidikan` (334 rows with city "(none)") belongs to HRIS:
  not touched.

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

Web HRIS = lokal (kantor); mobile ESS, web-career, web psikotes = publik. **API untuk aplikasi publik dibuat di API aplikasinya sendiri** (mobile ESS → api-employee-self-service, web-career → api-portal-recruitment + api-recruitment-login, psikotes → api-psikotes), bukan di hris-backend. hris-backend hanya menyediakan data HRIS umum lewat API v1 (`/hris-api/v1`); logika khusus aplikasi ada di sini. Data HRIS diambil lewat salinan sendiri (webhook + sync) atau API HRIS saat dibutuhkan, **tidak pernah** dari database HRIS / database lama. Jaringan: hanya API HRIS yang dibuka ke IP server publik (pilihan 1). Detail: `hris-backend/CLAUDE.md` bagian 1.
