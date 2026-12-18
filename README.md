# Social Club MVP

Small PHP/MySQL university social-media MVP. It is intended to run under Apache/XAMPP and keeps the existing direct PHP page architecture.

## Requirements

- PHP 8.1+ with PDO MySQL, mbstring, fileinfo, and GD/image support where media validation is enabled
- MySQL/MariaDB
- Composer for the locked dependencies and PHPUnit development tools

## Installation

1. Create a MySQL database by importing `backend/database/schema.sql`.
2. Review the connection values in `backend/config/db.php` or move them to the local configuration mechanism used by the deployment.
3. Run `php backend/database/seed.php` once to create demo data and feature rows.
4. Install dependencies with `composer install`.
5. Serve the repository through Apache/XAMPP. The public entry point is `index.php`; direct pages are under `frontend/`.
6. Ensure `uploads/` and its subdirectories are writable by the web server. Uploads are stored with generated names and validated server-side.

## Verification

```text
php -l <each PHP file>
vendor/bin/phpunit --testdox
```

The current audit results and limitations are recorded in `AUDIT-REPORT.md`. The supplied rubric/SRS DOCX/PDF/TXT files were not present in this checkout, so the capability checklist is based on the stated MVP requirements and the active schema/code.

## Main responsibilities

- `frontend/`: page templates and compatibility entry points for browser requests.
- `backend/app/Controllers/`: state-changing handlers and JSON actions.
- `backend/app/Models/`: authentication, shared rendering/security helpers, domain operations, and recommendation logic.
- `backend/app/Services/`: cross-cutting observability and optional BM25 search adapter.
- `backend/app/Middleware/`: authentication, administrator checks, CSRF/input/gateway controls.
- `backend/database/`: schema, seed data, and ordered migrations.
- `tests/`: focused PHPUnit tests that do not require a live database unless explicitly stated.
