<?php
declare(strict_types=1);
require __DIR__.'/../src/autoload.php';
require __DIR__.'/../../intranet/app/SifUc004DocumentClient.php';

use Prisma\Sif\Service\{InvoiceBeforePaymentHttpInputValidator,InvoiceBeforePaymentLegacyPreparationService,InvoiceBeforePaymentServerPayloadAssembler,InvoiceBeforePaymentPayloadBuilder,PayloadIdempotencyValidator,InvoiceBeforePaymentCommandService,InvoiceBeforePaymentIssueReadiness,InvoiceBeforePaymentConfirmedRecovery};
use Prisma\Sif\Repository\{InvoiceBeforePaymentSelectionRepository,InvoiceBeforePaymentBillingPartyRepository,InvoiceBeforePaymentCoverageRepository};

function check(bool $ok,string $label): void {if(!$ok)throw new RuntimeException($label);echo "PASS $label\n";}
function reject(callable $fn,int $code,string $label): void {
    try{$fn();}catch(Throwable $e){check($e->getCode()===$code,$label);return;}
    throw new RuntimeException('Expected rejection: '.$label);
}
// Isolated SQLite fixtures only; no real flag, fiscal sequence, SMTP or AEAT.
$web=new PDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$intra=new PDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$db=new PDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$db->sqliteCreateFunction('UTC_TIMESTAMP',static fn()=> '2026-12-27 00:00:00',0);
$db->sqliteCreateFunction('JSON_UNQUOTE',static fn($v)=>$v,1);
$web->exec('CREATE TABLE inscripcions(ID INTEGER,IDPAG INTEGER,"ANY" INTEGER,MES INTEGER,CURS TEXT,NOM TEXT,COGNOMS TEXT,DNI TEXT,CORREU TEXT,A_PAGAR TEXT,PAGAMENT TEXT,FACTURA_RELACIONADA TEXT,"INSC CURS" TEXT,TIPUS_INSC TEXT,TIPUS_DESC INTEGER,VALID_DESC INTEGER,USOC_PAYMENT_MODEL TEXT,DATA_BAIXA TEXT)');
$web->exec("INSERT INTO inscripcions VALUES(11,101,2027,1,'TEL','Anna','Garcia','A','a@example.test','80.00','0.00',NULL,'0','I',0,1,NULL,NULL),(22,102,2027,1,'TEL','Pol','Fernandez','B','b@example.test','70.00','0.00',NULL,'0','I',0,1,NULL,NULL)");
$web->exec('CREATE TABLE curs("ANY" INTEGER,MES INTEGER,CURS TEXT,NOM_CURS TEXT,HORES TEXT,DATAI TEXT,DATAF TEXT)');
$web->exec("INSERT INTO curs VALUES(2027,1,'TEL','Curs de prova','100','2027-01-01','2027-02-01')");
$intra->exec('CREATE TABLE entitats(ID INTEGER,CIF TEXT,RAO TEXT,ADRECA TEXT,CP TEXT,POBLACIO TEXT,ID_RESP INTEGER)');
$intra->exec("INSERT INTO entitats VALUES(7,'12345678Z','Entitat de prova','Carrer','17001','Girona',9)");
$intra->exec('CREATE TABLE entitats_resp(ID_RESP INTEGER,NOM TEXT,COGNOMS TEXT,CORREU TEXT,DATAI TEXT,DATAF TEXT)');
$intra->exec("INSERT INTO entitats_resp VALUES(9,'Responsable','Habitual','original@example.test','2000-01-01',NULL)");
$db->exec('CREATE TABLE invoice_before_payment_coverage(SOURCE_TYPE TEXT,SOURCE_ID INTEGER,UUID_FACTURA TEXT,IDEMPOTENCY_KEY TEXT)');
$db->exec('CREATE TABLE factura(UUID_FACTURA TEXT,NUM_VISIBLE TEXT,IDEMPOTENCY_KEY TEXT,IDEMPOTENCY_PAYLOAD_HASH TEXT,TIPUS_FACTURA TEXT,TIPUS_SERIE TEXT,EMESA_ABANS_COBRAMENT INTEGER,E_FACT INTEGER,ESTAT_FACTURA TEXT,ESTAT_COBRAMENT TEXT,CREATED_BY TEXT)');
$db->exec('CREATE TABLE fact_rels(SOURCE_TYPE TEXT,SOURCE_ID TEXT,UUID_FACTURA TEXT,RELATION_TYPE TEXT)');
$db->exec('CREATE TABLE redsys_payment_intent(UUID_INTENT TEXT,DS_ORDER TEXT,SOURCE_ID TEXT,EXPIRES_AT TEXT,SOURCE_TYPE TEXT,CREATED_AT TEXT)');
$db->exec('CREATE TABLE redsys_notifications(ID INTEGER,DS_ORDER TEXT,STATUS TEXT)');
$db->exec('CREATE TABLE commercial_operation(UUID_OPERATION TEXT,SOURCE_TYPE TEXT,SOURCE_ID TEXT,PRICE_SNAPSHOT_JSON TEXT)');
$db->exec('CREATE TABLE discount_validation(UUID_OPERATION TEXT,DISCOUNT_TYPE TEXT,STATUS TEXT)');
$db->exec('CREATE TABLE factura_registres(UUID_FACTURA TEXT,TIPUS_REGISTRE TEXT)');
$db->exec('CREATE TABLE billing_profile_history(SUBJECT_TYPE TEXT,SUBJECT_ID TEXT,VERSION_NO INTEGER,SNAPSHOT_HASH TEXT,BILLING_SNAPSHOT_JSON TEXT,ACTOR_ID TEXT)');
$db->exec('CREATE TABLE sif_audit_event(RESOURCE_TYPE TEXT,RESOURCE_ID TEXT,ACTION TEXT,RESULT TEXT,ACTOR_ID TEXT,AFTER_HASH TEXT,CHANGESET_JSON TEXT,SOURCE_CHANNEL TEXT,SOURCE_ENVIRONMENT TEXT)');
putenv('SIF_ENV=test');
foreach(['SIF_ISSUER_ADDRESS'=>'Fixture street','SIF_ISSUER_POSTAL_CODE'=>'17001','SIF_ISSUER_CITY'=>'Fixture city','SIF_ISSUER_COUNTRY'=>'ES','SIF_ISSUER_NIF'=>'G00000000','SIF_ISSUER_NAME'=>'Fixture issuer'] as $name=>$value)putenv("$name=$value");
$wire=['contract_version'=>'UC004-V6','action'=>'preview','inscription_ids'=>[22,11],'entity_id'=>7,'e_fact'=>0,
    'billing_country'=>'ES','billing_id_type'=>'NIF','billing_province'=>'Girona','mail_review'=>true,
    'additional_detail'=>'Referència pròpia','observations'=>'Factura abans de realitzar pagament',
    'responsible_contact'=>['email'=>'nou@example.test','surname'=>'Garcia','name'=>'Anna']];
