# 21 - Testing and Quality Guide

> Audience: developers, reviewers, and release managers.
> Related documents: [14 - System Test Cases and Flow](14-system-test-cases-and-flow.md)
> for written acceptance cases, [15 - Mobile Companion App](15-mobile-stock-count.md)
> for the mobile client, and [20 - Operations Runbook](20-operations-runbook.md)
> for deployment verification.

## 1. Purpose

This guide explains how the DISCO IMS is tested, what the automated suite
covers, how to run it locally, and which manual checks are still required
before a release. It is the practical companion to the written test cases in
document 14.

## 2. Test stack

| Layer | Tool | Notes |
|-------|------|-------|
| Test runner | Pest 4 on PHPUnit 12 | `vendor/bin/pest`; PHPUnit XML config in `phpunit.xml` |
| Application tests | Laravel feature tests | Livewire components, services, policies, jobs, HTTP endpoints |
| Database | MySQL `ims_testing` | `RefreshDatabase` migrates fresh for each test |
| Browser end-to-end | None | No Dusk/Playwright suite; UI behaviour is covered through Livewire tests and manual checks |
| Front-end build | Vite 6 + Tailwind 4 | `npm run build` |
| PHP style | Laravel Pint | `vendor/bin/pint --test` |
| Mobile types | TypeScript | `npx tsc --noEmit` in `mobile/` |
| Mobile lint | Expo ESLint config | `npm run lint` in `mobile/` |
| Mobile environment | Expo Doctor | `npx expo-doctor` |

The suite is deliberately service-oriented: business rules are asserted at the
domain-service layer, while screen tests prove that the Livewire components
call those services and enforce permissions. This keeps most regressions
detectable without a browser.

## 3. Test environment

`phpunit.xml` pins the following values, so no manual `.env.testing` is needed:

```xml
<env name="APP_ENV" value="testing"/>
<env name="DB_CONNECTION" value="mysql"/>
<env name="DB_DATABASE" value="ims_testing"/>
<env name="DB_USERNAME" value="root"/>
<env name="DB_PASSWORD" value="root"/>
<env name="CACHE_STORE" value="array"/>
<env name="SESSION_DRIVER" value="array"/>
<env name="QUEUE_CONNECTION" value="sync"/>
<env name="MAIL_MAILER" value="array"/>
<env name="BCRYPT_ROUNDS" value="4"/>
```

Consequences:

- The test database is separate from development data (`ims`) and is rebuilt
  by `RefreshDatabase`.
- Queued jobs run inline under the `sync` connection unless a test fakes the
  queue. Tests that assert dispatch use `Queue::fake()`.
- Mail is captured by the array transport; notification tests assert rows in the
  `notifications` table and the bell/inbox components rather than sending
  email.
- Sessions and cache are in memory, so tests do not depend on Redis.

PHP 8.2+ is required; the development workstation currently runs PHP 8.5 with
the MySQL PDO driver. SQLite is not used because the local PHP build has no
`pdo_sqlite`; migrations are written to run on both MySQL and PostgreSQL.

## 4. Running the suite

From `pims/`:

```bash
# Everything (unit + feature).
vendor/bin/pest

# One domain.
vendor/bin/pest tests/Feature/Stocktaking

# One file.
vendor/bin/pest tests/Feature/Catalog/CatalogTest.php

# One test by name.
vendor/bin/pest --filter="edits an item class"

# Stop on first failure, show slow tests.
vendor/bin/pest --stop-on-failure --profile
```

Notes:

- A full run takes roughly 15-30 minutes on the development machine because
  each of the ~365 tests migrates and seeds MySQL. Run domain by domain when
  iterating, and use a generous timeout for the complete suite.
- If PHP's memory limit is low, pass
  `php -d memory_limit=512M vendor/bin/pest`.
- `php artisan test` is equivalent and accepts the same `--filter` option.
- Tests must not depend on execution order. Every test seeds what it needs and
  uses factories with unique values.

## 5. Suite layout and coverage map

