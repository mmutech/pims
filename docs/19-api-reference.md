# 19 - API Reference

The application exposes a small JSON API used by the React Native companion
app for stock counts and distribution documents. It is a versioned REST API
under `/api/v1`, authenticated with Laravel Sanctum bearer tokens, and protected
by the same permissions and policies as the web application.

- For the mobile app itself, see [15 - Mobile Companion App](15-mobile-stock-count.md).
- For the API tests, see [21 - Testing and Quality Guide](21-testing-and-quality-guide.md).
- For hosting and TLS, see [20 - Operations Runbook](20-operations-runbook.md).

## 1. Conventions

| Item | Detail |
|------|--------|
| Base path | `/api/v1` |
| Local example | `http://127.0.0.1:8000/api/v1` |
| Content type | `application/json` |
| Authentication | `Authorization: Bearer <token>` |
| Date format | ISO 8601, for example `2026-12-11T09:30:00+00:00` |
| Quantities | Decimal strings, up to four decimal places |
| Pagination | Laravel `data` + `meta` envelope |
| Rate limit | Login: 10 requests per minute per client. Authenticated endpoints use the default API limiter. |

Always send `Accept: application/json` so validation and authentication errors
are returned as JSON rather than an HTML redirect.

### 1.1 Versioning

The URL carries the major version (`v1`). Additive fields may be introduced
within a version. Removing or renaming fields requires a new major version.
There is no deprecation policy in force yet because the mobile app is the only
client; treat `v1` as stable for that app.

## 2. Authentication

### 2.1 Logging in

`POST /api/v1/login`

Request:

```json
{
  "email": "store.officer@jedplc.com",
  "password": "password"
}
```

Validation: `email` is required and must be an email; `password` is required.

Success `200`:

```json
{
  "token": "1|Xy7...long-token...",
  "user": {
    "id": 7,
    "name": "Tudun Wada Store Officer",
    "email": "store.officer@jedplc.com"
  }
}
```

Rules:

- The account must exist, the password must match, the status must be active,
  and the email address must be verified.
- Any failure returns `422` with an `errors.email` message:
  `These credentials are invalid or the account is unavailable.`
- The token is a Sanctum personal access token named `mobile`, expires after
  30 days, and has the wildcard ability `*`. Authorization is still enforced by
  policies on every request.
- Login is throttled to 10 attempts per minute. A `429` response includes a
  `Retry-After` header.

```bash
curl -X POST http://127.0.0.1:8000/api/v1/login \
  -H "Accept: application/json" \
  -H "Content-Type: application/json" \
  -d '{"email":"store.officer@jedplc.com","password":"password"}'
```

### 2.2 Current user

`GET /api/v1/me`

Requires a bearer token. Returns:

```json
{
  "id": 7,
  "name": "Tudun Wada Store Officer",
  "email": "store.officer@jedplc.com"
}
```

Use this to validate a stored token at app start. A `401` means the token is
missing, invalid, or expired.

### 2.3 Logging out

`DELETE /api/v1/logout`

Deletes the token used for the request. Other tokens for the same user are not
deleted. Returns:

```json
{ "message": "Signed out." }
```

The app must also remove the token from secure storage.

### 2.4 Authentication errors

| Status | When | Body |
|--------|------|------|
| 401 | Missing, invalid, or expired token | `{"message": "Unauthenticated."}` |
| 422 | Login credentials rejected | `{"message": "...", "errors": {"email": ["..."]}}` |
| 429 | Too many login attempts | `{"message": "Too Many Attempts."}` with `Retry-After` |

## 3. Authorization model

Every stock-count endpoint runs:

1. Sanctum authentication.
2. A policy check: `viewAny`, `view`, `start`, or `count`.
3. Warehouse scoping inside the query and policy.

Required permissions:

| Endpoint | Permission |
|----------|------------|
| List and show counts | `stocktaking.counts.view` |
| Start a count | `stocktaking.counts.start` |
| Record counts | `stocktaking.counts.count` |

Warehouse scoping:

- Users with global access see all counts.
- Other users see counts for warehouses where they have at least **view**
  access, plus counts they created.
