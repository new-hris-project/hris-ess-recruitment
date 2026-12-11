# HRIS: ESS and Recruitment apps (code only)

Clean snapshot of the apps that work with HRIS (no data, no keys, no `.env`, no `vendor`):

| Folder | App |
|---|---|
| `api-employee-self-service` | API ESS (Laravel) |
| `mobile-employee-self-service-ai` | ESS mobile app (Flutter) |
| `api-portal-recruitment` | Recruitment portal API (Laravel) |
| `api-recruitment-login-ai` | Recruitment login API (Laravel) |
| `api-psikotes-ai` | Psychotest API (Laravel) |
| `api-users-new` | Users / login API (Laravel) |
| `web-career-ai` | Career website |

Each Laravel app: copy `.env.example` to `.env`, fill the values, `composer install`, `php artisan key:generate`.
Mobile app: add your own `android/app/google-services.json` (Firebase) before building.
Test numbers that start with 99 and hosts `example.invalid` are placeholders.

## Keputusan production lokal vs publik (11-12-2026, wajib dibaca)

Web HRIS = lokal (kantor); mobile ESS, web-career, web psikotes = publik. **API untuk aplikasi publik dibuat di API aplikasinya sendiri** (mobile ESS → api-employee-self-service, web-career → api-portal-recruitment + api-recruitment-login, psikotes → api-psikotes), bukan di hris-backend. hris-backend hanya menyediakan data HRIS umum lewat API v1 (`/hris-api/v1`); logika khusus aplikasi ada di sini. Data HRIS diambil lewat salinan sendiri (webhook + sync) atau API HRIS saat dibutuhkan, **tidak pernah** dari database HRIS / database lama. Jaringan: hanya API HRIS yang dibuka ke IP server publik (pilihan 1). Detail: `hris-backend/CLAUDE.md` bagian 1.