```
tests/
  Pest.php                 # global bindings: TestCase, RefreshDatabase, fixture traits
  TestCase.php
  Concerns/                # domain fixture builders shared by tests
  Fixtures/                # FakeApprovableDocument
  Unit/                    # Decimal helpers (6 tests)
  Feature/
    Administration/        # users, roles, settings, document sequences
    Auth/                  # login, verification, password reset/confirmation/update, registration
    Catalog/               # item/category services, forms, spreadsheet import/upsert
    Distribution/          # requisitions, issues, transfers, returns, policies
    Inventory/             # reservations, valuation, ledger reconciliation
    Notifications/         # bell, inbox, delivery, low stock, mail settings, lifecycle
    Organization/          # organization scoping
    Procurement/           # PR, RFQ, quotations, evaluation, PO, amendments
    Receiving/             # SRA, verification, inspection, GRN, supplier returns
    Reporting/             # catalogue, services, exports, snapshots, screens
    Stocktaking/           # counts, adjustments, import, policies, UI, mobile API
    Supplier/              # supplier master data
    Warehouse/             # warehouse access and scoping
    Workflow/              # approval engine, UI, end-to-end workflow
```

Current test counts by area:

| Area | Tests | Primary coverage |
|------|-------|------------------|
| Administration | 22 | User lifecycle, role assignment, permission gates, settings, SMTP settings, document sequences |
| Application smoke | 4 | Phase 1 index and detail screens, activity log, administration gating |
| Auth | 20 | Sign-in, registration, email verification, password reset, confirmation, password update |
| Catalog | 26 | Items, categories, units, NIV/GL code generation, specification and unit handling, spreadsheet import, upsert by code, form validation |
| Distribution | 65 | Material requisitions, department auto-detection and multi-destination splitting, reservations and backorders, issues and acknowledgement, transfers and in-transit stock, returns and condition routing, policy scope, mobile API |
| Inventory | 18 | Reservation lifecycle, valuation, FIFO layers, ledger/balance reconciliation, mismatch detection |
| Notifications | 29 | Bell counts, inbox read state, queued delivery, low-stock alerts, document lifecycle events, mail settings |
| Organization | 4 | Organization scoping and access boundaries |
| Procurement | 52 | Requisition approval, RFQs, quotations, weighted evaluation, purchase orders, amendments, numbering |
| Receiving | 8 | Receipt advice, delivery verification, inspection gate, GRN posting idempotency, supplier returns |
| Reporting | 24 | Report catalogue, services, filters and scope, CSV/Excel/PDF exports, snapshots, report screens, KPI gating |
| Stocktaking | 45 | Full/cycle/blind counts, snapshots, recounts, variance review, adjustments, count import, policies, UI, mobile API |
| Supplier | 11 | Supplier master data and validation |
| Warehouse | 6 | Warehouse access levels and data scope |
| Workflow | 32 | Approval flows, stages, conditions, delegation, escalation, UI, end-to-end approvals |
| Unit | 6 | `Decimal` helpers and a framework smoke test |
| Feature example | 1 | Framework HTTP smoke test |

The counts above are a guide, not a contract; add tests with each change and
update this table when a domain grows materially. They currently sum to **373
tests (367 feature, 6 unit)**.

## 6. How tests are built

### 6.1 Global bindings

`tests/Pest.php` binds `Tests\TestCase` and `RefreshDatabase` to everything in
`tests/Feature`, then attaches fixture traits per domain:

| Trait | Applied to |
|-------|------------|
| `BuildsProcurementFixtures` | `Feature/Procurement` |
| `BuildsReceivingFixtures` | `Feature/Receiving` |
| `BuildsDistributionFixtures` | `Feature/Distribution` |
| `BuildsStocktakingFixtures` | `Feature/Stocktaking` |
| `BuildsReportingFixtures` | `Feature/Reporting` |

`BuildsInventoryFixtures` is available for tests that need ledger helpers.

### 6.2 Fixtures and factories