- Starting and recording require at least **operate** access to the warehouse,
  unless the user has global access.
- A user who created a count can view it even without warehouse access, but
  still needs operate access to start or count it.

A `403` response means the user is authenticated but not allowed to perform the
action on that count.

## 4. Pagination

The count list uses 30 records per page. Count items use 40 per page.

Request query parameters:

| Parameter | Default | Meaning |
|-----------|---------|---------|
| `page` | 1 | Page number for the count list. |
| `items_page` | 1 | Page number for count lines on the detail endpoint. |

Response envelope:

```json
{
  "data": [],
  "meta": {
    "current_page": 1,
    "last_page": 4,
    "per_page": 30,
    "total": 96
  }
}
```

`meta.last_page` is the highest page. Request subsequent pages until
`current_page == last_page`.

## 5. Count statuses

`status` is one of:

| Value | Meaning |
|-------|---------|
| `draft` | Created but not started. No snapshot yet. |
| `counting` | Snapshot captured; quantities can be recorded. |
| `recount` | A recount has been requested; quantities can still be recorded. |
| `variance_review` | Counting is submitted for analysis. |
| `adjustment_pending` | Adjustments are being approved and posted. |
| `completed` | Count and reconciliation finished. |
| `cancelled` | Count abandoned. |

Only `draft` counts can be started. Counts in `counting`, `recount`, or
`variance_review` accept entries; saving a count moves it to
`variance_review`, where further entries are still allowed. The API returns the
current state on every call, so the app should refresh after an action rather
than assume the transition.

## 6. Endpoints

### 6.1 List stock counts

`GET /api/v1/stock-counts`

Query parameters:

| Parameter | Required | Format | Notes |
|-----------|----------|--------|-------|
| `status` | No | One status value | Filters to a single status. |
| `search` | No | Text, max 100 | Matches the document number or scope description. |
| `page` | No | Integer, min 1 | Count list page. |

Example:

```bash
curl "http://127.0.0.1:8000/api/v1/stock-counts?status=counting&search=jos&page=1" \
  -H "Accept: application/json" \
  -H "Authorization: Bearer $TOKEN"
```

Success `200`:

```json
{
  "data": [
    {
      "id": 12,
      "document_number": "CNT-00012",
      "warehouse": "Tudun Wada Store",
      "count_type": "cycle",
      "scope_description": "Cables and conductors",
      "status": "counting",
      "item_count": 48,
      "counted_item_count": 11,
      "started_at": "2026-12-10T08:15:00+00:00",
      "can_start": false,
      "can_count": true
    }
  ],
  "meta": {
    "current_page": 1,
    "last_page": 2,
    "per_page": 30,
    "total": 35
  }
}
```

Per-row flags:

- `can_start`: true only when the count is draft, the user has the start
  permission, and warehouse access allows it.
- `can_count`: true only when the count is countable, the user has the count
  permission, and warehouse access allows it.

Clients should use these flags to enable or hide actions, but the server
re-checks on the action call.

### 6.2 Show a stock count

`GET /api/v1/stock-counts/{count}`

Path parameter: `count` is the numeric count id.

Query parameters:

| Parameter | Required | Format | Notes |
|-----------|----------|--------|-------|
| `items_page` | No | Integer, min 1 | Page of count lines. |
| `items_search` | No | Text, max 100 | Searches item name or item code. |

**Important:** the detail endpoint returns no count lines when
`items_search` is blank. The mobile app always searches for an item before
showing lines, which keeps large counts fast. Send a search term to populate
`items`.

Example:

```bash
curl "http://127.0.0.1:8000/api/v1/stock-counts/12?items_page=1&items_search=fuse" \
  -H "Accept: application/json" \
  -H "Authorization: Bearer $TOKEN"
```

Success `200`:

