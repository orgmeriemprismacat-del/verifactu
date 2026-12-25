<?php
declare(strict_types=1);
// DB-backed journal/query contract, synthetic SQLite data, not MySQL/Moodle hosting.
require dirname(__DIR__).'/src/autoload.php';
require dirname(__DIR__,2).'/intranet/app/IntranetLinkedAcademicIdentityWriter.php';
use Prisma\Sif\Service\LinkedAcademicIdentity as Linked;
function verifyPending(bool $ok,string $label):void {if(!$ok)throw new LogicException($label);}
function deniedPending(callable $fn):void {
    try {$fn();} catch (RuntimeException $e) {verifyPending($e->getMessage()==='PAYMENT_OTP_LINKED_IDENTITY_UNAVAILABLE','unexpected error');return;}
    throw new LogicException('Pending PAY access accepted');
}
$db=new PDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$unquote=static fn($v)=>$v===null?null:(string)$v;
if (method_exists($db,'createFunction')) $db->createFunction('JSON_UNQUOTE',$unquote,1);
else $db->sqliteCreateFunction('JSON_UNQUOTE',$unquote,1);
$db->exec("ATTACH DATABASE ':memory:' AS sif_dev");
$db->exec("CREATE TABLE sif_dev.sif_audit_event (ID INTEGER PRIMARY KEY,UUID_EVENT TEXT,RESOURCE_TYPE TEXT,
 RESOURCE_ID TEXT,ACTION TEXT,RESULT TEXT,ACTOR_ID TEXT,CAUSATION_ID TEXT,AFTER_HASH TEXT,CHANGESET_JSON TEXT)");
$db->exec("CREATE TEMP VIEW sif_audit_event AS SELECT * FROM sif_dev.sif_audit_event");
$body=['schema'=>'LINKED_ACADEMIC_IDENTITY_V1','enrollment_id'=>17,'idpag'=>123,'source'=>'CURS',
 'projection_revision'=>2,'anchor_sha256'=>str_repeat('a',64),'identity_sha256'=>str_repeat('b',64),
 'moodle'=>['campus'=>'CURRENT','account_id'=>'42']];
$canonical=json_encode($body,JSON_THROW_ON_ERROR);
$hash=hash('sha256',$canonical);
$json=json_encode(['canonical_json'=>$canonical],JSON_THROW_ON_ERROR);
$pending='12345678-1234-4123-a123-123456789012';
$final='12345678-1234-4123-a123-123456789013';
$insert=$db->prepare('INSERT INTO sif_dev.sif_audit_event(UUID_EVENT,RESOURCE_TYPE,RESOURCE_ID,ACTION,RESULT,ACTOR_ID,CAUSATION_ID,AFTER_HASH,CHANGESET_JSON)
 VALUES (?,?,?,?,?,?,?,?,?)');
$web=new PDO('sqlite::memory:');
verifyPending(Linked::resolveMany($db,$web,123,[18=>'1'],'CURS')[18]['revision']==='1','empty journal leaves unrelated scope alone');
$insert->execute([$pending,'ACADEMIC_IDENTITY_LINKED','17','LINKED_IDENTITY_PENDING','PENDING','secretary',null,$hash,$json]);
$stored=$db->query("SELECT UUID_EVENT,ACTION,RESULT,RESOURCE_ID,AFTER_HASH,CHANGESET_JSON FROM sif_dev.sif_audit_event WHERE ID=1")->fetch(PDO::FETCH_ASSOC);
verifyPending(Linked::decode($stored,17,123,'CURS')===$body,'historic pending has locally committed projection');
verifyPending(Linked::resolveMany($db,$web,123,[18=>'1'],'CURS')[18]['revision']==='1','old campus scope no longer blocks other members');
verifyPending(Linked::resolveMany($db,$web,124,[18=>'1'],'CURS')[18]['revision']==='1','unrelated PAY remains available');
deniedPending(fn()=>Linked::decode($stored,17,124,'CURS'));
deniedPending(fn()=>Linked::decode(array_replace($stored,['AFTER_HASH'=>str_repeat('c',64)]),17,123,'CURS'));
$new=$body;unset($new['moodle']);$new['pay_revision_basis']=['uuid'=>$pending,'sha256'=>$hash];$new['pay_recipient_changes']=false;
$newCanonical=json_encode($new,JSON_THROW_ON_ERROR);
$newHash=hash('sha256',$newCanonical);
$insert->execute([$final,'ACADEMIC_IDENTITY_LINKED','17','LINKED_IDENTITY_COMMITTED','SUCCESS','secretary',$pending,$newHash,json_encode(['canonical_json'=>$newCanonical],JSON_THROW_ON_ERROR)]);
$next=$db->query("SELECT UUID_EVENT,ACTION,RESULT,RESOURCE_ID,AFTER_HASH,CHANGESET_JSON FROM sif_dev.sif_audit_event WHERE ID=2")->fetch(PDO::FETCH_ASSOC);
verifyPending(Linked::decode($next,17,123,'CURS')===$new,'new audit seal has no campus condition');
verifyPending(Linked::revisionForManifest('1',$next,$new)===Linked::token('1',$stored),'new audit-only seal retains prior proof');
$locks=IntranetLinkedAcademicIdentityWriter::physicalTables(['source'=>'CURS']);
verifyPending(str_contains($locks,'inscripcions READ')&&!str_contains($locks,'inscripcions WRITE'),'MyISAM source strictly read locked');
verifyPending(str_contains($locks,'sif_dev.sif_audit_event WRITE')&&!str_contains($locks,' AS a WRITE'),'obsolete pending aliases removed');
echo "PASS SQLite legacy pending selection, sealed local identity and independent PAY scope\n";
