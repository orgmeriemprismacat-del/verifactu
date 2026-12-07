<?php
declare(strict_types=1);

/**
 * UC-058 pure postcommit UC-047 proof. Dedicated CLI; no bootstrap, DB,
 * SMTP, filesystem output or fiscal/payment writer.
 * Execution deferred by #1239; this is a source contract until then.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(2);
}
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Service\Uc023PostcommitManualNoticeRuntime;

final class Uc058SummaryFakeSif extends PDO
{
    public function __construct(public bool $hasTransaction = false) {}
    public function inTransaction(): bool { return $this->hasTransaction; }
}

$payment = '11111111-1111-4111-8111-111111111111';
$projected = [
    'status'=>'PROJECTED',
    'uuid_factura'=>'44444444-4444-4444-8444-444444444444',
    'inscription_id'=>34,
    'projected_payment'=>'10.00',
    'retry_payment'=>false,
];
$original = [
    'uuid_payment'=>$payment,
    'uuid_factura'=>$projected['uuid_factura'],
    'inscription_id'=>$projected['inscription_id'],
];
$valid = [
    'status'=>'VERIFIED',
    'uuid_payment'=>$payment,
    'invoice_count'=>1,
    'retry_payment'=>false,
    'invoice_issued'=>false,
    'payment_created'=>false,
];
$flags = ['SIF_ENV','SIF_UC023_AFTERCOMMIT_NOTICE_ENABLED',
    'SIF_UC023_MANUAL_INSTALLMENT_NOTICE_ENABLED'];
$previous = [];
foreach ($flags as $name) $previous[$name] = getenv($name);
$checks = 0;
$expect = static function (bool $ok, string $case) use (&$checks): void {
    if (!$ok) throw new RuntimeException('UC058_SUMMARY_GUARD_FAILED: '.$case);
    ++$checks;
};
$enqueueCalls = 0;
$queue = static function () use (&$enqueueCalls): array {
    ++$enqueueCalls;
    return ['status'=>'PENDING',
        'uuid_notification'=>'22222222-2222-4222-8222-222222222222',
        'idempotency_reused'=>false];
};
try {
    putenv('SIF_ENV=test');
    putenv('SIF_UC023_AFTERCOMMIT_NOTICE_ENABLED=1');
    putenv('SIF_UC023_MANUAL_INSTALLMENT_NOTICE_ENABLED=1');
    $runtime = new Uc023PostcommitManualNoticeRuntime($queue);
    foreach ([
        ['family'=>array_replace($projected,['status'=>'PENDING']),'summary'=>$valid],
        ['family'=>$projected,'summary'=>[]],
        ['family'=>$projected,'summary'=>array_replace($valid,['status'=>'PENDING'])],
        ['family'=>$projected,'summary'=>array_replace($valid,['uuid_payment'=>'33333333-3333-4333-8333-333333333333'])],
        ['family'=>$projected,'summary'=>array_replace($valid,['invoice_count'=>0])],
        ['family'=>$projected,'summary'=>array_replace($valid,['invoice_count'=>2])],
        ['family'=>$projected,'summary'=>array_replace($valid,['invoice_count'=>-1])],
        ['family'=>$projected,'summary'=>array_replace($valid,['invoice_count'=>1.0])],
        ['family'=>$projected,'summary'=>array_replace($valid,['invoice_count'=>'1'])],
        ['family'=>$projected,'summary'=>array_replace($valid,['retry_payment'=>true])],
        ['family'=>$projected,'summary'=>array_replace($valid,['invoice_issued'=>true])],
        ['family'=>$projected,'summary'=>array_replace($valid,['payment_created'=>true])],
        ['family'=>['status'=>'PROJECTED'],'summary'=>$valid],
        ['family'=>array_replace($projected,['uuid_factura'=>null]),'summary'=>$valid],
        ['family'=>array_replace($projected,['uuid_factura'=>'BAD']), 'summary'=>$valid],
        ['family'=>array_replace($projected,['inscription_id'=>'34']),'summary'=>$valid],
        ['family'=>array_replace($projected,['inscription_id'=>0]),'summary'=>$valid],
        ['family'=>array_replace($projected,['projected_payment'=>10.0]),'summary'=>$valid],
        ['family'=>array_replace($projected,['projected_payment'=>'10.000']),'summary'=>$valid],
        ['family'=>array_replace($projected,['retry_payment'=>true]),'summary'=>$valid],
    ] as $index => $case) {
        $before = $enqueueCalls;
        $result = $runtime->afterCommit(new Uc058SummaryFakeSif(),[], $payment,
            $case['family'], $case['summary'], $original);
        $expect(($result['status'] ?? null)==='PENDING'
            && ($result['notification_queued'] ?? null)===false
            && ($result['smtp_attempted'] ?? null)===false
            && ($result['retry_payment'] ?? null)===false
            && $enqueueCalls===$before, 'denied-'.(string)$index);
    }

    foreach ([
        [],
        array_replace($original,['uuid_payment'=>'33333333-3333-4333-8333-333333333333']),
        array_replace($original,['uuid_factura'=>'55555555-5555-4555-8555-555555555555']),
        array_replace($original,['inscription_id'=>35]),
        array_replace($original,['inscription_id'=>'34']),
    ] as $index=>$wrongIdentity) {
        $before=$enqueueCalls;
        $out=$runtime->afterCommit(new Uc058SummaryFakeSif(),[],
            $payment,$projected,$valid,$wrongIdentity);
        $expect(($out['status']??null)==='PENDING'
            && ($out['notification_queued']??null)===false
            && ($out['code']??null)==='UC058_UC023_RECEIPT_IDENTITY_NOT_VERIFIED'
            && $enqueueCalls===$before,
            'reject-foreign-original-identity-'.$index);
    }
    foreach (['0.00','000.00'] as $zero) {
        $out=$runtime->afterCommit(new Uc058SummaryFakeSif(),[], $payment,
            array_replace($projected,['projected_payment'=>$zero]),
            $valid,$original);
        $expect(($out['status']??null)==='PENDING'
            && ($out['notification_queued']??null)===false,
            'reject-zero-projected-payment-'.$zero);
    }

    $success=$runtime->afterCommit(new Uc058SummaryFakeSif(),[],
        $payment,$projected,$valid,$original);
    $expect(($success['status']??null)==='QUEUED_OR_REUSED'
        && ($success['notification_queued']??null)===true
        && ($success['outbox_status']??null)==='PENDING'
        && ($success['idempotency_reused']??null)===false
        && ($success['smtp_attempted']??null)===false
        && ($success['retry_payment']??null)===false && $enqueueCalls===1,
        'typed-verified-accepts-once');

    // Replayed outbox identities have a typed status, not another SMTP send.
    // SENT only denotes prior SMTP acceptance, never inbox delivery.
    $reused = new Uc023PostcommitManualNoticeRuntime(
        static fn (): array => [
            'status'=>'SENT',
            'uuid_notification'=>'22222222-2222-4222-8222-222222222222',
            'idempotency_reused'=>true
        ]
    );
    $replayed=$reused->afterCommit(new Uc058SummaryFakeSif(),[],
        $payment,$projected,$valid,$original);
    $expect(($replayed['status']??null)==='QUEUED_OR_REUSED'
        && ($replayed['outbox_status']??null)==='SENT'
        && ($replayed['idempotency_reused']??null)===true
        && ($replayed['smtp_attempted']??null)===false
        && ($replayed['retry_payment']??null)===false,
        'reused-sent-observed-not-resent');

    foreach (['SENT','SENDING','FAILED','CANCELLED'] as $terminal) {
        $invalid = new Uc023PostcommitManualNoticeRuntime(
            static fn (): array => [
                'status'=>$terminal,
                'uuid_notification'=>'22222222-2222-4222-8222-222222222222',
                'idempotency_reused'=>false
            ]
        );
        $out=$invalid->afterCommit(new Uc058SummaryFakeSif(),[],
            $payment,$projected,$valid,$original);
        $expect(($out['status']??null)==='PENDING'
            && ($out['notification_queued']??null)===false
            && !array_key_exists('outbox_status',$out)
            && ($out['smtp_attempted']??null)===false,
            'fresh-terminal-rejected-'.$terminal);
    }

    $blocked=$runtime->afterCommit(new Uc058SummaryFakeSif(true),[],
        $payment,$projected,$valid,$original);
    $expect(($blocked['status']??null)==='PENDING'
        && ($blocked['notification_queued']??null)===false
        && $enqueueCalls===1, 'no-enqueue-inside-transaction');

    putenv('SIF_UC023_AFTERCOMMIT_NOTICE_ENABLED=0');
    $blocked=$runtime->afterCommit(new Uc058SummaryFakeSif(),[],
        $payment,$projected,$valid,$original);
    $expect(($blocked['status']??null)==='PENDING'
        && $enqueueCalls===1, 'flags-off-fail-closed');

    $expect(!Uc023PostcommitManualNoticeRuntime::verifiedUc047Summary(
        $valid, 'bad-uuid'), 'invalid-original-payment-uuid');
} finally {
    foreach ($previous as $name=>$value) {
        $value === false ? putenv($name) : putenv($name.'='.$value);
    }
}
echo 'UC-058 postcommit summary guard: '.$checks." PASS / 0 FAIL (pure, no DB/SMTP)\n";
