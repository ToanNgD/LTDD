# Legacy source archive

This directory preserves the original QLBA PHP/HTML application, static assets, SQL schema migrations, face scripts, and supporting documentation. Laravel at the parent directory is the only supported application entry point in this package; the legacy application is retained for migration reference and is not deployed by Laravel.

Seed SQL files, debug endpoints, runtime uploads/logs, local environment files, and local databases are intentionally excluded because they may contain credentials or user/test data. The old API bootstrap no longer creates an administrator with a hard-coded password; configure `QLBA_BOOTSTRAP_ADMIN_EMAIL` and `QLBA_BOOTSTRAP_ADMIN_PASSWORD` explicitly if using that legacy bootstrap.
