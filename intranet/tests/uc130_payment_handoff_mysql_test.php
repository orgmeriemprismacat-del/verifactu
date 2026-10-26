<?php
declare(strict_types=1);
/** Opt-in disposable MySQL schemas only. Never hosting/operational accounts. */
require_once __DIR__.'/../uc130/CommercialPaymentHandoff.php';
use Prisma\Intranet\Uc130\{CommercialPaymentHandoff,CommercialPaymentSnapshot,CommercialRepository,CommercialSources,CommercialValue,Uc130Error};
if (getenv('UC130_HANDOFF_MYSQL_TEST')!=='1'||getenv('UC130_MYSQL_HOST')!=='uc130-test-mysql') {fwrite(STDERR,"Explicit synthetic handoff MySQL fixture required\n");exit(2);}
$password=getenv('UC130_MYSQL_PASSWORD');
$server=new PDO('mysql:host=uc130-test-mysql;charset=utf8mb4','root',$password,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$names=['uc130_handoff_test','uc130_handoff_sif_test'];
foreach($names as $name){$server->exec('DROP DATABASE IF EXISTS '.$name);$server->exec('CREATE DATABASE '.$name.' CHARACTER SET utf8mb4');}
$connect=static fn(string $name):PDO=>new PDO('mysql:host=uc130-test-mysql;dbname='.$name.';charset=utf8mb4','root',$password,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false]);
$intra=$connect($names[0]);$sif=$connect($names[1]);
$load=static function(PDO $db,string $path):void {$sql=preg_replace('/^--.*$/m','',file_get_contents($path));foreach(explode(';',$sql)as$statement)if(preg_match('/\bCREATE TABLE\b/',$statement))$db->exec($statement);};
$load($intra,__DIR__.'/../database/schema-candidates/uc130_commercial_groups_mysql8.sql');
$load($intra,__DIR__.'/../database/schema-candidates/uc130_payment_handoff_mysql8.sql');
$load($sif,__DIR__.'/../../sif/database/migrations/2026_06_19_000002_create_redsys_payment_intent.sql');
final class HandoffSources implements CommercialSources {
 public function assertCompanyAccess(string $actor,string $company):void {if($actor!=='secretaria'||$company!=='1')throw new Uc130Error('FORBIDDEN',403);}
 public function companies(string $actor,string $query):array{return[];}
 public function enrollments(string $actor,string $company,string $query):array{return[];}
 public function quote(string $actor,string $company,array $ids,array $a):array{return[];}
 public function coverage(string $actor,string $company,array $ids,bool $locked):array{return['state'=>'LOCKED','can_edit'=>false];}
 public function withConfirmationFence(string $actor,string $company,array $ids,callable $operation):mixed{throw new RuntimeException('not used');}
}
$repo=new CommercialRepository($intra);$groupId='00000000-0000-4000-a000-000000000001';
$lines=[];foreach([1,2]as$id)$lines[]=['id_insc'=>$id,'display_name'=>'Participant '.$id,'candidate_cents'=>8000,'course_edition'=>'2026/10/C'.$id.' · edition-'.$id,'source_reference'=>'WEB:inscripcions:'.$id.'|curs:edition-'.$id,'tariff_version'=>'tariff1','price_basis'=>'tariff','origin_idpag_reference'=>(string)(10+$id)];
$repo->transaction(function()use($repo,$groupId,$lines):void{$repo->create($groupId,'1','Synthetic handoff','','secretaria');$repo->publish($repo->group($groupId,true),$lines);});
$billing=['name'=>'Empresa Exemple','nif'=>'B00000001','address'=>'Carrer Exemple 1','cp'=>'08001','city'=>'Barcelona','province'=>'Barcelona','country'=>'ES','email'=>'fixture@example.test'];
$owner=['confirmed_billing'=>$billing,'billing_confirmed_at'=>'2026-10-24T12:00:00Z','declared_payer'=>['source'=>'PAY_CHECKOUT_DECLARED','name'=>'Pagador','document'=>'B00000001'],'items'=>[['inscription'=>['ID'=>1,'IDPAG'=>11,'A_PAGAR'=>'80.00']],['inscription'=>['ID'=>2,'IDPAG'=>12,'A_PAGAR'=>'80.00']]],'payment'=>['amount'=>'50.00','total'=>'160.00','idpag'=>11],'confirmed_group_scope'=>['idpag'=>11,'amount'=>'50.00','inscription_ids'=>[1,2]]];
foreach($owner['items']as$index=>&$item)$item['course']=['ID_CURS'=>'edition-'.($index+1)];unset($item);
$intent='00000000-0000-4000-a000-000000000010';
$insert=$sif->prepare("INSERT INTO redsys_payment_intent (UUID_INTENT,DS_ORDER,IDPAG,SOURCE_TYPE,SOURCE_ID,EXPECTED_AMOUNT,SNAPSHOT_JSON) VALUES (?,? ,11,'GRUP','group-owner',50.00,?)");
$insert->execute([$intent,'001000',json_encode($owner,JSON_THROW_ON_ERROR)]);
$handoff=new CommercialPaymentHandoff($intra,new HandoffSources(),$sif);$checks=0;
$check=static function(bool $ok,string $name)use(&$checks):void{if(!$ok)throw new RuntimeException('FAIL '.$name);++$checks;};
$reject=static function(callable $f,int $status,string $name)use($check):void{try{$f();}catch(Throwable$e){$check($e->getCode()===$status,$name.' status '.$e->getCode());return;}throw new RuntimeException('Expected '.$name);};
$rejectCode=static function(callable $run,string $expected,string $name)use($check):void{
    try{$run();}catch(Uc130Error $e){$check($e->getCode()===409&&$e->errorCode===$expected,$name.' exact code');return;}
    throw new RuntimeException('Expected '.$name);
};
$bindings=CommercialPaymentSnapshot::resolveBindings($sif,[1,2]);
$check(count($bindings)===2&&$bindings[1]===$bindings[2],'actual stored owner receiver binds selected scope');
$reject(fn()=>$handoff->prepare('secretaria',$groupId,[1,2],[],'missing-version'),422,'expected version mandatory');
$reject(fn()=>$handoff->prepare('secretaria',$groupId,[1,2],[],'stale-version',2),409,'stale displayed version rejected');
$queued=$handoff->prepare('secretaria',$groupId,[1,2],[],'prepare-1',1);
$check($queued['state']==='QUEUED'&&$queued['owner_snapshot_verified']===false&&$queued['payment_authorized']===false,'durable queue is not owner acceptance or payment');
$check($queued['enrollment_ids']===[1,2]&&$queued['total_cents']===16000,'confirmed price snapshot durable');
// An already-QUEUED smaller handoff may precede a later REVIEW on [1,2].
$olderSubset=$handoff->prepare('secretaria',$groupId,[1],[],'queued-subset-before-review',1);
$check($olderSubset['handoff_id']!==$queued['handoff_id']&&$olderSubset['state']==='QUEUED',
    'overlapping but distinct historical handoff is queued before incident');

