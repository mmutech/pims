<?php

namespace App\Http\Middleware;

use App\Domain\Administration\Services\MailSettings;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Applies the administrator-configured SMTP account on every web request.
 */
final class ApplyMailSettings
{
    public function __construct(private readonly MailSettings $mail) {}

    public function handle(Request $request, Closure $next): Response
    {
        try {
            $this->mail->apply();
        } catch (Throwable) {
            // Never let a misconfigured mail account break a web request.
        }

        return $next($request);
    }
}
