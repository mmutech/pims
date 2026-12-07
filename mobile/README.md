# PIMS Stock Count

React Native app for signing in to DISCO IMS, opening authorized stock counts,
starting a count, and recording physical quantities.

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

The app only displays counts the signed-in user is authorized to view. Starting
a count captures the system snapshot through the existing stocktaking service;
quantity entry is saved through the same service and permission checks used by
the web application. Blind counts never return expected stock quantities to the
mobile client.
