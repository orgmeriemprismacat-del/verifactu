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
verifyPending(IntranetLinkedAcademicIdentityWriter::pending($db)===null,'empty journal');
$insert->execute([$pending,'ACADEMIC_IDENTITY_LINKED','17','LINKED_IDENTITY_PENDING','PENDING','secretary',null,$hash,$json]);
verifyPending(IntranetLinkedAcademicIdentityWriter::pending($db,17)['uuid']===$pending,'durable pending UUID');
verifyPending(IntranetLinkedAcademicIdentityWriter::pending($db,18)===null,'pending unrelated enrollment not disclosed');
deniedPending(fn()=>Linked::resolveMany($db,$web,123,[17=>'1'],'CURS'));
deniedPending(fn()=>Linked::resolveMany($db,$web,123,[18=>'1'],'CURS')); // changed membership, same order
verifyPending(Linked::resolveMany($db,$web,124,[18=>'1'],'CURS')[18]['revision']==='1','unrelated PAY remains available');
$insert->execute([$final,'ACADEMIC_IDENTITY_LINKED','17','LINKED_IDENTITY_COMMITTED','SUCCESS','secretary','wrong',$hash,$json]);
verifyPending(IntranetLinkedAcademicIdentityWriter::pending($db,17)!==null,'unrelated seal cannot close');
deniedPending(fn()=>Linked::resolveMany($db,$web,123,[18=>'1'],'CURS'));
$db->prepare('UPDATE sif_dev.sif_audit_event SET CAUSATION_ID=? WHERE UUID_EVENT=?')->execute([$pending,$final]); // fixture only
verifyPending(IntranetLinkedAcademicIdentityWriter::pending($db,17)===null,'exact native receipt seal closes pending');
verifyPending(Linked::resolveMany($db,$web,123,[18=>'1'],'CURS')[18]['revision']==='1','scope released after matching seal');
$locks=IntranetLinkedAcademicIdentityWriter::physicalTables(['source'=>'CURS']);
verifyPending(str_contains($locks,'inscripcions READ')&&!str_contains($locks,'inscripcions WRITE'),'MyISAM source strictly read locked');
verifyPending(str_contains($locks,'sif_dev.sif_audit_event AS a WRITE')&&str_contains($locks,'sif_dev.sif_audit_event AS b WRITE'),'all aliases explicitly locked');
$account=['id'=>'42','username'=>'stable','email'=>'old@example.invalid','auth'=>'manual','deleted'=>'0','suspended'=>'0',
 'mnethostid'=>'1','timemodified'=>'10','idnumber'=>'stable-id','local_host'=>'1'];
$proof=IntranetMoodleIdentityOwner::fingerprint($account);
verifyPending($proof===hash('sha256',json_encode($account,JSON_THROW_ON_ERROR)),'native account fingerprint interoperable');
verifyPending($proof!==IntranetMoodleIdentityOwner::fingerprint(array_replace($account,['email'=>'new@example.invalid'])),'CAS detects changed account');
$after=array_replace($account,['email'=>'new@example.invalid','timemodified'=>'11']);
$expected=['method'=>'LEGACY_MANUAL_V1','site'=>'campus','account_id'=>'42','identity_fingerprint'=>IntranetMoodleIdentityOwner::identityFingerprint($account)];
$inspection=['site'=>'campus','accounts'=>[$after],'duplicates'=>['42']];
verifyPending(IntranetMoodleIdentityOwner::verified($inspection,$expected,'new@example.invalid'),'native UI readback matches stable account');
verifyPending(!IntranetMoodleIdentityOwner::verified($inspection,$expected,'old@example.invalid'),'incorrect email rejected');
verifyPending(!IntranetMoodleIdentityOwner::verified(array_replace($inspection,['site'=>'other']),$expected,'new@example.invalid'),'wrong campus rejected');
verifyPending(!IntranetMoodleIdentityOwner::verified($inspection,array_replace($expected,['method'=>'PLUGIN']),'new@example.invalid'),'old pending contract cannot be falsely closed');
verifyPending(!IntranetMoodleIdentityOwner::verified(array_replace($inspection,['accounts'=>[array_replace($after,['username'=>'other'])]]),$expected,'new@example.invalid'),'changed account rejected');
echo "PASS SQLite pending scope, causal completion, manual account readback and MyISAM lock contract\n";
