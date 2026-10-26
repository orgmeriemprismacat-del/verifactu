<?php
declare(strict_types=1);
/** Explicit disposable integration: real main bridge, consent and canonical
 * owner. Only company CommercialSources is synthetic. No bank or email calls.
 */
if(getenv('UC130_OWNER_BRIDGE_MYSQL_TEST')!=='1'||getenv('UC130_MYSQL_HOST')!=='uc130-test-mysql'){
    fwrite(STDERR,"Explicit isolated UC130 owner bridge fixture required\n");exit(2);
}
$source=dirname(__DIR__,2);$ownerRoot=getenv('UC130_OWNER_ROOT')?:'/owner';
require_once $source.'/intranet/uc130/CommercialOwnerCheckout.php';
require_once $ownerRoot.'/sif/src/autoload.php';
use Prisma\Intranet\Uc130\{CommercialOwnerCheckout,CommercialPaymentHandoff,CommercialRepository,CommercialSources,CommercialValue,Uc130Error};
use Prisma\Sif\Service\{Uc130CourseCheckoutConsumer,Uc130BillingConsentService,Uc130CheckoutLaunch,RedsysCoursePaymentIntentService,RedsysPaymentIntentService,RedsysDsOrderGenerator};
use Prisma\Sif\Repository\{LegacyCourseSnapshotRepository,RedsysPaymentIntentRepository};
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Database\MigrationRunner;

