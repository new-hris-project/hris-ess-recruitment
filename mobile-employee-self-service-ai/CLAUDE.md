# Informance ESS (mobile_employee_self_service)

Flutter employee self-service app (GetX, Dio, Hive). The redesign is drawn on the
**ESS Redesign** design canvas and then built in code.

## Where things are
- `lib/redesign/` — the whole app. `lib/main.dart` starts it directly (`initRedesign()` + `RedesignApp`).
  The old app (`lib/ess_new`, `lib/ui`, `lib/widget`, `lib/helper`, …) was deleted on 2026-10-15; it is only in git history.
  Shared widgets (incl. bottom sheets and dialogs) are in `lib/redesign/global/widget/`.
  Check there before saying a module has no dialog for something.
- `D:/Workspace/new_informance/` — the Informance app. Four of its features are moving into ESS:
  Face Card (PDR, memo, inspection), IDP, Talent Development, Offline data (download and upload).
- Related repos in `D:/Workspace/`: `api-hris`, `web-hris`, `db-web-hris`.
- `docs/` follows the `web-hris` layout: `ESS_Knowledge/<topic>/` (how a feature works), `handover/` (notes and needs for other teams),
  `improvement/` (to-dos and run plans). `canvas-handoff/` holds the canvas exports. New docs go in one of these, not in `docs/` itself.

## Redesign
- All code lives in **`lib/redesign/`**, self-contained: its own `config/`, `global/widget/`, `helper/`, `utils/`
  and `modules/<feature>/{controller,model,screen,services,widgets}` — the same structure and palette approach as
  `D:/Workspace/web-hris` (no go_router, no screenutil, no hive_ce: keep GetX navigation, `.sp` scaling and `hive`).
- Colors only from the redesign palette constants; no new `Color(0x...)` in screens.
- **Follow the current style; never invent a new one.** A new or changed screen reuses the look that already exists in the
  redesign and on the canvas (e.g. caps-titled `EssCard`s, label/value grids, grey icon-tile rows as in General info,
  `EssSectionLabel`, `EssInfoNote`, `EssBadge`). No new card shapes, tinted/colored tiles, accent bars or one-off colors,
  even when source material (a brochure, a brand image) uses its own colors. If nothing existing fits, ask first.
- Informance features (Face Card, IDP, Talent, Offline data) are in `lib/redesign/modules/informance/`, one subfolder per feature:
  `face_card/`, `development/` (IDP + Talent Development: they share one model and screens via `ProgramKind`), `offline_data/`
  (Download / Upload), and `shared/` (`InformanceStore`, `InformanceOnline`, the api services and JSON helpers used by all three).
  Offline-first through `InformanceStore`. Download uses the real api-ess `/sync/*` (`InformanceApi.instance`); there is no sample data in the app.
  My Task and Face Card online read api-ess directly; saving in Online mode and Upload post to the api-ess IDP/Talent endpoints. Run with the VS Code config "ESS"
  (or "ESS (API lokal)" for a local api-ess). Tests: `flutter test` (`test/live/` needs ESS_NIK / ESS_PASSWORD).

## Commands
- `flutter pub get` · `flutter analyze` · `flutter run`
- Hive models: `dart run build_runner build --delete-conflicting-outputs`

## Working agreements
- "The docs", "the canvas", "in Claude docs" mean the ESS Redesign canvas
  (https://claude.ai/artifact/9ym8nwBKDrkyKbp59166r2). Design requests change the canvas only.
  Change code in this repo only when explicitly asked.
- Skills in `.claude/skills/`:
  - `ess-canvas` — design work on the canvas.
  - `codebase-review` — reviews, "is X complete", design vs code.
  - `ess-module` — building or changing app code (only when code is asked for). Note: the skill
    was written for the deleted `lib/ess_new`; apply its steps to `lib/redesign/modules/` instead.
  - `informance-port` — moving Face Card / IDP / Talent / Offline data from Informance, and the project roadmap
    (`.claude/skills/informance-port/references/roadmap.md`: phases and open decisions).
- Before saying a screen, popup or rule is missing or wrong, open the actual file
  (code or canvas) and quote it. Past mistakes came from guessing.
- Explain results in plain language. The user reviews designs, not diffs.

## Keputusan production lokal vs publik (11-12-2026, wajib dibaca)

Web HRIS = lokal (kantor); mobile ESS, web-career, web psikotes = publik. **API untuk aplikasi publik dibuat di API aplikasinya sendiri** (mobile ESS → api-employee-self-service, web-career → api-portal-recruitment + api-recruitment-login, psikotes → api-psikotes), bukan di hris-backend. hris-backend hanya menyediakan data HRIS umum lewat API v1 (`/hris-api/v1`); logika khusus aplikasi ada di sini. Data HRIS diambil lewat salinan sendiri (webhook + sync) atau API HRIS saat dibutuhkan, **tidak pernah** dari database HRIS / database lama. Jaringan: hanya API HRIS yang dibuka ke IP server publik (pilihan 1). Detail: `hris-backend/CLAUDE.md` bagian 1.
