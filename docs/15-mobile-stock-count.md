# 15 — Mobile Stock Count App

React Native (Expo) companion app for counting physical inventory after a stock
count is scheduled in the web application.

## Location and stack

- App: `mobile/` (Expo SDK 58, React Native, Expo Router, TypeScript).
- Session storage: `expo-secure-store` (30-day Sanctum bearer token).
- Backend: Laravel Sanctum API under `/api/v1`, reusing the existing
  `StockCountService` and `StockCountPolicy`.

## Sign-in

`POST /api/v1/login` accepts `email` and `password` and returns a bearer token
plus the signed-in user. Only active, email-verified accounts are accepted.
`GET /api/v1/me` refreshes the profile and `DELETE /api/v1/logout` revokes the
current token.

## Endpoints

| Method | Path | Purpose |
| --- | --- | --- |
| `GET` | `/api/v1/stock-counts` | Paginated counts the user may view; supports `search` and `status`. |
| `GET` | `/api/v1/stock-counts/{count}` | Count summary and paged items; supports `items_page` and `items_search`. |
| `POST` | `/api/v1/stock-counts/{count}/start` | Starts a draft count through `StockCountService::start()`. |
| `POST` | `/api/v1/stock-counts/{count}/entries` | Records one or more `{stock_count_item_id, counted_quantity, notes?}` entries through `StockCountService::recordCount()`. |

All count endpoints require `auth:sanctum` and re-check the stock-count policy,
including warehouse scope, start/count permissions, and count status. Item
lists load on demand by item name or code so large counts stay fast; results
are paginated (40 rows per request).

## Behaviour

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
- Starting, counting, and scope checks remain server-side; the app never writes
  to the database directly.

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

- Backend: `php vendor/bin/pest tests/Feature/Stocktaking/MobileStockCountApiTest.php`
- App: `npx tsc --noEmit` and `npx expo lint` from `mobile/`.

The app is online-only: it reads and writes through the live API and does not
queue counts offline.
