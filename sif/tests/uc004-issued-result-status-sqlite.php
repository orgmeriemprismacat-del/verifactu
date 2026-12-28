<?php
declare(strict_types=1);
require dirname(__DIR__).'/src/autoload.php';
use Prisma\Sif\Service\Uc004IssuedResultStatus;
use Prisma\Sif\Service\ManualWorkspaceInvoiceMail;
putenv('SIF_ENV=development');
$db=new PDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$db->exec('CREATE TABLE sif_audit_event (RESOURCE_TYPE TEXT,RESOURCE_ID TEXT,ACTION TEXT,RESULT TEXT,SOURCE_CHANNEL TEXT,SOURCE_ENVIRONMENT TEXT,CHANGESET_JSON TEXT);
CREATE TABLE invoice_payment_link (UUID_FACTURA TEXT,STATE TEXT,EXPIRES_AT TEXT);
CREATE TABLE notification_outbox (UUID_NOTIFICATION TEXT, IDEMPOTENCY_KEY TEXT,TEMPLATE_CODE TEXT,TEMPLATE_VERSION TEXT,RECIPIENT_TYPE TEXT,RECIPIENT_HASH TEXT,PAYLOAD_JSON TEXT,UUID_FACTURA TEXT,UUID_PAYMENT TEXT,STATUS TEXT,CORRELATION_ID TEXT,CANCEL_REASON TEXT)');
$uuid='11111111-1111-4111-8111-111111111111';
$invoice=['UUID_FACTURA'=>$uuid,'ESTAT_FACTURA'=>'ISSUED','ESTAT_COBRAMENT'=>'PENDING','ESTAT_AEAT'=>'PENDING','TOTAL'=>'171.00'];
$service=new Uc004IssuedResultStatus();
$checks=0;
function check(bool $ok,string $label):void {global $checks;if(!$ok)throw new RuntimeException($label);++$checks;echo "PASS $label\n";}
function readStatus():array {global $db,$service,$invoice;$db->exec('PRAGMA query_only=ON');try{return $service->read($db,$invoice);}finally{$db->exec('PRAGMA query_only=OFF');}}
function decision(array $value):void {global $db,$uuid;$db->exec('DELETE FROM sif_audit_event');$db->prepare("INSERT INTO sif_audit_event VALUES('FACTURA',?,'UC004_DIRECT_MAIL_DECISION','SUCCEEDED','INTRANET','DEVELOPMENT',?)")->execute([$uuid,json_encode($value)]);}
$r=readStatus();
check($r['total']==='171.00'&&$r['payment_status']==='PENDING'&&$r['aeat_transmission_enabled']===false,'committed invoice facts, no invented mail or link');
check($r['mail_delivery']['status']==='REVIEW_REQUIRED'&&$r['invoice_payment_link']['state']==='NOT_CREATED','absent proof not sent or published');
decision(['mode'=>'UC004_DIRECT','destination'=>'NONE','choice'=>['destination'=>'NONE'],'primary'=>null,'copy'=>null]);
check(readStatus()['mail_delivery']===['status'=>'NOT_REQUESTED','destination'=>'NONE'],'explicit no mail');
decision(['mode'=>'UC004_DIRECT','destination'=>'CONTACT','choice'=>['destination'=>'CONTACT'],'primary'=>'p','copy'=>'c']);
$q=$db->prepare("INSERT INTO notification_outbox VALUES(?,?,?,'v8',NULL,NULL,'{}',?,NULL,?,NULL,NULL)");
$q->execute(['p','MANUAL_LINKED_MAIL|'.$uuid.'|PRIMARY',ManualWorkspaceInvoiceMail::DIRECT_PRIMARY,$uuid,'SENT']);
$q->execute(['c','MANUAL_LINKED_MAIL|'.$uuid.'|COPY',ManualWorkspaceInvoiceMail::DIRECT_COPY,$uuid,'PENDING']);
$r=readStatus();
check($r['mail_delivery']['primary_status']==='SENT'&&$r['mail_delivery']['copy_status']==='PENDING','separate real outbox states');
$db->exec("UPDATE notification_outbox SET STATUS='FAILED' WHERE UUID_NOTIFICATION='c'");
check(readStatus()['mail_delivery']['copy_status']==='FAILED','archive failure not success');
$db->exec("UPDATE notification_outbox SET UUID_FACTURA='other' WHERE UUID_NOTIFICATION='c'");
check(readStatus()['mail_delivery']['copy_status']==='REVIEW_REQUIRED','wrong invoice cannot accredit mail');
$db->prepare("INSERT INTO invoice_payment_link VALUES(?,'ACTIVE','2099-01-01 00:00:00')")->execute([$uuid]);
$r=readStatus();
check($r['invoice_payment_link']===['state'=>'ACTIVE'],'published link without bearer');
$db->exec("UPDATE invoice_payment_link SET EXPIRES_AT='2000-01-01 00:00:00'");
check(readStatus()['invoice_payment_link']['state']==='EXPIRED','expired link not active');
$invoice['ESTAT_COBRAMENT']='PARTIAL';
check(readStatus()['payment_status']==='PARTIAL','current collection status read without payment mutation');
$db->exec('DROP TABLE invoice_payment_link');
$r=readStatus();
check($r['invoice_payment_link']['state']==='REVIEW_REQUIRED'&&$r['payment_status']==='PARTIAL','link error does not hide invoice or mail');
echo "$checks checks passed\n";
