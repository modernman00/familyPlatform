<?php

declare(strict_types=1);

namespace App\controller\admin;

use Src\Auth\BaseAdminAuthController;
use App\middleware\AdminGuardMiddleware;

class AdminAuthController extends BaseAdminAuthController
{
    protected function getAppName(): string
    {
        return 'FamilyPlatform Admin';
    }

    protected function getDashboardUrl(): string
    {
        return admin_url('/dashboard');
    }

    protected function getClientIp(): string
    {
        return AdminGuardMiddleware::getClientIp();
    }

    protected function generateFingerprint(string $ip, string $userAgent): string
    {
        return AdminGuardMiddleware::generateFingerprint($ip, $userAgent);
    }

    protected function getAdminTableName(): string
    {
        return 'account';
    }

    /**
     * @return array<string, string>
     */
    protected function getAdminColumnMap(): array
    {
        return [
            'id'                      => 'id',
            'email'                   => 'email',
            'password'                => 'password',
            'firstName'               => 'firstName',
            'lastName'                => 'lastName',
            'type'                    => 'type',
            'status'                  => 'status',
            'totp_enabled'            => 'totp_enabled',
            'totp_secret'             => 'totp_secret',
            'totp_last_used_step'     => 'totp_last_used_step',
            'reset_token'             => 'reset_token',
            'reset_token_expires_at'  => 'reset_token_expires_at',
        ];
    }

    private function assertAdminCsrfOrRedirect(string $redirectPath): bool
    {
        try {
            \App\controller\BaseController::validateCsrf($_POST);
            return true;
        } catch (\Src\Exceptions\UnauthorisedException) {
            $_SESSION['formError'] = 'Your session expired. Please refresh and try again.';
            redirect($this->adminUrl($redirectPath));
            return false;
        }
    }

    public function login(): void
    {
        if (!$this->assertAdminCsrfOrRedirect('login')) {
            return;
        }
        parent::login();
    }

    public function verify2fa(): void
    {
        if (!$this->assertAdminCsrfOrRedirect('2fa')) {
            return;
        }
        parent::verify2fa();
    }

    public function save2faSetup(): void
    {
        if (!$this->assertAdminCsrfOrRedirect('2fa/setup')) {
            return;
        }
        parent::save2faSetup();
    }

    public function sendResetLink(): void
    {
        if (!$this->assertAdminCsrfOrRedirect('forgot-password')) {
            return;
        }
        parent::sendResetLink();
    }

    public function updatePassword(): void
    {
        if (!$this->assertAdminCsrfOrRedirect('forgot-password')) {
            return;
        }
        parent::updatePassword();
    }

    public function createSuperAdmin(): void
    {
        \App\middleware\SuperAdminGuard::assertSuperAdmin();
        \App\controller\BaseController::validateCsrf($_POST);
        parent::createSuperAdmin();
    }
}
