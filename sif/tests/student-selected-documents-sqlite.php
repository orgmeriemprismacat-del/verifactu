<?php
declare(strict_types=1);
if (PHP_SAPI!=='cli') exit(2);
require dirname(__DIR__).'/src/autoload.php';
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\InvoiceReadRepository;
use Prisma\Sif\Repository\PaymentActionEventRepository;
use Prisma\Sif\Repository\SifAuditEventRepository;
use Prisma\Sif\Repository\StudentEconomicReadRepository;
use Prisma\Sif\Service\InternalStudentEconomicScopeResolver;
use Prisma\Sif\Service\InvoiceQueryService;
use Prisma\Sif\Service\ResolvedInvoiceVisibilityPolicy;
use Prisma\Sif\Service\StudentEconomicReadGateway;
use Prisma\Sif\Service\StudentEconomicReadService;
function check(bool $valid):void { if (!$valid) throw new RuntimeException('Unexpected selected document result'); }
function forbidden(callable $fn):void {try {$fn();} catch (SifException $e) {check($e->getCode()===403);return;} throw new RuntimeException('Unauthorized selected documents');}
$web=new PDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$sif=new PDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
// Deliberately omit the person profile fields, payments, credits, fiscal jobs,
// and reconciliation tables: the selected document read must not touch them.
$web->exec("CREATE TABLE inscripcions(ID INTEGER,DNI TEXT); INSERT INTO inscripcions VALUES(42,'TEST'),(43,'TEST')");
$sif->exec("CREATE TABLE factura(UUID_FACTURA TEXT,NUM_VISIBLE TEXT,DATA_EMISSIO TEXT,ESTAT_FACTURA TEXT,ESTAT_COBRAMENT TEXT,TIPUS_FACTURA TEXT,TIPUS_SERIE TEXT,ESTAT_AEAT TEXT,SOURCE_CHANNEL TEXT);
CREATE TABLE factura_linia(ID INTEGER,UUID_FACTURA TEXT,SOURCE_TYPE TEXT,SOURCE_ID TEXT,ORDRE INTEGER);
CREATE TABLE fact_rels(ID INTEGER,UUID_FACTURA TEXT,FACTURA_RELACIONADA TEXT,SOURCE_TYPE TEXT,SOURCE_ID TEXT,RELATION_TYPE TEXT,ID_FACTURA_LINIA INTEGER,IDPAG INTEGER,DS_ORDER TEXT,VISIBLE_ALUMNE INTEGER,CREATED_AT TEXT);
CREATE TABLE factura_rectificacio(UUID_FACTURA_RECTIFICATIVA TEXT,UUID_FACTURA_RECTIFICADA TEXT);
CREATE TABLE factura_documents(ID INTEGER,UUID_FACTURA TEXT,TIPUS TEXT,ESTAT TEXT,CREATED_AT TEXT);
CREATE TABLE sif_audit_event(UUID_EVENT TEXT,REQUEST_ID TEXT,CORRELATION_ID TEXT,CAUSATION_ID TEXT,ACTION TEXT,RESULT TEXT,RESOURCE_TYPE TEXT,RESOURCE_ID TEXT,SOURCE_ENVIRONMENT TEXT,SOURCE_CHANNEL TEXT,ACTOR_TYPE TEXT,ACTOR_ID TEXT,ACTOR_ROLE TEXT,REASON_CODE TEXT,BEFORE_HASH TEXT,AFTER_HASH TEXT,CHANGESET_JSON TEXT,ERROR_CODE TEXT,OCCURRED_AT TEXT)");
$a='aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa';$b='bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb';$r='cccccccc-cccc-4ccc-8ccc-cccccccccccc';
foreach ([$a=>'F', $b=>'F', $r=>'R'] as $uuid=>$type) {
    $q=$sif->prepare("INSERT INTO factura VALUES(?,?,'2026-12-01','ISSUED','PAID',?,?,'NO_VERIFACTU','WEB')");
    $q->execute([$uuid,substr($uuid,0,8),$type,$type]);
}
$sif->exec("INSERT INTO factura_linia VALUES(1,'$a','INSCRIPCIO','42',1),(2,'$b','INSCRIPCIO','43',1);
INSERT INTO fact_rels VALUES(1,'$a',NULL,'INSCRIPCIO','42','ORIGIN',1,10,NULL,1,NULL),(2,'$b',NULL,'INSCRIPCIO','43','ORIGIN',2,11,NULL,1,NULL);
INSERT INTO factura_rectificacio VALUES('$r','$a');
INSERT INTO factura_documents VALUES(1,'$a','PDF','READY','2026-12-01'),(2,'$a','XML','READY','2026-12-01'),(3,'$b','PDF','READY','2026-12-01'),(4,'$r','PDF','READY','2026-12-01')");
$invoice=new InvoiceQueryService($sif,new InvoiceReadRepository(),new ResolvedInvoiceVisibilityPolicy());
$service=new StudentEconomicReadService($web,$sif,new StudentEconomicReadRepository(),$invoice,new SifAuditEventRepository(),new PaymentActionEventRepository(new \Prisma\Sif\Domain\UuidGenerator()));
$resolver=new InternalStudentEconomicScopeResolver(['FULL_TEST'],['MINIMAL_TEST']);
$gateway=new StudentEconomicReadGateway($resolver,$service,'development');
$actor=['actor_id'=>'actor-test','roles'=>['FULL_TEST'],'request_id'=>'request-test'];
$out=$gateway->view($actor,42,null,true);
check($out['coverage']==='SELECTED_DOCUMENTS'&&$out['person']['enrollment_ids']===[42]&&$out['enrollments']===[['ID'=>42,'DNI'=>'TEST']]);
check(count($out['invoices'])===2&&!array_key_exists('payments',$out)&&!array_key_exists('fund_movements',$out));
$seen=[];
foreach ($out['invoices'] as $view) {
    $seen[$view['invoice']['uuid_factura']]=array_column($view['documents'],'ID');
    check(!isset($view['payments'],$view['invoice']['billing'])&&!array_key_exists('fiscal_record',$view));
}
check(($seen[$a]??null)===[1]&&($seen[$r]??null)===[4]&&!isset($seen[$b]));
$audit=$sif->query('SELECT ACTION,RESOURCE_ID,CHANGESET_JSON FROM sif_audit_event')->fetch(PDO::FETCH_ASSOC);
check($audit['ACTION']==='STUDENT_ECONOMIC_VIEW'&&$audit['RESOURCE_ID']==='INSC:42'&&json_decode($audit['CHANGESET_JSON'],true)['coverage']==='SELECTED_DOCUMENTS');
forbidden(fn()=>$gateway->view(array_replace($actor,['roles'=>['MINIMAL_TEST']]),42,null,true));
forbidden(fn()=>$gateway->view(array_replace($actor,['roles'=>['UNKNOWN']]),42,null,true));
check($invoice->viewEnrollmentDocuments($resolver->resolveFull($actor),$b,42)===null);
$limited=$resolver->resolveFull($actor);$limited['invoice_scope']=['all'=>false,'invoices'=>[$a=>'MINIMAL']];
forbidden(fn()=>$invoice->viewEnrollmentDocuments($limited,$a,42));
// An ambiguous anchor is never a successful empty document result.
$web->exec("INSERT INTO inscripcions VALUES (42,'OTHER')");
try {$gateway->view($actor,42,null,true);throw new LogicException('Ambiguous anchor accepted');}
catch (SifException $e) {check($e->getCode()===404);}
check((int)$sif->query('SELECT COUNT(*) FROM sif_audit_event')->fetchColumn()===1);
echo "PASS selected enrollment document scope, rectifications, PDF-only metadata, FULL visibility, durable audit, no auxiliary payment tables\n";
