<?php

declare(strict_types=1);

namespace App\middleware;

use Src\Exceptions\UnauthorisedException;

/**
 * Single source of truth for "is this request an authenticated super admin?".
 *
 * A super admin is minted ONLY by the admin login flow (shared-lib
 * BaseAdminAuthController), which sets $_SESSION['auth'] with
 * type = 'super_admin' and flips 2fa_passed after the TOTP step. A regular
 * member JWT must never satisfy this check, so every /admin/* controller
 * calls assertSuperAdmin() instead of re-implementing a weaker JWT-only test.
 */
final class SuperAdminGuard
{
    /**
     * Pure check, safe to unit test. Defaults to the live session.
     *
     * @param array<string, mixed>|null $session
     */
    public static function isSuperAdmin(?array $session = null): bool
    {
        $session ??= $_SESSION;
        $auth = $session['auth'] ?? null;

        return is_array($auth)
            && ($auth['type'] ?? null) === 'super_admin'
            && ($auth['2fa_passed'] ?? false) === true
            && isset($auth['id'])
            && is_scalar($auth['id'])
            && (string) $auth['id'] !== '';
    }

    /**
     * Returns the admin id as a string (IDs are never cast to int).
     *
     * @param array<string, mixed>|null $session
     */
    public static function adminId(?array $session = null): string
    {
        $session ??= $_SESSION;
        $auth = $session['auth'] ?? null;

        return is_array($auth) && isset($auth['id']) && is_scalar($auth['id'])
            ? (string) $auth['id']
            : '';
    }

    /**
     * Fail-closed guard. Throws the app's standard UnauthorisedException, which
     * RouteDispatch renders as 401 JSON for API/XHR calls or a login redirect.
     *
     * @param array<string, mixed>|null $session
     *
     * @throws UnauthorisedException
     */
    public static function assertSuperAdmin(?array $session = null): void
    {
        if (!self::isSuperAdmin($session)) {
            throw new UnauthorisedException('Unauthorised access to administrative area.');
        }
    }
}