```json
{
  "id": 12,
  "document_number": "CNT-00012",
  "warehouse": "Tudun Wada Store",
  "count_type": "cycle",
  "scope_description": "Cables and conductors",
  "status": "counting",
  "item_count": 48,
  "counted_item_count": 11,
  "started_at": "2026-12-10T08:15:00+00:00",
  "can_start": false,
  "can_count": true,
  "items": [
    {
      "id": 701,
      "item_name": "11kV Drop-out Fuse",
      "item_code": "ITM-0001",
      "unit": "EA",
      "batch_number": null,
      "serial_number": null,
      "location": "Main Store / A-01",
      "expected_quantity": "120.0000",
      "counted_quantity": "118.0000",
      "notes": "Two damaged units"
    }
  ],
  "items_meta": {
    "current_page": 1,
    "last_page": 1,
    "per_page": 40,
    "total": 1
  }
}
```

Field notes:

- `expected_quantity` is the frozen snapshot quantity. It is `null` for blind
  counts, so the system quantity is never exposed to the counter.
- `counted_quantity` is the latest saved physical quantity, or `null` if not
  counted.
- `location` falls back from location name to bin code to dimension code.
- `notes` is the latest note for the count line.
- `items_meta` paginates the searched count lines.

### 6.3 Start a stock count

`POST /api/v1/stock-counts/{count}/start`

No request body.

Effects:

- Captures the expected quantity for every item, location, batch, or serial in
  scope.
- Records a ledger watermark.
- Sets the status to `counting`.
- Records the starter and timestamp.

Success `200`: returns the same payload as the show endpoint, with
`status: "counting"` and refreshed flags.

Errors:

| Status | Case |
|--------|------|
| 403 | No start permission, no operate access, or the count is not draft. |
| 422 | The count cannot start, for example an empty scope. The message is in `errors.count`. |
| 404 | Unknown count id. |

```bash
curl -X POST http://127.0.0.1:8000/api/v1/stock-counts/12/start \
  -H "Accept: application/json" \
  -H "Authorization: Bearer $TOKEN"
```

### 6.4 Record counted quantities

`POST /api/v1/stock-counts/{count}/entries`

Request:

```json
{
  "entries": [
    {
      "stock_count_item_id": 701,
      "counted_quantity": "118",
      "notes": "Two damaged units"
    },
    {
      "stock_count_item_id": 702,
      "counted_quantity": "50.5"
    }
  ]
}
```

Validation rules:

| Field | Rule |
|-------|------|
| `entries` | Required array, at least one item. |
| `entries.*` | Must contain only `stock_count_item_id`, `counted_quantity`, `notes`. |
| `entries.*.stock_count_item_id` | Required integer, distinct within the request. |
| `entries.*.counted_quantity` | Required numeric, minimum 0, 0–4 decimal places, at most 14 integer digits. |
| `entries.*.notes` | Nullable string, max 1000 characters. |

Semantics:

- Each entry **overwrites** the stored counted quantity for that count line; it
  is not additive.
- The count line must belong to the count in the URL and the request must pass
  the count policy.
- The save goes through `StockCountService::recordCount`, so variance
  calculation, status transition to `variance_review` (once counting is saved),
  and audit logging match the web application.
- Negative quantities, more than four decimals, and unknown line ids are
  rejected.
- Optional query parameter `items_search` is passed through to the returned
  item list. `items_page` is not accepted on this endpoint; the response uses
  the default first page of matching items.

Success `200`: returns the show payload after the save.

Errors:

| Status | Case |
|--------|------|
| 403 | No count permission, no operate access, or the count is not countable. |
| 422 | Validation failure, or a domain error such as an invalid line. The message is in `errors.entries`. |
| 404 | Unknown count id. |

```bash
curl -X POST "http://127.0.0.1:8000/api/v1/stock-counts/12/entries?items_search=fuse" \
  -H "Accept: application/json" \
  -H "Content-Type: application/json" \
  -H "Authorization: Bearer $TOKEN" \
  -d '{"entries":[{"stock_count_item_id":701,"counted_quantity":"118","notes":"Two damaged units"}]}'
```

### 6.5 Catalog and distribution endpoints

These endpoints power the mobile documents workspace. Every list supports
`search` and `status`, paginates at 30 records per page, and adds a
`can_create` flag to the standard `data`/`meta` envelope. Detail responses add
permission flags such as `can_submit`, `can_reserve`, `can_post`, `can_dispatch`,
`can_receive`, `can_assess`, or `can_cancel`, so the app only offers actions the
user may actually take. Lifecycle actions return the refreshed detail document.

