# 20 - Operations Runbook

> Audience: system administrators, DevOps engineers, and on-call support.
> Companion documents: [17 - Administration Guide](17-administration-guide.md) for
> in-application settings, [05 - Migration Plan](05-migration-plan.md) for the
> production database target, and [21 - Testing and Quality Guide](21-testing-and-quality-guide.md)
> for release verification.

## 1. Scope

This runbook covers deployment, configuration, queue and scheduler operation,
backups, monitoring, upgrades, and common incident recovery for the DISCO IMS.
It assumes the application is deployed as a Laravel modular monolith with a
separate queue worker and scheduler process.

## 2. Runtime topology

| Component | Local development | Production target |
|-----------|-------------------|-------------------|
| Web application | `php artisan serve` on `127.0.0.1:8000` | Nginx + PHP-FPM (or an equivalent PHP application server) |
| Queue worker | `php artisan queue:work` / `composer dev` | Supervisor-managed `queue:work` or Laravel Horizon on Redis |
| Scheduler | `php artisan schedule:work` | Cron entry calling `php artisan schedule:run` every minute |
| Database | MySQL 9.x (`ims`) | PostgreSQL 16+ |
| Cache / session | Database | Redis |
| Mail | `MAIL_MAILER=log` or in-app SMTP settings | SMTP configured in **Administration > Settings**, mail enabled |
| File storage | `storage/app/private` | Persistent volume or shared storage; `storage:link` for public assets |
| Mobile API | Same application under `/api/v1` | Same application, HTTPS only |

The web process, queue worker, and scheduler must all run the same code
revision and read the same `.env` file. The mobile app talks to the same
application through Sanctum bearer tokens.

## 3. Prerequisites

- PHP 8.2 or newer with the extensions required by Laravel and the database
  driver (`pdo_mysql` or `pdo_pgsql`, `mbstring`, `openssl`, `tokenizer`, `xml`,
  `ctype`, `json`, `bcmath` if available).
- Composer 2.
- Node.js 20+ and npm (only for building front-end assets).
- MySQL 9.x locally or PostgreSQL 16+ in production.
- Redis 7+ and Supervisor (or an equivalent process manager) in production.
- A writable `storage/` and `bootstrap/cache/` directory.

## 4. First-time deployment

Run these steps once per environment. Replace `/var/www/pims` with the real
application path.

```bash
cd /var/www/pims

composer install --no-dev --optimize-autoloader
npm ci
npm run build

cp .env.example .env
php artisan key:generate

# Edit .env for database, cache, queue, session, mail, and APP_URL.

php artisan migrate --force
php artisan storage:link
php artisan optimize
```

Then start the long-running processes:

```bash
# One worker for the default queue.
php artisan queue:work --tries=3 --timeout=120

# Catalog item imports are dispatched on the database connection,
# so a database-connection worker is also required.
php artisan queue:work database --tries=3 --timeout=120

# Scheduler.
php artisan schedule:work
```

In production, run the workers and scheduler under Supervisor or systemd, and
replace `schedule:work` with a cron entry:

```cron
* * * * * cd /var/www/pims && php artisan schedule:run >> /dev/null 2>&1
```

If Redis and Horizon are used for the default queue, start Horizon instead of
the default worker. Horizon does not replace the database-connection worker
needed by catalog imports:

```bash
php artisan horizon
php artisan queue:work database --tries=3 --timeout=120
```

After the first deployment, sign in as a Super Administrator and create real
users. Seeded demo accounts must be changed or removed before go-live; see
section 11.

## 5. Environment configuration

The important groups are shown below. Values are examples, not production
secrets.

```dotenv
APP_NAME="Procurement and Inventory Management System"
APP_ENV=production
APP_KEY=base64:...
APP_DEBUG=false
APP_URL=https://ims.example.com

DB_CONNECTION=pgsql
DB_HOST=127.0.0.1
DB_PORT=5432
DB_DATABASE=ims
DB_USERNAME=ims
DB_PASSWORD=...

CACHE_STORE=redis
SESSION_DRIVER=redis
QUEUE_CONNECTION=redis
REDIS_CLIENT=predis
REDIS_HOST=127.0.0.1
REDIS_PORT=6379

MAIL_MAILER=smtp
MAIL_FROM_ADDRESS="no-reply@example.com"
MAIL_FROM_NAME="${APP_NAME}"

INVENTORY_ADJUSTMENT_APPROVAL_THRESHOLD=1000.00
INVENTORY_COUNT_TOLERANCE_QUANTITY=0.0000
INVENTORY_COUNT_TOLERANCE_VALUE=0.00
PROCUREMENT_ALLOW_UNSOURCED_ORDERS=false
REPORTS_EXPORT_ROW_LIMIT=50000
REPORTS_SLOW_MOVING_DAYS=90
REPORTS_EXPIRY_DAYS=90
REPORTS_SNAPSHOT_ROWS=200
```

