<?php

namespace App\Http\Middleware;

use App\Models\UserPushToken;
use Closure;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;
use Symfony\Component\HttpFoundation\Response;

class ExpireIdleSanctumTokens
{
    public function handle(Request $request, Closure $next): Response
    {
        $tokenString = $request->bearerToken();
        $idleLimit = (int) config('sanctum.idle_timeout_minutes', 30);

        if ($idleLimit > 0 && is_string($tokenString) && $tokenString !== '') {
            $accessToken = PersonalAccessToken::findToken($tokenString);

            if ($accessToken instanceof PersonalAccessToken) {
                $idleDeadline = $accessToken->expires_at;

                $expired = $idleDeadline !== null
                    ? $idleDeadline->lt(now())
                    : $this->isIdleByLastUse($accessToken, $idleLimit);

                if ($expired) {
                    UserPushToken::query()
                        ->where('personal_access_token_id', $accessToken->getKey())
                        ->delete();

                    $accessToken->delete();

                    return response()->json([
                        'message' => 'Your session expired after 30 minutes of inactivity.',
                    ], 401);
                }
            }
        }

        $response = $next($request);

        $user = $request->user();
        if ($user !== null && $idleLimit > 0) {
            $token = $user->currentAccessToken();
            if ($token instanceof PersonalAccessToken && $token->exists) {
                $token->forceFill([
                    'expires_at' => now()->addMinutes($idleLimit),
                ])->save();
            }
        }

        return $response;
    }

    private function isIdleByLastUse(PersonalAccessToken $token, int $idleLimit): bool
    {
        $lastActivity = $token->last_used_at ?? $token->created_at;

        return $lastActivity !== null && $lastActivity->lt(now()->subMinutes($idleLimit));
    }
}
