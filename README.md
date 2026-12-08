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
