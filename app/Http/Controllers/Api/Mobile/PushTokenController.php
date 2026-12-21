<?php

namespace App\Http\Controllers\Api\Mobile;

use App\Http\Controllers\Controller;
use App\Models\UserPushToken;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PushTokenController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'expo_push_token' => [
                'required',
                'string',
                'max:255',
                'regex:/^ExponentPushToken\[[^\]]+\]$/',
            ],
            'device_platform' => ['nullable', 'string', 'max:20'],
        ]);

        $user = $request->user();
        $accessToken = $user->currentAccessToken();
        $tokenId = is_object($accessToken) && method_exists($accessToken, 'getKey')
            ? $accessToken->getKey()
            : null;

        UserPushToken::query()->updateOrCreate(
            ['expo_push_token' => $data['expo_push_token']],
            [
                'user_id' => $user->id,
                'personal_access_token_id' => $tokenId,
                'device_platform' => $data['device_platform'] ?? null,
                'last_registered_at' => now(),
            ],
        );

        return response()->json(['message' => 'Push notifications enabled.'], 201);
    }

    public function destroy(Request $request): JsonResponse
    {
        $data = $request->validate([
            'expo_push_token' => ['required', 'string', 'max:255'],
        ]);

        $request->user()->pushTokens()
            ->where('expo_push_token', $data['expo_push_token'])
            ->delete();

        return response()->json(['message' => 'Push notifications disabled.']);
    }
}
