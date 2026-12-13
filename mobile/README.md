# PIMS Mobile Companion

React Native app for signing in to DISCO IMS, opening authorized stock counts,
starting a count, and recording physical quantities — plus the distribution
document workspace for material requisitions, stock issues, stock transfers, and
material returns.

## Screens

| Tab | Purpose |
|-----|---------|
| Home | Stock counts: list, search, status filter, start, and record quantities |
| Documents | Hub for requisitions, issues, transfers, and returns |
| Profile | Signed-in user, session, and sign out |

Each document module has a searchable, status-filtered list, a create form, and
a detail screen. Detail screens only show lifecycle actions the server says the
signed-in user may take (`can_submit`, `can_reserve`, `can_post`,
`can_dispatch`, `can_receive`, `can_assess`, `can_cancel`). Lifecycle steps
covered by the app:

- **Material requisitions** — create, submit, reserve stock, cancel.
- **Stock issues** — create from a reserved requisition, post, acknowledge,
  reverse, cancel.
- **Stock transfers** — create, submit, dispatch with batch selection, receive
  with damaged/missing quantities, resolve discrepancies, cancel.
- **Material returns** — create against a posted issue, assess condition and
  disposition, post, cancel.

## Run locally

1. Start the Laravel application so it is reachable from the device.
2. Copy `.env.example` to `.env` and set `EXPO_PUBLIC_API_URL` to the Laravel
   server's address, ending in `/api/v1`.
   - Android emulator: `http://10.0.2.2:8000/api/v1`
   - iOS simulator: `http://localhost:8000/api/v1`
   - Physical device: replace the host with the computer's LAN IP and ensure
     both devices are on the same network.
3. From this directory, run:

   ```sh
   npm install
   npm start
   ```

Use the Expo Go app or an emulator to open the project. Mobile sign-in requires
an active, email-verified IMS account. Access tokens are stored in the device's
secure storage and expire after 30 days.

## Verification

```sh
npx tsc --noEmit
npm run lint
npx expo-doctor
```

The app only displays counts and documents the signed-in user is authorized to
view and act on. Starting a count captures the system snapshot through the
existing stocktaking service; quantity entry and every distribution transition
are saved through the same services and permission checks used by the web
application. Blind counts never return expected stock quantities to the mobile
client. The app is online-only and does not queue work offline.
