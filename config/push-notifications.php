<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Expo Push Notifications
    |--------------------------------------------------------------------------
    |
    | Mobile devices register an Expo push token after sign in. Notifications
    | created by NotificationService are forwarded to those tokens through the
    | Expo Push Service. An access token is optional unless push security has
    | been enabled for the Expo account.
    |
    */

    'enabled' => env('PUSH_NOTIFICATIONS_ENABLED', true),

    'endpoint' => env('EXPO_PUSH_API_URL', 'https://exp.host/--/api/v2/push/send'),

    'access_token' => env('EXPO_ACCESS_TOKEN'),

    'timeout' => (int) env('PUSH_NOTIFICATIONS_TIMEOUT', 10),

];
