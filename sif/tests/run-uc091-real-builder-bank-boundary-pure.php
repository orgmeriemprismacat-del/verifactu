<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') {http_response_code(404);exit;}
require_once __DIR__.'/support/Uc091TwoPhaseFixture.php';
foreach (['Exception/SifException','Domain/DecimalAmount','Service/FiscalYearResolver','Service/LegacyGroupInvoicePayloadBuilder','Service/GroupIntentSnapshotValidator'] as $file) {
    require_once __DIR__.'/../src/'.$file.'.php';
}
use Prisma\Sif\Service\Uc091GroupCommercialPreflight as Preflight;
use Prisma\Sif\Service\Uc091GroupLockedPreIntentBoundary as Boundary;
use Prisma\Sif\Service\LegacyGroupInvoicePayloadBuilder;
use Prisma\Sif\Service\FiscalYearResolver;
use Prisma\Sif\Service\GroupIntentSnapshotValidator;
use Prisma\Sif\Exception\SifException;
$passed=0;$failures=[];
$test=static function(string $name,callable $fn)use(&$passed,&$failures):void{
    try{$fn();++$passed;}catch(Throwable $e){$failures[]=$name.': '.$e::class.': '.$e->getMessage();}
};
$assert=static function(bool $ok,string $message='Invariant failed'):void{if(!$ok)throw new RuntimeException($message);};
$deny=static function(callable $fn):void{try{$fn();}catch(DomainException|SifException $e){return;}throw new RuntimeException('Invalid bank snapshot accepted');};
set_error_handler(static function(int $n,string $s,string $f,int $l):never{throw new ErrorException($s,0,$n,$f,$l);});
$builder=new LegacyGroupInvoicePayloadBuilder(new FiscalYearResolver(new DateTimeImmutable('2026-10-27T12:00:00+01:00')));
$validator=new GroupIntentSnapshotValidator();
$make=static function(string $requested='75.00',string $paid='0.00')use($builder):array{
    [$web,$sif,$raw]=uc091phaseFixture($requested);
    $pre=Preflight::previewAndBuild($web,$raw,77,$requested,[$builder,'build']);
    $invoice=$pre['invoice_payload'];$invoice['uuid_operation']='00000000-0000-4000-8000-000000000077';
    $fiscal=['source_type'=>'GRUP','uuid_operation'=>$invoice['uuid_operation'],'contract_total'=>'300.00','paid_before'=>$paid];
    $snapshot=Boundary::verify($sif,$web,$pre['snapshot'],$invoice,$fiscal,77,$requested,[$builder,'build']);
    return [$snapshot,$invoice];
};
foreach([['300.00','0.00'],['75.00','0.00'],['75.00','75.00'],['225.00','75.00'],['0.01','299.99']]as[$request,$paid]){
    $test('actual-builder-to-bank-'.$request.'-'.$paid,static function()use($make,$request,$paid,$validator,$assert){
        [$s,$p]=$make($request,$paid);$before=$s;
        $validator->validate($s,77,$s['uc091_payment_source_id'],$request);
        $assert($s===$before,'Validator changed snapshot');
        $assert($p['totals']['import_base']==='360.00'&&$p['totals']['discount']==='60.00'&&$p['totals']['total']==='300.00');
        $assert($s['payment']['amount']===$request&&$s['payment']['paid_before']===$paid);
        $assert(count($p['relations'])===4&&count($p['lines'])===3);
        foreach($p['lines']as$l){$assert($l['detail']==='Convocatoria B2 2026');$assert($l['discount_origin']==='GRUP');}
    });
}
$test('legacy-numeric-full-payment-remains-compatible',static function()use($make,$validator){
    [$s]=$make('300.00');foreach(array_keys($s)as$key){if(str_starts_with($key,'uc091_'))unset($s[$key]);}
    $validator->validate($s,77,'77','300.00');
});
$test('uc091-cannot-downgrade-to-numeric-source',static function()use($make,$validator,$deny){
    [$s]=$make('300.00');$deny(static fn()=>$validator->validate($s,77,'77','300.00'));
});
$mutations=[
 'event-source'=>static function(&$s){$s['uc091_payment_source_id']='IDPAG:77|PAID_BEFORE:1';},
 'payment-idpag'=>static function(&$s){$s['payment']['idpag']=78;},
 'idpag-leading-zero'=>static function(&$s){$s['payment']['idpag']='077';},
 'payment-amount'=>static function(&$s){$s['payment']['amount']='74.99';},
 'payment-float'=>static function(&$s){$s['payment']['amount']=75.0;},
 'paid-before'=>static function(&$s){$s['payment']['paid_before']='1.00';},
 'pending-before'=>static function(&$s){$s['payment']['pending_before']='299.99';},
 'payment-total'=>static function(&$s){$s['payment']['total']='75.00';},
 'no-paid-before'=>static function(&$s){unset($s['payment']['paid_before']);},
 'no-pending-before'=>static function(&$s){unset($s['payment']['pending_before']);},
 'no-total'=>static function(&$s){unset($s['payment']['total']);},
 'false-commercial-total'=>static function(&$s){$s['uc091_commercial_total']='301.00';},
 'nonlist-members'=>static function(&$s){$s['items']=['a'=>$s['items'][0],'b'=>$s['items'][1],'c'=>$s['items'][2]];},
 'duplicate-member'=>static function(&$s){$s['items'][1]['inscription']['ID']=101;},
 'member-id-leading-zero'=>static function(&$s){$s['items'][0]['inscription']['ID']='0101';},
 'member-id-overflow'=>static function(&$s){$s['items'][0]['inscription']['ID']='99999999999999999999999';},
 'member-idpag'=>static function(&$s){$s['items'][0]['inscription']['IDPAG']=78;},
 'member-course'=>static function(&$s){$s['items'][0]['inscription']['CURS']='OTHER';},
 'member-year'=>static function(&$s){$s['items'][0]['inscription']['ANY']=2027;},
 'member-edition'=>static function(&$s){$s['items'][0]['inscription']['MES']='A';},
 'bad-edition'=>static function(&$s){$s['items'][0]['inscription']['MES']='B/';},
 'bad-kind'=>static function(&$s){$s['items'][0]['inscription']['TIPUS_INSC']='P';},
 'bad-state'=>static function(&$s){$s['items'][0]['inscription']['INSC CURS']='9';},
 'wrong-price-id'=>static function(&$s){$s['items'][0]['course']['ID_PREU']=34;},
 'wrong-gross'=>static function(&$s){$s['items'][0]['inscription']['IMPORT_BASE']='119.00';},
 'wrong-discount'=>static function(&$s){$s['items'][0]['inscription']['DESC_IMPORT']='19.00';},
 'wrong-net'=>static function(&$s){$s['items'][0]['inscription']['TOTAL']='99.00';},
 'wrong-enrollment-obligation'=>static function(&$s){$s['items'][0]['inscription']['A_PAGAR']='99.00';},
 'subcent'=>static function(&$s){$s['items'][0]['inscription']['TOTAL']='100.001';},
 'missing-pricing'=>static function(&$s){unset($s['pricing']);},
 'pricing-hash'=>static function(&$s){$s['pricing']['rule_hash']=str_repeat('0',64);},
 'pricing-count'=>static function(&$s){$s['pricing']['participant_count']=4;},
 'pricing-bound'=>static function(&$s){$s['pricing']['tier_min']=4;},
 'missing-responsible'=>static function(&$s){unset($s['responsible']);},
 'missing-course-title'=>static function(&$s){unset($s['items'][0]['course']['NOM_CURS']);},
];
foreach(['uc091_accepted_quote_sha256','uc091_group_payload_sha256','uc091_group_quoted_snapshot_sha256','uc091_acceptance_token_sha256']as$field){
    $mutations['missing-'.$field]=static function(&$s)use($field){unset($s[$field]);};
    $mutations['bad-'.$field]=static function(&$s)use($field){$s[$field]='BAD';};
}
foreach($mutations as$name=>$mutate){$test('deny-'.$name,static function()use($make,$mutate,$validator,$deny){
    [$s]=$make();$source=$s['uc091_payment_source_id'];$mutate($s);$deny(static fn()=>$validator->validate($s,77,$source,'75.00'));
});}
foreach(['75.001','0.00','300.01','7.5e1','075.00']as$amount){
    $test('deny-request-'.$amount,static function()use($make,$validator,$deny,$amount){[$s]=$make();$deny(static fn()=>$validator->validate($s,77,$s['uc091_payment_source_id'],$amount));});
}
$corrected=static function()use($make):array{
    [$s,$p]=$make('75.00','75.00');
    $s['items'][0]['inscription']['PAGAMENT']='25.00';
    $s['items'][1]['inscription']['PAGAMENT']='50.00';
    $s['items'][2]['inscription']['PAGAMENT']='0.00';
    $s['uc091_effective_members']=[];
    foreach($s['items'] as $i=>$item)$s['uc091_effective_members'][]=['id_insc'=>(int)$item['inscription']['ID'],'cap_cents'=>$i===0?9000:10000,'paid_cents'=>[2500,5000,0][$i]];
    $s['payment']['total']='290.00';$s['payment']['pending_before']='215.00';
    return [$s,$p];
};
$test('corrected-bank-debt-keeps-original-fiscal-price',static function()use($corrected,$validator,$assert){
    [$s,$p]=$corrected();
    Prisma\Sif\Service\Uc091GroupInvoicePayloadVerifier::assertMatches($s,$p);
    $validator->validate($s,77,$s['uc091_payment_source_id'],'75.00');
    $assert($p['totals']['total']==='300.00'&&$s['payment']['total']==='290.00');
});
foreach(['cap','paid','member','missing','pending'] as $field)$test('corrected-bank-reject-'.$field,static function()use($corrected,$validator,$deny,$field){
    [$s]=$corrected();
    switch($field){
        case 'cap':$s['uc091_effective_members'][0]['cap_cents']=10100;break;
        case 'paid':$s['uc091_effective_members'][0]['paid_cents']=2501;break;
        case 'member':$s['uc091_effective_members'][0]['id_insc']=999;break;
        case 'missing':array_pop($s['uc091_effective_members']);break;
        case 'pending':$s['payment']['pending_before']='225.00';break;
    }
    $deny(static fn()=>$validator->validate($s,77,$s['uc091_payment_source_id'],'75.00'));
});
echo json_encode(['scope'=>'UC091_REAL_FISCAL_BUILDER_TO_BANK_VALIDATOR','passed'=>$passed,'failed'=>count($failures),'failures'=>$failures,
    'builder'=>'REAL_LEGACY_GROUP_INVOICE_PAYLOAD_BUILDER','pdo'=>'SYNTHETIC_DOUBLE','mysql'=>'NOT_EXECUTED','bank'=>'NOT_EXECUTED'],JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR),PHP_EOL;
exit($failures===[]?0:1);

