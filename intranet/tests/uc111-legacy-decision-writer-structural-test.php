<?php

declare(strict_types=1);

/**
 * No DB, no transport, no mutating test setup. Structural fail-closed guard.
 */
$root = dirname(__DIR__, 2);
$writer = file_get_contents(__DIR__ . '/../LegacyNoviceDecisionWriter.php');
$legacy = file_get_contents($root . '/codi-drive/intranet-actual/Intranet.php');
$lookup = file_get_contents(__DIR__ . '/../LegacyNoviceValidationLookup.php');
if (!is_string($writer) || !is_string($legacy) || !is_string($lookup)) {
    throw new RuntimeException('UC-111 A111-03 writer cannot inspect all code boundaries');
}

$required = [
    'dedicated mysql transaction' => '$webDb->begin_transaction()',
    'row lock' => 'LIMIT 2 FOR UPDATE',
    'JASOM only' => "i.CURS = 'JASOM'",
    'exactly one validation row' => '$stmt->num_rows !== 1',
    'valid decisions are pending/approved/rejected' => "in_array(\$current, [0, 1, 2, '0', '1', '2'], true)",
    'compare-and-swap UPDATE' => 'WHERE ID_INSC = ? AND VALIDAT = 0',
    'single updated row' => '$update->affected_rows !== 1',
    'idempotent same decision replay' => "'status' => 'REUSED'",
    'new decision confirmation' => "'status' => 'UPDATED'",
    'rollback for conflict/exception' => '$webDb->rollback()',
    'committed before return' => '$webDb->commit()',
];

foreach ($required as $name => $needle) {
    if (!str_contains($writer, $needle)) {
        throw new RuntimeException('UC-111 mail-free writer contract missing: ' . $name);
    }
}

foreach (['MailSMTPComvive', 'mail(', 'sendPromotionCode', 'projectDecision(',
    'registerPayment(', 'issueInvoice(', 'curl_', 'REDIRECT'] as $forbidden) {
    if (str_contains($writer, $forbidden)) {
        throw new RuntimeException('Unexpected external side effect in UC-111 writer: ' . $forbidden);
    }
}

if (!str_contains($lookup, 'parametres-connexio-web.php')
    || !str_contains($legacy, 'UPDATE recent_titulat SET VALIDAT=? WHERE ID_INSC=?')
) {
    throw new RuntimeException('Unverified UC-111 decision source vs writer boundary');
}

echo 'UC-111 mail-free decision writer: 21 structural checks passed, 0 failed' . PHP_EOL;
