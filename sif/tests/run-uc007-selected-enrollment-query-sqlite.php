<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/src/autoload.php';
use Prisma\Sif\Repository\InvoiceReadRepository;
use Prisma\Sif\Service\InvoiceQueryService;
use Prisma\Sif\Service\ResolvedInvoiceVisibilityPolicy;
$db=new PDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
// Minimal read-model fixture only; no production migration or credentials.
$db->exec("CREATE TABLE factura (UUID_FACTURA TEXT,ANY_FACT INTEGER,TIPUS_SERIE TEXT,NUM_SEQ INTEGER,NUM_VISIBLE TEXT,
    TIPUS_FACTURA TEXT,DATA_EMISSIO TEXT,DATA_OPERACIO TEXT,EMESA_ABANS_COBRAMENT INTEGER,E_FACT INTEGER,
    ESTAT_FACTURA TEXT,ESTAT_COBRAMENT TEXT,ESTAT_AEAT TEXT,BILLING_NOM_RAO TEXT,BILLING_NIF_CIF TEXT,
    BILLING_ADRECA TEXT,BILLING_CP TEXT,BILLING_POBLACIO TEXT,BILLING_PROVINCIA TEXT,BILLING_PAIS TEXT,BILLING_EMAIL TEXT,
    IMPORT_BASE TEXT,DESC_IMPORT TEXT,BASE_IMPOSABLE TEXT,IVA_REGIM TEXT,IVA_PCT TEXT,IVA_IMPORT TEXT,TOTAL TEXT,
    SOURCE_CHANNEL TEXT,CREATED_BY TEXT,CREATED_AT TEXT);
    CREATE TABLE fact_rels (ID INTEGER,UUID_FACTURA TEXT,FACTURA_RELACIONADA INTEGER,SOURCE_TYPE TEXT,SOURCE_ID INTEGER,RELATION_TYPE TEXT,
      ID_FACTURA_LINIA INTEGER,IDPAG INTEGER,DS_ORDER TEXT,VISIBLE_ALUMNE INTEGER,CREATED_AT TEXT);
    CREATE TABLE factura_linia (ID INTEGER,UUID_FACTURA TEXT,ORDRE INTEGER,SOURCE_TYPE TEXT,SOURCE_ID INTEGER,CONCEPTE TEXT,DETALL TEXT,TOTAL TEXT,PRIVATE_EVIDENCE_REF TEXT);
    CREATE TABLE factura_rectificacio (UUID_FACTURA_RECTIFICATIVA TEXT,UUID_FACTURA_RECTIFICADA TEXT);
    CREATE TABLE factura_registres (ID INTEGER,UUID_FACTURA TEXT,FISCAL_ORDER INTEGER,TIPUS_REGISTRE TEXT,ESTAT_AEAT TEXT,DATE_CREATED TEXT,DATE_SENT TEXT);
    CREATE TABLE document_job (ID INTEGER,UUID_FACTURA TEXT,DOCUMENT_TYPE TEXT,STATUS TEXT,CREATED_AT TEXT);
    CREATE TABLE factura_documents (ID INTEGER,UUID_FACTURA TEXT,TIPUS TEXT,ESTAT TEXT,CREATED_AT TEXT)");
