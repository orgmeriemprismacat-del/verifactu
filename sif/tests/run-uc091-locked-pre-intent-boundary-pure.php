<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

require_once __DIR__ . '/../src/Exception/SifException.php';
require_once __DIR__ . '/../src/Service/SharedReceiptRuntimePolicy.php';
require_once __DIR__ . '/../src/Service/Uc091GroupLockedPreIntentBoundary.php';

use Prisma\Sif\Service\Uc091GroupLockedPreIntentBoundary as Guard;

function fixture(): array {
    $totals = ['import_base'=>'360.00','discount'=>'60.00','total'=>'300.00'];
    $billing = ['nif'=>'X0000000X','name'=>'Fixture'];
    $proof = [
        'snapshot'=>['uc091_commercial_total'=>'300.00','payment'=>['idpag'=>77,'paid_before'=>'75.00']],
        'invoice_payload'=>['source_type'=>'GRUP','totals'=>$totals,'billing'=>$billing],
    ];
    $staged = ['source_type'=>'GRUP','uuid_operation'=>'11111111-1111-1111-1111-111111111111',
        'totals'=>$totals,'billing'=>$billing];
    $locked = ['source_type'=>'GRUP','uuid_operation'=>$staged['uuid_operation'],
        'contract_total'=>'300.00','paid_before'=>'75.00'];
    return [$proof,$staged,$locked];
}
$passed=0;$errors=[];
$test=static function(string $name,callable $fn)use(&$passed,&$errors):void{
    try {$fn();$passed++;} catch(Throwable $e){$errors[]=$name.': '.$e::class.': '.$e->getMessage();}
};
$deny=static function(callable $fn):void{
    try {$fn();} catch(DomainException|\Prisma\Sif\Exception\SifException $e){return;}
    throw new RuntimeException('Expected fail-closed guard');
};
$test('legitimate-frozen-group-sif-scope',static function():void{
    [$proof,$staged,$locked]=fixture();
    Guard::assertSameFrozenFiscal($proof,$staged,$locked,77);
});
$mutations=[
    'missing-verified-commercial'=>static function(&$p,&$s,&$l){unset($p['snapshot']);},
    'different-group-idpag'=>static function(&$p,&$s,&$l){$p['snapshot']['payment']['idpag']=78;},
    'different-group-contract'=>static function(&$p,&$s,&$l){$l['contract_total']='299.99';},
    'different-locked-paid'=>static function(&$p,&$s,&$l){$l['paid_before']='0.00';},
    'missing-locked-paid'=>static function(&$p,&$s,&$l){unset($l['paid_before']);},
    'different-locked-operation'=>static function(&$p,&$s,&$l){$l['uuid_operation']='00000000-0000-0000-0000-000000000000';},
    'missing-staged-operation'=>static function(&$p,&$s,&$l){unset($s['uuid_operation']);},
    'wrong-locked-source-type'=>static function(&$p,&$s,&$l){$l['source_type']='PACK';},
    'wrong-staged-source-type'=>static function(&$p,&$s,&$l){$s['source_type']='PACK';},
    'wrong-rebuilt-source-type'=>static function(&$p,&$s,&$l){$p['invoice_payload']['source_type']='PACK';},
    'staged-fiscal-total-drift'=>static function(&$p,&$s,&$l){$s['totals']['discount']='59.99';},
    'staged-recipient-drift'=>static function(&$p,&$s,&$l){$s['billing']['nif']='X9999999X';},
    'missing-invoice-billing'=>static function(&$p,&$s,&$l){unset($s['billing']);},
    'missing-frozen-payment'=>static function(&$p,&$s,&$l){unset($p['snapshot']['payment']);},
];
foreach($mutations as $name=>$mutate){
    $test('deny-'.$name,static function()use($mutate,$deny):void{
        [$proof,$staged,$locked]=fixture();$mutate($proof,$staged,$locked);
        $deny(static fn()=>Guard::assertSameFrozenFiscal($proof,$staged,$locked,77));
    });
}
$originals=[];
foreach(['SIF_ENV','SIF_SHARED_RECEIPT_ATOMIC_ENABLED','SIF_UC091_GROUP_LOCKED_PREFLIGHT_ENABLED'] as $key){
    $originals[$key]=getenv($key);
}
try {
    putenv('SIF_UC091_GROUP_LOCKED_PREFLIGHT_ENABLED=0');
    $test('off-by-default',static function():void{
        if(Guard::enabled())throw new RuntimeException('Disabled gate unexpectedly enabled');
    });
    putenv('SIF_ENV=development');
    putenv('SIF_SHARED_RECEIPT_ATOMIC_ENABLED=1');
    putenv('SIF_UC091_GROUP_LOCKED_PREFLIGHT_ENABLED=1');
    $test('dev-opt-in-with-shared-receipt',static function():void{
        if(!Guard::enabled())throw new RuntimeException('Explicit DEV gate not active');
    });
    putenv('SIF_ENV=production');
    $test('production-never-enabled',static fn()=>$deny(static fn()=>Guard::enabled()));
    putenv('SIF_ENV=development');
    putenv('SIF_SHARED_RECEIPT_ATOMIC_ENABLED=0');
    $test('cannot-bypass-shared-settlement',static fn()=>$deny(static fn()=>Guard::enabled()));
} finally {
    foreach($originals as $key=>$value){$value === false ? putenv($key) : putenv($key.'='.$value);}
}
echo json_encode(['scope'=>'UC091_LOCKED_GROUP_INTENT_PURE','passed'=>$passed,
    'failed'=>count($errors),'errors'=>$errors,
    'mysql'=>'NOT_EXECUTED','bank'=>'NOT_EXECUTED'],JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR),PHP_EOL;
exit($errors===[]?0:1);

