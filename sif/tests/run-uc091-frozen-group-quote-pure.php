<?php
declare(strict_types=1);
require_once __DIR__ . '/../src/Service/Uc091FrozenGroupQuoteContract.php';
use Prisma\Sif\Service\Uc091FrozenGroupQuoteContract as Quote;

function fixture(): array {
    $pricing = [
        'source' => 'descomptes_grup', 'id_preu' => 33,
        'participant_count' => 3, 'tier_min' => 3, 'tier_max' => 4,
        'unit_base_amount' => '120.00', 'unit_group_amount' => '100.00',
        'base_valid_from' => '2026-01-01 00:00:00', 'base_valid_to' => null,
        'tier_valid_from' => '2026-01-01 00:00:00', 'tier_valid_to' => null,
    ];
    $rule = $pricing; ksort($rule, SORT_STRING);
    $pricing['rule_hash'] = hash('sha256', json_encode($rule, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
    $quote = [
        'edition' => ['course_code' => 'G01', 'year' => 2026, 'month' => '10', 'id_preu' => 33],
        'pricing' => $pricing,
        'participant' => ['IMPORT_BASE' => '120.00', 'DESC_IMPORT' => '20.00', 'TOTAL' => '100.00'],
        'group_total' => '300.00',
        'inscription_ids' => [101,102,103],
        'quoted_at' => '2026-10-24 15:00:00',
        'group_payload_sha256' => str_repeat('f',64), 'group_quoted_snapshot_sha256' => str_repeat('c',64),
    ];
    return [$quote, array_map(static fn(int $id):array => [
        'inscription' => ['ID' => $id, 'IDPAG' => 77, 'CURS' => 'G01', 'ANY' => 2026,
            'MES' => '10', 'IMPORT_BASE' => '120.00', 'DESC_IMPORT' => '20.00', 'TOTAL' => '100.00'],
        'course' => ['ID_PREU' => 33]
    ], [101,102,103])];
}
function seal(array $quote): array {
    $data = $quote; ksort($data,SORT_STRING);
    $quote['snapshot_sha256'] = hash('sha256', json_encode($data,JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE));
    return $quote;
}
$passed=0;$errors=[];
$test = static function(string $name, callable $f) use (&$passed,&$errors):void {
    try { $f(); $passed++; } catch(Throwable $e) {$errors[]=$name.': '.$e::class.' '.$e->getMessage();}
};
$reject = static function(callable $f):void {
    try{$f();}catch(DomainException $e){return;}
    throw new RuntimeException('Expected fail-closed rejection');
};
$base = static function(string $amount='300.00',string $paid='0.00',string $source='IDPAG:77|PAID_BEFORE:0'): array {
    [$quote,$items]=fixture();return Quote::verify(seal($quote),$items,77,$amount,$paid,$source);
};
$test('commercial-quote-valid-without-paid-before',static function():void{
    [$q,$items]=fixture();
    $commercial=Quote::verifyCommercial(seal($q),$items,77);
    if($commercial['commercial_total']!=='300.00'
        ||count($commercial['inscription_ids'])!==3
        ||isset($commercial['paid_before'])
        ||isset($commercial['event_source_id'])) {
        throw new RuntimeException('Commercial-only scope wrongly authorized payment');
    }
});
$test('commercial-quote-rejects-changed-enrollment',static function()use($reject):void{
    [$q,$items]=fixture();$items[1]['inscription']['ID']=777;
    $reject(static fn()=>Quote::verifyCommercial(seal($q),$items,77));
});
$test('full-price-confirmed',static function()use($base):void{
    $res=$base(); if($res['commercial_total']!=='300.00'||$res['pending_before']!=='300.00')throw new RuntimeException('scope mismatch');
});
$test('partial-installment',static function()use($base):void{
    $r=$base('75.00');if($r['requested_amount']!=='75.00')throw new RuntimeException('installment denied');
});
$test('following-fraction',static function()use($base):void{
    $r=$base('100.00','75.00','IDPAG:77|PAID_BEFORE:7500');if($r['pending_before']!=='225.00')throw new RuntimeException('wrong remainder');
});
$test('final-fraction',static function()use($base):void{
    $r=$base('225.00','75.00','IDPAG:77|PAID_BEFORE:7500');if($r['pending_before']!=='225.00')throw new RuntimeException('wrong remainder');
});
$test('permuted-group-items-still-match',static function():void{
    [$q,$items]=fixture();$items=array_reverse($items);Quote::verify(seal($q),$items,77,'1.00','0.00','IDPAG:77|PAID_BEFORE:0');
});
foreach (['A','B2','00'] as $edition) {
    $test('accept-UC118-alphanumeric-MES-'.$edition,static function()use($edition):void{
        [$q,$items]=fixture();$q['edition']['month']=$edition;
        foreach($items as &$item){$item['inscription']['MES']=$edition;}unset($item);
        $verified=Quote::verify(seal($q),$items,77,'75.00','0.00','IDPAG:77|PAID_BEFORE:0');
        if($verified['commercial_total']!=='300.00')throw new RuntimeException('Quoted value changed');
    });
}
foreach (['AAA','é', '', '1/'] as $edition) {
    $test('reject-UC118-invalid-MES-'.json_encode($edition),static function()use($edition,$reject):void{
        [$q,$items]=fixture();$q['edition']['month']=$edition;
        foreach($items as &$item){$item['inscription']['MES']=$edition;}unset($item);
        $reject(static fn()=>Quote::verify(seal($q),$items,77,'75.00','0.00','IDPAG:77|PAID_BEFORE:0'));
    });
}
foreach ([1999,2200] as $year) {
    $test('reject-UC118-invalid-year-'.$year,static function()use($year,$reject):void{
        [$q,$items]=fixture();$q['edition']['year']=$year;
        foreach($items as &$item){$item['inscription']['ANY']=$year;}unset($item);
        $reject(static fn()=>Quote::verify(seal($q),$items,77,'75.00','0.00','IDPAG:77|PAID_BEFORE:0'));
    });
}
$mutations = [
    'missing-quote-hash' => static function(&$q,&$i,&$id,&$amount,&$paid,&$source):void{$q['snapshot_sha256']=null;},
    'forged-quote-hash' => static function(&$q,&$i,&$id,&$amount,&$paid,&$source):void{$q['snapshot_sha256']=str_repeat('a',64);},
    'modified-frozen-price' => static function(&$q,&$i,&$id,&$amount,&$paid,&$source):void{$q['participant']['TOTAL']='90.00';},
    'modified-edition' => static function(&$q,&$i,&$id,&$amount,&$paid,&$source):void{$q['edition']['course_code']='ANOTHER';},
    'changed-member' => static function(&$q,&$i,&$id,&$amount,&$paid,&$source):void{$i[2]['inscription']['ID']=104;},
    'duplicate-member' => static function(&$q,&$i,&$id,&$amount,&$paid,&$source):void{$i[2]['inscription']['ID']=101;},
    'wrong-idpag' => static function(&$q,&$i,&$id,&$amount,&$paid,&$source):void{$i[0]['inscription']['IDPAG']=78;},
    'wrong-course' => static function(&$q,&$i,&$id,&$amount,&$paid,&$source):void{$i[0]['inscription']['CURS']='OTHER';},
    'wrong-month' => static function(&$q,&$i,&$id,&$amount,&$paid,&$source):void{$i[0]['inscription']['MES']='11';},
    'wrong-year' => static function(&$q,&$i,&$id,&$amount,&$paid,&$source):void{$i[0]['inscription']['ANY']=2027;},
    'wrong-id-preu' => static function(&$q,&$i,&$id,&$amount,&$paid,&$source):void{$i[0]['course']['ID_PREU']=34;},
    'missing-original-price' => static function(&$q,&$i,&$id,&$amount,&$paid,&$source):void{unset($i[0]['inscription']['IMPORT_BASE']);},
    'fraudulent-discount' => static function(&$q,&$i,&$id,&$amount,&$paid,&$source):void{$i[0]['inscription']['DESC_IMPORT']='19.00';},
    'legacy-A-PAGAR-instead-of-net' => static function(&$q,&$i,&$id,&$amount,&$paid,&$source):void{unset($i[0]['inscription']['TOTAL']);$i[0]['inscription']['A_PAGAR']='75.00';},
    'source-id-stale' => static function(&$q,&$i,&$id,&$amount,&$paid,&$source):void{$source='IDPAG:77|PAID_BEFORE:0';$paid='75.00';},
    'source-id-numeric' => static function(&$q,&$i,&$id,&$amount,&$paid,&$source):void{$source='77';},
    'overcharge' => static function(&$q,&$i,&$id,&$amount,&$paid,&$source):void{$amount='300.01';},
    'already-paid' => static function(&$q,&$i,&$id,&$amount,&$paid,&$source):void{$paid='300.00';$source='IDPAG:77|PAID_BEFORE:30000';$amount='0.01';},
    'third-decimal' => static function(&$q,&$i,&$id,&$amount,&$paid,&$source):void{$amount='10.005';},
    'exponent' => static function(&$q,&$i,&$id,&$amount,&$paid,&$source):void{$amount='1e2';},
    'negative-amount' => static function(&$q,&$i,&$id,&$amount,&$paid,&$source):void{$amount='-1.00';},
    'unsupported-subset' => static function(&$q,&$i,&$id,&$amount,&$paid,&$source):void{array_pop($i);},
];
foreach($mutations as $name=>$modify){
    $test('reject-'.$name,static function()use($modify,$reject):void{
        [$q,$i]=fixture();$q=seal($q);$id=77;$amount='300.00';$paid='0.00';$source='IDPAG:77|PAID_BEFORE:0';
        $modify($q,$i,$id,$amount,$paid,$source);
        $reject(static fn()=>Quote::verify($q,$i,$id,$amount,$paid,$source));
    });
}
$test('changed-price-with-recomputed-outer-hash-still-rejected',static function()use($reject):void{
    [$q,$i]=fixture();$q['pricing']['unit_group_amount']='95.00';$reject(static fn()=>Quote::verify(seal($q),$i,77,'250.00','0.00','IDPAG:77|PAID_BEFORE:0'));
});
echo json_encode(['scope'=>'UC091_SIF_FROZEN_QUOTE_PURE','passed'=>$passed,'failed'=>count($errors),'errors'=>$errors,'mysql'=>'NOT_EXECUTED','redsys'=>'NOT_EXECUTED'],JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR),PHP_EOL;
exit($errors===[]?0:1);
