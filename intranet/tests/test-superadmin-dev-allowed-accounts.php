<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/app/IntranetDevAllowedAccount.php';

function requireCase(bool $condition, string $label): void {
    if (!$condition) {
        fwrite(STDERR, "FAIL $label\n");
        exit(2);
    }
}
$scope = ['username' => 'meriem_developer', 'account_id' => 17];
requireCase(IntranetDevAllowedAccount::validSecondaryConfig($scope), 'legacy manifest remains valid');
requireCase(IntranetDevAllowedAccount::expectedId($scope, 'meriem_developer') === 17,
    'bootstrap account remains pinned');
requireCase(IntranetDevAllowedAccount::expectedId($scope, '77922662l') === null,
    'second identity disabled until pinned');
requireCase(IntranetDevAllowedAccount::expectedId($scope, 'other') === null,
    'unapproved identity rejected');
$scope['additional_admin_account'] = ['username' => '77922662l', 'account_id' => 29];
requireCase(IntranetDevAllowedAccount::validSecondaryConfig($scope), 'second entry accepted');
requireCase(IntranetDevAllowedAccount::expectedId($scope, '77922662l') === 29,
    'second identity ID verified');
requireCase(IntranetDevAllowedAccount::expectedId($scope, '77922662L') === 29,
    'DNI letter may be upper- or lowercase; ID remains pinned');
requireCase(IntranetDevAllowedAccount::expectedId($scope, 'other') === null,
    'arbitrary user denied');
$scope['additional_admin_account']['account_id'] = 17;
requireCase(!IntranetDevAllowedAccount::validSecondaryConfig($scope),
    'second cannot alias bootstrap ID');
$scope['additional_admin_account']['account_id'] = '29';
requireCase(!IntranetDevAllowedAccount::validSecondaryConfig($scope),
    'second ID must be numeric JSON integer');
$scope['additional_admin_account'] = ['username' => 'another', 'account_id' => 29];
requireCase(!IntranetDevAllowedAccount::validSecondaryConfig($scope),
    'second username cannot drift');
echo "PASS: bounded two-account DEV login scope, no DB/network required\n";
