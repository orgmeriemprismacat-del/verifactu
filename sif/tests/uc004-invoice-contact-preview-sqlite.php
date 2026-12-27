<?php
declare(strict_types=1);
require __DIR__.'/../src/autoload.php';
require __DIR__.'/../../intranet/app/SifUc004IssueRequestValidator.php';
require __DIR__.'/../../intranet/app/SifInternalApiClient.php';
use Prisma\Sif\Service\{InvoiceBeforePaymentHttpInputValidator,InvoiceBeforePaymentLegacyPreparationService,InvoiceBeforePaymentServerPayloadAssembler,InvoiceBeforePaymentPayloadBuilder,PayloadIdempotencyValidator,InvoiceBeforePaymentCommandService,InvoiceBeforePaymentFiscalConfirmation};
use Prisma\Sif\Repository\{InvoiceBeforePaymentSelectionRepository,InvoiceBeforePaymentBillingPartyRepository,InvoiceBeforePaymentCoverageRepository};
use Prisma\Sif\Exception\SifException;
function check(bool $ok,string $label): void {if(!$ok)throw new RuntimeException($label);echo "PASS $label\n";}
function reject(callable $fn,int $code,string $label): void {
    try{$fn();}catch(Throwable $e){check($e->getCode()===$code,$label);return;}
    throw new RuntimeException('Expected rejection: '.$label);
}
$wire=['contract_version'=>'UC004-V6','action'=>'preview','inscription_ids'=>[11,22],'entity_id'=>7,
    'e_fact'=>0,'billing_country'=>'ES','billing_id_type'=>'NIF','billing_province'=>'Girona','mail_review'=>true,
    'additional_detail'=>'Referència pròpia','observations'=>'Factura abans de realitzar pagament',
    'responsible_contact'=>['email'=>'nou@example.test','surname'=>'Garcia','name'=>' Anna ']];