$v=InvoiceBeforePaymentHttpInputValidator::normalize($wire);
$context=$v['context']+['created_by'=>'operator','actor_role'=>'SECRETARIA','request_id'=>'test-request'];
$preparation=new InvoiceBeforePaymentLegacyPreparationService(new InvoiceBeforePaymentSelectionRepository(),new InvoiceBeforePaymentBillingPartyRepository(),new InvoiceBeforePaymentServerPayloadAssembler(),new InvoiceBeforePaymentPayloadBuilder(),new PayloadIdempotencyValidator());
$commands=new InvoiceBeforePaymentCommandService($web,$intra,$preparation,null,$db,new InvoiceBeforePaymentCoverageRepository(),new InvoiceBeforePaymentIssueReadiness('fixture-v1'));
$preview=$commands->preview([11,22],7,'operator',$context);
check($preview['ok'] && $preview['issuance_ready'] && $preview['issuance_error']===null,'valid draft matches central issuance validations');
check(!$db->inTransaction() && (int)$db->query('SELECT COUNT(*) FROM factura')->fetchColumn()===0,'preflight leaves no fiscal writes or transaction');
$multiWire=array_replace($wire,['contract_version'=>'UC004-V7','multiline'=>['course_discount'=>'20.00','free_lines'=>[
    ['concept'=>'Material','detail'=>'Quadern','amount'=>'50.00','discount'=>'10.00','tax'=>'IVA_21'],
]]]);
$multiContext=InvoiceBeforePaymentHttpInputValidator::normalize($multiWire)['context']+['created_by'=>'operator','actor_role'=>'SECRETARIA','request_id'=>'test-multiline'];
$multi=$commands->preview([11,22],7,'operator',$multiContext);
check($multi['ok'] && !$multi['issuance_ready'] && $multi['issuance_error']['code']==='UC004_ISSUE_MULTILINE_SETTLEMENT_BLOCKED','multiline fiscal validation passes, economic guard remains explicit');
check($multi['totals']['total']==='178.40' && count($multi['lines'])===2 && $multi['context']['multiline_ownership']['course_total']==='130.00','real preparation reads source and calculates separate entity balance');
check($multi['economic_draft']['schema']==='UC004_MULTILINE_ECONOMIC_V1'
    && $multi['economic_draft']['targets']['E:2']['entity_id']===7
    && $multi['economic_draft']['targets']['E:2']['total']===4840
    && array_sum(array_column($multi['economic_draft']['targets'],'total'))===17840,
    'real preview derives exact separate economic targets from trusted draft');
