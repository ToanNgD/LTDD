# Laravel migration status

This Laravel 13 application is the migration target for QLBA. The original source tree remains untouched outside this folder; the legacy application files needed for reference are also archived in `legacy/`.

## Current structure

- `app/Http/Controllers`: thin HTTP adapters that call services and return Blade or JSON responses.
- `app/Http/Requests`: FormRequest classes for validating incoming workflow data.
- `app/Services`: authentication, meal, guest booking, password reset, profile, menu approval/templates/notifications, no-show, manual check-in, user, complaint, notice, dashboard, permissions, and meal-report logic.
- `app/Http/Middleware`: session-authenticated role and module-permission checks.
- `app/Models`: Eloquent models mapped to the existing QLBA table names, including the legacy `students` employee-profile table and singular `meal_attendance`.
- `database/migrations`: Laravel support tables and compatibility-aware QLBA schema creation.
- `resources/views`: Blade pages for authentication, role dashboards, and migrated workflows.
- The Laravel shell, login, landing page, and role navigation reuse the legacy CPC1 branding and color theme; workflow screens remain Laravel Blade views.
- `routes/web.php`: named routes grouped by role.
- `legacy/`: archived PHP/HTML source, static assets, schema SQL, face-processing scripts, and supporting documentation from the original application.

## Run locally

```powershell
Copy-Item .env.example .env
composer install
php artisan key:generate
php artisan migrate
php artisan serve
```

The checked-in `.env.example` uses placeholder local MySQL settings. Change `DB_*` values to point to a database before running the migration. The Laravel test suite uses an in-memory SQLite database:

```powershell
php artisan test
```

Back up any database containing QLBA data before running migrations. Do not run `php artisan migrate:fresh` against a database with real application data.

## Migrated workflows

- Session login/logout using existing email or username and role values; legacy plaintext passwords are upgraded to password hashes after a successful login.
- Role-specific employee, kitchen, and admin dashboards.
- Employee profile updates, meal registration/cancellation and history, plus guest bookings with the next-day 22:00 cutoff.
- Email-code password reset with a 15-minute expiry, 60-second resend cooldown, and a five-attempt limit. Configure SMTP for delivery.
- Menu draft, submit-for-approval, approve/reject, approval logs, menu templates, nutrition values, and role-based notifications.
- Kitchen manual check-in by employee ID, registered meal and confirmed walk-in handling, plus check-in undo; admin meal-registration overrides are also available.
- Manual and scheduled no-show processing. The scheduler also marks menu approvals that pass their deadline.
- Role/module permission management, notice CRUD, employee complaint evidence/admin replies/read receipts, and meal CSV exports.
- Admin user listing, creation, approval, and account blocking.
- Employee meal complaints, admin notices, and monthly meal summaries.

## Remaining compatibility limitations

- The legacy PHP API URL contract is not reproduced; use the Laravel named routes and Blade screens. `legacy/` is reference material only.
- Face check-in and registration, ingredient inventory, supplier management, purchase orders, and related reports have been removed from the Laravel application. Existing database tables and archived source files are preserved; the migrations do not drop previously stored data.
- Wallet recharge/payment endpoints were explicitly disabled in the legacy application and have not been re-enabled.
- Validate the compatibility migrations on a copy of the exact production database before deployment. Existing QLBA installations can contain schema variations that cannot be inferred safely from a source archive.

Existing table definitions are retained when already present. The additional workflow migration creates only missing support tables, adds missing menu and complaint columns, and preserves existing role permission rows. Test against a backup or staging copy before connecting it to a production database.

The legacy archive intentionally omits seed SQL, uploaded files, local environment files, runtime logs, and debug endpoints that exposed test credentials or data. It is included for source reference and is not the Laravel web entry point.
