<?php
declare(strict_types=1);
require dirname(__DIR__).'/app/RefundRegistrationClient.php';
foreach (['SIF_ENV'=>'development','INTRA_PENDING_REFUNDS_DEV'=>'1','INTRA_PENDING_REFUNDS_WRITE_DEV'=>'1',
    'SIF_INTERNAL_API_SECRET'=>str_repeat('x',32),'SIF_INTERNAL_API_KEY_ID'=>'test',
    'SIF_INTERNAL_REFUND_REGISTRATION_API_URL'=>'https://pay-dev.prisma.cat/api/payments/refund-registration.php',
    'INTRA_REFUND_INTAKE_ACTOR_DEV'=>'operator'] as $k=>$v) putenv("$k=$v");
$id=str_repeat('a',64);
$calls=0;
$ack=['ok'=>true,'state'=>'VERIFIED_PRIVATE_SOURCE','creates_payment'=>false,'evidence_id'=>$id];
$client=new RefundRegistrationClient(static function($url,$headers,$body) use (&$calls,&$ack,$id) {
    ++$calls;
    if ($url!=='https://pay-dev.prisma.cat/api/payments/refund-evidence-import.php'
        || json_decode($body,true)!==['evidence_id'=>$id]
        || !str_contains(implode('|',$headers),'X-SIF-Signature: ')) throw new LogicException('Invalid intake request');
    return [200,json_encode($ack)];
});
$reject=static function($actor,$key) use ($client) {
    try { $client->importStagedEvidence($actor,['GESTIO'],$key); }
    catch (RuntimeException $e) { if (in_array($e->getCode(),[403,409],true)) return; throw $e; }
    throw new LogicException('Unexpected import');
};
$reject('other',$id);
$reject('operator','wrong');
if ($calls!==0) throw new LogicException();
$client->importStagedEvidence('operator',['GESTIO'],$id);
$ack['evidence_id']=str_repeat('b',64);
$reject('operator',$id);
$ack['evidence_id']=$id;
$ack['creates_payment']=true;
$reject('operator',$id);
putenv('SIF_ENV=production');
$reject('operator',$id);
if ($calls!==3) throw new LogicException();
echo "PASS FAC044 private intake\n";