$proxy=SifUc004IssueRequestValidator::normalize($wire);
$validated=InvoiceBeforePaymentHttpInputValidator::normalize($wire);
$context=$validated['context']+['created_by'=>'operator','actor_role'=>'SECRETARIA'];
check($proxy['responsible_contact']===$context['responsible_contact'] && $context['responsible_contact']['name']==='Anna','proxy and PAY normalize same contact');
$old=$wire; $old['contract_version']='UC004-V5';
reject(fn()=>InvoiceBeforePaymentHttpInputValidator::normalize($old),422,'V5 cannot discard new contact');
unset($old['responsible_contact']);
check(!isset(InvoiceBeforePaymentHttpInputValidator::normalize($old)['context']['responsible_contact']),'V5 unaffected');
$bad=$wire;$bad['responsible_contact']['email']="bad\r\n@example.test";
reject(fn()=>SifUc004IssueRequestValidator::normalize($bad),422,'proxy rejects control characters');
reject(fn()=>InvoiceBeforePaymentHttpInputValidator::normalize($bad),422,'PAY rejects control characters');
$bad=$wire;$bad['responsible_contact']['email']='notmail';
reject(fn()=>InvoiceBeforePaymentHttpInputValidator::normalize($bad),422,'invalid delivery address rejected');
$bad=$wire;$bad['responsible_contact']['entity_id']=7;
reject(fn()=>InvoiceBeforePaymentHttpInputValidator::normalize($bad),422,'no unexpected contact identity');
$web=new PDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$intra=new PDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$sif=new PDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$web->exec('CREATE TABLE inscripcions(ID INTEGER,IDPAG INTEGER,"ANY" INTEGER,MES INTEGER,CURS TEXT,NOM TEXT,COGNOMS TEXT,DNI TEXT,CORREU TEXT,A_PAGAR TEXT,PAGAMENT TEXT,FACTURA_RELACIONADA TEXT,"INSC CURS" TEXT)');
$web->exec("INSERT INTO inscripcions VALUES(11,101,2027,1,'TEL','Anna','Garcia','A','a@example.test','80.00','0.00',NULL,'0'),(22,102,2027,1,'TEL','Pol','Fernandez','B','b@example.test','70.00','0.00',NULL,'0')");
$web->exec('CREATE TABLE curs("ANY" INTEGER,MES INTEGER,CURS TEXT,NOM_CURS TEXT,HORES TEXT,DATAI TEXT,DATAF TEXT)');
$web->exec("INSERT INTO curs VALUES(2027,1,'TEL','Curs de prova','100','2027-01-01','2027-02-01')");
$intra->exec('CREATE TABLE entitats(ID INTEGER,CIF TEXT,RAO TEXT,ADRECA TEXT,CP TEXT,POBLACIO TEXT,ID_RESP INTEGER)');
$intra->exec("INSERT INTO entitats VALUES(7,'12345678Z','Entitat de prova','Carrer','17001','Girona',9)");
$intra->exec('CREATE TABLE entitats_resp(ID_RESP INTEGER,NOM TEXT,COGNOMS TEXT,CORREU TEXT,DATAI TEXT,DATAF TEXT)');
$intra->exec("INSERT INTO entitats_resp VALUES(9,'Responsable','Habitual','original@example.test','2000-01-01',NULL)");
$sif->exec('CREATE TABLE invoice_before_payment_coverage(SOURCE_TYPE TEXT,SOURCE_ID INTEGER,UUID_FACTURA TEXT,IDEMPOTENCY_KEY TEXT)');
$preparation=new InvoiceBeforePaymentLegacyPreparationService(new InvoiceBeforePaymentSelectionRepository(),new InvoiceBeforePaymentBillingPartyRepository(),new InvoiceBeforePaymentServerPayloadAssembler(),new InvoiceBeforePaymentPayloadBuilder(),new PayloadIdempotencyValidator());
$commands=new InvoiceBeforePaymentCommandService($web,$intra,$preparation,null,$sif,new InvoiceBeforePaymentCoverageRepository());
$preview=$commands->preview([11,22],7,'operator',$context);
check($preview['ok'] && $preview['billing']['email']==='nou@example.test' && $preview['billing']['responsible']===$context['responsible_contact'],'preview without fiscal issuer or PDF generator');
check($preview['mail_previews']['CONTACT']['to']==='nou@example.test','mail draft uses the invoice-only address');
check($preview['billing']['nif']==='12345678Z' && $preview['billing']['name']==='Entitat de prova','fiscal entity unchanged');
check($preview['context']['responsible_contact_source']==='OPERATOR_DECLARED' && $preview['payload']['billing']['email']==='nou@example.test','contact is frozen in signed payload');
check(count($preview['lines'])===1 && $preview['totals']['total']==='150.00' && count($preview['payload']['relations'])===2,'grouped fiscal line and individual relations preserved');
check($intra->query('SELECT CORREU FROM entitats_resp')->fetchColumn()==='original@example.test','master contact is not modified');
$other=$context;$other['responsible_contact']['email']='altre@example.test';
$next=$commands->preview([11,22],7,'operator',$other);
check($next['fingerprint']!==$preview['fingerprint'] && $next['payload']['idempotency_key']===$preview['payload']['idempotency_key'],'change invalidates approval not invoice identity');
reject(fn()=>$commands->confirm([11,22],7,'operator',$preview['fingerprint'],$other+['confirmed_fiscal_snapshot'=>true]),409,'cannot confirm changed contact with stale fingerprint');
$noOverride=$context;unset($noOverride['responsible_contact']);
check($commands->preview([11,22],7,'operator',$noOverride)['billing']['email']==='original@example.test','without override uses master contact');
$sif->exec("INSERT INTO invoice_before_payment_coverage VALUES('INSCRIPCIO',11,'already-issued','key')");
reject(fn()=>$commands->preview([11,22],7,'operator',$context),409,'existing coverage still blocks');
$sif->exec('DROP TABLE invoice_before_payment_coverage');
reject(fn()=>$commands->preview([11,22],7,'operator',$context),503,'unknown coverage never treated as empty');
putenv('SIF_ENV=development');putenv('SIF_INTERNAL_API_KEY_ID=test');putenv('SIF_INTERNAL_API_SECRET=fixture-only');
putenv('SIF_INTERNAL_UC004_URL');putenv('SIF_INTERNAL_UC004_SIGNED_PATH');
putenv('SIF_COURSE_CHANGE_API_URL=http://ignored.invalid');
$client=SifInternalApiClient::forUc004();
$r=new ReflectionMethod($client,'uc004FiscalContext');
$ctx=['e_fact'=>0,'mail_review'=>true,'additional_detail'=>'','billing_country'=>'ES','responsible_contact'=>$proxy['responsible_contact']];
check($r->invoke($client,$ctx,false)['responsible_contact']===$proxy['responsible_contact'],'dedicated signer retains contact without unrelated transport');
$scope=new ReflectionMethod($client,'assertScopedRequest');
reject(fn()=>$scope->invoke($client,'https://pay-dev.prisma.cat/api/payments/register.php','/api/payments/register.php',['action'=>'preview']),403,'scoped signer refuses unrelated write');
putenv('SIF_INTERNAL_UC004_URL=https://pay.prisma.cat/api/factures/before-payment.php');
reject(fn()=>SifInternalApiClient::forUc004(),503,'no production fallback');
