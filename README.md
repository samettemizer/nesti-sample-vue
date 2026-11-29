# FuatAmca — Apartment Management Platform

FuatAmca consists of a Laravel REST API backed by PostgreSQL and a Vue 3 administration panel. The panel and API share English routes, JSON fields, enum values, and database identifiers.

## Running the application

Select a Compose file explicitly. Both environments use the `fuat` project name, ports, and data volumes; run one environment at a time.

| File | Environment |
|---|---|
| `compose.dev.yml` | Development: live backend/frontend mounts, Vite HMR, and `php artisan serve` |
| `compose.prod.yml` | Production: compiled frontend served by Nginx; API gateway and PHP-FPM |

### Development

Configure database credentials and public URLs in the root `.env` and Laravel settings in `backend/.env`.

```sh
docker compose -f compose.dev.yml up -d --build
docker compose -f compose.dev.yml logs -f fuat-laravel-api
docker compose -f compose.dev.yml exec fuat-laravel-api sh
docker compose -f compose.dev.yml stop
```

Source changes are live only in development. Vite updates the panel through HMR; PHP and configuration changes apply on the next request, subject to the approximately two-second OPcache revalidation interval.

- Dependency changes: restart the affected service. Startup synchronizes the dependency volume using `npm ci` or `composer install`.
- Schema changes: explicitly run `docker compose -f compose.dev.yml exec fuat-laravel-api php artisan migrate`.
- Environment changes: recreate the affected service with `docker compose -f compose.dev.yml up -d <service>`.

Containers run without root using the host UID/GID, defaulting to `1000:1000`. On Linux, set `FUAT_UID` and `FUAT_GID` in the root `.env` and rebuild if your host IDs differ.

Artisan and backend test instructions are in [backend/README.md](backend/README.md).

### Production

Required root environment values:

- `APP_URL`: public API URL.
- `VITE_API_BASE_URL`: browser-accessible API URL, embedded during the frontend build.
- `FUAT_PANEL_URL`: public panel origin allowed by CORS.
- `POSTGRES_PASSWORD`: PostgreSQL password.

Laravel reads `APP_KEY` and `DB_PASSWORD` from `backend/.env`. Optional published ports are `FUAT_API_PORT` (8000) and `FUAT_PANEL_PORT` (5174). Terminate TLS at the deployment's reverse proxy.

```sh
docker compose -f compose.prod.yml up -d --build
docker compose -f compose.prod.yml logs -f fuat-laravel-fpm
docker compose -f compose.prod.yml exec fuat-laravel-fpm php artisan migrate --force
docker compose -f compose.prod.yml stop
```

Startup never runs migrations or seeders automatically. Rebuild after source or `VITE_*` changes.

### English schema upgrade

This release changes public routes, JSON fields, enum strings, and database names together. Deploy the backend and frontend together; old API names are not aliases.

Back up the database before deployment. For an existing installation, use the forward migration, not `migrate:fresh` or `db:seed`. The migration renames schema objects and converts controlled enum values inside a transaction. IDs, relationships, financial values, user-entered text, credentials, and migration history are preserved. It takes exclusive table locks, temporarily blocking reads and writes.

For a production upgrade, stop application traffic before migrating:

```sh
docker compose -f compose.prod.yml build
docker compose -f compose.prod.yml stop fuat-panel fuat-laravel-api fuat-laravel-fpm
docker compose -f compose.prod.yml run --rm fuat-laravel-fpm php artisan migrate --force
docker compose -f compose.prod.yml up -d
```

Fresh installations use the English initial schema. Legacy identifiers exist only in migration mappings and regression fixtures needed to verify upgrades and rollbacks. Rollback also requires a matching application version.

### Environment and volume safety

When switching Compose files, remove obsolete containers without deleting data:

```sh
docker compose -f compose.dev.yml up -d --build --remove-orphans
```

**Do not run `docker compose down -v`: it deletes persistent data.**

The logical data volumes are `fuat-db-data` and `fuat-laravel-storage`. `FUAT_DATABASE_VOLUME` and `FUAT_STORAGE_VOLUME` select their physical Docker volume names. Existing installations must retain their current names in the private root `.env`; changing a name selects a different volume rather than migrating its contents. New installations default to `fuat_fuat-db-data` and `fuat_fuat-laravel-storage`.

Inspect runtime environment settings without confusing them with frontend build arguments:

```sh
docker compose -f compose.dev.yml exec <service> printenv TZ
```

| Service | Address or purpose |
|---|---|
| `fuat-db` | PostgreSQL 15; development host port 5433 by default |
| `fuat-laravel-api` | http://localhost:8000; API documentation at http://localhost:8000/docs/api |
| `fuat-panel` | http://localhost:5174; administration panel |

Health endpoints are `GET /health/live` (process availability) and `GET /health/ready` (PostgreSQL availability).

