<?php
declare(strict_types=1);

/**
 * Explicit DEV login allowlist. Password creation never grants roles.
 * All additional accounts require a pinned EXISTING ID in private V2 scope;
 * no database search may silently authorize a username.
 */
final class IntranetDevAllowedAccount
{
    private const RECOVERY_NAMES = ['45171998', '40360802'];

    /** @return array<string,int>|null */
    private static function recoveryAccounts(array $scope): ?array
    {
        $accounts = $scope['additional_login_accounts'] ?? null;
        if (!is_array($accounts) || !array_is_list($accounts) || count($accounts) !== 2) {
            return null;
        }
        $ids = [];
        foreach ($accounts as $account) {
            if (!is_array($account)
                || !is_string($account['username'] ?? null)
                || !in_array($account['username'], self::RECOVERY_NAMES, true)
                || !is_int($account['account_id'] ?? null)
                || $account['account_id'] < 1
                || in_array($account['account_id'], [1, 17], true)
                || array_key_exists($account['username'], $ids)
                || in_array($account['account_id'], $ids, true)) {
                return null;
            }
            $ids[$account['username']] = $account['account_id'];
        }
        return count($ids) === count(self::RECOVERY_NAMES) ? $ids : null;
    }

    public static function expectedId(array $scope, string $username): ?int
    {
        if ($username === 'meriem_developer'
            && ($scope['username'] ?? null) === 'meriem_developer'
            && ($scope['account_id'] ?? null) === 17) {
            return 17;
        }
        if ($username === '77922662') {
            $second = $scope['additional_admin_account'] ?? null;
            if (!is_array($second)
                || ($second['username'] ?? null) !== '77922662'
                || !is_int($second['account_id'] ?? null)
                || $second['account_id'] !== 1) {
                return null;
            }
            return 1;
        }
        if (!in_array($username, self::RECOVERY_NAMES, true)) {
            return null;
        }
        $accounts = self::recoveryAccounts($scope);
        return $accounts[$username] ?? null;
    }

    public static function validSecondaryConfig(array $scope): bool
    {
        if (array_key_exists('additional_admin_account', $scope)
            && self::expectedId($scope, '77922662') !== 1) {
            return false;
        }
        if (array_key_exists('additional_login_accounts', $scope)
            && self::recoveryAccounts($scope) === null) {
            return false;
        }
        return true;
    }
}