check($preview['economic_draft']===null,'V5/V6 preview contract has no new economic owner');

$changedMulti=$multiContext;$changedMulti['multiline']['course_discount']='19.00';
check($commands->preview([11,22],7,'operator',$changedMulti)['fingerprint']!==$multi['fingerprint'],'editing discount invalidates actual fiscal fingerprint');
reject(fn()=>$commands->confirm([11,22],7,'operator',$multi['fingerprint'],$multiContext+['confirmed_fiscal_snapshot'=>true]),503,'confirmation without configured fiscal issuer fails closed as unavailable');
reject(fn()=>\Prisma\Sif\Service\Uc004MultilineModel::assertIssueSupported($multi['payload']),409,'multiline payload without qualified initial owner fails closed');
check(!$db->inTransaction() && (int)$db->query('SELECT COUNT(*) FROM factura')->fetchColumn()===0,'multiline preview and refused confirm leave no fiscal writes');

putenv('SIF_ISSUER_ADDRESS');
$blocked=$commands->preview([11,22],7,'operator',$context);
check($blocked['ok']&&!$blocked['issuance_ready']&&$blocked['issuance_error']['setting']==='SIF_ISSUER_ADDRESS','missing issuer setting preserves draft and explains block');
putenv('SIF_ISSUER_ADDRESS=Fixture street');
putenv('SIF_AEAT_SYSTEM_ID=TOOLONG');
check($commands->preview([11,22],7,'operator',$context)['issuance_error']['code']==='UC004_ISSUE_ISSUER_IDENTITY_BLOCKED','invalid mapper identity is caught before issuance');
putenv('SIF_AEAT_SYSTEM_ID');
$intra->exec("UPDATE entitats SET RAO='".str_repeat('a',121)."'");
check($commands->preview([11,22],7,'operator',$context)['issuance_error']['code']==='UC004_ISSUE_PAYLOAD_BLOCKED','central 120-character recipient limit checked at preview');
$intra->exec("UPDATE entitats SET RAO='Entitat de prova'");
$db->exec("INSERT INTO redsys_payment_intent VALUES('intent','order','11',NULL,'CURS','2026-12-27')");
check($commands->preview([11,22],7,'operator',$context)['issuance_error']['code']==='UC004_ISSUE_REDSYS_INTENT_BLOCKED','pending Redsys conflict exposed before confirmation');
$db->exec('DELETE FROM redsys_payment_intent');
$db->prepare('INSERT INTO commercial_operation VALUES(?,?,?,?)')->execute(['operation','INSCRIPCIO','11',json_encode(['schema'=>'UC020B_WEB_PENDING_V1'])]);
check($commands->preview([11,22],7,'operator',$context)['issuance_error']['code']==='UC004_ISSUE_DISCOUNT_REVIEW_BLOCKED','documentary discount fence checked without mutation locks');
$db->exec('DELETE FROM commercial_operation');
$db->exec('DROP TABLE redsys_notifications');
check($commands->preview([11,22],7,'operator',$context)['issuance_error']['code']==='UC004_ISSUE_REDSYS_INTENT_UNAVAILABLE','unavailable read is never treated as no conflict');
$db->exec('CREATE TABLE redsys_notifications(ID INTEGER,DS_ORDER TEXT,STATUS TEXT)');
$badGenerator=new InvoiceBeforePaymentIssueReadiness('');
check($badGenerator->check($db,['payload'=>$preview['payload'],'fingerprint'=>$preview['fingerprint']],$context)['code']==='UC004_ISSUE_DOCUMENT_CONFIG_UNAVAILABLE','bad PDF outbox configuration blocks confirm not preview');
$confirm=$wire;$confirm['action']='confirm';$confirm['expected_fingerprint']=$preview['fingerprint'];$confirm['confirmed_fiscal_snapshot']=true;
$confirm['delivery']=['destination'=>'NONE','fingerprint'=>hash('sha256','UC004_NO_MAIL|'.$preview['fingerprint'])];
$cv=InvoiceBeforePaymentHttpInputValidator::normalize($confirm);
$recovery=new InvoiceBeforePaymentConfirmedRecovery();
check($recovery->find($db,$cv,'operator')===null,'absent invoice does not produce fake recovery');
// Seed actual-shaped committed evidence only in the isolated test database.
$uuid='11111111-1111-4111-8111-111111111111';$f=$preview['fingerprint'];$key=$preview['payload']['idempotency_key'];
$db->prepare('INSERT INTO factura VALUES(?,?,?,?,?,?,?,?,?,?,?)')->execute([$uuid,'A2026/1',$key,$f,'F1','A',1,0,'ISSUED','PENDING','operator']);
$db->prepare('INSERT INTO billing_profile_history VALUES(?,?,?,?,?,?)')->execute(['FACTURA',$uuid,1,$f,json_encode($preview['payload'],JSON_THROW_ON_ERROR),'operator']);
$db->prepare('INSERT INTO factura_registres VALUES(?,?)')->execute([$uuid,'ALTA']);
foreach([11,22] as $id)$db->prepare('INSERT INTO fact_rels VALUES(?,?,?,?)')->execute(['INSCRIPCIO',(string)$id,$uuid,'ORIGIN']);
$db->prepare('INSERT INTO sif_audit_event VALUES(?,?,?,?,?,?,?,?,?)')->execute(['FACTURA',$uuid,'CONFIRM_FISCAL_SNAPSHOT','SUCCEEDED','operator',$f,null,'INTRANET','TEST']);
$db->prepare('INSERT INTO sif_audit_event VALUES(?,?,?,?,?,?,?,?,?)')->execute(['FACTURA',$uuid,'UC004_DIRECT_MAIL_DECISION','SUCCEEDED','operator',null,json_encode(['mode'=>'UC004_DIRECT','destination'=>'NONE','choice'=>$confirm['delivery']],JSON_THROW_ON_ERROR),'INTRANET','TEST']);
check($commands->preview([11,22],7,'operator',$context)['issuance_error']['code']==='UC004_ISSUE_EXISTING_INVOICE_BLOCKED','existing fiscal relation is detected independently of claims');
$web->exec("UPDATE inscripcions SET FACTURA_RELACIONADA='legacy-projected'");
$intra->exec("UPDATE entitats_resp SET CORREU='changed@example.test'");
$recovered=$recovery->find($db,$cv,'operator');
check($recovered['idempotency_reused']&&$recovered['uuid_factura']===$uuid&&$recovered['billing']['email']==='nou@example.test'&&$recovered['mail_delivery']['status']==='NOT_REQUESTED','exact retry recovers immutable invoice after legacy projection and master contact changes');
check((int)$db->query('SELECT COUNT(*) FROM factura')->fetchColumn()===1&&(int)$db->query('SELECT COUNT(*) FROM sif_audit_event')->fetchColumn()===2,'recovery does not write or duplicate invoice or audit');
reject(fn()=>$recovery->find($db,$cv,'other-operator'),409,'another operator cannot claim previous acceptance');
$changed=$cv;$changed['context']['responsible_contact']['email']='different@example.test';
reject(fn()=>$recovery->find($db,$changed,'operator'),409,'changed contact with old hash cannot recover');
$changed=$cv;$changed['context']['delivery']['fingerprint']=str_repeat('c',64);
reject(fn()=>$recovery->find($db,$changed,'operator'),409,'different delivery decision cannot recover');
$changed=$cv;$changed['expected_fingerprint']=str_repeat('b',64);
reject(fn()=>$recovery->find($db,$changed,'operator'),409,'different digest cannot recover');
$db->exec("DELETE FROM factura_registres");
reject(fn()=>$recovery->find($db,$cv,'operator'),409,'missing ALTA is not proof of issuance');

