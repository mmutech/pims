# 15 — Mobile Companion App

React Native (Expo) companion app for physical inventory work: counting stock
after a count is scheduled in the web application, and running the distribution
document lifecycle (material requisitions, stock issues, stock transfers, and
material returns) from a phone or tablet.

## Location and stack

- App: `mobile/` (Expo SDK 58, React Native, Expo Router, TypeScript).
- Session storage: `expo-secure-store` (30-day Sanctum bearer token).
- Backend: Laravel Sanctum API under `/api/v1`, reusing the existing domain
  services and policies for stock counts and distribution.
- Navigation: native tabs for **Home** (stock counts), **Documents** (module
  hub), and **Profile**. Each module has list, search, status filters, detail,
  and lifecycle actions.

## Sign-in

`POST /api/v1/login` accepts `email` and `password` and returns a bearer token
plus the signed-in user. Only active, email-verified accounts are accepted.
`GET /api/v1/me` refreshes the profile and `DELETE /api/v1/logout` revokes the
current token.

## Endpoints

### Stock counts

| Method | Path | Purpose |
| --- | --- | --- |
| `GET` | `/api/v1/stock-counts` | Paginated counts the user may view; supports `search` and `status`. |
| `GET` | `/api/v1/stock-counts/{count}` | Count summary and paged items; supports `items_page` and `items_search`. |
| `POST` | `/api/v1/stock-counts/{count}/start` | Starts a draft count through `StockCountService::start()`. |
| `POST` | `/api/v1/stock-counts/{count}/entries` | Records one or more `{stock_count_item_id, counted_quantity, notes?}` entries through `StockCountService::recordCount()`. |

### Catalog and distribution

| Method | Path | Purpose |
| --- | --- | --- |
| `GET` | `/api/v1/catalog/items` | Active item lookup for requisition, transfer, and return lines. |
| `GET/POST` | `/api/v1/material-requisitions` | List or create requisitions. |
| `GET` | `/api/v1/material-requisitions/options` | Department, warehouse, cost centre, project, and priority options. |
| `GET/PUT` | `/api/v1/material-requisitions/{requisition}` | Detail or edit a draft. |
| `POST` | `/api/v1/material-requisitions/{requisition}/submit` | Submit for approval. |
| `POST` | `/api/v1/material-requisitions/{requisition}/reserve` | Reserve stock for an approved requisition. |
| `POST` | `/api/v1/material-requisitions/{requisition}/assign-warehouse` | Assign one or more destination warehouses with per-item quantities; reserves stock and auto-creates a draft issue per destination. |
| `POST` | `/api/v1/material-requisitions/{requisition}/cancel` | Cancel with a reason. |
| `GET/POST` | `/api/v1/stock-issues` | List issues or create one from a reserved requisition. |
| `GET` | `/api/v1/stock-issues/create-options` | Requisitions with open reservations and outstanding lines. |
| `GET` | `/api/v1/stock-issues/{issue}` | Issue detail and action flags. |
| `GET` | `/api/v1/stock-issues/{issue}/return-lines` | Returnable lines and batch options for a posted issue. |
| `POST` | `/api/v1/stock-issues/{issue}/post` | Post the issue. |
| `POST` | `/api/v1/stock-issues/{issue}/reverse` | Reverse a posted issue with a reason. |
| `POST` | `/api/v1/stock-issues/{issue}/cancel` | Cancel with a reason. |
| `POST` | `/api/v1/stock-issues/{issue}/acknowledge` | Record recipient acknowledgement. |
| `GET/POST` | `/api/v1/stock-transfers` | List transfers or create a draft. |
| `GET` | `/api/v1/stock-transfers/options` | Source and destination warehouse options. |
| `GET/PUT` | `/api/v1/stock-transfers/{transfer}` | Detail or edit a draft. |
| `POST` | `/api/v1/stock-transfers/{transfer}/submit` | Submit for approval. |
| `POST` | `/api/v1/stock-transfers/{transfer}/dispatch` | Dispatch approved quantities, with batches when required. |
| `POST` | `/api/v1/stock-transfers/{transfer}/receive` | Receive a posted dispatch and record damaged or missing quantities. |
| `POST` | `/api/v1/stock-transfers/{transfer}/discrepancies/{discrepancy}/resolve` | Resolve a pending variance. |
| `POST` | `/api/v1/stock-transfers/{transfer}/cancel` | Cancel with a reason. |
| `GET/POST` | `/api/v1/material-returns` | List returns or create one against a posted issue. |
| `GET` | `/api/v1/material-returns/options` | Warehouses, return types, conditions, dispositions, and posted issues. |
| `GET/PUT` | `/api/v1/material-returns/{return}` | Detail or edit a draft. |
| `POST` | `/api/v1/material-returns/{return}/assess` | Record inspection assessments. |
| `POST` | `/api/v1/material-returns/{return}/post` | Post accepted quantities back to stock or quarantine. |
| `POST` | `/api/v1/material-returns/{return}/cancel` | Cancel with a reason. |

