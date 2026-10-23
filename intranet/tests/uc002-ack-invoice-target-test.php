<?php
declare(strict_types=1);

/** Pure SIF ACK binding tests; no SQL, signed HTTP, money mutation or browser. */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit(2); }
require dirname(__DIR__) . '/SifPaymentCommandResult.php';

$passed = $failed = 0;
function ackInvoiceCase(string $label, callable $test): void {
    global $passed, $failed;
    try { $test(); ++$passed; echo "PASS $label\n"; }
    catch (Throwable $e) { ++$failed; echo "FAIL $label: {$e->getMessage()}\n"; }
}
function ackInvoiceAssert(bool $pass): void {
    if (!$pass) throw new RuntimeException('Invoice/receipt ACK binding failed');
}
$invoice = '22222222-2222-4222-8222-222222222222';
$other = '33333333-3333-4333-8333-333333333333';
$payment = '11111111-1111-4111-8111-111111111111';
$base = ['_http_status'=>200,'ok'=>true,'uuid_payment'=>$payment,'idempotency_reused'=>false];

ackInvoiceCase('ordinary register result may omit invoice but remains bound by requested SIF payload', static function () use ($base,$invoice): void {
    $result = SifPaymentCommandResult::execute(static fn()=> $base, null, false, $invoice);
    ackInvoiceAssert($result['command_confirmed']===true && $result['mutation_performed']===true);
});
foreach ([false, true] as $reused) {
    foreach ([$invoice, strtoupper($invoice)] as $returned) {
        ackInvoiceCase('matching invoice UUID is accepted for reused=' . (int)$reused, static function () use ($base,$invoice,$returned,$reused): void {
            $reply = array_replace($base, ['uuid_factura'=>$returned,'idempotency_reused'=>$reused]);
            $out = SifPaymentCommandResult::execute(static fn()=>$reply, null, false, $invoice);
            ackInvoiceAssert($out['command_confirmed']===true && $out['mutation_performed']===!$reused
                && $out['recovery_required']===false);
        });
    }
}
foreach ([false, true] as $requireInvoice) {
    ackInvoiceCase('wrong UUID in successful SIF ACK remains UNKNOWN; requireInvoice=' . (int)$requireInvoice, static function () use ($base,$invoice,$other,$requireInvoice): void {
        $reads = $commands = 0;
        $reply = array_replace($base, ['uuid_factura'=>$other]);
        $result = SifPaymentCommandResult::execute(
            static function () use (&$commands,$reply) {++$commands;return $reply;},
            static function () use (&$reads) {++$reads;return ['read_integrity'=>true];},
            $requireInvoice,$invoice
        );
        ackInvoiceAssert($commands===1 && $reads===0 && $result['_http_status']===502
            && $result['ok']===false && $result['command_confirmed']===false
            && $result['mutation_performed']===null && $result['recovery_required']===true
            && $result['resolution']==='PAYMENT_RESULT_UNCONFIRMED');
    });
}
ackInvoiceCase('credit compensation requires matching fiscal UUID', static function () use ($base,$invoice): void {
    $reply = array_replace($base, ['uuid_factura'=>$invoice]);
    $result = SifPaymentCommandResult::execute(static fn()=>$reply, null, true, $invoice);
    ackInvoiceAssert($result['command_confirmed']===true && $result['mutation_performed']===true);
});
ackInvoiceCase('credit compensation missing invoice UUID stays unconfirmed', static function () use ($base,$invoice): void {
    $r = SifPaymentCommandResult::execute(static fn()=>$base, null, true, $invoice);
    ackInvoiceAssert($r['ok']===false && $r['mutation_performed']===null && $r['recovery_required']===true);
});
foreach ([null, 44, '', 'not-uuid'] as $wrong) {
    ackInvoiceCase('present invalid invoice UUID is not an ACK', static function () use ($base,$invoice,$wrong): void {
        $r = SifPaymentCommandResult::execute(
            static fn()=>array_replace($base,['uuid_factura'=>$wrong]), null, false, $invoice
        );
        ackInvoiceAssert($r['ok']===false && $r['mutation_performed']===null);
    });
}
foreach (['not-uuid', ''] as $expected) {
    ackInvoiceCase('invalid expected invoice cannot confirm money', static function () use ($base,$expected,$invoice): void {
        $r = SifPaymentCommandResult::execute(
            static fn()=>array_replace($base,['uuid_factura'=>$invoice]), null, false, $expected
        );
        ackInvoiceAssert($r['ok']===false && $r['recovery_required']===true);
    });
}
ackInvoiceCase('existing 3-argument receipt mode stays backwards compatible', static function () use ($base): void {
    $r = SifPaymentCommandResult::execute(static fn()=>$base, null, false);
    ackInvoiceAssert($r['command_confirmed']===true && $r['mutation_performed']===true);
});
ackInvoiceCase('staged handler wires expected invoice for all two command families', static function (): void {
    $source = file_get_contents(dirname(__DIR__) . '/ajax/alumnes/efectuarPagament.php');
    ackInvoiceAssert(is_string($source)
        && str_contains($source, '($decision[\'action\'] ?? \'\') === \'APPLY_CREDIT\',' . "\n"
            . '        $uuidFactura' . "\n    );")
        && str_contains($source, '), null, true);')
        && str_contains($source, '$uuidFactura' . "\n    );")
        && str_contains($source, "http_response_code(503);")
        && substr_count($source, 'SifPaymentCommandResult::execute(')===2
    );
});
printf("UC002 fiscal invoice ACK binding: %d PASS / %d FAIL\n", $passed, $failed);
exit($failed===0 && $passed>0 ? 0 : 1);
