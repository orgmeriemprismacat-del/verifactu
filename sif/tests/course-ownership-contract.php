<?php
declare(strict_types=1);

use Prisma\Sif\Service\CourseTermsFundEvidence as Funds;
use Prisma\Sif\Service\TransitionalEnrollmentCommercialEvidence as Shared;
require dirname(__DIR__).'/src/autoload.php';
// Optional exact #2182 file for isolated contract testing before branch integration.
if (!class_exists(Shared::class) && isset($argv[1])) require $argv[1];
if (!class_exists(Shared::class)) throw new RuntimeException('Integration requires original #2182 verifier');

final class OwnershipTestPdo extends PDO
{
    public bool $active=true;
    public function __construct() {}
    public function inTransaction():bool {return $this->active;}
    public string $database='sif_dev';
    public function getAttribute(int $attribute):mixed {return $attribute===PDO::ATTR_DRIVER_NAME?'mysql':PDO::ERRMODE_EXCEPTION;}
    public function query(string $query,?int $fetchMode=null,mixed ...$fetchModeArgs):PDOStatement|false {
        if ($query!=='SELECT DATABASE()') throw new LogicException('Unexpected metadata query');
        return new OwnershipTestStatement($this);
    }
}
final class OwnershipTestStatement extends PDOStatement
{
    public function __construct(private OwnershipTestPdo $db) {}
    public function fetchColumn(int $column=0):mixed {return $this->db->database;}
}
$count=0;
function checkOwner(bool $ok):void {
    global $count;
    if (!$ok) throw new RuntimeException('Ownership assertion failed: '.($count+1));
    ++$count;
}
function rejectsScope(Closure $f):void {
    try {$f();} catch (LogicException $e) {checkOwner(true);return;}
    throw new RuntimeException('Expected transaction or environment rejection');
}
putenv('SIF_ENV=development');
$sif=new OwnershipTestPdo();$web=new OwnershipTestPdo();$web->database='web_dev';
$lot='11111111-1111-1111-1111-111111111111';
$root=['root_movement_uuid'=>'22222222-2222-2222-2222-222222222222',
    'uuid_payment'=>'33333333-3333-3333-3333-333333333333',
    'uuid_factura'=>'44444444-4444-4444-4444-444444444444',
    'line_id'=>5,'root_enrollment_id'=>6,'remaining_cents'=>4000];
$source=['enrollment_id'=>7,'idpag'=>8];$target=['enrollment_id'=>9,'idpag'=>10];
$owner=str_repeat('a',64);
$receipt=$root+['lot_uuid'=>$lot,'current_enrollment_id'=>7,'current_idpag'=>8,
    'verified'=>true,'evidence_source'=>'ACCOUNTING_APPROVED','evidence_ref'=>'accounting:1',
    'owner_key'=>$owner,'student_ref'=>'student:7','payer_ref'=>'payer:2'];
$consent=array_intersect_key($receipt,array_flip(['lot_uuid','root_movement_uuid','uuid_payment','uuid_factura',
    'line_id','root_enrollment_id','current_enrollment_id','current_idpag','remaining_cents','owner_key']))
    +['destination_enrollment_id'=>9,'destination_idpag'=>10,'destination_owner_key'=>$owner,
        'consent_verified'=>true,'consent_ref'=>'consent:2','consent_lot_uuid'=>$lot,'consent_cents'=>4000];
