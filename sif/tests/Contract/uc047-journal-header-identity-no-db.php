<?php

declare(strict_types=1);

// Real journal with in-memory PDO. No SQL server, bank operations or environment.
require dirname(__DIR__, 2) . '/src/Exception/SifException.php';
require dirname(__DIR__, 2) . '/src/Repository/LegacySummaryProjectionJournal.php';
require dirname(__DIR__) . '/Support/Uc047JournalPdo.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\LegacySummaryProjectionJournal;
use Prisma\Sif\Tests\Support\Uc047JournalPdo;

$journal = new LegacySummaryProjectionJournal();
$db = new Uc047JournalPdo();
$invoice = '11111111-1111-4111-8111-111111111111';
$payment = '22222222-2222-4222-8222-222222222222';
$payload = [
    'version' => 2, 'uuid_factura' => $invoice, 'uuid_payment' => null,
    'num_visible' => 'A2026/7', 'estat_cobrament' => 'PAID',
    'revision' => 1, 'snapshot_hash' => hash('sha256', json_encode(['A2026/7', 'PAID'], JSON_THROW_ON_ERROR)),
    'relations' => [['source_type' => 'INSCRIPCIO', 'source_id' => 11, 'factura_relacionada' => 100]],
];
$passed = $failed = 0;
function uc047HeaderCheck(bool $ok, string $case): void {
    global $passed, $failed;
    if ($ok) { $passed++; echo "[PASS] {$case}\n"; }
    else { $failed++; fwrite(STDERR, "[FAIL] {$case}\n"); }
}
function uc047HeaderReject(callable $call, string $case): void {
    try {
        $call();
        uc047HeaderCheck(false, $case . ' unexpectedly accepted');
    } catch (SifException $error) {
        uc047HeaderCheck($error->getCode() === 409, $case . ' rejects with 409');
    }
}
$key = $journal->beginAttempt($db, $payload);
uc047HeaderCheck($journal->load($db, $key)['payload']['uuid_factura'] === $invoice,
    'Nominal immutable payload and indexed invoice agree');
$db->projections[$key]['UUID_FACTURA'] = '33333333-3333-4333-8333-333333333333';
uc047HeaderReject(static fn() => $journal->load($db, $key), 'Corrupt indexed invoice');
$db->projections[$key]['UUID_FACTURA'] = strtoupper($invoice);
uc047HeaderCheck(is_array($journal->load($db, $key)), 'UUID case-folding does not invent a conflict');
$db->projections[$key]['UUID_FACTURA'] = $invoice;
$db->projections[$key]['UUID_PAYMENT'] = $payment;
uc047HeaderReject(static fn() => $journal->load($db, $key), 'Unexpected header payment when immutable payload has none');
$db->projections[$key]['UUID_PAYMENT'] = null;
uc047HeaderCheck(is_array($journal->load($db, $key)), 'Restored null payment header is valid');

$withPayment = $payload;
$withPayment['uuid_payment'] = $payment;
$keyPaid = $journal->beginAttempt($db, $withPayment);
uc047HeaderCheck(is_array($journal->load($db, $keyPaid)), 'Actual initiating payment matches indexed header');
$db->projections[$keyPaid]['UUID_PAYMENT'] = null;
uc047HeaderReject(static fn() => $journal->load($db, $keyPaid), 'Missing header payment for non-null initiating payment');
$db->projections[$keyPaid]['UUID_PAYMENT'] = '33333333-3333-4333-8333-333333333333';
uc047HeaderReject(static fn() => $journal->load($db, $keyPaid), 'Wrong indexed payment UUID');
$db->projections[$keyPaid]['UUID_PAYMENT'] = strtoupper($payment);
uc047HeaderCheck(is_array($journal->load($db, $keyPaid)), 'Same payment UUID with alternate letter case is accepted');

echo "UC047 journal header identity: {$passed} PASS / {$failed} FAIL\n";
exit($failed === 0 ? 0 : 1);