// REVIEW is an incident state, not a valid source for any new owner action.
// The historical request journal remains readable; fixtures restore QUEUED
// explicitly after testing so that all existing happy-path cases still run.
$intra->prepare("UPDATE uc130_payment_handoff SET state='REVIEW' WHERE handoff_id=?")
    ->execute([$queued['handoff_id']]);
$check($handoff->prepare('secretaria',$groupId,[1,2],[],'prepare-1',1)==$queued,
    'REVIEW allows exact historical prepare replay without authorizing a new action');
$reject(fn()=>$handoff->prepare('secretaria',$groupId,[1,2],[],'review-new-request',1),409,
    'REVIEW outbox cannot be reused for a new prepare request');
$rejectCode(fn()=>$handoff->prepare('secretaria',$groupId,[1],[],'review-overlapping-subset',1),'UC130_HANDOFF_IN_REVIEW',
    'REVIEW prevents reusing an existing QUEUED subset [1]');
$rejectCode(fn()=>$handoff->prepare('secretaria',$groupId,[2],[],'review-new-subset',1),'UC130_HANDOFF_IN_REVIEW',
    'REVIEW prevents creating a different snapshot hash for subset [2]');
$rejectCode(fn()=>$handoff->export('secretaria',$groupId,$olderSubset['handoff_id']),'UC130_HANDOFF_IN_REVIEW',
    'REVIEW blocks export of another previously queued overlapping handoff');
$rejectCode(fn()=>$handoff->verifyOwnerIntent('secretaria',$groupId,$olderSubset['handoff_id'],$intent,'review-older-subset-verify'),'UC130_HANDOFF_IN_REVIEW',
    'REVIEW blocks fresh owner ACK on previously queued overlapping handoff');
$reject(fn()=>$handoff->export('secretaria',$groupId,$queued['handoff_id']),409,
    'REVIEW outbox cannot be exported to the owner');
$reject(fn()=>$handoff->verifyOwnerIntent('secretaria',$groupId,$queued['handoff_id'],$intent,'review-owner-verify'),409,
    'REVIEW outbox cannot turn itself into ACKNOWLEDGED');