$calls=0;
$make=static function($r,$c) use (&$calls):Closure {
    return Funds::ownershipProvider(['ownership_receipt'=>static fn()=>$r,
        'destination_consent'=>static function()use($c,&$calls){++$calls;return $c;}]);
};
$provider=$make($receipt,$consent);
$read=$provider($sif,$web,$lot,$root,$source,null);
checkOwner(Shared::verifiedOwner($lot,$root,$source,null,$read)===$owner);
checkOwner(!isset($read['student_ref'],$read['payer_ref'])&&!array_key_exists('student_ref',$read)&&!array_key_exists('payer_ref',$read));
checkOwner($calls===0);
// Ownership accreditation is independent of the destination consent journal.
// A missing, rejected or stale consent must not invalidate receipt-only proof.
foreach ([null, [], ['consent_verified'=>false]+$consent,
    ['consent_cents'=>3999]+$consent] as $unavailableConsent) {
    $before=$calls;
    $receiptProof=$make($receipt,$unavailableConsent)($sif,$web,$lot,$root,$source,null);
    checkOwner(Shared::verifiedOwner($lot,$root,$source,null,$receiptProof)===$owner);
    checkOwner($receiptProof===$read && $calls===$before);
    checkOwner($make(['verified'=>false]+$receipt,$unavailableConsent)($sif,$web,$lot,$root,$source,null)===[]);
    checkOwner($calls===$before);
}
// Distinct economic owners remain distinct regardless of the declared payer.
$entityOwner=str_repeat('b',64);
$entityReceipt=['owner_key'=>$entityOwner]+$receipt;
$entityProof=$make($entityReceipt,null)($sif,$web,$lot,$root,$source,null);
checkOwner(Shared::verifiedOwner($lot,$root,$source,null,$entityProof)===$entityOwner);
checkOwner($entityProof['uuid_payment']===$root['uuid_payment'] && $entityProof['remaining_cents']===4000);
checkOwner($calls===0);

$read=$provider($sif,$web,$lot,$root,$source,$target);
checkOwner(Shared::verifiedOwner($lot,$root,$source,$target,$read)===$owner&&$calls===1);
foreach (['verified'=>false,'evidence_source'=>'OTP','owner_key'=>'payer:2','current_idpag'=>99,
    'remaining_cents'=>3999,'root_movement_uuid'=>$lot,'uuid_payment'=>$lot,'uuid_factura'=>$lot,
    'line_id'=>99,'root_enrollment_id'=>99,'lot_uuid'=>$root['root_movement_uuid'],
    'consent_verified'=>true,'destination_enrollment_id'=>null] as $k=>$v) {
    $before=$calls;
    checkOwner($make([$k=>$v]+$receipt,$consent)($sif,$web,$lot,$root,$source,$target)===[]);
    checkOwner($calls===$before);
}
foreach (['consent_verified'=>false,'destination_idpag'=>99,'destination_enrollment_id'=>99,
    'destination_owner_key'=>str_repeat('b',64),'owner_key'=>str_repeat('b',64),
    'consent_ref'=>'accounting:1','consent_lot_uuid'=>$root['root_movement_uuid'],
    'consent_cents'=>3999,'current_idpag'=>99,'remaining_cents'=>3999,'uuid_payment'=>$lot,
    'root_movement_uuid'=>$lot,'line_id'=>99] as $k=>$v) {
    checkOwner($make($receipt,[$k=>$v]+$consent)($sif,$web,$lot,$root,$source,$target)===[]);
}
checkOwner($make($receipt,null)($sif,$web,$lot,$root,$source,$target)===[]);
checkOwner($make(['verified'=>true,'payer_ref'=>'payer:2'],$consent)($sif,$web,$lot,$root,$source,null)===[]);
checkOwner(Funds::ownershipProvider(['ownership_receipt'=>static fn()=>[]])===null);
checkOwner(Funds::ownershipProvider(['destination_consent'=>static fn()=>[]])===null);
checkOwner(Funds::ownershipProvider(['ownership'=>static fn()=>[],'ownership_receipt'=>static fn()=>[],'destination_consent'=>static fn()=>[]])===null);
$legacy=static fn()=>[];
checkOwner(Funds::ownershipProvider(['ownership'=>$legacy])===$legacy);
rejectsScope(fn()=>$provider($sif,$sif,$lot,$root,$source,null));
$web->active=false;
rejectsScope(fn()=>$provider($sif,$web,$lot,$root,$source,null));
$web->active=true;
$bad=Funds::ownershipProvider(['ownership_receipt'=>static function()use($sif,$receipt){$sif->active=false;return $receipt;},
    'destination_consent'=>static fn()=>[]]);
rejectsScope(fn()=>$bad($sif,$web,$lot,$root,$source,null));
$sif->active=true;
$bad=Funds::ownershipProvider(['ownership_receipt'=>static fn()=>$receipt,
    'destination_consent'=>static function()use($web,$consent){$web->active=false;return $consent;}]);
rejectsScope(fn()=>$bad($sif,$web,$lot,$root,$source,$target));
$web->active=true;
putenv('SIF_ENV=production');
rejectsScope(fn()=>$provider($sif,$web,$lot,$root,$source,null));
echo "Ownership contract: $count assertions PASS\n";
