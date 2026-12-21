<?php

namespace App\Http\Controllers\Api\Mobile;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\UserAuthActivity;
use App\Models\UserPushToken;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function login(Request $request): JsonResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
            'accuracy' => ['nullable', 'numeric', 'min:0', 'max:100000'],
            'client_time' => ['nullable', 'date'],
            'device_platform' => ['nullable', 'string', 'max:40'],
        ]);

        $user = User::query()
            ->where('email', $credentials['email'])
            ->first();

        if (
            $user === null
            || ! Hash::check($credentials['password'], $user->password)
            || ! $user->isActive()
            || $user->email_verified_at === null
        ) {
            throw ValidationException::withMessages([
                'email' => ['These credentials are invalid or the account is unavailable.'],
            ]);
        }

        $user->forceFill(['last_login_at' => now()])->save();

        $token = $user->createToken('mobile', ['*'], now()->addMinutes(30));

        $this->recordActivity($request, $user, 'login', $credentials);

        return response()->json([
            'token' => $token->plainTextToken,
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
            ],
        ]);
    }

    public function me(Request $request): JsonResponse
    {
        $user = $request->user();

        return response()->json([
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
        ]);
    }

    public function changePassword(Request $request): JsonResponse
    {
        $data = $request->validate([
            'current_password' => ['required', 'string'],
            'password' => ['required', 'string', Password::defaults(), 'confirmed'],
        ]);

        $user = $request->user();
        if (! Hash::check($data['current_password'], $user->password)) {
            throw ValidationException::withMessages([
                'current_password' => ['The current password is incorrect.'],
            ]);
        }

        $user->update([
            'password' => Hash::make($data['password']),
        ]);

        $currentToken = $user->currentAccessToken();
        if ($currentToken && method_exists($currentToken, 'delete')) {
            $revokedTokenIds = $user->tokens()
                ->whereKeyNot($currentToken->getKey())
                ->pluck('id')
                ->all();

            if ($revokedTokenIds !== []) {
                UserPushToken::query()
                    ->whereIn('personal_access_token_id', $revokedTokenIds)
                    ->delete();
            }

            $user->tokens()
                ->whereKeyNot($currentToken->getKey())
                ->delete();
        }

        return response()->json(['message' => 'Password changed.']);
    }

    public function logout(Request $request): JsonResponse
    {
        $data = $request->validate([
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
            'accuracy' => ['nullable', 'numeric', 'min:0', 'max:100000'],
            'client_time' => ['nullable', 'date'],
            'device_platform' => ['nullable', 'string', 'max:40'],
        ]);

        $user = $request->user();
        $this->recordActivity($request, $user, 'logout', $data);

        $token = $user->currentAccessToken();
        if ($token && method_exists($token, 'delete')) {
            UserPushToken::query()
                ->where('personal_access_token_id', $token->getKey())
                ->delete();

            $token->delete();
        }

        return response()->json(['message' => 'Signed out.']);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function recordActivity(Request $request, User $user, string $event, array $data): void
    {
        UserAuthActivity::query()->create([
            'user_id' => $user->id,
            'event' => $event,
            'platform' => $this->resolvePlatform($request, $data),
            'ip_address' => $request->ip(),
            'latitude' => $data['latitude'] ?? null,
            'longitude' => $data['longitude'] ?? null,
            'accuracy' => $data['accuracy'] ?? null,
            'user_agent' => $request->userAgent(),
            'logged_at' => now(),
            'metadata' => [
                'client_time' => $data['client_time'] ?? null,
            ],
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function resolvePlatform(Request $request, array $data): string
    {
        $platform = $data['device_platform'] ?? null;
        if (is_string($platform) && trim($platform) !== '') {
            return trim($platform);
        }

        return str_contains((string) $request->userAgent(), 'Expo') ? 'mobile' : 'mobile';
    }
}
