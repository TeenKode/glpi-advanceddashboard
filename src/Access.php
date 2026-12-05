<?php
namespace GlpiPlugin\Advanceddashboard;

use Session;

/** Global reports are deliberately unavailable to entity-scoped users. */
final class Access
{
    public static function globalAdmin(): bool
    {
        return (int) Session::getLoginUserID() > 0
            && Session::getActiveEntity() === 0
            && Session::canViewAllEntities()
            && Session::haveRight('config', UPDATE);
    }

    public static function read(): bool
    {
        return self::globalAdmin() && Session::haveRight('plugin_advanceddashboard', READ);
    }

    public static function edit(): bool
    {
        return self::read() && Session::haveRight('plugin_advanceddashboard', UPDATE);
    }

    public static function requireRead(): void
    {
        if (!self::read()) {
            throw new \RuntimeException(__('Access denied.', 'advanceddashboard'));
        }
    }

    public static function csrfToken(): string
    {
        if (!isset($_SESSION['advdash_csrf'])) {
            $_SESSION['advdash_csrf'] = bin2hex(random_bytes(32));
        }
        return $_SESSION['advdash_csrf'];
    }

    public static function csrfValid(?string $token): bool
    {
        return is_string($token) && isset($_SESSION['advdash_csrf'])
            && hash_equals($_SESSION['advdash_csrf'], $token);
    }

    public static function csrfField(): string
    {
        return '<input type="hidden" name="advdash_csrf" value="' . htmlescape(self::csrfToken()) . '">';
    }
}
