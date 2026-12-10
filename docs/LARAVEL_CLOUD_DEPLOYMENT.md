# Laravel Cloud Deployment

GAFS A-Watch uses one Laravel Cloud application: Laravel serves the Vue single-page app from `backend/public/ui`, and the API remains under `/api`.

## Repository preparation

- Keep `backend/.env` and `frontend/.env` local. Only the safe `.env.example` files belong in Git.
- Rotate credentials that were previously committed to a public repository before using them in production.
- The local SQLite database and uploaded profile photos are ignored by Git. Cloud production uses managed storage instead.
- Use authorized test data only.

## Create the Laravel Cloud application

1. Connect the Git provider and select the repository.
2. Select `backend` as the application directory in the monorepo.
3. Choose PHP 8.3 or later and the same region for the app and its database.
4. Configure the following build command, running from the `backend` app directory:

```sh
composer install --no-dev --optimize-autoloader
cd ../frontend && npm ci && npm run build
cd ../backend && php artisan optimize
```

The Vite build writes assets into `backend/public/ui`. Laravel serves the Vue app at `/` and supports Vue Router page refreshes; API and Cloud health-check paths are excluded from the frontend fallback.

Set the deploy command to:

```sh
php artisan migrate --force
```

## Cloud resources

1. **Database:** Attach Laravel MySQL in the same region. Cloud injects the database connection variables. Production SQLite is not supported because deployment filesystems are ephemeral.
2. **Queue:** Add one managed queue for queued email jobs. The project requires Laravel 13.19 or later and `aws/aws-sdk-php`; attaching a managed queue sets `QUEUE_CONNECTION=cloud`.
3. **Scheduler:** Enable the scheduler on the app cluster to run Laravel scheduled attendance and gate-entry tasks.
4. **Profile photos:** Attach Laravel Object Storage and set `PROFILE_PHOTO_DISK=s3`. The regular application filesystem is ephemeral.

## Environment variables

Set secrets in Laravel Cloud environment settings, not in Git:

```env
APP_ENV=production
APP_DEBUG=false
APP_KEY=<generate once and keep stable>
APP_URL=<Laravel Cloud application URL>
FRONTEND_URL=<Laravel Cloud application URL>
DB_CONNECTION=mysql
PROFILE_PHOTO_DISK=s3
SEMAPHORE_ENABLED=false
GATE_SCANNER_KEY=<long random secret>
```

Configure the app's SMTP settings (`MAIL_MAILER=smtp`, `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD`, `MAIL_FROM_ADDRESS`, and `MAIL_FROM_NAME`) for email delivery. Keep Semaphore disabled and do not add its API key until the school authorizes SMS.

The Vue app calls the same-origin `/api`; no production `VITE_API_URL` or cross-origin CORS configuration is needed. The Vite development server proxies `/api` to local Laravel.

## Before using live data

- Confirm migrations succeed on the managed database and use test accounts/data.
- Verify login, gate scans, queued email, scheduler tasks, and profile-photo persistence.
- Set Cloud spending limits and confirm backups before collecting attendance records.
- The app starts with a new production database; local SQLite records are not automatically copied.