Operational notes:

- `APP_DEBUG` must be `false` in production. Debug pages expose configuration
  and stack traces.
- `APP_KEY` must be backed up with the database. Changing it invalidates
  encrypted system settings, including the stored SMTP password.
- Application timezone is `UTC`. Display formatting is handled by the UI.
- Document numbering, low-stock notifications, negative-stock policy, and the
  mail SMTP account are stored in the `system_settings` table and managed from
  **Administration > Settings**. They are not all controlled by `.env`.
- `PROCUREMENT_ALLOW_UNSOURCED_ORDERS` defaults to `false`. Only enable it for
  documented emergency procurement with compensating controls.
- Report export row limit defaults to 50,000 rows per export. Raise it only
  after confirming available memory and time limits.

## 6. Queue operation

Two queues matter in practice:

| Queue | Connection | Used by | Worker |
|-------|------------|---------|--------|
| Default | `QUEUE_CONNECTION` (Redis in production) | Scheduled inventory and reporting jobs | Horizon or `queue:work` |
| Database | `database` | Catalog item import preparation and chunk processing | `queue:work database` |

Notifications are written to the database and emailed synchronously during the
request; they do not use a queue worker.

The catalog import pipeline dispatches `PrepareCatalogItemImport` and
`ProcessCatalogItemImportBatch` on the `database` connection. If no database
worker is running, uploads remain **Queued** and the progress bar never moves.

Useful commands:

```bash
php artisan queue:work database --tries=3 --timeout=120   # catalog imports
php artisan queue:restart                                 # graceful worker restart
php artisan queue:failed                                  # list failed jobs
php artisan queue:retry <uuid|all>                        # retry failed jobs
php artisan queue:forget <uuid>                           # discard one failure
php artisan queue:prune-failed --hours=168                # retention
php artisan horizon:terminate                             # restart Horizon after deploy
```

Job timeouts and retries are defined on the job classes. Catalog import jobs
retry three times with 10/30/60 second backoff and an 80 second timeout; large
files are split into 500-row chunks.

## 7. Scheduler

The scheduler must be running continuously, either through cron or
`php artisan schedule:work`. Verify with:

```bash
php artisan schedule:list
```

| Schedule | Command / job | Purpose |
|----------|---------------|---------|
| Hourly | `approvals:escalate` | Escalate overdue approval stages |
| Every 30 minutes | `approvals:expire` | Expire approval requests past their deadline |
| Daily at 00:00 | `approvals:expire-delegations` | End expired approval delegations |
| Hourly | `ExpireStockReservations` | Release expired stock reservations |
| Daily at 23:55 | `GenerateInventoryValuationSnapshots` | Capture daily inventory valuation |
| Daily at 00:15 | `ReconcileInventoryBalances` | Compare ledger, balances, and reservations |
| Daily at 23:45 | `GenerateReportSnapshots` | Capture configured report snapshots |

The scheduled jobs use `withoutOverlapping()` where appropriate. Do not run
duplicate schedulers against the same database; overlapping schedules can
produce duplicate snapshots or unnecessary lock contention.

## 8. Health checks and monitoring

| Check | How | Expected |
|-------|-----|----------|
| Application health | `GET /up` | HTTP 200 |
| Login page | `GET /login` | HTTP 200 over HTTPS |
| Queue depth | Horizon dashboard or `php artisan queue:monitor <connection>:<queue> --max=100` | No sustained backlog |
| Failed jobs | `failed_jobs` table, Horizon, or `queue:failed` | Empty or investigated |
| Scheduler heartbeat | `schedule:list`; check job timestamps | Jobs run on schedule |
| Database | Connection count, slow queries, disk | Within capacity |
| Disk | `df -h`, log and storage growth | Headroom for logs, exports, imports |
| Mail | Send a test notification after enabling mail | Delivery succeeds |
| Audit trail | **Administration > Activity Log** | Recent user actions recorded |

