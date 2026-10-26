<?php
declare(strict_types=1);

/**
 * UC-002 -> UC-047 -> UC-058 pure callback regressions.
 * PDO sentinel forbids SQL; this does not issue a payment or send SMTP.
 * Native PHP execution is deferred until the joint #1239 acceptance phase.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(2);
}
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Service\Uc002OrdinaryManualReceiptPostcommitRuntime;
use Prisma\Sif\Service\Uc047PostcommitInvoiceSummaryRuntime;

final class Uc002OrdinaryNoticeNoSqlPdo extends PDO
{
    public bool $transaction = false;
    public int $queries = 0;
    public function __construct() {}
    public function inTransaction(): bool { return $this->transaction; }
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        ++$this->queries;
        throw new LogicException('Unexpected UC002 PDO access');
    }
}

$payment = '11111111-1111-4111-8111-111111111111';
$invoice = '22222222-2222-4222-8222-222222222222';
$noticeUuid = '33333333-3333-4333-8333-333333333333';
$command = [
    'source_channel' => 'INTRANET',
    'method' => 'TRANSFERENCIA',
    'movement_type' => 'CHARGE',
    'amount' => '10.00', 'reference' => 'BBVA-ORIGINAL-001', 'bank' => 'BBVA',
    'idempotency_key' => 'INTRANET|PAGAMENT|COMMAND:44444444-4444-4444-8444-444444444444',
    'allocations' => [['allocation_type' => 'INVOICE_PAYMENT', 'uuid_factura' => $invoice, 'amount'=>'10.00']],
];
$receipt = ['ok'=>true, 'uuid_payment'=>$payment, 'idempotency_reused'=>false,
    'uuid_factura'=>$invoice, 'retry_payment'=>false];
$projection = ['status'=>'PROJECTED', 'uuid_factura'=>$invoice, 'retry_payment'=>false,
    'enrollments'=>[['inscription_id'=>34, 'projected_payment'=>'10.00', 'status'=>'PARTIALLY_PAID']]];
$summary = ['status'=>'VERIFIED', 'uuid_payment'=>$payment, 'invoice_count'=>1,
    'retry_payment'=>false, 'invoice_issued'=>false, 'payment_created'=>false];
$queued = ['status'=>'PENDING','uuid_notification'=>$noticeUuid,'idempotency_reused'=>false];
$sif = new Uc002OrdinaryNoticeNoSqlPdo();
$config = ['env'=>'test'];
$flags = [
    'SIF_ENV', 'SIF_UC002_ORDINARY_POSTCOMMIT_NOTICE_ENABLED',
    'SIF_UC002_MANUAL_RECEIPT_NOTICE_ENABLED',
    'SIF_UC002_AFTERCOMMIT_SUMMARY_ENABLED', 'SIF_UC047_WEB_WRITE_ENABLED',
    'SIF_UC023_AFTERCOMMIT_SUMMARY_ENABLED',
];
$before = [];
foreach ($flags as $key) $before[$key] = getenv($key);
$pass = 0;
$check = static function (bool $valid, string $label) use (&$pass): void {
    if (!$valid) throw new RuntimeException('UC002_NOTICE_TEST_FAILED: '.$label);
    ++$pass;
};
try {
    putenv('SIF_ENV=test');
    foreach (array_slice($flags, 1) as $key) putenv($key.'=0');
    $calls = ['summary'=>0, 'enqueue'=>0];
    $runtime = new Uc002OrdinaryManualReceiptPostcommitRuntime(
        static function(PDO $db, array $cfg, string $uuid, array $fam)
            use (&$calls, $summary): array {
            ++$calls['summary'];
            if (($fam['status'] ?? null) !== 'PROJECTED') {
                throw new LogicException('Missing typed summary handoff');
            }
            return $summary;
        },
        static function(PDO $db, array $cfg, string $uuid) use (&$calls, $queued): array {
            ++$calls['enqueue'];
            return $queued;
        }
    );
    $off = $runtime->afterCommit($sif,$config,$command,$receipt,$projection);
    $check(($off['status']??null)==='PENDING' && $calls['summary']===0
        && $calls['enqueue']===0 && ($off['retry_payment']??null)===false,
        'all feature flags OFF');

    foreach (array_slice($flags, 1, 4) as $key) putenv($key.'=1');
    $on = $runtime->afterCommit($sif,$config,$command,$receipt,$projection);
    $check(($on['status']??null)==='QUEUED_OR_REUSED'
        && ($on['uuid_notification']??null)===$noticeUuid
        && ($on['outbox_status']??null)==='PENDING'
        && ($on['notification_queued']??null)===true
        && ($on['web_summary_status']??null)==='VERIFIED'
        && ($on['smtp_attempted']??null)===false
        && $calls['summary']===1 && $calls['enqueue']===1,
        'confirmed original CHARGE queued once without SMTP');

    foreach ([
        'bad channel'=>[array_replace($command,['source_channel'=>'TPV']),$receipt,$projection],
        'bad method'=>[array_replace($command,['method'=>'REDSYS']),$receipt,$projection],
        'missing reference'=>[array_replace($command,['reference'=>'']),$receipt,$projection],
        'missing bank'=>[array_replace($command,['bank'=>'']),$receipt,$projection],
        'wrong movement amount'=>[array_replace($command,['amount'=>'10.001']),$receipt,$projection],
        'bad movement'=>[array_replace($command,['movement_type'=>'REFUND']),$receipt,$projection],
        'bad idempotency'=>[array_replace($command,['idempotency_key'=>'browser']),$receipt,$projection],
        'bad receipt'=>[$command,array_replace($receipt,['ok'=>false]),$projection],
        'bad payment UUID'=>[$command,array_replace($receipt,['uuid_payment'=>'bad']),$projection],
        'bad reused flag'=>[$command,array_replace($receipt,['idempotency_reused'=>'false']),$projection],
        'invoice changed'=>[$command,array_replace($receipt,['uuid_factura'=>'55555555-5555-4555-8555-555555555555']),$projection],
        'wrong WEB invoice'=>[$command,$receipt,array_replace($projection,['uuid_factura'=>'55555555-5555-4555-8555-555555555555'])],
        'WEB pending'=>[$command,$receipt,array_replace($projection,['status'=>'PENDING'])],
        'WEB retry'=>[$command,$receipt,array_replace($projection,['retry_payment'=>true])],
        'two enrollments'=>[$command,$receipt,array_replace($projection,['enrollments'=>[$projection['enrollments'][0],$projection['enrollments'][0]]])],
        'zero paid'=>[$command,$receipt,array_replace($projection,['enrollments'=>[['inscription_id'=>34,'projected_payment'=>'0.00']]])],
        'float paid'=>[$command,$receipt,array_replace($projection,['enrollments'=>[['inscription_id'=>34,'projected_payment'=>10.0]]])],
        'string enrollment'=>[$command,$receipt,array_replace($projection,['enrollments'=>[['inscription_id'=>'34','projected_payment'=>'10.00']]])],
        'foreign allocation'=>[array_replace($command,['allocations'=>[['allocation_type'=>'INSTALLMENT_PAYMENT','uuid_factura'=>$invoice]]]),$receipt,$projection],
    ] as $label=>$fields) {
        $old=$calls;
        $result=$runtime->afterCommit($sif,$config,$fields[0],$fields[1],$fields[2]);
        $check(($result['status']??null)==='PENDING'
            && $calls===$old
            && ($result['notification_queued']??null)===false
            && ($result['retry_payment']??null)===false,
            $label.' denied before summary/outbox');
    }

    $negativeSummary = new Uc002OrdinaryManualReceiptPostcommitRuntime(
        static fn():array => array_replace($summary,['invoice_count'=>2]),
        static fn():array => throw new LogicException('UC058 must not enqueue')
    );
    $bad=$negativeSummary->afterCommit($sif,$config,$command,$receipt,$projection);
    $check(($bad['status']??null)==='PENDING'
        && ($bad['web_summary_status']??null)==='PENDING_OR_REVIEW',
        'multiinvoice summary fails closed');

    $ambiguous = new Uc002OrdinaryManualReceiptPostcommitRuntime(
        static fn():array => $summary,
        static fn():array => ['status'=>'SENDING',
            'uuid_notification'=>'33333333-3333-4333-8333-333333333333',
            'idempotency_reused'=>false]
    );
    $bad=$ambiguous->afterCommit($sif,$config,$command,$receipt,$projection);
    $check(($bad['status']??null)==='PENDING'
        && ($bad['web_summary_status']??null)==='VERIFIED'
        && ($bad['notification_queued']??null)===false,
        'fresh SENDING is not a confirmed outbox');

    $reused = new Uc002OrdinaryManualReceiptPostcommitRuntime(
        static fn():array => $summary,
        static fn():array => ['status'=>'SENT', 'uuid_notification'=>$noticeUuid,
            'idempotency_reused'=>true]
    );
    $again = $reused->afterCommit($sif,$config,$command,$receipt,$projection);
    $check(($again['status']??null)==='QUEUED_OR_REUSED'
        && ($again['outbox_status']??null)==='SENT'
        && ($again['idempotency_reused']??null)===true
        && ($again['smtp_attempted']??null)===false,
        'reused SENT observed, not resent');

    $sif->transaction=true;
    $bad=$runtime->afterCommit($sif,$config,$command,$receipt,$projection);
    $check(($bad['status']??null)==='PENDING' && ($bad['retry_payment']??null)===false,
        'open SIF transaction cannot notify');
    $sif->transaction=false;

    $uc047Apply=0;
    $summarizer = new Uc047PostcommitInvoiceSummaryRuntime(
        static function(PDO $db, array $cfg, string $id) use (&$uc047Apply,$payment):array {
            ++$uc047Apply;
            return ['status'=>'VERIFIED','uuid_payment'=>$payment,
                'invoices'=>[['status'=>'VERIFIED','projection_key'=>str_repeat('a',64)]],
            ];
        },
        'SIF_UC002_AFTERCOMMIT_SUMMARY_ENABLED'
    );
    $gate=$summarizer->afterCommit($sif,$config,$payment,['status'=>'PROJECTED']);
    $check(($gate['status']??null)==='VERIFIED'
        && ($gate['invoice_count']??null)===1 && $uc047Apply===1,
        'UC047 ordinary gate independent from UC023');

    putenv('SIF_UC002_AFTERCOMMIT_SUMMARY_ENABLED=0');
    $gate=$summarizer->afterCommit($sif,$config,$payment,['status'=>'PROJECTED']);
    $check(($gate['status']??null)==='PENDING' && $uc047Apply===1,
        'UC047 ordinary gate OFF does not write');
    putenv('SIF_UC002_AFTERCOMMIT_SUMMARY_ENABLED=1');

    $check($sif->queries===0,'no SQL on fake PDO');
} finally {
    foreach ($before as $name=>$value) {
        $value === false ? putenv($name) : putenv($name.'='.$value);
    }
}
echo 'UC002 ordinary postcommit notice: '.$pass." PASS / 0 FAIL (pure PDO sentinel)\n";
