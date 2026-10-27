<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__ . '/../src/Service/Uc091GroupInvoicePayloadVerifier.php';
use Prisma\Sif\Service\Uc091GroupInvoicePayloadVerifier as Guard;

function fixture(): array {
    $rows = array_map(static fn (int $id): array => ['inscription' => [
        'ID'=>$id,'IDPAG'=>77,'TIPUS_INSC'=>'G','INSC CURS'=>'0','A_PAGAR'=>'100.00',
        'IMPORT_BASE'=>'120.00','DESC_IMPORT'=>'20.00','TOTAL'=>'100.00'
    ]], [101,102,103]);
    $invoiceLines = array_map(static fn (int $id): array => [
        'source_type'=>'INSCRIPCIO','source_id'=>$id,'unit_price'=>'120.00',
        'import_base'=>'120.00','discount_amount'=>'20.00',
        'taxable_base'=>'100.00','total'=>'100.00'
    ],[101,102,103]);
    $relations = [['source_type'=>'GRUP','source_id'=>77,'idpag'=>77,'visible_alumne'=>0]];
    foreach ([101,102,103] as $id) {
        $relations[] = ['source_type'=>'INSCRIPCIO','source_id'=>$id,'idpag'=>77,'visible_alumne'=>0];
    }
    return [
        ['items'=>$rows,'uc091_payment_source_id'=>'IDPAG:77|PAID_BEFORE:0',
         'uc091_accepted_quote_sha256'=>str_repeat('a',64),
         'uc091_group_quoted_snapshot_sha256'=>str_repeat('c',64),
         'uc091_group_payload_sha256'=>str_repeat('f',64),
         'uc091_commercial_total'=>'300.00','payment'=>['idpag'=>77,'amount'=>'75.00']],
        ['source_type'=>'GRUP','lines'=>$invoiceLines,'relations'=>$relations,
         'totals'=>['import_base'=>'360.00','discount'=>'60.00','total'=>'300.00']]
    ];
}
$passes=0;$errors=[];
$test=static function(string $name,callable $run)use(&$passes,&$errors):void {
    try{$run();$passes++;}catch(Throwable $e){$errors[]=$name.': '.$e::class.': '.$e->getMessage();}
};
$deny=static function(callable $run):void {
    try{$run();}catch(DomainException $e){return;}
    throw new RuntimeException('Expected mismatch rejected');
};
$check=static fn(array $a,array $b)=>Guard::assertMatches($a,$b);
$test('matched-group-invoice',static function()use($check):void{[$a,$b]=fixture();$check($a,$b);});
$test('permuted-fiscal-line-order',static function()use($check):void{[$a,$b]=fixture();$b['lines']=array_reverse($b['lines']);$check($a,$b);});
$test('permuted-fiscal-relation-order',static function()use($check):void{[$a,$b]=fixture();$b['relations']=array_reverse($b['relations']);$check($a,$b);});
$test('legitimate-second-installment',static function()use($check):void{[$a,$b]=fixture();$a['uc091_payment_source_id']='IDPAG:77|PAID_BEFORE:7500';$check($a,$b);});
$test('legitimate-final-installment',static function()use($check):void{[$a,$b]=fixture();$a['uc091_payment_source_id']='IDPAG:77|PAID_BEFORE:7500';$a['payment']['amount']='225.00';$check($a,$b);});
$mutations=[
 'no-quote'=>static function(&$a,&$b){unset($a['uc091_accepted_quote_sha256']);},
 'missing-commercial-summary-digest'=>static function(&$a,&$b){unset($a['uc091_group_quoted_snapshot_sha256']);},
 'missing-final-enrollment-digest'=>static function(&$a,&$b){unset($a['uc091_group_payload_sha256']);},
 'malformed-commercial-summary-digest'=>static function(&$a,&$b){$a['uc091_group_quoted_snapshot_sha256']='BAD';},
 'malformed-final-enrollment-digest'=>static function(&$a,&$b){$a['uc091_group_payload_sha256']='BAD';},
 'no-source'=>static function(&$a,&$b){unset($a['uc091_payment_source_id']);},
 'wrong-source-idpag'=>static function(&$a,&$b){$a['uc091_payment_source_id']='IDPAG:88|PAID_BEFORE:0';},
 'wrong-payment-idpag'=>static function(&$a,&$b){$a['payment']['idpag']=88;},
 'source-leading-zero'=>static function(&$a,&$b){$a['uc091_payment_source_id']='IDPAG:077|PAID_BEFORE:0';},
 'paid-leading-zero'=>static function(&$a,&$b){$a['uc091_payment_source_id']='IDPAG:77|PAID_BEFORE:00';},
 'source-overflow'=>static function(&$a,&$b){$a['uc091_payment_source_id']='IDPAG:77|PAID_BEFORE:9999999999999999999999999999';},
 'already-paid'=>static function(&$a,&$b){$a['uc091_payment_source_id']='IDPAG:77|PAID_BEFORE:30000';},
 'overcharge'=>static function(&$a,&$b){$a['payment']['amount']='300.01';},
 'fraction-over-pending'=>static function(&$a,&$b){$a['payment']['amount']='75.01';$a['uc091_payment_source_id']='IDPAG:77|PAID_BEFORE:22500';},
 'negative-payment'=>static function(&$a,&$b){$a['payment']['amount']='-1.00';},
 'subcent-payment'=>static function(&$a,&$b){$a['payment']['amount']='75.001';},
 'zero-payment'=>static function(&$a,&$b){$a['payment']['amount']='0.00';},
 'wrong-commercial-total'=>static function(&$a,&$b){$a['uc091_commercial_total']='301.00';},
 'no-items'=>static function(&$a,&$b){$a['items']=[];},
 'commercial-wrong-idpag'=>static function(&$a,&$b){$a['items'][1]['inscription']['IDPAG']=88;},
 'commercial-wrong-kind'=>static function(&$a,&$b){$a['items'][1]['inscription']['TIPUS_INSC']='C';},
 'commercial-bad-state'=>static function(&$a,&$b){$a['items'][1]['inscription']['INSC CURS']='9';},
 'commercial-amount-drift'=>static function(&$a,&$b){$a['items'][1]['inscription']['A_PAGAR']='99.99';},
 'extra-items'=>static function(&$a,&$b){$a['items'][]=['inscription'=>['ID'=>104,'IMPORT_BASE'=>'120.00','DESC_IMPORT'=>'20.00','TOTAL'=>'100.00']];},
 'duplicate-commercial-id'=>static function(&$a,&$b){$a['items'][2]['inscription']['ID']=101;},
 'missing-relations'=>static function(&$a,&$b){unset($b['relations']);},
 'non-list-relations'=>static function(&$a,&$b){$b['relations']=['group'=>$b['relations'][0]];},
 'duplicate-group-relation'=>static function(&$a,&$b){$b['relations'][1]=$b['relations'][0];},
 'wrong-group-relation-id'=>static function(&$a,&$b){$b['relations'][0]['source_id']=78;},
 'wrong-member-relation-id'=>static function(&$a,&$b){$b['relations'][1]['source_id']=999;},
 'wrong-member-relation-idpag'=>static function(&$a,&$b){$b['relations'][2]['idpag']=78;},
 'wrong-group-relation-idpag'=>static function(&$a,&$b){$b['relations'][0]['idpag']=78;},
 'duplicate-member-relation-id'=>static function(&$a,&$b){$b['relations'][3]['source_id']=101;},
 'member-relation-missing'=>static function(&$a,&$b){array_pop($b['relations']);},
 'extra-relation'=>static function(&$a,&$b){$b['relations'][]=['source_type'=>'INSCRIPCIO','source_id'=>104,'idpag'=>77];},
 'wrong-relation-source-type'=>static function(&$a,&$b){$b['relations'][1]['source_type']='PACK';},
 'noncanonical-relation-id'=>static function(&$a,&$b){$b['relations'][1]['source_id']='0101';},
 'line-deleted'=>static function(&$a,&$b){array_pop($b['lines']);},
 'line-extra'=>static function(&$a,&$b){$b['lines'][]=$b['lines'][0];},
 'line-duplicate'=>static function(&$a,&$b){$b['lines'][2]['source_id']=101;},
 'line-non-enrollment'=>static function(&$a,&$b){$b['lines'][0]['source_type']='GRUP';},
 'line-base-wrong'=>static function(&$a,&$b){$b['lines'][0]['import_base']='119.00';},
 'line-unit-price-wrong'=>static function(&$a,&$b){$b['lines'][0]['unit_price']='100.00';},
 'line-discount-wrong'=>static function(&$a,&$b){$b['lines'][0]['discount_amount']='19.00';},
 'line-net-wrong'=>static function(&$a,&$b){$b['lines'][0]['total']='99.00';},
 'line-taxable-base-wrong'=>static function(&$a,&$b){$b['lines'][0]['taxable_base']='120.00';},
 'line-subcent'=>static function(&$a,&$b){$b['lines'][0]['discount_amount']='20.001';},
 'sum-gross'=>static function(&$a,&$b){$b['totals']['import_base']='359.00';},
 'sum-discount'=>static function(&$a,&$b){$b['totals']['discount']='59.00';},
 'sum-net'=>static function(&$a,&$b){$b['totals']['total']='299.00';},
 'invoice-not-group'=>static function(&$a,&$b){$b['source_type']='PACK';},
 'base-less-than-discount'=>static function(&$a,&$b){$a['items'][0]['inscription']['IMPORT_BASE']='10.00';},
 'commercial-price-subcent'=>static function(&$a,&$b){$a['items'][0]['inscription']['TOTAL']='100.001';},
];
foreach($mutations as $name=>$change){$test('deny-'.$name,static function()use($deny,$change,$check):void{
    [$a,$b]=fixture();$change($a,$b);$deny(static fn()=>$check($a,$b));
});}
echo json_encode(['scope'=>'UC091_FROZEN_VS_BUILT_FISCAL_PAYLOAD_PURE','passed'=>$passes,
'failed'=>count($errors),'errors'=>$errors,'mysql'=>'NOT_EXECUTED',
'legacy_builder'=>'FIXTURE_ONLY','redsys'=>'NOT_EXECUTED'],JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR),PHP_EOL;
exit(count($errors)===0?0:1);