Logs are written according to `LOG_CHANNEL` and `LOG_STACK`. Use daily log
rotation in production and retain at least the incident-review window. Laravel
Pulse is not enabled by default; Horizon covers queue metrics when Redis is
used.

Alert on at least:

- `/up` failing.

- Queue wait time or failed-job count rising.
- Scheduler not running for more than one interval.
- Database connection or disk-space alerts.
- Repeated login or API throttling (mobile login is limited to 10 attempts per
  minute per client).

## 9. Backup and restore

### 9.1 What to back up

- Database (authoritative business data).
- `storage/app` (stored uploads and generated private files).
- `.env` or the deployment secret store (store encrypted, not in the database
  backup).
- `public/storage` link target if it is not reproducible.

Do not rely on database backups alone: uploaded import files and any stored
documents live on disk.

### 9.2 Database backup examples

MySQL:

```bash
mysqldump --single-transaction --routines --triggers \
  -u ims -p ims > /backups/ims-$(date +%F-%H%M).sql
```

PostgreSQL:

```bash
pg_dump -Fc -U ims -d ims -f /backups/ims-$(date +%F-%H%M).dump
```

Storage:

```bash
tar -czf /backups/pims-storage-$(date +%F).tar.gz /var/www/pims/storage/app
```

### 9.3 Restore procedure

1. Enter maintenance mode: `php artisan down --retry=60`.
2. Stop queue workers and the scheduler.
3. Restore the database from the chosen backup.
4. Restore `storage/app` with correct ownership and permissions.
5. Confirm `.env` matches the restored environment, especially `APP_KEY`.
6. Run `php artisan migrate --force` only if the backup predates required
   migrations.
7. Clear stale caches: `php artisan optimize:clear`.
8. Rebuild caches: `php artisan optimize`.
9. Restart workers and the scheduler.
10. Exit maintenance mode: `php artisan up`.
11. Smoke-test login, catalog, one stock movement, reports, and `/up`.

Test restore drills on a non-production copy at least quarterly. A backup that
has never been restored is not a verified backup.

## 10. Release and upgrade procedure

1. Announce the maintenance window if the release changes schema or queued
   job behaviour.
2. Take a database and storage backup.
3. Enable maintenance mode: `php artisan down --retry=60`.
4. Deploy the new code revision.
5. `composer install --no-dev --optimize-autoloader`
6. `npm ci && npm run build`
7. `php artisan migrate --force`
8. `php artisan optimize:clear && php artisan optimize`
9. `php artisan queue:restart` and, when Horizon is used,
   `php artisan horizon:terminate`.
10. Run smoke checks and `/up`.
11. Disable maintenance mode: `php artisan up`.
12. Monitor logs, failed jobs, and queue depth for at least one business hour.

Rollback:

- For code-only releases, redeploy the previous revision, rebuild caches, and
  restart workers.
- For schema changes, prefer a forward fix. If a migration must be rolled back,
  restore the database backup first; destructive migrations can lose data.
- Do not roll back code that is incompatible with already-migrated data without
  a tested migration plan.

## 11. Security operations

- **Demo accounts:** `UserSeeder` creates demo users such as
  `admin@jedplc.com` with password `password`. Never leave these accounts
  enabled in production. Change the password, rename the account for a real
  person, or deactivate it from **Administration > Users**.
- **New users:** create users through **Administration > Users**, assign the
  narrowest role, and set warehouse access explicitly. Users with no warehouse
  access cannot operate warehouse-scoped screens.
- **Roles:** change permissions through **Administration > Roles**. The
  permission catalogue and default role matrix are documented in
  [11 - Role & Permission Matrix](11-permission-matrix.md).
- **SMTP password:** stored encrypted in `system_settings`. Leaving the field
  blank on save keeps the current password. Rotate it from
  **Administration > Settings**.
- **APP_KEY rotation:** invalidates encrypted settings and existing encrypted
  payloads. Re-enter the SMTP password after rotation and plan for session
  invalidation.
- **Mobile tokens:** Sanctum bearer tokens are stored in the device secure
  store. Logging out revokes the current token. Revoke a lost device by
  deactivating the user or clearing personal access tokens.