final class BridgeSyntheticCompanyScope implements CommercialSources
{
    public function assertCompanyAccess(string$a,string$c):void{if($a!=='bridge-staff'||$c!=='1')throw new Uc130Error('FIXTURE_COMPANY_FORBIDDEN',403);}
    public function companies(string$a,string$q):array{return[];}
    public function enrollments(string$a,string$c,string$q):array{return[];}
    public function quote(string$a,string$c,array$i,array$p):array{throw new LogicException('No synthetic price writer');}
    public function coverage(string$a,string$c,array$i,bool$l):array{throw new LogicException('No synthetic fiscal evidence');}
    public function withConfirmationFence(string$a,string$c,array$i,callable$f):mixed{throw new LogicException('Commercial confirmation is outside bridge fixture');}
}
$checks=0;
function bridgeCheck(bool$ok,string$message):void{global$checks;if(!$ok)throw new RuntimeException($message);++$checks;}
function bridgeReject(callable$action,int|string$status,string$message):void{try{$action();}catch(Throwable$e){if($e->getCode()!==$status)throw new RuntimeException($message.' ('.get_class($e).' status '.$e->getCode().': '.$e->getMessage().')',0,$e);bridgeCheck(true,$message);return;}throw new RuntimeException($message.' (accepted)');}
function bridgeQuery(PDO$db,string$sql,array$args=[]):PDOStatement{$q=$db->prepare($sql);$q->execute($args);return$q;}
function bridgeCandidate(PDO$db,string$file):void{
    $delimiter=';';$buffer='';foreach(file($file)as$line){
        if(preg_match('/^\s*DELIMITER\s+(\S+)\s*$/i',$line,$m)){$delimiter=$m[1];continue;}
        $buffer.=$line;if(str_ends_with(rtrim($buffer),$delimiter)){$sql=substr(rtrim($buffer),0,-strlen($delimiter));$buffer='';if(trim($sql)!=='')$db->exec($sql);}
    }if(trim($buffer)!=='')throw new RuntimeException('Unterminated candidate fixture DDL');
}
$password=(string)getenv('UC130_MYSQL_PASSWORD');$pdoOptions=[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false];
$server=new PDO('mysql:host=uc130-test-mysql;charset=utf8mb4','root',$password,$pdoOptions);
$names=['intranet'=>'uc130_bridge_intra_test','web'=>'uc130_bridge_web_test','sif'=>'uc130_bridge_sif_test'];
$connect=static fn(string$name):PDO=>new PDO('mysql:host=uc130-test-mysql;dbname='.$name.';charset=utf8mb4','root',$password,$pdoOptions);
$group='aaaaaaaa-aaaa-4aaa-aaaa-aaaaaaaaaaaa';$actor='bridge-staff';
$requestConsent='cccccccc-cccc-4ccc-accc-cccccccccccc';$requestConsume='dddddddd-dddd-4ddd-addd-dddddddddddd';
$key=str_repeat('bridge-synthetic-key-',3);
$installments=getenv('UC130_OWNER_BRIDGE_INSTALLMENTS')==='1';
$expectedAmounts=$installments?['10.00','20.00']:['75.01','65.03'];
try{
    foreach($names as$name){$server->exec('DROP DATABASE IF EXISTS '.$name);$server->exec('CREATE DATABASE '.$name.' CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');}
    $i=$connect($names['intranet']);$w=$connect($names['web']);$s=$connect($names['sif']);$reader=$connect($names['sif']);
    bridgeCheck($s!==$reader,'Owner writer and commercial SIF reader use distinct PDO handles');
    // Full canonical runner and seeds, including the historical outbox and its
    // new compatibility prelude. No fixture-specific migration exclusions.
    (new MigrationRunner($ownerRoot.'/sif/database'))->migrate($s);
    $s->exec('INSERT IGNORE INTO sif_version_state(ID,ACTIVE_UUID_VERSION,LOCK_VERSION) VALUES(1,NULL,0)');
    bridgeCandidate($s,$ownerRoot.'/sif/database/schema-candidates/uc130_billing_consent_mysql8.sql');
    foreach(['uc130_commercial_groups_mysql8.sql','uc130_payment_handoff_mysql8.sql','uc130_owner_checkout_mysql8.sql']as$file)
        bridgeCandidate($i,$source.'/intranet/database/schema-candidates/'.$file);
    $i->exec('CREATE TABLE usuaris (ID INT PRIMARY KEY,USUARI VARCHAR(100),ROLS VARCHAR(100)) ENGINE=InnoDB');
    $i->exec('CREATE TABLE apartats (ID INT PRIMARY KEY,URL VARCHAR(100),ROLS_VISUALITZAR VARCHAR(100),ROLS_EDITAR VARCHAR(100)) ENGINE=InnoDB');
    $i->exec('CREATE TABLE entitats (ID INT PRIMARY KEY,CIF VARCHAR(30)) ENGINE=InnoDB');
    $i->exec("INSERT INTO entitats VALUES(1,'B12345674')");
    bridgeQuery($i,'INSERT INTO usuaris VALUES(1,?,?)',[$actor,'73|81']);
    bridgeQuery($i,'INSERT INTO apartats VALUES(1,?,?,?)',['/alumnes/pagaments/','81','81']);
    $w->exec("CREATE TABLE inscripcions (ID BIGINT PRIMARY KEY,IDPAG BIGINT,ANY INT,MES VARCHAR(2),CURS VARCHAR(20),Grup VARCHAR(20) DEFAULT 'A',DATA_BAIXA DATE NULL,ENTITAT VARCHAR(30) DEFAULT 'B12345674',NOM VARCHAR(40),COGNOMS VARCHAR(40),DNI VARCHAR(20),CORREU VARCHAR(100),ADRECA VARCHAR(100),Codi_Postal VARCHAR(10),Poblacio VARCHAR(60),FACTURA_RELACIONADA BIGINT NULL,A_PAGAR DECIMAL(12,2),PAGAMENT DECIMAL(12,2),FRACCIONAT INT,FRACCIO INT,TIPUS_DESC INT,VALID_DESC INT,TIPUS_INSC CHAR(1),`INSC CURS` CHAR(1),DATA_INSC DATE,INDEX(IDPAG)) ENGINE=InnoDB");
    $w->exec('CREATE TABLE curs (ID_CURS VARCHAR(40) PRIMARY KEY,ANY INT,MES VARCHAR(2),CURS VARCHAR(20),NOM_CURS VARCHAR(100),DATAI DATE,DATAF DATE,HORES INT,ID_PREU INT,ID_AULA INT,ESTAT VARCHAR(2)) ENGINE=InnoDB');
    $w->exec("CREATE TABLE aula (ID_AULA INT PRIMARY KEY,AULA VARCHAR(20)) ENGINE=InnoDB");$w->exec("INSERT INTO aula VALUES(1,'A'),(2,'B')");
    $w->exec('CREATE TABLE course_enrollment_pricing_snapshot (ID_INSC BIGINT PRIMARY KEY) ENGINE=InnoDB');
    $repo=new CommercialRepository($i);$lines=[];
    foreach([[410,700,7501,'80.00'],[411,701,6503,'70.00']]as[$id,$idpag,$cents,$old]){
        bridgeQuery($w,'INSERT INTO inscripcions(ID,IDPAG,ANY,MES,CURS,NOM,COGNOMS,DNI,CORREU,ADRECA,Codi_Postal,Poblacio,A_PAGAR,PAGAMENT,FRACCIONAT,FRACCIO,TIPUS_DESC,VALID_DESC,TIPUS_INSC,`INSC CURS`,DATA_INSC,FACTURA_RELACIONADA) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)',[$id,$idpag,2026,'10','C'.$id,'Client','Synthetic','12345678Z','client@example.invalid','Carrer 1','08001','Barcelona',$old,'0.00',0,0,0,0,'G','1','2026-10-01',null]);
        bridgeQuery($w,"INSERT INTO curs VALUES(?,2026,?,?,?, ?,?,10,1,1,'1')",['EDITION-'.$id,'10','C'.$id,'Synthetic course '.$id,'2026-11-01','2026-12-01']);
        $lines[]=['id_insc'=>$id,'display_name'=>'Synthetic '.$id,'candidate_cents'=>$cents,'course_edition'=>'2026/10/C'.$id.' · EDITION-'.$id,'source_reference'=>'WEB:inscripcions:'.$id.'|curs:EDITION-'.$id,'tariff_version'=>'BRIDGE-TARIFF-1','price_basis'=>'tariff','origin_idpag_reference'=>(string)$idpag];
    }
    $repo->transaction(function()use($repo,$group,$actor,$lines):void{$repo->create($group,'1','Synthetic bridge','',$actor);$repo->publish($repo->group($group,true),$lines);});
    $consents=new Uc130BillingConsentService($key);$sources=new BridgeSyntheticCompanyScope();
    $handoffs=new CommercialPaymentHandoff($i,$sources,$reader,static fn(array$scope):array=>$consents->resolveBindings($reader,$i,$scope));
    $owner=new RedsysCoursePaymentIntentService(new LegacyCourseSnapshotRepository(),new RedsysPaymentIntentService(new RedsysPaymentIntentRepository(),new UuidGenerator()),new RedsysDsOrderGenerator());
    $bridge=new CommercialOwnerCheckout($i,$w,$s,$sources,$handoffs,new Uc130CourseCheckoutConsumer($owner,$key),$consents,$key,'1',['actor'=>$actor,'authorized'=>true]);
    $billing=['name'=>'Empresa Prova SL','nif'=>'B12345674','address'=>'Carrer Major 20','cp'=>'08001','city'=>'Barcelona','province'=>'Barcelona','country'=>'ES','email'=>'prova@example.invalid'];
    $payer=['name'=>'Empresa Prova SL','document'=>'B12345674','source'=>'UNTRUSTED_BROWSER'];
    $consentInput=['group_id'=>$group,'group_version'=>1,'request_id'=>$requestConsent,'enrollment_ids'=>[410,411],'consent_confirmed'=>true,'billing'=>$billing,'payer'=>$payer];
    bridgeReject(fn()=>$handoffs->prepare($actor,$group,[410,411],[],'before-consent',1),503,'Fresh initial group cannot prepare without explicit consent');
    bridgeCheck((int)$s->query('SELECT COUNT(*) FROM redsys_payment_intent')->fetchColumn()===0,'No prior owner intent required or seeded');
    bridgeReject(fn()=>$bridge->confirmConsent($actor,array_replace($consentInput,['consent_confirmed'=>false])),422,'Explicit fiscal confirmation is required');
    $i->exec("UPDATE usuaris SET ROLS='73'");
    bridgeReject(fn()=>$bridge->confirmConsent($actor,$consentInput),403,'Current economic ACL required before consent');
    $i->exec("UPDATE usuaris SET ROLS='73|81'");
    $consent=$bridge->confirmConsent($actor,$consentInput);
    bridgeCheck($consent['payment_authorized']===false&&$consent['enrollment_ids']===[410,411],'First fiscal consent succeeds before any intent');
    bridgeCheck((int)$s->query('SELECT COUNT(*) FROM uc130_billing_consent')->fetchColumn()===1,'One immutable consent persisted');
    bridgeCheck((int)$s->query('SELECT COUNT(*) FROM redsys_payment_intent')->fetchColumn()===0,'Consent does not create payment intents');
    bridgeCheck($bridge->confirmConsent($actor,$consentInput)==$consent,'Consent request replay returns exact original evidence/time');
    $different=$consentInput;$different['billing']['address']='Different address';
    bridgeReject(fn()=>$bridge->confirmConsent($actor,$different),409,'Same consent request rejects a changed payload');
    $handoff=$handoffs->prepare($actor,$group,[410,411],[],'bridge-handoff',1);
    bridgeCheck($handoff['total_cents']===14004&&$handoff['payment_authorized']===false,'Fresh handoff freezes new prices and original selected scope');
    $consumeInput=['group_id'=>$group,'group_version'=>1,'request_id'=>$requestConsume,'handoff_id'=>$handoff['handoff_id']];
    if($installments)$consumeInput['requested_cents']=[410=>1000,411=>2000];
    $draft=$repo->transaction(fn():array=>$repo->saveDraft($group,$actor,null,['base_version'=>1,'enrollment_ids'=>[410,411],'agreements'=>[],'source_hash'=>'bridge-draft','lines'=>[]]));
    bridgeReject(fn()=>$bridge->consume($actor,$consumeInput),409,'Pending commercial draft blocks owner consumption');
    bridgeCheck($bridge->requestStatus($actor,$group,$requestConsume,'payment_consume')['state']==='REVIEW','Failed in-flight command is recoverable with the same request');
    $repo->transaction(fn()=>$repo->closeDraft($draft['draft_id'],'DISCARDED'));
    $w->exec("UPDATE inscripcions SET ENTITAT='B00000001' WHERE ID=410");
    bridgeReject(fn()=>$bridge->consume($actor,array_replace($consumeInput,['request_id'=>'11111111-1111-4111-a111-111111111111'])),409,'Changed current company assignment cannot consume frozen membership');
    $w->exec("UPDATE inscripcions SET ENTITAT='B12345674' WHERE ID=410");
    $w->exec("UPDATE curs SET ID_AULA=2 WHERE ID_CURS='EDITION-410'");
    bridgeReject(fn()=>$bridge->consume($actor,array_replace($consumeInput,['request_id'=>'22222222-2222-4222-a222-222222222222'])),409,'Changed exact aula cannot consume frozen edition');
    $w->exec("UPDATE curs SET ID_AULA=1 WHERE ID_CURS='EDITION-410'");
    $w->exec("UPDATE inscripcions SET DATA_BAIXA='2026-10-01' WHERE ID=410");
    bridgeReject(fn()=>$bridge->consume($actor,array_replace($consumeInput,['request_id'=>'33333333-3333-4333-a333-333333333333'])),409,'Withdrawn source enrollment cannot consume frozen membership');
    $w->exec('UPDATE inscripcions SET DATA_BAIXA=NULL WHERE ID=410');
    bridgeReject(fn()=>$bridge->consume($actor,array_replace($consumeInput,['request_id'=>'44444444-4444-4444-a444-444444444444','requested_cents'=>[410=>1000,411=>2000]])),409,'Native owner refuses partial amounts when original course disallows installments');
    bridgeCheck((int)$s->query('SELECT COUNT(*) FROM redsys_payment_intent')->fetchColumn()===0,'Rejected source/partial commands create no native intents');
    if($installments)$w->exec('UPDATE inscripcions SET FRACCIONAT=1');
    $result=$bridge->consume($actor,$consumeInput);
    bridgeCheck($result['state']==='OWNER_PREPARED'&&$result['owner_snapshot_consumed']===true&&$result['payment_authorized']===false,'Concrete canonical owner result is verified without authorizing payment');
    bridgeCheck(count($result['owner_intents'])===2,'One canonical intent per original enrollment');
    $rows=$s->query('SELECT * FROM redsys_payment_intent ORDER BY SOURCE_ID')->fetchAll(PDO::FETCH_ASSOC);
    bridgeCheck(count($rows)===2&&array_column($rows,'SOURCE_ID')===['410','411'],'Canonical intents preserve each original enrollment ID');
    bridgeCheck(array_map('intval',array_column($rows,'IDPAG'))===[700,701],'Canonical intents preserve each original IDPAG');
    bridgeCheck(array_column($rows,'EXPECTED_AMOUNT')===$expectedAmounts,'Canonical owner consumes the approved requested cents rather than old WEB80/70');
    bridgeCheck(array_column($result['owner_intents'],'commercial_cents')===[7501,6503],'Installment choice preserves the full approved commercial contract');
    bridgeCheck($w->query('SELECT A_PAGAR FROM inscripcions ORDER BY ID')->fetchAll(PDO::FETCH_COLUMN)===['80.00','70.00'],'Original WEB amounts are unchanged');
    foreach($rows as$row){$snapshot=json_decode($row['SNAPSHOT_JSON'],true,64,JSON_THROW_ON_ERROR);bridgeCheck($snapshot['uc130_handoff']['handoff_id']===$handoff['handoff_id'],'Owner snapshot freezes exact handoff identity');}
    bridgeCheck($bridge->consume($actor,$consumeInput)==$result&&(int)$s->query('SELECT COUNT(*) FROM redsys_payment_intent')->fetchColumn()===2,'Committed consume replay creates no duplicate intents');
    bridgeReject(fn()=>$bridge->consume($actor,array_replace($consumeInput,['handoff_id'=>'eeeeeeee-eeee-4eee-aeee-eeeeeeeeeeee'])),409,'Same consume request rejects changed handoff');
    bridgeCheck($bridge->requestStatus($actor,$group,$requestConsume,'payment_consume')['state']==='COMMITTED','Journal recovers known committed owner result');
    bridgeReject(fn()=>$bridge->requestStatus($actor,$group,$requestConsume,'payment_consent'),409,'Recovery request is bound to operation');
    bridgeCheck($bridge->requestStatus($actor,$group,'eeeeeeee-eeee-4eee-aeee-eeeeeeeeeeee','payment_consume')['state']==='NOT_FOUND','Recovery distinguishes a never-recorded request');
    $i->exec("UPDATE apartats SET ROLS_EDITAR='99'");
    bridgeReject(fn()=>$bridge->consume($actor,$consumeInput),403,'Economic ACL revocation applies even to known replay');
    bridgeReject(fn()=>$bridge->status($actor,$group),403,'Economic receipt reads recheck current ACL');
    $i->exec("UPDATE apartats SET ROLS_EDITAR='81'");
    bridgeCheck($bridge->status($actor,$group)['handoffs'][0]['state']==='OWNER_PREPARED','Fresh aggregate status verifies current owner rows');
    $bad=json_decode($rows[0]['SNAPSHOT_JSON'],true,64,JSON_THROW_ON_ERROR);$bad['payment']['total']='1.00';
    bridgeQuery($s,'UPDATE redsys_payment_intent SET SNAPSHOT_JSON=? WHERE UUID_INTENT=?',[json_encode($bad,JSON_THROW_ON_ERROR),$rows[0]['UUID_INTENT']]);
    bridgeCheck($bridge->status($actor,$group)['handoffs'][0]['state']==='REVIEW','Changed current owner snapshot loses aggregate verified state');
    bridgeQuery($s,'UPDATE redsys_payment_intent SET SNAPSHOT_JSON=? WHERE UUID_INTENT=?',[$rows[0]['SNAPSHOT_JSON'],$rows[0]['UUID_INTENT']]);
    $changedPayer=json_decode($rows[0]['SNAPSHOT_JSON'],true,64,JSON_THROW_ON_ERROR);$changedPayer['declared_payer']['name']='Changed payer';
    bridgeQuery($s,'UPDATE redsys_payment_intent SET SNAPSHOT_JSON=? WHERE UUID_INTENT=?',[json_encode($changedPayer,JSON_THROW_ON_ERROR),$rows[0]['UUID_INTENT']]);
    bridgeCheck($bridge->status($actor,$group)['handoffs'][0]['state']==='REVIEW','Changing only owner payer loses persisted snapshot proof');
    bridgeReject(fn()=>$bridge->consume($actor,$consumeInput),409,'Known consume replay rejects changed owner payer');
    bridgeQuery($s,'UPDATE redsys_payment_intent SET SNAPSHOT_JSON=? WHERE UUID_INTENT=?',[$rows[0]['SNAPSHOT_JSON'],$rows[0]['UUID_INTENT']]);
    $changedAmount=json_decode($rows[0]['SNAPSHOT_JSON'],true,64,JSON_THROW_ON_ERROR);$changedAmount['payment']['amount']='0.01';
    foreach(['IMPORT','import','import_pagament','current_amount']as$keyName)if(array_key_exists($keyName,$changedAmount['payment']))$changedAmount['payment'][$keyName]='0.01';
    $changedAmount['uc130_checkout']['requested_cents']=1;
    bridgeQuery($s,'UPDATE redsys_payment_intent SET EXPECTED_AMOUNT=0.01,SNAPSHOT_JSON=? WHERE UUID_INTENT=?',[json_encode($changedAmount,JSON_THROW_ON_ERROR),$rows[0]['UUID_INTENT']]);
    bridgeCheck($bridge->status($actor,$group)['handoffs'][0]['state']==='REVIEW','Consistent lower current intent/payment amount cannot replace the persisted requested amount');
    bridgeReject(fn()=>$bridge->consume($actor,$consumeInput),409,'Known consume replay rejects changed current requested amount');
    bridgeQuery($s,'UPDATE redsys_payment_intent SET EXPECTED_AMOUNT=?,SNAPSHOT_JSON=? WHERE UUID_INTENT=?',[$rows[0]['EXPECTED_AMOUNT'],$rows[0]['SNAPSHOT_JSON'],$rows[0]['UUID_INTENT']]);
    $i->exec('UPDATE uc130_commercial_group SET commercial_version=2');
    bridgeCheck($bridge->status($actor,$group)['handoffs'][0]['state']==='REVIEW','Frozen commercial version change loses aggregate verified state');
    bridgeReject(fn()=>$bridge->consume($actor,array_replace($consumeInput,['request_id'=>'ffffffff-ffff-4fff-afff-ffffffffffff'])),409,'Old displayed version cannot start a new owner command');
    $i->exec('UPDATE uc130_commercial_group SET commercial_version=1');
    bridgeQuery($i,"UPDATE uc130_owner_checkout_request SET state='REVIEW',result_json=NULL WHERE group_id=? AND request_id=?",[$group,$requestConsume]);
    $recovered=$bridge->consume($actor,$consumeInput);
    bridgeCheck($recovered['owner_uuids']===$result['owner_uuids']&&(int)$s->query('SELECT COUNT(*) FROM redsys_payment_intent')->fetchColumn()===2,'Unknown local outcome retries canonical persisted intent reuse');
    bridgeCheck($bridge->requestStatus($actor,$group,$requestConsume,'payment_consume')['state']==='COMMITTED','Reconciled journal returns to committed');
    $launcher=new Uc130CheckoutLaunch($key,'https://pay-test.prisma.cat');
    $withLaunch=new CommercialOwnerCheckout($i,$w,$s,$sources,$handoffs,new Uc130CourseCheckoutConsumer($owner,$key),$consents,$key,'1',['actor'=>$actor,'authorized'=>true],$launcher);
    $launched=$withLaunch->status($actor,$group)['handoffs'][0];
    $launchToken=null;
    bridgeCheck($launched['launch_review_required']===false,'Concrete launcher mints URLs through actual consent/handoff/owner context');
    foreach($launched['owner_intents']as$receipt){
        bridgeCheck(str_starts_with($receipt['launch_url'],'https://pay-test.prisma.cat/uc130-checkout.php?access='),'Launch URL stays on canonical TEST PAY route');
        parse_str((string)parse_url($receipt['launch_url'],PHP_URL_QUERY),$parameters);$token=$parameters['access'];
        $launchToken??=$token;
        $resolved=$launcher->resolve($s,$i,$token);
        bridgeCheck($resolved['intent']['UUID_INTENT']===$receipt['uuid_intent']&&(int)$resolved['intent']['SOURCE_ID']===$receipt['id_insc'],'Launch resolves only its actual original owner intent');
        bridgeCheck($resolved['intent']['EXPECTED_AMOUNT']===$expectedAmounts[$receipt['id_insc']===410?0:1],'Launch preserves current owner requested cents');
        $tampered=($token[0]==='A'?'B':'A').substr($token,1);
        bridgeReject(fn()=>$launcher->resolve($s,$i,$tampered),401,'Tampered launch capability cannot resolve');
    }
    $launchReplay=$withLaunch->consume($actor,$consumeInput);
    bridgeCheck($launchReplay['owner_uuids']===$result['owner_uuids']&&$launchReplay['request_id']===$requestConsume,'Launch replay keeps intent/request identities while refreshing capability URLs');
    bridgeCheck((int)$s->query('SELECT COUNT(*) FROM redsys_payment_intent')->fetchColumn()===2,'URL mint/resolve creates no extra intents');
    // Incident handling: preserve historical owner intents and journal,
    // without presenting a payable checkout or minting a new capability.
    bridgeQuery($i,"UPDATE uc130_payment_handoff SET state='REVIEW' WHERE group_id=? AND handoff_id=?",[$group,$handoff['handoff_id']]);
    $reviewNoLauncher=$bridge->status($actor,$group)['handoffs'][0];
    bridgeCheck($reviewNoLauncher['state']==='REVIEW'&&$reviewNoLauncher['launch_review_required']===true,
        'REVIEW is visible without a configured launcher, not falsely OWNER_PREPARED');
    $reviewWithLauncher=$withLaunch->status($actor,$group)['handoffs'][0];
    bridgeCheck($reviewWithLauncher['state']==='REVIEW'&&$reviewWithLauncher['launch_review_required']===true
        &&count($reviewWithLauncher['owner_intents'])===2
        &&array_filter($reviewWithLauncher['owner_intents'],static fn(array $item):bool=>isset($item['launch_url']))===[],
        'REVIEW preserves owner-intent evidence but returns no new launch URLs');
    $reviewJournal=$withLaunch->requestStatus($actor,$group,$requestConsume,'payment_consume');
    bridgeCheck($reviewJournal['state']==='COMMITTED'&&$reviewJournal['result']['state']==='REVIEW',
        'Historical COMMITTED checkout journal stays readable with live REVIEW state');
    bridgeCheck($withLaunch->consume($actor,$consumeInput)['state']==='REVIEW',
        'Exact checkout replay cannot silently turn a reviewed handoff payable');
    bridgeReject(fn()=>$launcher->resolve($s,$i,$launchToken),409,
        'Previously minted launch token fails closed after handoff enters REVIEW');
    bridgeCheck((int)$s->query('SELECT COUNT(*) FROM redsys_payment_intent')->fetchColumn()===2,
        'REVIEW reads and token revocation never create extra owner intents');
    // Fixture only: no automatic REVIEW -> QUEUED in production.
    bridgeQuery($i,"UPDATE uc130_payment_handoff SET state='QUEUED' WHERE group_id=? AND handoff_id=?",[$group,$handoff['handoff_id']]);

    // Cross-handoff incident: original [410,411] remains QUEUED, but a different
    // immutable subset [410] enters REVIEW. This must invalidate owner work and
    // *already minted* PAY tokens for the overlapping main handoff.
    $sourceRow=bridgeQuery($i,'SELECT * FROM uc130_payment_handoff WHERE handoff_id=?',[$handoff['handoff_id']])->fetch(PDO::FETCH_ASSOC);
    $reviewSnapshot=json_decode($sourceRow['snapshot_json'],true,64,JSON_THROW_ON_ERROR);
    $reviewSnapshot['enrollment_ids']=[410];
    $reviewSnapshot['lines']=[$reviewSnapshot['lines'][0]];
    $reviewSnapshot['total_cents']=$reviewSnapshot['lines'][0]['commercial_cents'];
    $reviewHash=CommercialValue::hash($reviewSnapshot);
    $reviewId='00000000-0000-4000-a000-000000000083';
    bridgeQuery($i,"INSERT INTO uc130_payment_handoff
        (handoff_id,group_id,commercial_version,recipient_reference,recipient_version,payload_hash,snapshot_json,state,created_by,request_id)
        VALUES (?,?,?,?,?,?,?,'REVIEW',?,?)",
        [$reviewId,$group,1,$sourceRow['recipient_reference'],$sourceRow['recipient_version'],
            $reviewHash,CommercialValue::json($reviewSnapshot),$actor,'synthetic-cross-review']);
    bridgeCheck($handoffs->status($actor,$group,$handoff['handoff_id'])['state']==='QUEUED',
        'primary handoff stays live while another overlapping snapshot enters REVIEW');
    bridgeReject(fn()=>$handoffs->export($actor,$group,$handoff['handoff_id']),409,
        'Intranet export blocks an overlapping independent REVIEW handoff');
    $i->beginTransaction();
    try {
        bridgeReject(fn()=>\Prisma\Sif\Service\Uc130CourseCheckoutContext::assertNoReviewedOverlap($i,$group,[410,411]),409,
            'SIF owner precondition blocks overlapping source handoffs in REVIEW');
        bridgeReject(fn()=>\Prisma\Sif\Service\Uc130CourseCheckoutContext::assertNoReviewedOverlap($i,$group,[410],true),409,
            'PAY shared-lock precondition blocks overlapping subset in REVIEW');
        \Prisma\Sif\Service\Uc130CourseCheckoutContext::assertNoReviewedOverlap($i,$group,[411],true);
        bridgeCheck(true,'unrelated enrollment remains outside reviewed scope');
    } finally { $i->rollBack(); }
    bridgeReject(fn()=>$launcher->resolve($s,$i,$launchToken),409,
        'existing PAY capability is revoked by a DIFFERENT overlapping REVIEW handoff');
    $crossReviewOwner=$withLaunch->status($actor,$group)['handoffs'][0];
    bridgeCheck($crossReviewOwner['state']==='REVIEW'
        &&$crossReviewOwner['launch_review_required']===true
        &&count($crossReviewOwner['owner_intents'])===2
        &&array_filter($crossReviewOwner['owner_intents'],static fn(array $line):bool=>isset($line['launch_url']))===[],
        'historical owner receipt preserves intents but overlapping REVIEW is explicit and prevents fresh links');
    bridgeCheck($withLaunch->consume($actor,$consumeInput)['state']==='REVIEW',
        'historical committed checkout replay reflects an independent reviewed handoff');
    bridgeCheck((int)$s->query('SELECT COUNT(*) FROM redsys_payment_intent')->fetchColumn()===2,
        'overlapping REVIEW prevents new bank intents');
    // Synthetic-only deletion; no production REVIEW is ever cleared here.
    bridgeQuery($i,'DELETE FROM uc130_payment_handoff WHERE handoff_id=?',[$reviewId]);
    $i->exec('DROP TABLE uc130_commercial_draft');
    bridgeReject(fn()=>$bridge->confirmConsent($actor,array_replace($consentInput,['request_id'=>'99999999-9999-4999-a999-999999999999'])),'42S02','Missing authoritative draft table cannot confirm new fiscal consent');
    bridgeCheck((int)$s->query('SELECT COUNT(*) FROM uc130_billing_consent')->fetchColumn()===1,'Failed new consent does not add fiscal metadata');
    bridgeCheck((int)$s->query('SELECT COUNT(*) FROM factura')->fetchColumn()===0&&(int)$s->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn()===0,'Preparation emits no invoice or confirmed payment');
    echo json_encode(['suite'=>'UC130 actual main owner bridge','passed'=>$checks,'installment_fixture'=>$installments,'php'=>PHP_VERSION,'mysql'=>$s->getAttribute(PDO::ATTR_SERVER_VERSION),'owner_migration_scope'=>'full MigrationRunner with every SQL file and actual seeds; no exclusions','company_scope'=>'explicit synthetic CommercialSources only','bank_email_operations'=>0],JSON_THROW_ON_ERROR)."\n";
}finally{foreach($names as$name)$server->exec('DROP DATABASE IF EXISTS '.$name);}
