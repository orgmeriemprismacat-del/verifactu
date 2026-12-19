<?php
declare(strict_types=1);
// Pure scope fixtures: no connections, real identity, flags, or worker.
require dirname(__DIR__).'/app/IntranetStudentIdentityWriter.php';
function checkScope(bool $ok,string $label): void {
    if (!$ok) throw new RuntimeException($label);
}
function rejectScope(array $contacts,array $events,array $jobs,bool $dni=false,string $idpag='13'): void {
    try { IntranetStudentIdentityWriter::reviewPayerScope(17,$idpag,$dni,$contacts,$events,$jobs); }
    catch (RuntimeException $e) { if ($e->getCode()===409) return; throw $e; }
    throw new RuntimeException('Unexpectedly accepted payer scope');
}
$uuid='10000000-0000-4000-8000-000000000001';$key=str_repeat('b',32);
$c=['SOURCE_TYPE'=>'CURS','ID_INSC'=>'17','IDPAG'=>'13','UUID_AUTHORIZATION'=>$uuid,'STATUS'=>'ACTIVE',
    'PAYER_EMAIL'=>'authorized@example.test','EMAIL_SHA256'=>hash('sha256','authorized@example.test')];
$p=['email'=>'authorized@example.test','debt'=>false,'invoice'=>false,'release'=>false,'send'=>true,'sync'=>false,'rotate'=>true];
$j=['enrollment_id'=>'17','idpag'=>'13','authorization_uuid'=>$uuid,'request_key'=>$key,'profile_json'=>json_encode($p),
    'debt_cents'=>null,'mail_state'=>'SENT','directory_state'=>'NONE'];
$e=['seq'=>'1','enrollment_id'=>'17','idpag'=>'13','kind'=>'LINK','operation'=>'ROTATE','authorization_uuid'=>$uuid,
    'request_key'=>$key,'entity_json'=>null,'evidence_ref'=>null];
$r=IntranetStudentIdentityWriter::reviewPayerScope(17,'13',false,[$c],[$e],[$j]);
checkScope($r['mode']==='AUTHORIZED','terminal access-only job');
checkScope(IntranetStudentIdentityWriter::reviewPayerScope(17,'13',false,[],[],[])['mode']==='ACADEMIC','academic default');
checkScope(IntranetStudentIdentityWriter::reviewPayerScope(17,'0',false,[],[],[])['mode']==='NONE','zero IDPAG');
$revoked=$c;$revoked['STATUS']='REVOKED';
checkScope(IntranetStudentIdentityWriter::reviewPayerScope(17,'13',false,[$revoked],[],[])['mode']==='REVOKED','never reactivate');
rejectScope([$c],[$e],[$j],true); // document change is not an email-only correction
rejectScope([$revoked],[$e],[$j]);
rejectScope([$c],[$e],[]); // orphan event
rejectScope([$c],[],[$j]); // orphan rotation
rejectScope([$c],[$e,$e],[$j]); // repeated rotation evidence
rejectScope([$c],[$e],[$j],false,'0');
foreach (['idpag'=>'19','enrollment_id'=>'18','mail_state'=>'PENDING','directory_state'=>'REVIEW','debt_cents'=>'1','authorization_uuid'=>'orphan'] as $field=>$value) {
    $bad=$j;$bad[$field]=$value;rejectScope([$c],[$e],[$bad]);
}
foreach (['debt'=>true,'invoice'=>true,'release'=>true,'email'=>'other@example.test','send'=>false,'sync'=>true,'rotate'=>false] as $field=>$value) {
    $bad=$j;$copy=$p;$copy[$field]=$value;$bad['profile_json']=json_encode($copy);rejectScope([$c],[$e],[$bad]);
}
foreach (['kind'=>'DEBT','operation'=>'REVOKE','idpag'=>'999','entity_json'=>'{}','evidence_ref'=>'unexpected'] as $field=>$value) {
    $bad=$e;$bad[$field]=$value;rejectScope([$c],[$bad],[$j]);
}
foreach (['ID_INSC'=>'18','IDPAG'=>'14','STATUS'=>'UNKNOWN','EMAIL_SHA256'=>str_repeat('0',64)] as $field=>$value) {
    $bad=$c;$bad[$field]=$value;rejectScope([$bad],[],[]);
}
rejectScope([$c,$c],[],[]);rejectScope([$c],[],array_fill(0,101,$j));
$noMail=$j;$noMail['mail_state']='NONE';$noMail['profile_json']=json_encode(array_replace($p,['send'=>false]));
$after=IntranetStudentIdentityWriter::reviewPayerScope(17,'13',false,[$c],[$e],[$noMail]);
checkScope($r['fingerprint']!==$after['fingerprint'],'ticket must bind payer evidence changes');
echo "Student identity payer-scope assertions PASS\n";