**Approvals**

| Method | Path | Purpose |
| --- | --- | --- |
| `GET` | `/api/v1/approvals` | Paginated pending approvals assigned or delegated to the authenticated user; accepts `page` and `search`. |
| `GET` | `/api/v1/approvals/{approval}` | Approval summary, routing stages, assignees, and decision history. |
| `POST` | `/api/v1/approvals/{approval}/act` | Records an `approve`, `reject`, or `return` decision. |

Decision payload: `action` is required; `comment` is optional for approval and
required for rejection or return. The API applies the same approval permissions,
delegation rules, and workflow transitions as the web workspace.

`GET /api/v1/catalog/items?search={term}&limit=25` returns active catalog items
for line entry:

```json
{ "data": [ { "id": 12, "code": "ITM-012", "name": "Safety gloves",
  "unit_of_measure_id": 3, "unit": "PAIR", "tracking_type": null } ] }
```

**Material requisitions**

| Method | Path | Purpose |
| --- | --- | --- |
| `GET` | `/api/v1/material-requisitions` | Paginated requisitions; filters `status` and `search`. |
| `GET` | `/api/v1/material-requisitions/options` | Departments, warehouses, cost centres, projects, and priorities. |
| `POST` | `/api/v1/material-requisitions` | Creates a draft through `MaterialRequisitionService::create()`. |
| `GET` | `/api/v1/material-requisitions/{requisition}` | Detail, items, related issues, and `can_create_issue`. |
| `PUT` | `/api/v1/material-requisitions/{requisition}` | Replaces a draft's header and lines. |
| `POST` | `/api/v1/material-requisitions/{requisition}/submit` | Submits for approval. |
| `POST` | `/api/v1/material-requisitions/{requisition}/assign-warehouse` | Assigns one or more destination warehouses with per-item quantities; reserves stock and auto-creates a draft issue per destination. |
| `POST` | `/api/v1/material-requisitions/{requisition}/reserve` | Reserves stock for an approved requisition with a single destination. |
| `POST` | `/api/v1/material-requisitions/{requisition}/cancel` | Cancels with a required `reason`. |

Create payload: optional `requesting_department_id` (the server defaults it to the
authenticated user's department), `purpose`, `priority` (`low`, `normal`, `high`,
`urgent`), optional `required_by`, `cost_center_id`, `project_id`, and `items[]`
with `item_id`, `unit_of_measure_id`, `requested_quantity`, optional `notes`.
Destinations are not supplied at creation.

Assign-destination payloads accept either `destination_warehouse_id` for the
single-warehouse convenience flow or `destinations[]` with `warehouse_id` and
`items[]` of `material_requisition_item_id` and `quantity`. A split across two or
more warehouses leaves `destination_warehouse_id` null, records rows in
`material_requisition_destinations`, and returns the created draft issues.

**Stock issues**

| Method | Path | Purpose |
| --- | --- | --- |
| `GET` | `/api/v1/stock-issues` | Paginated issues; filters `status` and `search`. |
| `GET` | `/api/v1/stock-issues/create-options` | Approved requisitions with open reservations and outstanding lines. |
| `POST` | `/api/v1/stock-issues` | Creates a draft issue from a requisition reservation. |
| `GET` | `/api/v1/stock-issues/{issue}` | Detail, items, acknowledgement, and action flags. |
| `GET` | `/api/v1/stock-issues/{issue}/return-lines` | Returnable lines and batch options for a posted issue. |
| `POST` | `/api/v1/stock-issues/{issue}/post` | Posts the issue and moves stock. |
| `POST` | `/api/v1/stock-issues/{issue}/reverse` | Reverses a posted issue with a required `reason`. |
| `POST` | `/api/v1/stock-issues/{issue}/cancel` | Cancels a draft or postable issue with a required `reason`. |
| `POST` | `/api/v1/stock-issues/{issue}/acknowledge` | Records recipient acknowledgement with an optional `comment`. |

