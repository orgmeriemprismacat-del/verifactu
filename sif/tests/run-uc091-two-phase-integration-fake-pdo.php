<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__ . '/support/Uc091TwoPhaseFixture.php';
use Prisma\Sif\Service\Uc091GroupCommercialPreflight as Preflight;
use Prisma\Sif\Service\Uc091GroupInvoicePayloadVerifier as Verifier;
use Prisma\Sif\Service\Uc091GroupLockedPreIntentBoundary as Boundary;
use Prisma\Sif\Repository\Uc091FrozenGroupQuoteReader as Reader;

$passed = 0; $failures = [];
$test = static function(string $name, callable $fn) use (&$passed,&$failures):void {
    try {$fn();++$passed;}catch(Throwable $e){$failures[]=$name.': '.$e::class.': '.$e->getMessage();}
};
$assert = static function(bool $condition,string $message='Invariant failed'):void {if(!$condition)throw new RuntimeException($message);};
$deny = static function(callable $fn):void {try{$fn();}catch(DomainException|PDOException $e){return;}throw new RuntimeException('Accepted an invalid operation');};
set_error_handler(static function(int $n,string $s,string $f,int $l):never {throw new ErrorException($s,0,$n,$f,$l);});

$test('preview-has-commercial-price-not-bank-authority',static function()use($assert){[$w,$s,$raw]=uc091phaseFixture();$p=uc091phasePrepare($w,$raw);
    $assert($p['invoice_payload']['totals']['total']==='300.00');$assert(!isset($p['snapshot']['uc091_payment_source_id']));
    $assert(!isset($p['snapshot']['payment']['paid_before']));$assert($p['snapshot']['payment']['amount']==='75.00');});
foreach ([['75.00','0.00'],['75.00','75.00'],['225.00','75.00'],['0.01','299.99']] as [$requested,$paid]) {
    $test('two-phase-'.$requested.'-'.$paid,static function()use($requested,$paid,$assert){[$w,$s,$raw]=uc091phaseFixture($requested);
        $p=uc091phasePrepare($w,$raw);$out=uc091phaseFinish($w,$s,$p,$paid);
        $assert($out['payment']['paid_before']===$paid);$assert($out['payment']['amount']===$requested);
        $assert($out['uc091_commercial_total']==='300.00');$assert($raw['items'][0]['inscription']['A_PAGAR']==='100.00');});
}
$test('commercial-preview-discards-untrusted-bank-event',static function()use($assert){[$w,$s,$raw]=uc091phaseFixture();
    $raw['uc091_payment_source_id']='IDPAG:77|PAID_BEFORE:1234';$p=uc091phasePrepare($w,$raw);
    $assert(!isset($p['snapshot']['uc091_payment_source_id']),'Stale event leaked from commercial preview');});
$test('enricher-rejects-contradictory-paid-before',static function()use($deny){[$w,$s,$raw]=uc091phaseFixture();
    $raw['payment']['paid_before']='100.00';$deny(static fn()=>Preflight::prepareAndBuild($w,$raw,77,'75.00','0.00','uc091phaseBuilder'));});
