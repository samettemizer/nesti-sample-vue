# UncleFuat API

Laravel 13 (PHP 8.4) REST API backed by PostgreSQL.

- Domain code lives in `app/Domains/` (Announcements, Apartments, Authentication, Members, PanelUsers, Transactions).
- Routes are served from the root (`/auth/login`, not `/api/auth/login`).
- Authentication uses Sanctum bearer tokens: `Authorization: Bearer <accessToken>`.

Run from the repository root:

```sh
docker-compose -f compose.dev.yml exec fuat-laravel-api php artisan migrate
docker-compose -f compose.dev.yml exec fuat-laravel-api php artisan db:seed
```

`db:seed` replaces all application data with sample records. It needs `SEED_ADMIN_EMAIL` and `SEED_ADMIN_PASSWORD` in `backend/.env`.

## Tests

```sh
docker-compose -f compose.dev.yml exec fuat-laravel-api php artisan test
```

Tests use the separate `fuat_laravel_test` database from `backend/.env.testing` and apply pending migrations themselves.

- Health: http://localhost:8000/health/ready
- Docs: http://localhost:8000/docs/api
