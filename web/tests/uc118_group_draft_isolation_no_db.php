<?php
declare(strict_types=1);
// No database, registration, SMTP, payment or flags.
require_once dirname(__DIR__) . '/app/inc/Uc118GroupFormTransport.php';
function check(bool $ok, string $label): void {
    if (!$ok) throw new RuntimeException($label);
}
$state0 = serialize(['members' => []]);
$state3 = serialize(['members' => ['a', 'b', 'c']]);
$session = ['descompteGrup' => $state0, 'group_enrollment_csrf' => str_repeat('a',64)];
check(Uc118GroupFormTransport::readDraft($session) === $state0, 'legacy in-flight readable');
Uc118GroupFormTransport::writeDraft($session, $state3);
check(!isset($session['descompteGrup']), 'legacy slot retired');
check($session['group_enrollment_csrf'] === str_repeat('a',64), 'CSRF retained');
$session['descompteGrup'] = $state0; // historical catalogue request overwrites obsolete slot
check(Uc118GroupFormTransport::readDraft($session) === $state3, 'three participants survive stale legacy write');
Uc118GroupFormTransport::writeDraft($session, null);
$session['descompteGrup'] = $state3;
check(Uc118GroupFormTransport::readDraft($session) === null, 'failed/new initialization cannot reuse prior group');
Uc118GroupFormTransport::writeDraft($session, $state0);
check(Uc118GroupFormTransport::readDraft($session) === $state0, 'explicit new initialization does not inherit participants');

session_save_path(sys_get_temp_dir());
session_id(bin2hex(random_bytes(16)));
check(session_start(), 'open session');
$_SESSION = ['group_enrollment_csrf' => str_repeat('b', 64)];
Uc118GroupFormTransport::persistDraft($state3);
check(session_status() !== PHP_SESSION_ACTIVE, 'ACK boundary closes session');
check(session_start(), 'reopen same session');
check(Uc118GroupFormTransport::readDraft($_SESSION) === $state3, 'three participants durably persisted');
check($_SESSION['group_enrollment_csrf'] === str_repeat('b',64), 'same CSRF after reopening');
session_destroy();
echo "PASS UC118 draft isolation and persistence (no database)\n";
