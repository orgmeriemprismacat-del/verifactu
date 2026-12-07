<?php
declare(strict_types=1);

/**
 * UC107 role policy regression: only configured authenticated role IDs.
 * No database, network, student data or real keys.
 * Run: php -n web/tests/uc107_numeric_staff_roles_no_db.php
 */
require_once dirname(__DIR__) . '/app/inc/Uc107RecoveryPrivateClient.php';
require_once dirname(__DIR__) . '/app/inc/Uc107ConfirmationRecovery.php';

$checks = 0;
$check = static function(bool $condition, string $description) use (&$checks): void {
    if (!$condition) throw new LogicException('UC107 numeric staff ACL: ' . $description);
    ++$checks;
};
$clients = [Uc107ConfirmationRecovery::class, Uc107RecoveryPrivateClient::class];

try {
    putenv('UC107_CONFIRMATION_RECOVERY_STAFF_ROLES=1,2,8,78');
    foreach ($clients as $client) {
        foreach (['1', '2', '8', '78'] as $role) {
            $check($client::staffAuthorized([$role]) === true,
                $client . ' must accept authorized role ' . $role);
        }
        $check($client::staffAuthorized(['99', '2']) === true,
            $client . ' must honor a real authorized role among other assigned roles');
        foreach ([['0'], ['3'], ['4'], ['7'], ['77'], ['79'],
                  ['SECRETARIA'], ['SUPERADMIN'], [1], [], ['1,2']] as $roles) {
            $check($client::staffAuthorized($roles) === false,
                $client . ' must reject an unlisted or malformed authenticated role');
        }
    }

    foreach (['', '1,,2', '1,*', '0', 'A', str_repeat('X', 1025)] as $invalid) {
        putenv('UC107_CONFIRMATION_RECOVERY_STAFF_ROLES=' . $invalid);
        foreach ($clients as $client) {
            $check($client::staffAuthorized(['1']) === false,
                $client . ' must fail closed on malformed role configuration');
        }
    }
    // Preserve the already implemented compatibility for existing named roles.
    putenv('UC107_CONFIRMATION_RECOVERY_STAFF_ROLES=SECRETARIA');
    foreach ($clients as $client) {
        $check($client::staffAuthorized(['SECRETARIA']) === true,
            $client . ' must retain legacy two-or-more-character role names');
        $check($client::staffAuthorized(['2']) === false,
            $client . ' must not infer numeric role from an unrelated label');
    }
} finally {
    putenv('UC107_CONFIRMATION_RECOVERY_STAFF_ROLES');
}

echo "UC107 numeric staff roles: {$checks} PASS, 0 FAIL (offline)\n";
