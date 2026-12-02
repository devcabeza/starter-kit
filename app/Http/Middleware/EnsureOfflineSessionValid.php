<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Application\Auth\Actions\CheckOfflineSessionAccessAction;
use App\Domain\Auth\Models\OfflineAuthSession;
use Closure;
use DateTimeImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

final class EnsureOfflineSessionValid
{
    public function __construct(
        private readonly CheckOfflineSessionAccessAction $checkSessionAccess,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (! Auth::check()) {
            return $next($request);
        }

        $expiresAtRaw = $request->session()->get('auth_token_expires_at');
        if (! is_string($expiresAtRaw) || $expiresAtRaw === '') {
            return $next($request);
        }

        $expiresAt = DateTimeImmutable::createFromFormat(DATE_ATOM, $expiresAtRaw)
            ?: new DateTimeImmutable($expiresAtRaw);

        $verifiedAtRaw = $request->session()->get('auth_verified_at');
        $verifiedAt = is_string($verifiedAtRaw) && $verifiedAtRaw !== ''
            ? (DateTimeImmutable::createFromFormat(DATE_ATOM, $verifiedAtRaw) ?: new DateTimeImmutable($verifiedAtRaw))
            : new DateTimeImmutable('now');

        $userId = Auth::id();
        if ($userId === null) {
            return $next($request);
        }

        $access = $this->checkSessionAccess->execute(new OfflineAuthSession(
            userId: $userId,
            lastVerifiedAt: $verifiedAt,
            tokenExpiresAt: $expiresAt,
        ));

        if (! $access->allowed) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()
                ->route('auth.login')
                ->with('error', 'Tu sesión expiró. Inicia sesión nuevamente.');
        }

        $request->attributes->set('offline_mode', $access->offlineMode);
        $request->attributes->set('reauth_required_when_online', $access->reauthRequiredWhenOnline);

        return $next($request);
    }
}