$uuids=[];
for ($i=1;$i<=4;$i++) {
    $uuid=sprintf('%08d-1234-4234-8234-123456789abc',$i); $uuids[$i]=$uuid;
    $db->prepare('INSERT INTO factura (UUID_FACTURA,ANY_FACT,TIPUS_SERIE,NUM_SEQ,NUM_VISIBLE,TIPUS_FACTURA,ESTAT_FACTURA) VALUES (?,2026,\'A\',?,?,?,?)')
        ->execute([$uuid,$i,'F-'.$i,$i===3?'R1':'F1',$i===1?'HISTORICAL':'ISSUED']);
    $db->prepare("INSERT INTO factura_documents VALUES (?,?, 'PDF','ARCHIVED','2026-01-01')")->execute([$i,$uuid]);
}
$db->prepare("INSERT INTO factura_linia VALUES (1,?,1,'ENROLLMENT',42,'Curs seleccionat','Edició A','20.00','private')")->execute([$uuids[1]]);
$db->prepare("INSERT INTO factura_linia VALUES (5,?,2,'INSCRIPCIO',99,'Altre participant','No projectar','30.00','private')")->execute([$uuids[1]]);
$db->prepare("INSERT INTO fact_rels (ID,UUID_FACTURA,SOURCE_TYPE,SOURCE_ID,RELATION_TYPE) VALUES (2,?,'INSCRIPCIO',42,'ORIGIN')")->execute([$uuids[2]]);
$db->prepare("INSERT INTO factura_rectificacio VALUES (?,?)")->execute([$uuids[3],$uuids[1]]);
$db->prepare("INSERT INTO factura_linia VALUES (4,?,1,'INSCRIPCIO',99,'Altre curs','No projectar','30.00','private')")->execute([$uuids[4]]);
$query=new InvoiceQueryService($db,new InvoiceReadRepository(),new ResolvedInvoiceVisibilityPolicy());
$actor=['actor_id'=>'fixture','invoice_scope'=>['invoices'=>[$uuids[1]=>'FULL',$uuids[3]=>'FULL',$uuids[4]=>'FULL']]];
$db->prepare('UPDATE factura SET TOTAL=? WHERE UUID_FACTURA=?')->execute(['-19.90',$uuids[3]]);
$selected=$query->viewEnrollmentDocuments($actor,$uuids[3],42);
if (($selected['invoice']['totals']['total']??null)!=='-19.90'
    || ($selected['invoice']['tipus_factura']??null)!=='R1' || array_column($selected['documents'],'ID')!==[3])
    throw new RuntimeException('Selected fiscal type, total or PDF not retained');
$original=$query->viewEnrollmentDocuments($actor,$uuids[1],42);
if (($original['invoice']['tipus_factura']??null)!=='F1'
    || $original['lines']!==[
        ['SOURCE_TYPE'=>'ENROLLMENT','SOURCE_ID'=>42,'CONCEPTE'=>'Curs seleccionat','DETALL'=>'Edició A','TOTAL'=>'20.00'],
        ['SOURCE_TYPE'=>'INSCRIPCIO','SOURCE_ID'=>99],
    ]) throw new RuntimeException('Selected invoice missing type/direct details or leaking another participant');
// Enforce the actual consumer contract on the real PAY projection, including
// the field missing in the DEV response; not a hand-built INTRA invoice fixture.
require_once dirname(__DIR__,2).'/intranet/app/IntranetEnrollmentEconomicHistory.php';
$envelope=['ok'=>true,'read_only'=>true,'projection'=>'FULL','coverage'=>'SELECTED_DOCUMENTS',
    'person'=>['anchor_enrollment_id'=>42,'enrollment_ids'=>[42]],
    'enrollments'=>[['ID'=>42,'DNI'=>'TEST']],'invoices'=>[$original,$selected]];
$read=IntranetEnrollmentEconomicHistory::selectCaseInvoice($envelope,42,'TEST','F-1','F1');
if ($read['invoice']['uuid_factura']!==$uuids[1]||count($read['lines'])!==1||$read['lines'][0]['CONCEPTE']!=='Curs seleccionat')
    throw new RuntimeException('FAC044 contextual invoice contract failed');
if (IntranetEnrollmentEconomicHistory::selectCaseInvoice($envelope,42,'TEST','F-3','R1')['invoice']['uuid_factura']!==$uuids[3])
    throw new RuntimeException('FAC044 contextual rectification contract failed');
try {
    IntranetEnrollmentEconomicHistory::selectCaseInvoice($envelope,42,'TEST','F-1','R1');
    throw new LogicException('Type mismatch allowed');
} catch (RuntimeException $error) {if ($error->getCode()!==409) throw $error;}
$criteria=['source_type'=>'INSCRIPCIO','source_ids'=>[42],'enrollment_documents'=>true];
$first=$query->search($actor,$criteria+['enrollment_offset'=>0],1);
$next=$query->search($actor,$criteria+['enrollment_offset'=>1],1);
if ($first['results'][0]['uuid_factura']!==$uuids[3] || !$first['has_more']
    || array_column($first['results'][0]['enrollment_documents'],'ID')!==[3]
    || $next['results'][0]['uuid_factura']!==$uuids[1] || $next['has_more']
    || array_column($next['results'][0]['enrollment_documents'],'ID')!==[1])
    throw new RuntimeException('Line/rectification scope or visible offset failed');
$actor['invoice_scope']['invoices'][$uuids[1]]='MINIMAL';
$limited=$query->search($actor,$criteria+['enrollment_offset'=>1],1);
if ($limited['results'][0]['enrollment_documents']!==[]) throw new RuntimeException('MINIMAL acquired PDF metadata');
echo "UC007 source lines, rectified ancestry, visible pagination and MINIMAL SQLite PASS\n";
