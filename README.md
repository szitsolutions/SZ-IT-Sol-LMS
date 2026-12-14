# SZ IT Solutions LMS

The project is split into a static frontend and a Laravel JSON API backend:

- `frontend/` contains only HTML, Tailwind CSS and Vanilla JavaScript sources.
- `backend/` contains Laravel, authentication, authorization, database models, migrations and API routes.
- The frontend talks to the API over same-origin HTTP requests. It does not access the database.
- Sanctum authenticates the first-party frontend with secure session cookies and CSRF protection. No tokens are stored in browser storage.

The application includes role-based dashboards, administration and enrollment management, trainer learning operations, student learning and progress pages, notifications, reports, audit logging, and certificates. Final certificates are issued only through the trainer-submitted result and admin-approval workflow described below.

## Requirements

- PHP 8.3+
- Composer 2
- MySQL/MariaDB supported by Laravel 12
- Node.js and npm for local frontend development/build only
- Apache with `mod_rewrite` for the documented cPanel setup

Node.js is not needed to serve the compiled frontend in production.

## How to run locally

Do not open files under `frontend/` directly with `file://` or serve that folder with a generic static server. Its Tailwind CSS is source input and must be compiled. Use Vite for development or serve the compiled files from `backend/public/`.

1. Configure the Laravel API:

   ```powershell
   cd backend
   copy .env.example .env
   composer install
   php artisan key:generate
   ```

2. Set `DB_DATABASE`, `DB_USERNAME`, and `DB_PASSWORD` in `backend/.env` for a local MySQL database. Configure `APP_URL` and `SANCTUM_STATEFUL_DOMAINS` for the local frontend origin. For local HTTP development, set `SESSION_SECURE_COOKIE=false`; use `true` for the HTTPS production site.

3. Configure the first admin only when creating the initial account:

   ```dotenv
   INITIAL_ADMIN_NAME="LMS Administrator"
   INITIAL_ADMIN_EMAIL=admin@example.test
   INITIAL_ADMIN_PASSWORD=use-a-unique-secret
   ```

   Then run:

   ```powershell
   php artisan migrate --seed
   ```

   Remove the bootstrap password from `.env` after seeding. The seeder creates an admin only when both email and password are configured.

### Local demo accounts

To create one test account for each role, run this from the repository root:

```powershell
cd backend
php artisan db:seed --class=DemoAccountsSeeder
```

The seeder is explicit, idempotent, and refuses to run unless `APP_ENV` is `local` or `testing`. Demo credentials are documented in `backend/database/seeders/DemoAccountsSeeder.php` and are for local testing only. Never use them on a deployed site.

## Assignment and certificate workflow

- Assignment submissions contain text and/or a Google Drive URL. File uploads and download endpoints are disabled; Drive URLs must use HTTP or HTTPS. Legacy file metadata is retained but is not downloadable.
- Trainers submit or revise final results only for their own finished batches. Admins approve or reject pending results; rejection requires a note for the trainer.
- Approval completes the enrollment. A passing result issues or reinstates one certificate; a failing result issues none. Manual certificate issuance is disabled. Public verification remains available at `/certificate.html`.
- Frontend and API are served from the same origin; no CORS or browser token storage is used.

4. Build and serve the frontend during development:

   ```powershell
   cd ..\frontend
   npm install
   npm run dev
   ```

   In a second terminal:

   ```powershell
   cd backend
   php artisan serve --host=127.0.0.1 --port=8000
   ```

   Open `http://127.0.0.1:5173`. Vite proxies `/api` and `/sanctum` to Laravel for development. For a production-style local check, run `npm run build` in `frontend/`; Vite writes the HTML and compiled assets into `backend/public/`.

## API

| Method | Endpoint | Access |
|---|---|---|
| GET | `/sanctum/csrf-cookie` | Public; obtains the CSRF cookie |
| POST | `/api/login` | Public, rate-limited |
| POST | `/api/logout` | Authenticated |
| GET | `/api/user` | Authenticated |
| GET | `/api/admin/dashboard` | Admin |
| GET | `/api/admin/students` | Admin |
| GET | `/api/admin/trainers` | Admin |
| GET | `/api/admin/courses` | Admin |
| GET | `/api/trainer/dashboard` | Trainer; assigned batches only |
| GET | `/api/student/dashboard` | Student; own active enrollments only |
| POST | `/api/trainer/final-results` | Trainer; own finished batch |
| POST | `/api/trainer/final-results/submit-all` | Trainer; eligible students in own finished batch |
| GET | `/api/admin/final-results` | Admin; filterable result approvals |
| POST | `/api/admin/final-results/{id}/approve` | Admin; approve and issue certificate for passing results |
| POST | `/api/admin/final-results/{id}/reject` | Admin; rejection note required |
| GET | `/api/certificates/verify` | Public certificate verification |

JSON responses use a `data` envelope. Browser requests use same-origin credentials; login first requests `/sanctum/csrf-cookie`. Same-origin hosting does not require CORS, and no permissive cross-origin policy is enabled.

Run backend tests from `backend/`:

```powershell
php artisan test
```

## cPanel deployment outline

1. Place the project source outside the publicly served directory.
2. Set the domain document root to `backend/public`. Do not expose `backend/`, `.env`, `vendor/`, or the database files through the web root.
3. Build the static frontend before upload with `npm install` and `npm run build` from `frontend/`. Upload the generated HTML and compiled assets in `backend/public/` together with the Laravel backend. No Node process runs on the server.
4. Configure PHP 8.3+, MySQL credentials, `APP_KEY`, `APP_URL`, `SANCTUM_STATEFUL_DOMAINS`, and HTTPS session settings in `backend/.env`. Use the same origin for static pages and API, and set `SESSION_SECURE_COOKIE=true` when HTTPS is enabled.
5. Run `composer install --no-dev --optimize-autoloader`, `php artisan migrate --force`, and (for the first admin only) `php artisan db:seed --force`.
6. Ensure `backend/storage/` and `backend/bootstrap/cache/` are writable by the PHP user. Enable SSL and verify backups before launch.

If the hosting provider cannot point a domain document root to `backend/public`, do not work around it by placing Laravel source or `.env` in a public directory. Use a provider/domain configuration that supports a private Laravel root and `backend/public` document root.

## Branding asset

The repository did not contain the official SZ IT Solutions logo. The interface uses the approved palette and a text wordmark; add the original logo asset when it is supplied, without recoloring it.
