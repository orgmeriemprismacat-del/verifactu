<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit(1); }
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\Uc020bEnrollmentEvidenceBridge;

final class Uc020bNoDbProof extends PDO {
    public function __construct() {}
    public function inTransaction(): bool { return false; }
    public function prepare(string $query, array $options=[]): PDOStatement|false {
        throw new RuntimeException('No DB access allowed by a rejected proof');
    }
}
$old = [];
foreach (['SIF_ENV','SIF_UC020B_ENROLLMENT_EVIDENCE_DEV_ENABLED','SIF_UC020B_INTAKE_DEV_ENABLED'] as $key) {
    $old[$key]=getenv($key);
}
$checks=0;
$policy=[
    'request_roles'=>['WEB_SUBMIT'], 'pending_states'=>['PENDING_VALIDATION'],
    'beneficiary_roles'=>['BENEFICIARY'], 'rules'=>['5'=>[
        'product_codes'=>['TOTS'],'rule_code'=>'UC020B_DISCOUNT_5','rule_version'=>'v1'
    ]]
];
try {
    $service=new Uc020bEnrollmentEvidenceBridge($policy);
    $sif=new Uc020bNoDbProof();
    $web=new Uc020bNoDbProof();
    $invoke=static fn(int $id=42,int $idpag=712,string $hash='',string $actor='WEB_UC116_BRIDGE',
        string $role='WEB_SUBMIT',int $ttl=3600)=>
        $service->stage($sif,$web,$id,$idpag,$hash===''?str_repeat('a',64):$hash,$actor,$role,$ttl);
    $deny=static function(callable $call,int $code)use(&$checks):void{
        try {$call();}catch(SifException $e) {
            if($e->getCode()!==$code)throw new RuntimeException('Unexpected status '.$e->getCode());
            ++$checks;return;
        }
        throw new RuntimeException('Unapproved UC020b evidence service accepted');
    };
    putenv('SIF_ENV=development');
    putenv('SIF_UC020B_INTAKE_DEV_ENABLED=1');
    putenv('SIF_UC020B_ENROLLMENT_EVIDENCE_DEV_ENABLED=0');
    $deny($invoke,503);
    putenv('SIF_UC020B_ENROLLMENT_EVIDENCE_DEV_ENABLED=1');
    $deny(fn()=>$invoke(0),503);
    $deny(fn()=>$invoke(42,0),503);
    $deny(fn()=>$invoke(42,712,'malformed'),503);
    $deny(fn()=>$invoke(42,712,'','invalid actor'),503);
    $deny(fn()=>$invoke(42,712,'','WEB_UC116_BRIDGE','not valid'),503);
    $deny(fn()=>$invoke(42,712,'','WEB_UC116_BRIDGE','WEB_SUBMIT',299),503);
    $deny(fn()=>$invoke(42,712,'','WEB_UC116_BRIDGE','WEB_SUBMIT',604801),503);
    $deny(fn()=>$invoke(42,712,'','WEB_UC116_BRIDGE','DIFFERENT'),403);
    putenv('SIF_ENV=production');
    $deny($invoke,503);
    putenv('SIF_ENV=development');
    putenv('SIF_UC020B_INTAKE_DEV_ENABLED=0');
    $deny($invoke,503);
} finally {
    foreach ($old as $name=>$value) {
        $value===false ? putenv($name) : putenv($name.'='.$value);
    }
}
echo "UC020b enrollment evidence gates: {$checks} PASS / 0 FAIL (pure, no DB)\n";
