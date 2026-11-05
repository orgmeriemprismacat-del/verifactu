<?php
declare(strict_types=1);

/**
 * Explicit DEV login allowlist. No username enumeration or automatic DB ID
 * discovery: the second account requires a pinned ID in the private V2 scope.
 * The original bootstrap/setup continues to target meriem_developer (ID 17).
 */
final class IntranetDevAllowedAccount
{
    public static function expectedId(array $scope, string $username): ?int
    {
        if ($username === 'meriem_developer'
            && ($scope['username'] ?? null) === 'meriem_developer'
            && ($scope['account_id'] ?? null) === 17) {
            return 17;
        }
        $second = $scope['additional_admin_account'] ?? null;
        if (strcasecmp($username, '77922662l') !== 0 || !is_array($second)
            || ($second['username'] ?? null) !== '77922662l'
            || !is_int($second['account_id'] ?? null)
            || $second['account_id'] < 1 || $second['account_id'] === 17) {
            return null;
        }
        return $second['account_id'];
    }

    public static function validSecondaryConfig(array $scope): bool
    {
        if (!array_key_exists('additional_admin_account', $scope)) return true;
        return self::expectedId($scope, '77922662l') !== null;
    }
}
