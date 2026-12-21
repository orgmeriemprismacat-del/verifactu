<?php
declare(strict_types=1);

use Prisma\Sif\Service\PendingRefundRegistration as Bridge;
use Prisma\Sif\Service\RefundRegistrationBaselineProvider;
use Prisma\Sif\Exception\SifException;
require dirname(__DIR__).'/src/autoload.php';
if (!in_array('sqlite',PDO::getAvailableDrivers(),true)) exit(77);

function check(bool $ok):void { if (!$ok) throw new RuntimeException('Unexpected fenced preview result'); }
check(Bridge::supportsFencedAction('preview_registration') && Bridge::supportsFencedAction('confirm_registration'));
foreach (['preview_refund','link_receipt','recover','',null,true] as $bad) check(!Bridge::supportsFencedAction($bad));
$db=new PDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$db->beginTransaction();
$proof=['version'=>'UC028-EXTERNAL-REFUND-v1','status'=>'SETTLED','currency'=>'EUR',
    'method'=>'REDSYS','amount'=>'35.00','beneficiary'=>['type'=>'PERSON','ref'=>'owner'],
    'allocations'=>[['source_enrollment_id'=>42,'amount'=>'35.00',
        'uuid_factura'=>'11111111-1111-4111-8111-111111111111',
        'origin_payment_uuids'=>['22222222-2222-4222-8222-222222222222'],
        'owner_type'=>'PERSON','owner_ref'=>'owner','ownership_basis'=>'DIRECT','ownership_evidence_ref'=>'test']]];
$provider=new class implements RefundRegistrationBaselineProvider {
    public int $calls=0;
    public array $rows=[42=>['idpag'=>73,'before_cents'=>10000]];
    public function capture(PDO $sif,array $parts):array {
        check($sif->inTransaction() && count($parts)===1 && $parts[0]['source_enrollment_id']===42
            && $parts[0]['amount']==='35.00');
        ++$this->calls;
        return $this->rows;
    }
};
$checkpoint=0;
$recheck=function() use(&$checkpoint):void { ++$checkpoint; };
$method=new ReflectionMethod(Bridge::class,'preflightFencedPreview');
$private=new Bridge($db,[],$provider);
$public=new Bridge($db,[]);
$method->invoke($public,$proof,$recheck);
check($provider->calls===0 && $checkpoint===0);
$method->invoke($private,$proof,$recheck);
check($provider->calls===1 && $checkpoint===1);
foreach ([[],[42=>['idpag'=>73,'before_cents'=>3499]],[43=>['idpag'=>73,'before_cents'=>10000]]] as $invalid) {
    $provider->rows=$invalid;
    try { $method->invoke($private,$proof,$recheck); }
    catch (SifException) { continue; }
    throw new RuntimeException('Unsafe baseline accepted');
}
check($provider->calls===4 && $checkpoint===1 && $db->inTransaction());
$db->rollBack();
echo "PASS FAC044 fenced preview preflight (SQLite and synthetic provider; no MySQL or WEB fence)\n";