foreach(['SIF_INTERNAL_UC004_URL','SIF_INTERNAL_UC004_SIGNED_PATH','SIF_INTERNAL_UC004_DOCUMENT_API_URL','SIF_INTERNAL_UC004_DOCUMENT_SIGNED_PATH'] as $k) putenv($k);
check(SifUc004DocumentClient::resolveDevEndpoint()===['https://pay-dev.prisma.cat/api/factures/before-payment-document.php','/api/factures/before-payment-document.php'],'canonical DEV document endpoint works without duplicate URL secrets');
putenv('SIF_INTERNAL_UC004_URL=https://pay.prisma.cat/api/factures/before-payment.php');
reject(fn()=>SifUc004DocumentClient::resolveDevEndpoint(),503,'document resolver rejects production source');
putenv('SIF_INTERNAL_UC004_URL');putenv('SIF_INTERNAL_UC004_DOCUMENT_API_URL=https://pay-pre.prisma.cat/api/factures/before-payment-document.php');
reject(fn()=>SifUc004DocumentClient::resolveDevEndpoint(),503,'document resolver rejects PRE override');
putenv('SIF_INTERNAL_UC004_DOCUMENT_API_URL');putenv('SIF_INTERNAL_UC004_DOCUMENT_SIGNED_PATH=/api/factures/other.php');
reject(fn()=>SifUc004DocumentClient::resolveDevEndpoint(),503,'document resolver rejects wrong HMAC path');

