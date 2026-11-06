<?php
declare(strict_types=1);
require_once __DIR__ . '/../app/inc/Uc020bPendingFailureDiagnostic.php';

$checks = 0;
$verify = static function (bool $condition, string $reason) use (&$checks): void {
    if (!$condition) {
        throw new RuntimeException('FAIL: ' . $reason);
    }
    ++$checks;
};

$verify(
    Uc020bPendingFailureDiagnostic::code(
        new RuntimeException('UC020B_PENDING_INNODB_NOT_READY', 503)
    ) === 'UC020B_PENDING_INNODB_NOT_READY',
    'known UC020B cause must survive'
);
$verify(
    Uc020bPendingFailureDiagnostic::code(
        new RuntimeException('UC087_PENDING_DOCUMENT_SCHEMA_UNAVAILABLE', 503)
    ) === 'UC087_PENDING_DOCUMENT_SCHEMA_UNAVAILABLE',
    'known typed-document cause must survive'
);
$verify(
    Uc020bPendingFailureDiagnostic::code(
        new RuntimeException('SQLSTATE[42S02]: fake statement, identity in private exception', 503)
    ) === 'UC020B_PENDING_INTERNAL_FAILURE',
    'SQL and personal data must never appear in the response'
);
$verify(
    Uc020bPendingFailureDiagnostic::code(
        new RuntimeException('UC020B_VALID_'.str_repeat('X', 100), 503)
    ) === 'UC020B_PENDING_INTERNAL_FAILURE',
    'oversized exception identifiers must be refused'
);
$verify(
    Uc020bPendingFailureDiagnostic::category(new PDOException('SQLSTATE[42S02]')) === 'DATABASE',
    'PDO failures must be identifiable without driver messages'
);
$verify(
    Uc020bPendingFailureDiagnostic::category(new RuntimeException('UC020B_PENDING_WEB_QUERY_FAILED'))
        === 'APPLICATION',
    'wrapped domain failures must be typed without exception text'
);
$verify(
    preg_match('/^[a-f0-9]{16}$/D', Uc020bPendingFailureDiagnostic::reference()) === 1,
    'opaque reference must use 8 cryptographically random bytes'
);
echo 'UC020B_PENDING_DIAGNOSTICS_NO_DB PASS ' . $checks . '/7' . PHP_EOL;