Use the credentials configured in `backend/.env`. The example template uses:

```sh
curl -s http://localhost:8000/auth/login \
  -H 'Content-Type: application/json' \
  -d '{"email":"admin@fuat.local","password":"FuatAmca.Password.2026"}'
```

## Roles and authorization

| Role | Permissions |
|---|---|
| `Admin` | Apartment settings, panel users, members, transactions, accruals, and announcements |
| `AssistantAdmin` | Member and announcement management, plus read access |
| `Treasurer` | Transactions and accruals, plus read access |
| `Auditor` | Read-only access |

Apartment-scoped requests check the user's membership in `ApartmentUsers`; unauthorized access returns HTTP 403 Problem Details. If exactly one apartment exists, administrators receive access during login. Multiple apartments require explicit assignment. Existing sessions receive newly granted access on their next login.

## API

### Authentication

| Method | Path | Contract |
|---|---|---|
| POST | `/auth/login` | `{email,password}` → opaque Sanctum access token, refresh token, roles, apartments |
| POST | `/auth/refresh-token` | `{refreshToken}` → token rotation; reuse revokes refresh sessions |
| POST | `/auth/logout` | `{refreshToken}` → revoked session count |
| GET | `/auth/me` | Profile, roles, and authorized apartments |

Send access tokens as `Authorization: Bearer <accessToken>`.

### Panel users

`GET|POST /panel-users`, `PUT|DELETE /panel-users/{userId}`, `POST /panel-users/{userId}/reset-password`, and `GET /roles`.

Deletion deactivates an account. The last active administrator is protected; users cannot deactivate themselves or grant access to apartments outside their authority.

### Apartments

`POST|GET /apartments`, `GET|PUT /apartments/{apartmentId}`, and `GET|PUT /apartments/{apartmentId}/expense-settings`.

Creation grants the creator access and initializes four expense settings. Lists include member counts, total debt, and total credit.

### Members

`GET|POST /members`, `GET|PUT|DELETE /members/{memberId}`, and `GET /members/export?format=xlsx|pdf`.

Create/update bodies contain `apartmentId`; list/detail/delete/export requests require it in the query.

Example: `GET /members?apartmentId=<id>&search=Alice&activeOnly=true&sortBy=fullName&sortDirection=asc&page=1&pageSize=25`.

List/export sorting supports `fullName`, `createdAt`, `unitNumber`, and `balance`. Exports are limited to 5000 rows and named `member-list-{slug}-{UTC yyyyMMdd-HHmm}.xlsx|pdf`.

Member and transaction lists use a `page: {items,page,pageSize,totalCount,totalPages}` envelope. Announcement lists return that pagination object directly.

Required member details include first name, last name, unit number, a ten-digit mobile number without a leading zero, and `residentType` (`Owner` or `Tenant`). Tenants require owner contact details. Rows include `balance` and `balanceStatus`: `InDebt`, `InCredit`, or `Balanced`.

### Transactions

`GET|POST /transactions`, `DELETE /transactions/{transactionId}`, `POST /transactions/accruals`, and `GET /transactions/overdue-balances`.

Creation/accrual bodies contain `apartmentId`; list/delete/overdue queries require it. A transaction body includes `memberId`, `expenseType`, `direction`, `amount`, and optional `transactionDate`, `dueDate`, and `description`.

Expense types are `Dues`, `Fuel`, `BuildingRepairs`, and `OtherExpenses`. Directions are `Accrual` and `Payment`.

- Monthly accrual creation is idempotent.
- Individual-boiler heating produces zero fuel accruals.
- Building repairs are not charged to tenants.
- Each transaction updates `MemberBalances` and `MemberBalanceItems` atomically. Lists read these aggregates instead of summing the ledger.

### Announcements

`POST|GET /announcements` and `PUT|DELETE /announcements/{announcementId}`.

Create/update bodies contain `apartmentId`; list/delete queries require it. Content fields are `title`, `content`, `publishedOn`, `expiresOn`, and `isActive`.

## Frontend checks

From `frontend`, use `npm run typecheck`, `npm test`, and `npm run build`. Browser tests use `npx playwright test` against the compiled preview server.

The frontend lockfile includes security updates for runtime and development
dependencies. Vite stays on the patched 6.x line; Playwright is pinned to 1.65.1
and Vue type-checking uses `vue-tsc` 3.x. The `js-beautify` subtree overrides
`editorconfig` and `glob` to patched major versions because its declared ranges
still select vulnerable releases. These overrides are scoped to the formatter
used by Vue Test Utils; remove them when upstream accepts patched versions.
Use the project's Node 22 Docker environment for installation and checks.
Run `npm audit` without `--omit=dev` to include the build and test toolchain.
After upgrading Playwright, run `npx playwright install chromium` on the browser
test runner so its Chromium revision matches the pinned package.