- **API throttling:** mobile login is limited to 10 requests per minute per
  client. Repeated 429 responses indicate a credential-stuffing attempt or a
  misconfigured client.
- **Audit:** every significant state change is recorded through Activitylog and
  domain documents. Do not edit `activity_log`, `stock_ledger`, or posted
  document rows directly.
- **Least privilege:** Super Administrator is intentionally broad. Day-to-day
  operations should use Inventory Officer, Store Officer, or Procurement roles.

## 12. Incident runbooks

### 12.1 Catalog upload stays queued

1. Confirm the database queue worker is running:
   `php artisan queue:work database`.
2. Check `failed_jobs` and the upload dialog's row errors.
3. Confirm `storage/app/private` is writable and has free space.
4. Check the `catalog_item_imports` row for status, processed rows, and failure
   message.
5. Retry the job after fixing the cause: `php artisan queue:retry <uuid>`.

### 12.2 Approval request appears stuck

1. Open the request and confirm the current stage and assignee.
2. Run `php artisan approvals:expire` and `php artisan approvals:escalate` to
   apply configured deadlines.
3. Check delegation expiry with `php artisan approvals:expire-delegations`.
4. Confirm the assignee still has the required role and is active.
5. If the flow configuration is wrong, correct it in the approval flow screens
   and use the supported override path; do not edit stage rows directly.

### 12.3 Stock ledger and balances disagree

1. Do not edit `stock_balances` or `stock_ledger` manually.
2. Wait for or run `ReconcileInventoryBalances`; it compares the append-only
   ledger with balance projections and reservations.
3. Review the reconciliation output and the related transactions.
4. Correct data only through compensating movements, reversals, or an approved
   adjustment.
5. Escalate if the discrepancy cannot be explained by post-snapshot movements.

### 12.4 Notification emails are not sent

1. Confirm `mail.enabled` is on in **Administration > Settings**.
2. Confirm host, port, encryption, username, and from-address.
3. Re-enter the SMTP password if it was cleared or `APP_KEY` changed.
4. Notifications are sent synchronously; a slow or unreachable SMTP server
   slows the request that triggers the notification. Check for SMTP timeouts.
5. Check `storage/logs/laravel.log` and the mail provider's logs.
6. Send a test notification to a controlled mailbox.

### 12.5 Users cannot sign in

1. Confirm the user status is Active and the account is not locked by policy.
2. Confirm the user has a role and, for store operations, warehouse access.
3. Check session driver and database/Redis availability.
4. Check `APP_URL`, HTTPS termination, and cookie domain settings.
5. For mobile, confirm the API URL is reachable from the device and the token
   has not expired or been revoked.

### 12.6 Disk pressure

1. Identify growth in `storage/logs`, `storage/app/private/catalog-item-imports`,
   exports, and database size.
2. Prune old failed jobs and upload chunks according to retention policy.
3. Rotate and compress logs.
4. Move completed import source files and exports to archival storage.
5. Never delete the only copy of posted documents or the database backup files.

## 13. Routine maintenance calendar

| Frequency | Task |
|-----------|------|
| Daily | Review failed jobs, queue depth, scheduler activity, `/up`, and error logs |
| Weekly | Review audit log anomalies, user/role changes, disk growth, and backup success |
| Monthly | Test restore on a copy; review document sequences and report snapshots; rotate secrets as required |
| Quarterly | Restore drill, access review, dependency updates, PostgreSQL/Redis parity check |
| Annually | Review retention policy, disaster-recovery plan, and role matrix |

## 14. Go-live checklist

- [ ] Production `.env` reviewed; `APP_DEBUG=false`; `APP_URL` uses HTTPS.
- [ ] Database migrated and backed up.
- [ ] `APP_KEY` backed up securely.
- [ ] Storage linked and writable.
- [ ] Default and database queue workers running.
- [ ] Scheduler running; `schedule:list` verified.
- [ ] `/up` returns 200.
- [ ] Demo accounts changed or deactivated.
- [ ] Real users and narrow roles created.
- [ ] SMTP configured and test email received.
- [ ] Document sequences and company settings confirmed.
- [ ] Opening stock loaded and reconciled.
- [ ] Mobile app API URL configured and a test count completed.
- [ ] Backup and restore procedure verified.
