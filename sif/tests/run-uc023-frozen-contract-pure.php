<?php

declare(strict_types=1);

require __DIR__ . '/../src/Exception/SifException.php';
require __DIR__ . '/../src/Service/CourseCommercialReceiptScope.php';
require __DIR__ . '/../src/Service/CourseInstallmentFrozenContractGuard.php';
require __DIR__ . '/uc023-family-fixture.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\CourseInstallmentFrozenContractGuard;

$pass = $fail = 0;
function testFrozen(string $title, callable $fn): void {
    global $pass, $fail;
    try { $fn(); echo "PASS $title\n"; $pass++; }
    catch (Throwable $e) { fwrite(STDERR, "FAIL $title: {$e->getMessage()}\n"); $fail++; }
}
function equalsFrozen(mixed $expected, mixed $actual): void {
    if ($expected !== $actual) throw new RuntimeException('Unexpected frozen source result');
}
function rejectsFrozen(array $ops, array $invoices, string $contract = '90.00'): void {
    try {
        (new CourseInstallmentFrozenContractGuard())->assertMatches(10, 15, $contract, $ops, $invoices);
    } catch (SifException $e) {
        if ($e->getCode() === 409 || $e->getCode() === 422) return;
        throw $e;
    }
    throw new RuntimeException('Expected frozen commercial source rejection');
}
function srcOp(): array { return [
    'UUID_OPERATION'=>'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa',
    'SOURCE_TYPE'=>'CURS', 'SOURCE_ID'=>'10', 'CURRENCY'=>'EUR',
    'NET_AMOUNT'=>'90.00', 'PRICE_SNAPSHOT_JSON'=>'{}',
]; }
function eventOp(): array { return [
    'UUID_OPERATION'=>'bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb',
    'SOURCE_TYPE'=>'CURS_PAYMENT', 'SOURCE_ID'=>'ID_INSC:10|IDPAG:15|PAID_BEFORE:0',
    'CURRENCY'=>'EUR','NET_AMOUNT'=>'40.00',
    'PRICE_SNAPSHOT_JSON'=>json_encode(['source'=>'legacy_pending_balance',
        'contract_total'=>'90.00','paid_before'=>'0.00','requested_amount'=>'40.00']),
]; }
[$invoices] = fixture();
$guard = new CourseInstallmentFrozenContractGuard();
testFrozen('frozen CURS 90 matches 40+50 invoices', static function() use ($guard,$invoices): void {
    $res = $guard->assertMatches(10,15,'90.00',[srcOp()],$invoices);
    equalsFrozen('FROZEN_SIF_OPERATION',$res['scope']);
    equalsFrozen('90.00',$res['contract_total']);
});
testFrozen('CURS_PAYMENT price snapshot used instead of partial NET_AMOUNT', static function() use ($guard,$invoices): void {
    equalsFrozen('90.00', $guard->assertMatches(10,15,'90.00',[eventOp()],$invoices)['contract_total']);
});
testFrozen('matching CURS and CURS_PAYMENT sources can coexist', static function() use ($guard,$invoices): void {
    equalsFrozen('FROZEN_SIF_OPERATION', $guard->assertMatches(10,15,'90.00',[srcOp(),eventOp()],$invoices)['scope']);
});
testFrozen('legacy full issued F1 can stand in for absent commercial staging', static function() use ($guard,$invoices): void {
    $full=$invoices[0];$full['total']='90.00';
    equalsFrozen('LEGACY_FULL_ISSUED_INVOICE', $guard->assertMatches(10,15,'90.00',[],[$full])['scope']);
});
$cases = [
    'partial family without source'=>[[], $invoices, '90.00'],
    'SIF price below WEB'=>[[(function(){ $a=srcOp();$a['NET_AMOUNT']='80.00';return $a; })()],$invoices,'90.00'],
    'SIF price above WEB'=>[[(function(){ $a=srcOp();$a['NET_AMOUNT']='95.00';return $a; })()],$invoices,'90.00'],
    'WEB A_PAGAR mutated'=>[[srcOp()],$invoices,'95.00'],
    'another enrollment'=>[[(function(){ $a=srcOp();$a['SOURCE_ID']='11';return $a; })()],$invoices,'90.00'],
    'wrong currency'=>[[(function(){ $a=srcOp();$a['CURRENCY']='USD';return $a; })()],$invoices,'90.00'],
    'duplicate commercial UUID'=>[[srcOp(),srcOp()],$invoices,'90.00'],
    'ambiguous source'=>[[(function(){ $a=srcOp();$a['SOURCE_TYPE']='PACK';return $a; })()],$invoices,'90.00'],
    'wrong event IDPAG'=>[[(function(){ $a=eventOp();$a['SOURCE_ID']='ID_INSC:10|IDPAG:16|PAID_BEFORE:0';return $a; })()],$invoices,'90.00'],
    'event without frozen snapshot'=>[[(function(){ $a=eventOp();$a['PRICE_SNAPSHOT_JSON']='{}';return $a; })()],$invoices,'90.00'],
    'event amount not equal snapshot'=>[[(function(){ $a=eventOp();$a['NET_AMOUNT']='41.00';return $a; })()],$invoices,'90.00'],
    'event prior state tampered'=>[[(function(){ $a=eventOp();$a['SOURCE_ID']='ID_INSC:10|IDPAG:15|PAID_BEFORE:100';return $a; })()],$invoices,'90.00'],
    'full legacy invoice wrong total'=>[[],[$invoices[0]],'90.00'],
    'legacy full invoice rectified'=>[[],[(function()use($invoices){$a=$invoices[0];$a['total']='90.00';$a['has_rectification']=true;return $a;})()],'90.00'],
    'empty WEB course total'=>[[srcOp()],$invoices,'0.00'],
    'subcent WEB course total'=>[[srcOp()],$invoices,'90.001'],
];
foreach($cases as $title => [$ops,$rows,$price]){
    testFrozen('rejects '.$title,static fn()=>rejectsFrozen($ops,$rows,$price));
}
printf("UC023 frozen SIF commercial scope: %d PASS / %d FAIL\n", $pass, $fail);
exit($fail === 0 && $pass === 20 ? 0 : 1);