foreach (['total'=>'299.00','pending_before'=>'299.00'] as $field=>$value) {
    $test('enricher-rejects-contradictory-'.$field,static function()use($deny,$field,$value){[$w,$s,$raw]=uc091phaseFixture();
        $raw['payment'][$field]=$value;$deny(static fn()=>Preflight::prepareAndBuild($w,$raw,77,'75.00','0.00','uc091phaseBuilder'));});
}
$mutations = [
 'line-price'=>static function(&$p){$p['lines'][0]['unit_price']='100.00';},
 'line-base'=>static function(&$p){$p['lines'][0]['import_base']='119.00';},
 'line-discount'=>static function(&$p){$p['lines'][0]['discount_amount']='19.00';},
 'line-net'=>static function(&$p){$p['lines'][0]['total']='99.00';},
 'line-taxable'=>static function(&$p){$p['lines'][0]['taxable_base']='120.00';},
 'line-quantity'=>static function(&$p){$p['lines'][0]['quantity']='2.00';},
 'line-base-alias'=>static function(&$p){$p['lines'][0]['base']='100.00';},
 'missing-line'=>static function(&$p){array_pop($p['lines']);},
 'extra-line'=>static function(&$p){$p['lines'][]=$p['lines'][0];},
 'duplicate-member'=>static function(&$p){$p['lines'][1]['source_id']=101;},
 'wrong-source'=>static function(&$p){$p['lines'][0]['source_type']='PACK';},
 'gross-total'=>static function(&$p){$p['totals']['import_base']='359.00';},
 'discount-total'=>static function(&$p){$p['totals']['discount']='59.00';},
 'net-total'=>static function(&$p){$p['totals']['total']='75.00';},
 'taxable-total'=>static function(&$p){$p['totals']['taxable_base']='75.00';},
 'missing-relations'=>static function(&$p){$p['relations']=[];},
 'wrong-group-relation'=>static function(&$p){$p['relations'][0]['source_id']=78;},
 'wrong-member-relation'=>static function(&$p){$p['relations'][1]['source_id']=999;},
 'wrong-idpag'=>static function(&$p){$p['relations'][1]['idpag']=78;},
 'duplicate-relation'=>static function(&$p){$p['relations'][2]=$p['relations'][1];},
];
foreach ($mutations as $label=>$mutate) {
    $test('preview-rejects-'.$label,static function()use($deny,$mutate){[$w,$s,$raw]=uc091phaseFixture();
        $deny(static fn()=>Preflight::previewAndBuild($w,$raw,77,'75.00',static function($x)use($mutate){$p=uc091phaseBuilder($x);$mutate($p);return $p;}));});
    $test('final-rejects-'.$label,static function()use($deny,$mutate){[$w,$s,$raw]=uc091phaseFixture();
        $deny(static fn()=>Preflight::prepareAndBuild($w,$raw,77,'75.00','0.00',static function($x)use($mutate){$p=uc091phaseBuilder($x);$mutate($p);return $p;}));});
}
foreach (['tx'=>1,'quote'=>1,'members'=>3] as $stage=>$count) {
    foreach ([0,$count] as $at) {
        $test('reject-cursor-error-'.$stage.'-'.$at,static function()use($stage,$at,$deny){[$w,$s,$raw]=uc091phaseFixture();
            $w->faults[$stage]=['at'=>$at,'state'=>'HY000'];$deny(static fn()=>uc091phasePrepare($w,$raw));});
    }
    foreach (['prepare','execute'] as $fault) {
        $test('reject-'.$fault.'-'.$stage,static function()use($stage,$fault,$deny){[$w,$s,$raw]=uc091phaseFixture();
            $w->faults[$stage]=[$fault=>true];$deny(static fn()=>uc091phasePrepare($w,$raw));});
    }
}
$test('reject-read-committed',static function()use($deny){[$w,$s,$raw]=uc091phaseFixture();$w->tx[0]['ISOLATION_LEVEL']='READ COMMITTED';$deny(static fn()=>uc091phasePrepare($w,$raw));});
$test('reject-duplicate-quote',static function()use($deny){[$w,$s,$raw]=uc091phaseFixture();$w->quote[]=$w->quote[0];$deny(static fn()=>uc091phasePrepare($w,$raw));});
$test('reject-missing-quote',static function()use($deny){[$w,$s,$raw]=uc091phaseFixture();$w->quote=[];$deny(static fn()=>uc091phasePrepare($w,$raw));});
$test('reject-duplicate-member',static function()use($deny){[$w,$s,$raw]=uc091phaseFixture();$w->members[1]['ID']=101;$deny(static fn()=>uc091phasePrepare($w,$raw));});
$test('reject-price-drift',static function()use($deny){[$w,$s,$raw]=uc091phaseFixture();$w->members[1]['A_PAGAR']='99.99';$deny(static fn()=>uc091phasePrepare($w,$raw));});
$test('reject-quote-drift-between-phases',static function()use($deny){[$w,$s,$raw]=uc091phaseFixture();$p=uc091phasePrepare($w,$raw);$w->quote[0]['SNAPSHOT_SHA256']=str_repeat('0',64);$deny(static fn()=>uc091phaseFinish($w,$s,$p));});
$test('reject-identical-connections',static function()use($deny){[$w,$s,$raw]=uc091phaseFixture();$p=uc091phasePrepare($w,$raw);$deny(static fn()=>uc091phaseFinish($w,$w,$p));});
foreach (['web','sif'] as $connection) {
    $test('reject-inactive-'.$connection,static function()use($connection,$deny){[$w,$s,$raw]=uc091phaseFixture();$p=uc091phasePrepare($w,$raw);
        $selected=$connection==='web'?$w:$s;$selected->active=false;$deny(static fn()=>uc091phaseFinish($w,$s,$p));});
}
foreach (['gestio','factures','sif_dev','web_pre'] as $schema) {
    $test('reject-schema-'.$schema,static function()use($schema,$deny){[$w,$s,$raw]=uc091phaseFixture();$p=uc091phasePrepare($w,$raw);$w->schema=[[$schema]];$deny(static fn()=>uc091phaseFinish($w,$s,$p));});
}
$test('reject-schema-query-failure',static function()use($deny){[$w,$s,$raw]=uc091phaseFixture();$p=uc091phasePrepare($w,$raw);$w->faults['schema']=['prepare'=>true];$deny(static fn()=>uc091phaseFinish($w,$s,$p));});
$test('reject-schema-duplicate',static function()use($deny){[$w,$s,$raw]=uc091phaseFixture();$p=uc091phasePrepare($w,$raw);$w->schema[]=$w->schema[0];$deny(static fn()=>uc091phaseFinish($w,$s,$p));});
$test('reject-schema-failed-eof',static function()use($deny){[$w,$s,$raw]=uc091phaseFixture();$p=uc091phasePrepare($w,$raw);$w->faults['schema']=['at'=>1];$deny(static fn()=>uc091phaseFinish($w,$s,$p));});
$test('reject-schema-close-failure',static function()use($deny){[$w,$s,$raw]=uc091phaseFixture();$p=uc091phasePrepare($w,$raw);$w->faults['schema']=['close'=>true];$deny(static fn()=>uc091phaseFinish($w,$s,$p));});
$test('reject-overpayment',static function()use($deny){[$w,$s,$raw]=uc091phaseFixture('75.01');$p=uc091phasePrepare($w,$raw);$deny(static fn()=>uc091phaseFinish($w,$s,$p,'225.00'));});
$test('reject-already-paid',static function()use($deny){[$w,$s,$raw]=uc091phaseFixture('0.01');$p=uc091phasePrepare($w,$raw);$deny(static fn()=>uc091phaseFinish($w,$s,$p,'300.00'));});
restore_error_handler();
echo json_encode(['scope'=>'UC091_REAL_TWO_PHASE_SERVICES_FAKE_PDO_AND_BUILDER','passed'=>$passed,'failed'=>count($failures),
    'failures'=>$failures,'mysql'=>'NOT_EXECUTED','bank'=>'NOT_EXECUTED'],JSON_THROW_ON_ERROR|JSON_PRETTY_PRINT),PHP_EOL;
exit($failures===[]?0:1);