All endpoints require `auth:sanctum` and re-check the relevant policy,
including warehouse scope and document status. Count item lists load on demand
by item name or code so large counts stay fast; distribution lists paginate at
30 records per request. Detail responses include server-derived permission flags
(`can_submit`, `can_reserve`, `can_post`, `can_dispatch`, `can_receive`,
`can_assess`, `can_cancel`, and similar), and the app only shows actions that
are currently allowed.

## Behaviour

### Stock counts

- The list screen shows counts at the user's warehouses with progress, status,
  search, status filters, pull-to-refresh, and infinite scroll.
- Opening a draft count shows the **Start stock count** action. Starting
  snapshots the current stock and moves the count to `counting`; the existing
  service rejects empty scopes and states the reason in the UI.
- Once counting is open, the user searches for an item and keys the physical
  quantity. Multiple edits can be saved in one request; negative and
  over-precision quantities are rejected by the API validator and domain
  service.
- Blind counts return `expected_quantity: null` and never expose the system
  quantity or variance to the device.

### Documents workspace

The **Documents** tab lists the four distribution modules with live counts.

- **Material requisitions** — create a request for a department or project,
  add catalog lines with requested quantities, submit it for approval, and cancel
  when it is no longer needed. The requesting department is prefilled from the
  requester's profile and the required-by date uses a calendar picker. Once
  approved, an inventory officer can tick one or more destination warehouses,
  enter the quantity each provides per line, and save; the API reserves the stock
  and auto-creates a draft issue for every selected destination. A requisition
  with a single destination and reserved stock offers **Create stock issue**.
- **Stock issues** — open the issues auto-created from a destination assignment,
  or create one from a requisition that has an open stock reservation, enter
  quantities per reserved line, post it to move stock, record recipient
  acknowledgement, reverse a posting with a reason, or cancel a draft. A posted
  issue offers **Create return**.
- **Stock transfers** — create a transfer between two warehouses, submit it for
  approval, dispatch approved quantities (selecting a batch for batch-tracked
  items), receive a posted dispatch, and record received, damaged, and missing
  quantities. Pending variances are resolved from the detail screen with a
  write-off, return to source, carrier claim, or replacement.
- **Material returns** — select a posted stock issue, load its returnable
  lines, choose condition and batch where required, and create the return.
  Inspectors assess each line (condition, disposition, accepted and rejected
  quantities, findings); accepted quantities are posted back to stock or
  quarantine. Drafts can be cancelled with a reason.

All state transitions remain server-side; the app never writes to the database
directly and never bypasses approval, reservation, or posting rules. When an
action fails, the API's `422` message is shown without discarding the user's
input.

## Run locally

1. Start Laravel so it is reachable from the device (`php artisan serve
   --host=0.0.0.0`).
2. Copy `mobile/.env.example` to `mobile/.env` and set
   `EXPO_PUBLIC_API_URL` to the server's `/api/v1` address:
   - Android emulator: `http://10.0.2.2:8000/api/v1`
   - iOS simulator: `http://localhost:8000/api/v1`
   - Physical device: `http://<computer-lan-ip>:8000/api/v1`
3. From `mobile/`, run `npm install` then `npm start`, and open the project in
   Expo Go or an emulator.

## Verification

- Backend stock counts:
  `php vendor/bin/pest tests/Feature/Stocktaking/MobileStockCountApiTest.php`
- Backend distribution:
  `php vendor/bin/pest tests/Feature/Distribution/MobileDistributionApiTest.php`
- App: `npx tsc --noEmit` and `npx expo lint` from `mobile/`.

The app is online-only: it reads and writes through the live API and does not
queue counts or documents offline.