Create payload: `material_requisition_id`, optional `issue_date`, and `items[]`
with `material_requisition_item_id`, `stock_reservation_item_id`, and
`quantity`. The issue warehouse is always an assigned requisition destination
warehouse; the server derives it. Split assignments auto-create one draft issue
per destination.

**Stock transfers**

| Method | Path | Purpose |
| --- | --- | --- |
| `GET` | `/api/v1/stock-transfers` | Paginated transfers; filters `status` and `search`. |
| `GET` | `/api/v1/stock-transfers/options` | Source and destination warehouse options. |
| `POST` | `/api/v1/stock-transfers` | Creates a draft transfer. |
| `GET` | `/api/v1/stock-transfers/{transfer}` | Detail, items, dispatches, receipts, discrepancies, and action flags. |
| `PUT` | `/api/v1/stock-transfers/{transfer}` | Replaces a draft transfer. |
| `POST` | `/api/v1/stock-transfers/{transfer}/submit` | Submits for approval. |
| `POST` | `/api/v1/stock-transfers/{transfer}/dispatch` | Dispatches approved quantities. |
| `POST` | `/api/v1/stock-transfers/{transfer}/receive` | Receives a posted dispatch and records variances. |
| `POST` | `/api/v1/stock-transfers/{transfer}/discrepancies/{discrepancy}/resolve` | Resolves a pending variance. |
| `POST` | `/api/v1/stock-transfers/{transfer}/cancel` | Cancels with a required `reason`. |

Dispatch payload: optional `vehicle_number`, `driver_name`, `dispatched_at`, and
`lines[]` with `stock_transfer_item_id`, `quantity`, and `batch_id` when the item
is batch-tracked. The detail response exposes `dispatch_lines` for eligible
lines, including `remaining` and batch options.

Receive payload: `dispatch_id`, optional `received_at` and `notes`, and `lines[]`
with `dispatch_item_id`, `received_quantity`, `damaged_quantity`, and
`missing_quantity`. Received, damaged, and missing quantities cannot exceed the
quantity still outstanding on the dispatch line. The detail response exposes
`receive_dispatches` with remaining quantities.

Resolve payload: `resolution` (`pending`, `write_off`, `return_to_source`,
`claim`, `replacement`) and optional `notes`; only pending discrepancies can be
resolved. Resolving the final variance completes the transfer once every
dispatched quantity is accounted for.

**Material returns**

| Method | Path | Purpose |
| --- | --- | --- |
| `GET` | `/api/v1/material-returns` | Paginated returns; filters `status` and `search`. |
| `GET` | `/api/v1/material-returns/options` | Warehouses, return types, conditions, dispositions, and posted issues. |
| `POST` | `/api/v1/material-returns` | Creates a draft return against a posted issue. |
| `GET` | `/api/v1/material-returns/{return}` | Detail, items, assessments, and action flags. |
| `PUT` | `/api/v1/material-returns/{return}` | Replaces a draft return. |
| `POST` | `/api/v1/material-returns/{return}/assess` | Records inspection assessments. |
| `POST` | `/api/v1/material-returns/{return}/post` | Posts accepted quantities back to stock or quarantine. |
| `POST` | `/api/v1/material-returns/{return}/cancel` | Cancels with a required `reason`. |

Create payload: `return_type` (`project` or `department`), `warehouse_id` (must
match the original issue warehouse), `original_issue_id`, `reason`, and `items[]`
with `item_id`, `unit_of_measure_id`, `returned_quantity`, `condition`, optional
`batch_id`, `serial_number_id`, and `notes`.

Assess payload: `items[]` with `material_return_item_id`, `condition`,
`disposition`, `accepted_quantity`, `rejected_quantity`, and optional
`findings`. Accepted plus rejected must equal the returned quantity on each line.
Only good-condition stock may use `return_to_stock`; non-good conditions must use
a quarantine, repair, disposal, or supplier disposition.

## 7. Response models

### 7.1 Count summary

