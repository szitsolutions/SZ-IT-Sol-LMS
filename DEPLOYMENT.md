# Deployment guide

1. Upload the project; point the web root at `backend/public` (it already contains the built frontend).
2. `cd backend && composer install --no-dev --optimize-autoloader`
3. `cp .env.production.example .env`, fill in your cloud MySQL details, then `php artisan key:generate --force`
4. `php artisan migrate --force` (additive migrations only; existing data is untouched)
5. Create the first admin: `php artisan tinker` → create a `User` with `role='admin'`, `status='active'` and a strong password. (Demo seeders refuse to run outside local/testing.)
6. `php artisan config:cache && php artisan route:cache`
7. Make sure `storage/` and `bootstrap/cache/` are writable and **not** web-accessible.

## Rebuilding the frontend (only if you edit `frontend/`)
`cd frontend && npm install && npm run build` (outputs into `backend/public`).

## Security checklist
- Keep `APP_DEBUG=false`; never expose `.env`.
- Use HTTPS and `SESSION_SECURE_COOKIE=true`.
- Rotate `APP_KEY`/DB password if any earlier copy of the project was shared.
