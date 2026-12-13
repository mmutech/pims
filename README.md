# Procurement and Inventory Management System (DISCO IMS)

Procurement and inventory management platform for an electricity distribution company (DISCO), built as a modular monolith with Laravel 12, Livewire 3, Flux UI, Tailwind 4, Spatie Permission/Activitylog, and Pest.

## Status

| Phase | Scope | Status |
|-------|-------|--------|
| 1 | Foundation, RBAC, organization, warehouses, master data, admin shell | Implemented |
| 2 | Configurable approval engine | Implemented |
| 3 | Procurement: PR, RFQ, quotations, evaluation, PO, amendments | Implemented |
| 4 | Receiving: SRA, delivery verification, quality inspection, GRN, supplier returns | Implemented |
| 5 | Inventory engine: dimensions, transactions, ledger, balances, reservations, valuation, FIFO layers | Implemented |
| 6 | Distribution: requisitions, issues, acknowledgements, backorders, transfers, returns, project consumption | Implemented |
| 7 | Inventory control: adjustments, stocktaking, variance analysis, reconciliation | Implemented |
| 8 | Reporting and exports: dashboard KPIs, report centre, Excel/CSV/PDF exports, scheduled snapshots | Implemented |
| 9 | Production hardening and deployment | Planned |

Notifications (in-app bell, inbox, low-stock and document-lifecycle alerts, encrypted SMTP settings), create-or-update spreadsheet imports for categories and items, item-level item class, and a React Native companion app for stock counts and distribution documents are also implemented.

Architecture and design records live in [`docs/`](docs/README.md); operational and user guides are documents 16–22 there.

## Requirements

- PHP 8.2+ (tested on PHP 8.5)
- Composer
- Node.js 20+ and npm
- MySQL 9.x (local) or PostgreSQL 16+ (production target)
- Redis + Horizon in production; database cache/queue are used locally

## Local setup

```bash
composer install
npm install
cp .env.example .env
php artisan key:generate
php artisan migrate:fresh --seed
npm run build
php artisan serve --host=127.0.0.1 --port=8000
```

## Mobile companion app

The Expo/React Native app in [`mobile/`](mobile/README.md) connects to the
Laravel API. Follow its setup instructions to configure a reachable API URL and
run the app on a device or emulator. Besides stock counts, it covers the
distribution workspace: material requisitions, stock issues, stock transfers,
and material returns. The API uses Sanctum bearer tokens and the existing domain
services and authorization policies.

Local defaults in `.env` use MySQL database `ims` (`root`/`root`), database cache/queue/session, `MAIL_MAILER=log`, and `REDIS_CLIENT=predis`.

## Demo accounts

All seeded demo users use password `password`.

| Email | Role |
|-------|------|
| `admin@jedplc.com` | Super Administrator |
| `sysadmin@jedplc.com` | System Administrator |
| `executive@jedplc.com` | Executive |
| `procurement.manager@jedplc.com` | Procurement Manager |
| `procurement.officer@jedplc.com` | Procurement Officer |
| `inventory.officer@jedplc.com` | Inventory Officer |
| `store.officer@jedplc.com` | Store Officer |
| `project.manager@jedplc.com` | Project Manager |
| `requester@jedplc.com` | Department Requester |
| `auditor@jedplc.com` | Auditor |
| `jos.manager@jedplc.com` | Inventory Officer (Jos Metro) |
| `quality.inspector@jedplc.com` | Quality Inspector |

Change or deactivate these accounts before production. See the
[Administration Guide](docs/17-administration-guide.md) and
[Operations Runbook](docs/20-operations-runbook.md).

## Core rules

1. All stock movements go through `App\Domain\Inventory\Services\InventoryPostingService`.
2. `stock_ledger` is append-only; corrections are compensating transactions.
3. Balances are projections updated only by the posting service under row locks.
4. Negative available stock is rejected at posting time.
5. Quantities and money use fixed-precision decimals, never floats.
6. Approval configuration is data, not code branches in domain modules.
7. Posted documents are immutable; changes use reversal, cancellation, or a new revision.
8. Organization and warehouse scope is enforced in policies and re-checked in services.
9. Every state transition is auditable through Activitylog and domain documents.
10. Rejected or quarantined received goods never enter available stock.

## Testing and quality

```bash
vendor/bin/pest
vendor/bin/pint --test
npm run build
```

Inside `mobile/`:

```bash
npx tsc --noEmit
npm run lint
npx expo-doctor
```

Tests use MySQL `ims_testing` because the local PHP build has no `pdo_sqlite`. Migrations are written to run on both MySQL and PostgreSQL.

The suite contains **372 automated tests** (366 feature, 6 unit). Recent targeted verification: Catalog **26 tests / 140 assertions**, notifications **29 tests**, the mobile stock-count API **6 tests / 45 assertions**, and the mobile distribution API **3 tests / 100 assertions**. The last complete baseline before the notification and mobile additions was **347 tests / 1637 assertions**. A full run takes roughly 15 to 30 minutes on this workstation; see the [Testing and Quality Guide](docs/21-testing-and-quality-guide.md) for the coverage map, conventions, and release checks.

## Documentation

- [Architecture](docs/01-system-architecture.md)
- [Business processes](docs/02-business-processes.md)
- [Database schema](docs/03-database-schema.md)
- [ERD](docs/04-erd.md)
- [Migration plan](docs/05-migration-plan.md)
- [Model relationships](docs/06-model-relationships.md)
- [Enums](docs/07-enums.md)
- [Approval workflow](docs/08-approval-workflow-spec.md)
- [Inventory posting engine](docs/09-inventory-posting-engine-spec.md)
- [Roadmap](docs/10-roadmap.md)
- [Permission matrix](docs/11-permission-matrix.md)
- [UI navigation and screens](docs/12-ui-navigation-and-screens.md)
- [Phase 1 foundation design](docs/13-phase1-foundation-design.md)
- [System test cases and flow](docs/14-system-test-cases-and-flow.md)
- [Mobile companion app](docs/15-mobile-stock-count.md)
- [User guide](docs/16-user-guide.md)
- [Administration guide](docs/17-administration-guide.md)
- [Data import reference](docs/18-data-import-reference.md)
- [API reference](docs/19-api-reference.md)
- [Operations runbook](docs/20-operations-runbook.md)
- [Testing and quality guide](docs/21-testing-and-quality-guide.md)
- [Glossary](docs/22-glossary.md)