- `database/factories` contains one factory per aggregate and line model.
- `tests/Concerns` contains helpers that build approved documents, posted
  stock, warehouses, and users with roles; prefer them over hand-building
  multi-step flows.
- `tests/Fixtures/FakeApprovableDocument.php` simulates an approvable document
  for approval-engine tests without pulling in a real domain module.
- Factories generate unique codes; tests that assert numbering or immutability
  set codes explicitly.

### 6.3 Common patterns

```php
beforeEach(function () {
    $this->seed([PermissionSeeder::class, RoleSeeder::class]);
});

it('rejects a negative standard cost', function () {
    $this->actingAs(User::factory()->superAdmin()->create());
    // ... assert the service or Livewire component rejects the input
});
```

- Seed `PermissionSeeder` and `RoleSeeder` before any test that checks
  policies or `@can` rendering.
- Use `User::factory()-><role>()` states rather than manually syncing roles.
- Assert money and quantities as fixed-precision strings
  (`->toBe('4500.5000')`), not floats.
- Use `Livewire::test(Component::class)` for screen behaviour, including
  `assertHasNoErrors`, `assertForbidden`, and database assertions after
  `call('save')`.
- Use `Bus::fake()` for dispatched jobs (or `Queue::fake()` for plain queued
  jobs), and `Mail::fake()`, `Notification::fake()`, and `Storage::fake()`
  rather than allowing real side effects.
- Use `travelTo()` / `travel()` for approval deadlines, reservation expiry, and
  scheduled jobs; restore time automatically at test end.

## 7. Adding a test: checklist

1. Put the test in the domain folder that owns the behaviour.
2. Seed roles and permissions if the path touches authorization.
3. Build the smallest valid state through factories or a fixture trait.
4. Assert both the happy path and the guard that should block it (permission,
   scope, status transition, segregation of duties, negative stock, decimal
   precision).
5. For a new screen, add a Livewire test that proves the route/component is
   gated and that save calls the domain service.
6. For a new report or export, assert scope, filters, and the file response
   type.
7. Run the file, then the domain, then Pint.
8. Update the counts in this guide if the domain changes materially.

## 8. Static and build quality gates

Run these before opening a pull request or deploying:

```bash
vendor/bin/pint --test
vendor/bin/pest tests/Feature/<changed-domain>
npm run build
```

Inside `mobile/`:

```bash
npx tsc --noEmit
npm run lint
npx expo-doctor
```

Notes:

- No PHPStan/Larastan or Psalm baseline is configured; type safety relies on
  the suite, Pint, and review. Adding Larastan is a reasonable future
  improvement, but it will surface a large initial backlog.
- Blade templates are not statically analysed. Compile them with
  `php artisan view:cache` and clear with `php artisan view:clear` when
  changing shared layouts.
- `npm run build` must pass before deploy; production serves built assets, not
  the Vite dev server.
- `expo-doctor` should report no dependency or configuration issues. The
  mobile project is pinned to Expo SDK 58.

## 9. Mobile app verification

Automated coverage is on the API side. `tests/Feature/Stocktaking/MobileStockCountApiTest.php`
(6 tests, 45 assertions) covers sign-in, unauthorized access, the count list,
starting a count, item listing/search, quantity entry, and blind-count masking.
`tests/Feature/Distribution/MobileDistributionApiTest.php` (4 tests, 130
assertions) covers the distribution workspace end to end: requisition
create/submit with the default department and required-by date,
multi-destination assignment with per-item quantities and one auto-created
draft issue per destination, permission flags, issue create/post/acknowledge and
return lines, transfer create/submit/dispatch/receive with discrepancy
resolution, and material return create/assess/post.

Manual checks on a device or emulator (online only):