$reviewStatus=$handoff->status('secretaria',$groupId,$queued['handoff_id']);
$check($reviewStatus['state']==='REVIEW'&&$reviewStatus['verification_state']==='REVIEW'
    &&$reviewStatus['owner_snapshot_verified']===false,
    'REVIEW is explicit in state and verification status, without live owner proof');
$check($handoff->requestStatus('secretaria',$groupId,'prepare-1')['state']==='COMMITTED',
    'original journal remains recoverable after an operator review flag');
$check((int)$intra->query('SELECT COUNT(*) FROM uc130_payment_handoff_request')->fetchColumn()===2,
    'failed REVIEW actions create no additional request journal');
$intra->prepare("UPDATE uc130_payment_handoff SET state='QUEUED' WHERE handoff_id=?")
    ->execute([$queued['handoff_id']]);
// Delete only the temporary extra fixture, not a real commercial record.
$intra->prepare('DELETE FROM uc130_payment_handoff_request WHERE handoff_id=?')->execute([$olderSubset['handoff_id']]);
$intra->prepare('DELETE FROM uc130_payment_handoff WHERE handoff_id=?')->execute([$olderSubset['handoff_id']]);

$check($handoff->prepare('secretaria',$groupId,[2,1],[],'prepare-1',1)==$queued,'prepare replay exact canonical scope');
$offline=new CommercialPaymentHandoff($intra,new HandoffSources(),null);
$check($offline->prepare('secretaria',$groupId,[1,2],[],'prepare-1',1)==$queued,'replay during SIF outage uses journal');
$reject(fn()=>$handoff->prepare('secretaria',$groupId,[1],[],'prepare-1',1),409,'same request different selected payload conflicts');
$again=$handoff->prepare('secretaria',$groupId,[1,2],[],'prepare-2',1);
$check($again['handoff_id']===$queued['handoff_id']&&(int)$intra->query('SELECT COUNT(*) FROM uc130_payment_handoff')->fetchColumn()===1,'semantic duplicate queues one immutable outbox');
$check((int)$intra->query('SELECT COUNT(*) FROM uc130_payment_handoff_request')->fetchColumn()===2,'each request alias journaled durably');
$check($handoff->requestStatus('secretaria',$groupId,'prepare-2')['state']==='COMMITTED','aux journal recovery');
$reject(fn()=>$handoff->requestStatus('secretaria',$groupId,'prepare-2','payment_verify'),409,'journal recovery operation type is bound');
$check($handoff->requestStatus('secretaria',$groupId,'not-here')['state']==='NOT_FOUND','locked journal confirms absence');
$workerFile=sys_get_temp_dir().'/uc130-handoff-recovery-'.bin2hex(random_bytes(6)).'.php';
file_put_contents($workerFile, <<<'PHP'
<?php
require $argv[1];
$source=new class implements \Prisma\Intranet\Uc130\CommercialSources {
 public function assertCompanyAccess(string $actor,string $company):void{if($actor!=='secretaria'||$company!=='1')throw new RuntimeException('denied',403);}
 public function companies(string $a,string $q):array{return[];}
 public function enrollments(string $a,string $c,string $q):array{return[];}
 public function quote(string $a,string $c,array $ids,array $p):array{return[];}
 public function coverage(string $a,string $c,array $ids,bool $l):array{return[];}
 public function withConfirmationFence(string $a,string $c,array $ids,callable $f):mixed{throw new RuntimeException('unused');}
};
$pdo=new PDO('mysql:host=uc130-test-mysql;dbname=uc130_handoff_test;charset=utf8mb4','root',getenv('UC130_MYSQL_PASSWORD'),[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$handoff=new \Prisma\Intranet\Uc130\CommercialPaymentHandoff($pdo,$source,null);
echo json_encode($handoff->requestStatus('secretaria',$argv[2],$argv[3]),JSON_THROW_ON_ERROR);
PHP);
$guard=$connect($names[0]);$guard->beginTransaction();$guard->prepare('SELECT group_id FROM uc130_commercial_group WHERE group_id=? FOR UPDATE')->execute([$groupId]);
$proc=proc_open([PHP_BINARY,$workerFile,__DIR__.'/../uc130/CommercialPaymentHandoff.php',$groupId,'in-flight-command'],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);
if(!is_resource($proc))throw new RuntimeException('Cannot start recovery test worker');fclose($pipes[0]);usleep(150000);
$check(proc_get_status($proc)['running'],'recovery waits while original handoff transaction holds group lock');
$guard->prepare('INSERT INTO uc130_payment_handoff_request (group_id,request_id,actor,operation,payload_hash,handoff_id,result_json) VALUES (?,?,?,?,?,?,?)')->execute([$groupId,'in-flight-command','secretaria','payment_prepare',str_repeat('a',64),$queued['handoff_id'],'{"recovered":true}']);$guard->commit();
$output=stream_get_contents($pipes[1]);$errors=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);$exit=proc_close($proc);unlink($workerFile);
if($exit!==0)throw new RuntimeException('Recovery worker failed: '.$errors);
$recovered=json_decode($output,true,64,JSON_THROW_ON_ERROR);
$check($recovered['state']==='COMMITTED'&&$recovered['result']['recovered']===true,'recovery never reports premature NOT_FOUND before in-flight commit');
$check(count($handoff->list('secretaria',$groupId)['handoffs'])===1,'authorized handoff listing');
// Export and payment preparation must obey the same confirmed-version gate:
// a newly staged draft blocks an old queued export until discarded/confirmed.
$activeDraft=$repo->transaction(function()use($repo,$groupId):array {
    return $repo->saveDraft($groupId,'secretaria',null,[
        'base_version'=>1,'enrollment_ids'=>[1,2],
        'agreements'=>[],'source_hash'=>'synthetic-draft','lines'=>[]
    ]);
});
$reject(fn()=>$handoff->export('secretaria',$groupId,$queued['handoff_id']),409,
    'a newly staged commercial draft blocks even an older queued export');
$check($handoff->status('secretaria',$groupId,$queued['handoff_id'])['state']==='QUEUED',
    'blocked export preserves immutable outbox and audit');
$repo->transaction(function()use($repo,$activeDraft):void {
    $repo->closeDraft($activeDraft['draft_id'],'DISCARDED');
});
$check($handoff->requestStatus('secretaria',$groupId,'prepare-1')['state']==='COMMITTED',
    'discarding a draft does not erase previous preparation journal');
$export=$handoff->export('secretaria',$groupId,$queued['handoff_id']);
$check(CommercialValue::hash($export['snapshot'])===$queued['payload_hash'],'export immutable hash matches actual stored content');
$owner['uc130_commercial_snapshot']=$export['snapshot'];

$changedBilling=$owner;
$changedBilling['confirmed_billing']['address']='Carrer Nou 2';
$sif->prepare('UPDATE redsys_payment_intent SET SNAPSHOT_JSON=? WHERE UUID_INTENT=?')
    ->execute([json_encode($changedBilling,JSON_THROW_ON_ERROR),$intent]);
$reject(fn()=>$handoff->export('secretaria',$groupId,$queued['handoff_id']),409,
    'changed persisted fiscal recipient profile refuses queued export');
$reject(fn()=>$offline->export('secretaria',$groupId,$queued['handoff_id']),503,
    'offline SIF must not export a formerly valid queue');
$check($handoff->status('secretaria',$groupId,$queued['handoff_id'])['state']==='QUEUED',
    'rejected export never destroys audit outbox');
$sif->prepare('UPDATE redsys_payment_intent SET SNAPSHOT_JSON=? WHERE UUID_INTENT=?')
    ->execute([json_encode($owner,JSON_THROW_ON_ERROR),$intent]);
$check(CommercialValue::hash($handoff->export('secretaria',$groupId,$queued['handoff_id'])['snapshot'])===$queued['payload_hash'],
    'restored persisted receiver permits identical immutable export');

$reject(fn()=>$handoff->status('intruder',$groupId,$queued['handoff_id']),403,'company authorization repeated');
$reject(fn()=>$handoff->verifyOwnerIntent('secretaria',$groupId,$queued['handoff_id'],'00000000-0000-4000-a000-000000000099','verify-missing'),409,'nonexistent owner intent never acknowledged');
$legacy=$owner;unset($legacy['uc130_commercial_snapshot']);foreach($legacy['items']as&$item)unset($item['course']);unset($item);$sif->prepare('UPDATE redsys_payment_intent SET SNAPSHOT_JSON=? WHERE UUID_INTENT=?')->execute([json_encode($legacy),$intent]);
$reject(fn()=>$handoff->verifyOwnerIntent('secretaria',$groupId,$queued['handoff_id'],$intent,'verify-legacy-edition'),409,'legacy snapshot without exact edition proof never acknowledged');
$wrong=$owner;$wrong['items'][0]['inscription']['A_PAGAR']='70.00';$sif->prepare('UPDATE redsys_payment_intent SET SNAPSHOT_JSON=? WHERE UUID_INTENT=?')->execute([json_encode($wrong),$intent]);
$reject(fn()=>$handoff->verifyOwnerIntent('secretaria',$groupId,$queued['handoff_id'],$intent,'verify-old-price'),409,'old WEB amount rejected before acknowledgment');
$check($handoff->status('secretaria',$groupId,$queued['handoff_id'])['state']==='QUEUED','failed owner verification preserves queued state');
$sif->prepare('UPDATE redsys_payment_intent SET SNAPSHOT_JSON=? WHERE UUID_INTENT=?')->execute([json_encode($owner),$intent]);
$verified=$handoff->verifyOwnerIntent('secretaria',$groupId,$queued['handoff_id'],$intent,'verify-1');
$check($verified['state']==='ACKNOWLEDGED'&&$verified['owner_snapshot_verified']===true&&$verified['payment_authorized']===false,'actual owner snapshot exact match durably verified');
$check($handoff->verifyOwnerIntent('secretaria',$groupId,$queued['handoff_id'],$intent,'verify-1')==$verified,'owner verification replay exact');
$intra->prepare("UPDATE uc130_payment_handoff SET state='REVIEW' WHERE handoff_id=?")
    ->execute([$queued['handoff_id']]);
$check($handoff->verifyOwnerIntent('secretaria',$groupId,$queued['handoff_id'],$intent,'verify-1')==$verified,
    'REVIEW keeps the previously committed verification journal recoverable');
$ackReview=$handoff->status('secretaria',$groupId,$queued['handoff_id']);
$check($ackReview['state']==='REVIEW'&&$ackReview['verification_state']==='REVIEW'
    &&$ackReview['owner_snapshot_verified']===false,
    'historical verification replay cannot reopen reviewed handoff or retain live owner verification');
$reject(fn()=>$handoff->verifyOwnerIntent('secretaria',$groupId,$queued['handoff_id'],$intent,'verify-review-new'),409,
    'REVIEW rejects a new owner verification even when old ACK proof exists');
$intra->prepare("UPDATE uc130_payment_handoff SET state='ACKNOWLEDGED' WHERE handoff_id=?")
    ->execute([$queued['handoff_id']]);
$check($offline->verifyOwnerIntent('secretaria',$groupId,$queued['handoff_id'],$intent,'verify-1')==$verified,'known verify result survives owner outage');
$check($offline->status('secretaria',$groupId,$queued['handoff_id'])['owner_snapshot_verified']===false,'fresh status fails closed during owner outage');
$sif->prepare('UPDATE redsys_payment_intent SET SNAPSHOT_JSON=? WHERE UUID_INTENT=?')->execute([json_encode($wrong),$intent]);
$changed=$handoff->status('secretaria',$groupId,$queued['handoff_id']);
$check($changed['state']==='ACKNOWLEDGED'&&$changed['owner_snapshot_verified']===false&&$changed['verification_state']==='REVIEW','stale owner snapshot does not retain live verified flag');
$reject(fn()=>$handoff->export('secretaria',$groupId,$queued['handoff_id']),409,
    'acknowledged but subsequently altered owner intent is never re-exported');
$sif->prepare('UPDATE redsys_payment_intent SET SNAPSHOT_JSON=? WHERE UUID_INTENT=?')->execute([json_encode($owner),$intent]);
$repo->transaction(function()use($repo,$groupId,$lines):void{$repo->publish($repo->group($groupId,true),$lines);});
$check($handoff->status('secretaria',$groupId,$queued['handoff_id'])['stale_commercial_version']===true,'old commercial version visibly stale');
$reject(fn()=>$handoff->verifyOwnerIntent('secretaria',$groupId,$queued['handoff_id'],$intent,'verify-stale'),409,'old version cannot newly acknowledge');
$reject(fn()=>$handoff->export('secretaria',$groupId,$queued['handoff_id']),409,'old version not exportable for new owner work');
$repo->transaction(function()use($repo,$groupId):void{$repo->saveDraft($groupId,'secretaria',null,['base_version'=>2,'enrollment_ids'=>[1,2],'agreements'=>[],'source_hash'=>'fixture','lines'=>[]]);});
$reject(fn()=>$handoff->prepare('secretaria',$groupId,[1,2],[],'prepare-draft',2),409,'unconfirmed commercial draft prevents new snapshot preparation');
$check((int)$intra->query('SELECT COUNT(*) FROM uc130_payment_handoff')->fetchColumn()===1,'failed requests never create extra outbox snapshots');
$check((int)$intra->query('SELECT COUNT(*) FROM uc130_commercial_line')->fetchColumn()===4,'handoff never rewrites commercial price history');
foreach($names as$name)$server->exec('DROP DATABASE '.$name);
echo "UC130 payment handoff MySQL: $checks PASS (actual PDO/outbox, exact owner intent schema, synthetic owner snapshots)\n";