```json
{
  "id": 12,
  "document_number": "CNT-00012",
  "warehouse": "Tudun Wada Store",
  "count_type": "cycle",
  "scope_description": "Cables and conductors",
  "status": "counting",
  "item_count": 48,
  "counted_item_count": 11,
  "started_at": "2026-12-10T08:15:00+00:00",
  "can_start": false,
  "can_count": true
}
```

### 7.2 Count line

```json
{
  "id": 701,
  "item_name": "11kV Drop-out Fuse",
  "item_code": "ITM-0001",
  "unit": "EA",
  "batch_number": null,
  "serial_number": null,
  "location": "Main Store / A-01",
  "expected_quantity": "120.0000",
  "counted_quantity": "118.0000",
  "notes": "Two damaged units"
}
```

### 7.3 Error envelope

Validation errors use Laravel's standard shape:

```json
{
  "message": "The counted quantity field must not be negative. (and 1 more error)",
  "errors": {
    "entries.0.counted_quantity": [
      "The counted quantity field must not be negative."
    ]
  }
}
```

Domain errors raised through `ValidationException` use a single key, for
example `entries` or `count`.

Authorization and not-found errors:

```json
{ "message": "This action is unauthorized." }
```

```json
{ "message": "No query results for model [App\\Domain\\Stocktaking\\Models\\StockCount] 99." }
```

Handling guidance:

- `401`: clear the stored token and return to sign-in.
- `403`: show a permission message; do not retry.
- `404`: the record was deleted or the id is wrong; refresh the list.
- `422`: show the first `errors` message; keep the user's input.
- `429`: back off and retry after `Retry-After`.
- Network failure: the app is online-only; show a connection message and let
  the user retry.

## 8. Typical mobile workflow

1. `POST /login` and store the token securely.
2. `GET /me` to validate the session.
3. `GET /stock-counts?page=1` and render the list; search or filter as needed.
4. `GET /stock-counts/{id}?items_search=<term>` to load matching lines.
5. `POST /stock-counts/{id}/start` for a draft count.
6. `POST /stock-counts/{id}/entries` with one or more counted lines.
7. Repeat search and entry until the count is done; finish the workflow in the
   web application for variance review, adjustments, reconciliation, and
   completion.
8. Open the documents workspace for distribution:
   - `POST /material-requisitions`, then `/submit` and `/reserve` when approved.
   - `GET /stock-issues/create-options`, `POST /stock-issues`, then `/post`,
     `/acknowledge`, or `/reverse`.
   - `POST /stock-transfers`, then `/submit`, `/dispatch`, `/receive`, and
     `/discrepancies/{id}/resolve`.
   - `GET /stock-issues/{id}/return-lines`, `POST /material-returns`, then
     `/assess` and `/post`.
9. `DELETE /logout` and remove the token.

## 9. Security notes

- Serve the API over HTTPS in production. Bearer tokens are credentials.
- Store tokens in the device secure store, never in plain async storage or
  logs. The Expo app uses `expo-secure-store`.
- Tokens expire after 30 days. Revoke by signing out. Administrators can revoke
  tokens through the database if a device is lost.
- The API has no CORS configuration for browser use; it is intended for the
  mobile client. Do not embed tokens in web pages.
- Never trust client-supplied quantities, ids, or flags. The server validates
  and re-authorizes every request.
- Rate limiting protects login. Put a reverse proxy or WAF in front of the API
  for additional protection in production.

## 10. Not provided

The following are intentionally out of scope for the current API:

- endpoints for procurement, receiving, reports, or user administration,
- token refresh,
- webhooks and event subscriptions,
- bulk count upload over the API (use the web screen),
- OpenAPI/Swagger generation.

Adding endpoints means adding a route, a controller, a policy check, and tests
in `tests/Feature` (mobile stock-count tests live in `tests/Feature/Stocktaking`
and mobile distribution tests in `tests/Feature/Distribution`).
Keep the same version and conventions described here.

## 11. Related documents

- [15 - Mobile Companion App](15-mobile-stock-count.md)
- [16 - User Guide](16-user-guide.md)
- [17 - Administration Guide](17-administration-guide.md)
- [21 - Testing and Quality Guide](21-testing-and-quality-guide.md)
- [22 - Glossary](22-glossary.md)