| Check | Expected |
|-------|----------|
| Sign in with a valid, verified user | Token stored securely; lands on the count list |
| Sign in with a bad password | Clear error; no token stored; throttling after repeated attempts |
| Sign in as a user without stock-count permission | No counts visible; API returns 403 |
| Count list search and status filter | Matching counts only; search uses document number or scope description |
| Pull to refresh and pagination | New page loads without duplicating rows |
| Open an assigned count and start it | Status becomes counting; snapshot captured |
| Search items and enter a quantity | Line saves; totals update |
| Blind count | Expected quantity is not displayed or returned by the API |
| Documents hub | Four modules listed with live open-document counts |
| Create a requisition from the app | Draft saved; submit and reserve actions appear only when permitted |
| Create an issue from a reserved requisition | Draft issue saved; posting moves stock and returns refreshed flags |
| Dispatch and receive a transfer | Quantities validated against the remainder; damaged/missing create discrepancies |
| Resolve a transfer discrepancy | Pending variance closes; transfer completes when all lines are accounted for |
| Return material against a posted issue | Returnable lines load; assessment requires accepted + rejected = returned |
| Background the app and return | Session persists until token expiry (30 days) |
| Log out | Token revoked; login screen shown |

## 10. Manual release smoke checklist

Automated tests do not replace a short end-to-end pass on staging:

- [ ] Sign in as Super Administrator and as a narrow operational role.
- [ ] Open the dashboard; KPI cards respect permissions.
- [ ] Create or edit a catalog item, including item class, and save.
- [ ] Upload a small category and item spreadsheet; confirm created/updated
      counts and no unexpected row errors.
- [ ] Walk one requisition through approval to purchase order.
- [ ] Receive against a PO through GRN and confirm stock increases.
- [ ] Issue stock to a department and acknowledge the issue.
- [ ] Run a small cycle count, post the adjustment, and confirm the ledger.
- [ ] Open two reports and export one CSV and one PDF.
- [ ] Check the notification bell, mark one read, and verify a low-stock
      notification.
- [ ] Confirm `/up`, queue processing, and scheduled jobs.
- [ ] Complete one mobile count against staging.
- [ ] Create, submit, and reserve a requisition from the mobile app.
- [ ] Run one transfer through dispatch, receipt, and discrepancy resolution on the mobile app.

## 11. Suggested CI pipeline

No CI configuration is committed yet. A minimal pipeline for GitHub Actions
that mirrors the local gates:

```yaml
name: ci

on:
  push:
  pull_request:

jobs:
  test:
    runs-on: ubuntu-latest
    services:
      mysql:
        image: mysql:8.4
        env:
          MYSQL_ROOT_PASSWORD: root
          MYSQL_DATABASE: ims_testing
        ports: ['3306:3306']
        options: >-
          --health-cmd="mysqladmin ping -proot"
          --health-interval=10s --health-timeout=5s --health-retries=10
    steps:
      - uses: actions/checkout@v4
      - uses: shivammathur/setup-php@v2
        with:
          php-version: '8.3'
          extensions: mbstring, pdo_mysql, bcmath
      - run: composer install --no-interaction --prefer-dist
      - run: cp .env.example .env && php artisan key:generate
      - run: vendor/bin/pint --test
      - run: php artisan test
      - uses: actions/setup-node@v4
        with:
          node-version: '20'
      - run: npm ci && npm run build
```

If CI runs on MySQL 8.4 rather than the local MySQL 9.x, treat it as a
compatibility check; the production target is PostgreSQL 16+, so add a
PostgreSQL job before go-live.

## 12. Known gaps and improvement backlog

- No browser end-to-end suite; cross-page navigation and JavaScript-heavy
  behaviour rely on manual checks.
- No code coverage threshold or mutation testing.
- No static analysis (Larastan/Psalm) in the pipeline.
- No automated mobile UI tests; the mobile client is verified by API tests and
  a manual device pass.
- Mobile is online-only by design; offline queueing is not tested because it is
  not implemented.
- The suite is MySQL-bound locally; PostgreSQL runs are only exercised in the
  production-hardening phase.
- Full-suite runtime is long enough that developers should run the affected
  domain first and reserve a full run for pre-merge or CI.
