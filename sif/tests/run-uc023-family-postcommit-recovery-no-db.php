<?php
declare(strict_types=1);

/**
 * UC-023 -> UC-047 -> UC-058 recovery contract using injected pure callbacks.
 * No MySQL, SMTP, file writes, HTTP, F1 or CHARGE. Execution still deferred
 * to the joint UC-002/023/047/058 acceptance phase (#1239).
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(2);
}
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Service\Uc023FamilyPostcommitRecovery;

final class Uc023RecoveryNoSqlPdo extends PDO
{
    public bool $transaction = false;
    public int $sqlCalls = 0;
    public function __construct() {}
    public function inTransaction(): bool { return $this->transaction; }
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        ++$this->sqlCalls;
        throw new LogicException('UC023_NO_DATABASE_ALLOWED');
    }
}

$insc = 34;
$p1 = '11111111-1111-4111-8111-111111111111';
$p2 = '22222222-2222-4222-8222-222222222222';
$f1 = '44444444-4444-4444-8444-444444444444';
$f2 = '55555555-5555-4555-8555-555555555555';
$family = [
    'ok' => true, 'inscription_id' => $insc, 'idpag' => 150,
    'invoice_uuids' => [$f1, $f2],
    'projected_payment' => '30.00', 'status' => 'PARTIALLY_PAID',
];
$receipts = [
    ['uuid_payment'=>$p1, 'uuid_factura'=>$f1, 'inscription_id'=>$insc, 'idpag'=>150, 'receipt_amount'=>'10.00'],
    ['uuid_payment'=>$p2, 'uuid_factura'=>$f2, 'inscription_id'=>$insc, 'idpag'=>150, 'receipt_amount'=>'20.00'],
];
$makeSummary = static fn(string $payment): array => [
    'status'=>'VERIFIED', 'uuid_payment'=>$payment, 'invoice_count'=>1,
    'retry_payment'=>false, 'invoice_issued'=>false, 'payment_created'=>false,
];
$makeNotice = static fn(string $status, bool $reused): array => [
    'status'=>'QUEUED_OR_REUSED',
    'uuid_notification'=>'66666666-6666-4666-8666-666666666666',
    'outbox_status'=>$status, 'idempotency_reused'=>$reused,
    'notification_queued'=>true, 'smtp_attempted'=>false, 'retry_payment'=>false,
];
$prior = getenv('SIF_ENV');
$passed = 0;
$check = static function (string $label, bool $okay) use (&$passed): void {
    if (!$okay) throw new RuntimeException('UC023_POSTCOMMIT_FAILED: '.$label);
    ++$passed;
};
try {
    putenv('SIF_ENV=test');
    $sif = new Uc023RecoveryNoSqlPdo();
    $summaryCalls = 0;
    $noticeCalls = 0;
    $worker = new Uc023FamilyPostcommitRecovery(
        static fn():array => $receipts,
        static function (PDO $db, array $config, string $payment, array $projection)
            use (&$summaryCalls, $makeSummary):array {
            ++$summaryCalls;
            if (($projection['status'] ?? null) !== 'PROJECTED') {
                throw new LogicException('Typed PROJECTED expected for UC047');
            }
            return $makeSummary($payment);
        },
        static function (PDO $db, array $config, string $payment, array $projection,
            array $summary, array $original) use (&$noticeCalls, $p1, $f1, $makeNotice):array {
            ++$noticeCalls;
            if (($original['uuid_payment'] ?? null) !== $payment
                || ($projection['uuid_factura'] ?? null) !== $original['uuid_factura']
                || ($projection['inscription_id'] ?? null) !== $original['inscription_id']
                || ($projection['retry_payment'] ?? null) !== false
                || ($summary['uuid_payment'] ?? null) !== $payment) {
                throw new LogicException('Original committed identity mismatch');
            }
            return $makeNotice($payment === $p1 ? 'PENDING' : 'SENT', $payment !== $p1);
        }
    );
    $r = $worker->resume($sif, [], $insc, $family);
    $check('two receipts recovered via original identity',
        ($r['receipt_count'] ?? null) === 2
        && ($r['verified_summary_count'] ?? null) === 2
        && ($r['queued_or_reused_count'] ?? null) === 2
        && ($r['postcommit_status'] ?? null) === 'VERIFIED_AND_QUEUED_OR_REUSED');
    $check('typed new and reused terminal distinguished',
        ($r['receipts'][0]['notification_outbox_status'] ?? null) === 'PENDING'
        && ($r['receipts'][0]['notification_idempotency_reused'] ?? null) === false
        && ($r['receipts'][1]['notification_outbox_status'] ?? null) === 'SENT'
        && ($r['receipts'][1]['notification_idempotency_reused'] ?? null) === true);
    $check('no SMTP, payment retry or database',
        ($r['smtp_attempted'] ?? null) === false
        && ($r['retry_payment'] ?? null) === false
        && $sif->sqlCalls === 0 && $summaryCalls === 2 && $noticeCalls === 2);

    foreach ([
        'duplicate_uuid' => [$receipts[0], $receipts[0]],
        'foreign_invoice' => [array_replace($receipts[0], ['uuid_factura'=>'77777777-7777-4777-8777-777777777777'])],
        'wrong_enrollment' => [array_replace($receipts[0], ['inscription_id'=>35])],
        'wrong_idpag' => [array_replace($receipts[0], ['idpag'=>151])],
        'uncanonical_idpag' => [array_replace($receipts[0], ['idpag'=>'150'])],
        'overstated_sum' => [array_replace($receipts[0], ['receipt_amount'=>'31.00'])],
        'noncanonical_amount' => [array_replace($receipts[0], ['receipt_amount'=>'10.000'])],
        'float_amount' => [array_replace($receipts[0], ['receipt_amount'=>10.0])],
        'missing_original_payment' => [array_replace($receipts[0], ['uuid_payment'=>null])],
        'empty_source' => [],
    ] as $name=>$bad) {
        $seenSummary = 0;
        $seenNotice = 0;
        $subject = new Uc023FamilyPostcommitRecovery(
            static fn():array => $bad,
            static function () use (&$seenSummary):array { ++$seenSummary; return []; },
            static function () use (&$seenNotice):array { ++$seenNotice; return []; }
        );
        $out = $subject->resume($sif, [], $insc, $family);
        $check('reject batch before writes: '.$name,
            ($out['postcommit_status'] ?? null) === 'PENDING_OR_REVIEW'
            && ($out['receipt_count'] ?? null) === 0
            && $seenSummary === 0 && $seenNotice === 0
            && ($out['retry_payment'] ?? null) === false);
    }

    $summaryCount = 0; $noticeCount = 0;
    $invalidSummary = new Uc023FamilyPostcommitRecovery(
        static fn():array => [$receipts[0]],
        static function () use (&$summaryCount, $makeSummary, $p2):array {
            ++$summaryCount; return $makeSummary($p2);
        },
        static function () use (&$noticeCount):array { ++$noticeCount; return []; }
    );
    $out = $invalidSummary->resume($sif, [], $insc, $family);
    $check('foreign UC047 UUID blocks notice',
        $summaryCount === 1 && $noticeCount === 0
        && ($out['verified_summary_count'] ?? null) === 0
        && ($out['queued_or_reused_count'] ?? null) === 0);

    $badAck = new Uc023FamilyPostcommitRecovery(
        static fn():array => [$receipts[0]],
        static fn(PDO $db, array $cfg, string $uuid):array => $makeSummary($uuid),
        static fn():array => $makeNotice('SENDING', false)
    );
    $out = $badAck->resume($sif, [], $insc, $family);
    $check('fresh SENDING cannot be an acknowledged notice',
        ($out['verified_summary_count'] ?? null) === 1
        && ($out['queued_or_reused_count'] ?? null) === 0
        && ($out['postcommit_status'] ?? null) === 'PENDING_OR_REVIEW');

    $sif->transaction = true;
    $out = $worker->resume($sif, [], $insc, $family);
    $check('open SIF transaction forbids postcommit continuation',
        ($out['receipt_count'] ?? null) === 0
        && ($out['postcommit_status'] ?? null) === 'PENDING_OR_REVIEW');
    $sif->transaction = false;

    $wrongOwnerFamily = array_replace($family, ['idpag'=>151]);
    $out = $worker->resume($sif, [], $insc, $wrongOwnerFamily);
    $check('wrong family IDPAG rejected before UC047 writes',
        ($out['receipt_count'] ?? null) === 0 && ($out['retry_payment'] ?? null) === false);
    $missingOwnerFamily = $family; unset($missingOwnerFamily['idpag']);
    $out = $worker->resume($sif, [], $insc, $missingOwnerFamily);
    $check('missing family IDPAG cannot be inferred from browser',
        ($out['receipt_count'] ?? null) === 0 && ($out['retry_payment'] ?? null) === false);

    $multipleSummary = new Uc023FamilyPostcommitRecovery(
        static fn():array => [$receipts[0]],
        static function () use ($makeSummary, $p1):array {
            return array_replace($makeSummary($p1), ['invoice_count'=>2]);
        },
        static fn():array => throw new LogicException('UC058 must not enqueue multiinvoice')
    );
    $out = $multipleSummary->resume($sif, [], $insc, $family);
    $check('multiinvoice summary cannot authorize single-receipt notice',
        ($out['verified_summary_count'] ?? null) === 0
        && ($out['queued_or_reused_count'] ?? null) === 0);

    $invalidFamily = array_replace($family, ['projected_payment'=>'0.00']);
    $out = $worker->resume($sif, [], $insc, $invalidFamily);
    $check('zero family payment is not recovery proof',
        ($out['receipt_count'] ?? null) === 0 && ($out['retry_payment'] ?? null) === false);

    $sourceCode = file_get_contents(dirname(__DIR__).'/src/Service/Uc023FamilyPostcommitRecovery.php');
    $cliCode = file_get_contents(dirname(__DIR__).'/scripts/recover-uc023-web-family.php');
    $check('real production reader is SIF SELECT only and bounded',
        is_string($sourceCode) && str_contains($sourceCode, 'SELECT DISTINCT p.UUID_PAYMENT')
        && str_contains($sourceCode, 'LIMIT 101')
        && str_contains($sourceCode, "COUNT(*) FROM payment_allocation")
        && str_contains($sourceCode, "COUNT(*) FROM enrollment_fund_movement")
        && str_contains($sourceCode, "p.IDPAG, p.IMPORT AS PAYMENT_AMOUNT")
        && str_contains($sourceCode, "self::positiveId($row['IDPAG'] ?? null) !== $expectedIdpag")
        && !str_contains($sourceCode, 'INSERT INTO')
        && !str_contains($sourceCode, 'UPDATE payment_transaction'));
    $check('single CLI orders WEB projection before recovery',
        is_string($cliCode)
        && strpos($cliCode, '->sync($sif, $web, $idInsc)') <
            strpos($cliCode, '->resume($sif, $config, $idInsc, $result)')
        && !str_contains($cliCode, 'executeHumanReviewed(')
        && !str_contains($cliCode, '->send('));
} finally {
    $prior === false ? putenv('SIF_ENV') : putenv('SIF_ENV='.$prior);
}
echo 'UC023→047→058 recovery: '.$passed." pure/structural checks ready (NO_DB_NO_SMTP)\n";
