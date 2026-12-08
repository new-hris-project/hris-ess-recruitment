# End-to-end suites

They call a running api-users-new over HTTP and write real rows to the database it points at (the shared dummy
server). Each suite removes what it created (`sim_*` catalog entries and roles, fake-NIK grants).

1. Start the API on the port the suites expect (or set `E2E_BASE_URL`):
   `php artisan serve --port=8125`
2. Run a suite with the admin's password (the admin must hold both `access.admin.*.manage` keys):
   `E2E_PASSWORD=... php tests/e2e/01_access.php`
   - `E2E_NIK` (default `9900000002`).
   - Optional, to test the 403 cases: `E2E_LOW_NIK` and `E2E_LOW_PASSWORD`, a login with none of the access keys.

Not covered: expired tokens (needs the token table edited).

A run that stops halfway can leave `sim_*` rows; delete them with the catalog and roles endpoints.
