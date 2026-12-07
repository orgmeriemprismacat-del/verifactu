<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/app/IntranetDevAllowedAccount.php';

function check(bool $pass, string $label): void {
    if (!$pass) { fwrite(STDERR, "FAIL: $label\n"); exit(2); }
}
$base = ['username' => 'meriem_developer', 'account_id' => 17,
    'additional_admin_account' => ['username' => '77922662', 'account_id' => 1]];
check(IntranetDevAllowedAccount::validSecondaryConfig($base), 'old V2 identity stays valid');
check(IntranetDevAllowedAccount::expectedId($base, '45171998') === null, 'new user disabled by default');
check(IntranetDevAllowedAccount::expectedId($base, '40360802') === null, 'other new user disabled by default');
$both = $base;
$both['additional_login_accounts'] = [
    ['username' => '45171998', 'account_id' => 31],
    ['username' => '40360802', 'account_id' => 32],
];
check(IntranetDevAllowedAccount::validSecondaryConfig($both), 'two DB-pinned users valid');
check(IntranetDevAllowedAccount::expectedId($both, '45171998') === 31, 'first exact ID');
check(IntranetDevAllowedAccount::expectedId($both, '40360802') === 32, 'second exact ID');
check(IntranetDevAllowedAccount::expectedId($both, 'meriem_developer') === 17, 'primary unchanged');
check(IntranetDevAllowedAccount::expectedId($both, '77922662') === 1, 'admin unchanged');
foreach (['45171998x', '40360802 ', 'someone_else', '77922662l'] as $name) {
    check(IntranetDevAllowedAccount::expectedId($both, $name) === null, 'no arbitrary login ' . $name);
}
$invalid = [];
$invalid['one_missing'] = [['username' => '45171998', 'account_id' => 31]];
$invalid['duplicate_username'] = [
    ['username' => '45171998', 'account_id' => 31],
    ['username' => '45171998', 'account_id' => 32],
];
$invalid['duplicate_id'] = [
    ['username' => '45171998', 'account_id' => 31],
    ['username' => '40360802', 'account_id' => 31],
];
$invalid['owner_id'] = [
    ['username' => '45171998', 'account_id' => 17],
    ['username' => '40360802', 'account_id' => 32],
];
$invalid['secondary_id'] = [
    ['username' => '45171998', 'account_id' => 1],
    ['username' => '40360802', 'account_id' => 32],
];
$invalid['id_as_text'] = [
    ['username' => '45171998', 'account_id' => '31'],
    ['username' => '40360802', 'account_id' => 32],
];
$invalid['wrong_username'] = [
    ['username' => '00000000', 'account_id' => 31],
    ['username' => '40360802', 'account_id' => 32],
];
$invalid['wrong_shape'] = ['45171998' => 31, '40360802' => 32];
foreach ($invalid as $label => $entries) {
    $scope = $base;
    $scope['additional_login_accounts'] = $entries;
    check(!IntranetDevAllowedAccount::validSecondaryConfig($scope), $label . ' rejected');
    check(IntranetDevAllowedAccount::expectedId($scope, '45171998') === null, $label . ' no login');
}
echo "PASS: DEV pinned recovery identities (offline, no database or credentials)\n";
