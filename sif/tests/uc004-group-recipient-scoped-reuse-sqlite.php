<?php
declare(strict_types=1);
require __DIR__.'/../src/autoload.php';
require __DIR__.'/../../web/app/inc/Uc091GroupTierQuotePolicy.php';
require __DIR__.'/../../web/app/inc/Uc091GroupTierQuoteSeal.php';

use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\GroupInvoiceCommercialStager;
use Prisma\Sif\Service\SharedRecipientCommercialStager;
use Prisma\Sif\Service\LegacyGroupInvoicePayloadBuilder;
use Prisma\Sif\Service\Uc091FrozenGroupSnapshotEnricher;
use Prisma\Sif\Service\InvoiceBeforePaymentIssueReadiness;

// Isolated SQLite dialect adapter for real repository reads/writes. No live
// WEB, PAY, MySQL lock semantics, invoice, bank charge, notification or mail.
final class ScopedGroupSqlite extends PDO {
    public bool $readGuard=false;
    public function prepare(string $query,array $options=[]):PDOStatement|false {
        if ($this->readGuard && !preg_match('/^\s*SELECT\s/i',$query))
            throw new RuntimeException('Unexpected mutation during scoped group admission');
        return parent::prepare(preg_replace('/\s+FOR UPDATE\s*$/i','',$query),$options);
    }
    public function query(string $query,?int $fetchMode=null,mixed ...$fetchModeArgs):PDOStatement|false {
        if ($query==='SELECT DATABASE()')$query="SELECT 'sif_test_scoped'";
        if ($this->readGuard && !preg_match('/^\s*SELECT\s/i',$query))
            throw new RuntimeException('Unexpected mutation during scoped group admission');
        return $fetchMode===null ? parent::query($query) : parent::query($query,$fetchMode,...$fetchModeArgs);
    }
}
function check(bool $ok,string $label):void {
    if(!$ok)throw new RuntimeException($label);
    echo "PASS $label\n";
}
function blocked(callable $fn,string $label):void {
    try{$fn();}catch(SifException $e){
        check($e->getCode()===409 && InvoiceBeforePaymentIssueReadiness::conflictCode($e)==='UC004_CONFLICT_COMMERCIAL_EVIDENCE',
            $label.' ['.InvoiceBeforePaymentIssueReadiness::groupConflictReason($e).']');return;
    }
    throw new RuntimeException('Unexpected admission: '.$label);
}
foreach(['SIF_ENV'=>'development','SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_DEV'=>'1','SIF_REDSYS_COURSE_CUTOVER_ENABLED'=>'1',
    'SIF_REDSYS_COURSE_LEGACY_DRAIN_CONFIRMED'=>'1','SIF_AEAT_ENABLED'=>'0','SIF_FISCAL_QR_ENABLED'=>'0',
    'SIF_UC088_RECIPIENT_PAYMENTS_ENABLED'=>'1'] as $k=>$v)putenv("$k=$v");
$idpag=77;$ids=[101,102,103];$items=[];
foreach($ids as $id)$items[]=['inscription'=>['ID'=>$id,'IDPAG'=>$idpag,'CURS'=>'G01','ANY'=>2026,'MES'=>'10','Grup'=>'A',
    'TIPUS_INSC'=>'G','INSC CURS'=>'0','A_PAGAR'=>'57.00','PAGAMENT'=>'0.00','NOM'=>'Participant','COGNOMS'=>(string)$id,
    'DNI'=>'TEST-'.$id,'CORREU'=>'fixture@example.invalid'],'course'=>['NOM_CURS'=>'Course','ID_PREU'=>33]];
$raw=['items'=>$items,'payment'=>['idpag'=>$idpag],'responsible'=>['NOM'=>'Group','COGNOMS'=>'Payer','DNI'=>'12345678Z','CORREU'=>'fixture@example.invalid']];
$quote=Uc091GroupTierQuotePolicy::resolve(33,3,'70.00','2026-01-01',null,[['ID_PREU'=>33,'NUM_ALUMN_MIN'=>3,'NUM_ALUMN_MAX'=>4,
    'PREU'=>'57.00','DATAI'=>'2026-01-01','DATAF'=>null]],'2026-10-24 15:00:00');
$quote['edition']=['course_code'=>'G01','year'=>2026,'month'=>'10','id_preu'=>33];
$quote['group_payload_sha256']=str_repeat('f',64);$quote['group_quoted_snapshot_sha256']=str_repeat('c',64);
$sealed=Uc091GroupTierQuoteSeal::seal($quote,$ids);
$scope=['idpag'=>$idpag,'inscription_ids'=>$ids,'commercial_total'=>'171.00','pricing'=>$sealed['pricing'],'quote_sha256'=>$sealed['snapshot_sha256']];
$snapshot=Uc091FrozenGroupSnapshotEnricher::enrichOriginal($raw,['quote'=>$sealed,'scope'=>$scope,'acceptance_token_sha256'=>str_repeat('a',64)],$idpag);
$native=(new LegacyGroupInvoicePayloadBuilder())->build($snapshot);
$selected=['ids'=>$ids,'billing'=>['country'=>'ES','id_type'=>'NIF','nif'=>'12345678Z','name'=>'Fixture Recipient']];
$db=new ScopedGroupSqlite('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$db->exec('CREATE TABLE commercial_operation(UUID_OPERATION TEXT,IDEMPOTENCY_KEY TEXT,OPERATION_TYPE TEXT,SOURCE_CHANNEL TEXT,SOURCE_TYPE TEXT,SOURCE_ID TEXT,
    PRODUCT_TYPE TEXT,PRODUCT_CODE TEXT,PRODUCT_EDITION TEXT,CLASSIFICATION TEXT,CLASSIFICATION_REASON TEXT,STATUS TEXT,CURRENCY TEXT,
    GROSS_AMOUNT TEXT,DISCOUNT_AMOUNT TEXT,NET_AMOUNT TEXT,PRICE_SNAPSHOT_JSON TEXT,CAPACITY_SNAPSHOT_JSON TEXT,TAX_SNAPSHOT_JSON TEXT,EXPIRES_AT TEXT,CREATED_BY TEXT,
    UUID_FACTURA TEXT,UUID_INTENT TEXT)');
$db->exec('CREATE TABLE commercial_operation_party(UUID_OPERATION TEXT,PARTY_KEY TEXT,PARTY_ROLE TEXT,LEGACY_PERSON_ID INTEGER,NIF_CIF TEXT,NOM_RAO TEXT,
    EMAIL TEXT,PRODUCT_CODE TEXT,PRODUCT_EDITION TEXT,LINE_AMOUNT TEXT,SNAPSHOT_JSON TEXT)');
$db->exec('CREATE TABLE commercial_operation_line(UUID_LINE TEXT,UUID_OPERATION TEXT,PARENT_UUID_LINE TEXT,LINE_TYPE TEXT,ORDRE INTEGER,PRODUCT_TYPE TEXT,
    PRODUCT_CODE TEXT,PRODUCT_EDITION TEXT,PARTICIPANT_PARTY_KEY TEXT,DESCRIPTION TEXT,QUANTITY TEXT,UNIT_PRICE TEXT,GROSS_AMOUNT TEXT,DISCOUNT_AMOUNT TEXT,
    NET_AMOUNT TEXT,TAX_REGIME TEXT,TAX_RATE TEXT,TAX_AMOUNT TEXT,EXEMPTION_OR_NON_SUBJECT_REASON TEXT,PRICE_RULE_VERSION TEXT,SNAPSHOT_JSON TEXT,STATUS TEXT)');
$db->exec('CREATE TABLE commercial_operation_line_recipient(UUID_LINE TEXT,UUID_OPERATION TEXT,PARTY_KEY TEXT,PARTY_ROLE TEXT,CONSENT_SHA256 TEXT)');
$db->exec('CREATE TABLE invoice_before_payment_coverage(SOURCE_TYPE TEXT,SOURCE_ID INTEGER,UUID_FACTURA TEXT,IDEMPOTENCY_KEY TEXT)');
$db->beginTransaction();
// The real UC088 writer, not a handwritten snapshot, produces the observed
// RECIPIENT_SCOPED_EDUCATIONAL_OBLIGATION net-only representation.
$old=(new SharedRecipientCommercialStager())->stage($db,$raw,'GRUP',$idpag,'fixture');
$op=$old['uuid_operation'];$lineUUIDs=array_values($old['operation']['line_uuids_by_ordinal']);
$record=$db->query('SELECT * FROM commercial_operation')->fetch(PDO::FETCH_ASSOC);
check($record['CLASSIFICATION_REASON']==='RECIPIENT_SCOPED_EDUCATIONAL_OBLIGATION'
    && [$record['GROSS_AMOUNT'],$record['DISCOUNT_AMOUNT'],$record['NET_AMOUNT']]===['171.00','0.00','171.00']
    && array_column($db->query('SELECT PARTICIPANT_PARTY_KEY FROM commercial_operation_line ORDER BY ORDRE')->fetchAll(PDO::FETCH_ASSOC),'PARTICIPANT_PARTY_KEY')===['enrollment:101','enrollment:102','enrollment:103'],
    'actual UC088 creator reproduces user operation and participant keys');
putenv('SIF_UC088_RECIPIENT_PAYMENTS_ENABLED=0'); // reuse is under existing UC004 fence, not a new UC088 activation
$stager=new GroupInvoiceCommercialStager(new UuidGenerator());
$read=static function(?array $choice=null,?array $snap=null,?array $payload=null)use($db,$stager,$snapshot,$native,$selected,$idpag):void {
    $db->readGuard=true;
    try{$stager->assertExistingSnapshot($db,$snap??$snapshot,$payload??$native,$idpag,$choice??$selected);}
    finally{$db->readGuard=false;}
};
$read();check(true,'qualified read-only preview accepts existing scoped family without UC088 flag');
$db->readGuard=true;
$staged=$stager->stageAndEnrich($db,$snapshot,$native,$idpag,true,'INTRANET',$selected);
$db->readGuard=false;
check($staged['uuid_operation']===$op && array_column($staged['lines'],'uuid_operation_line')===$lineUUIDs
    && [$staged['totals']['import_base'],$staged['totals']['discount'],$staged['totals']['total']]===['210.00','39.00','171.00'],
    'real group stager reuses scoped line UUIDs and returns original price plus discount');
check($db->query('SELECT * FROM commercial_operation')->fetch(PDO::FETCH_ASSOC)===$record
    && (int)$db->query('SELECT COUNT(*) FROM commercial_operation_party')->fetchColumn()===3
    && (int)$db->query('SELECT COUNT(*) FROM commercial_operation_line')->fetchColumn()===3,
    'scoped family unchanged, no replacement payer, participant, operation or line');
$db->readGuard=true;
$receipt=$stager->stageAndEnrich($db,$snapshot,$native,$idpag,true);
$db->readGuard=false;
check($receipt['uuid_operation']===$op,'qualified ordinary shared bank/TPV stager reuses same operation');
$unproven=$snapshot;unset($unproven['uc091_acceptance_token_sha256']);
blocked(fn()=>$read(null,$unproven),'net-only alias requires accepted original tariff');
blocked(fn()=>$stager->stageAndEnrich($db,$snapshot,$native,$idpag,false),'closed shared owner cannot reuse scoped representation');
blocked(fn()=>$read(['ids'=>[999],'billing'=>$selected['billing']]),'selected enrollment outside original family');
foreach([
    ["UPDATE commercial_operation SET NET_AMOUNT='170.99'",'net differs'],
    ["UPDATE commercial_operation SET GROSS_AMOUNT='172.00',DISCOUNT_AMOUNT='1.00'",'nonzero different historic discount'],
    ["UPDATE commercial_operation SET PRICE_SNAPSHOT_JSON='{}'",'operation price provenance missing'],
    ["UPDATE commercial_operation_line SET NET_AMOUNT='56.99' WHERE ORDRE=1",'member net differs'],
    ["UPDATE commercial_operation_line SET PRODUCT_EDITION='2026/11' WHERE ORDRE=1",'foreign course edition'],
    ["UPDATE commercial_operation_line SET SNAPSHOT_JSON='{}' WHERE ORDRE=1",'line provenance missing'],
    ["UPDATE commercial_operation_party SET PARTY_KEY='another' WHERE PARTY_KEY='enrollment:101'",'participant identity differs'],
    ["DELETE FROM commercial_operation_line WHERE ORDRE=3",'missing original line'],
] as [$sql,$label]) {
    $db->exec('SAVEPOINT testcase');$db->exec($sql);blocked(fn()=>$read(),$label);
    $db->exec('ROLLBACK TO testcase');$db->exec('RELEASE testcase');
}
// Existing immutable UC088 consent: the actual final F1 receiver, not the
// native commercial responsible, decides whether the selected member fits.
$db->prepare("INSERT INTO commercial_operation_party(UUID_OPERATION,PARTY_KEY,PARTY_ROLE,NIF_CIF,NOM_RAO,LINE_AMOUNT,SNAPSHOT_JSON)
    VALUES(?,'fiscal-fixture','BILLING_RECIPIENT','87654321X','Other recipient','57.00','{}')")->execute([$op]);
$db->prepare("INSERT INTO commercial_operation_line_recipient VALUES(?,?,'fiscal-fixture','BILLING_RECIPIENT',?)")
    ->execute([$lineUUIDs[0],$op,str_repeat('b',64)]);
blocked(fn()=>$read(),'selected member already bound to another fiscal receiver');
$matching=$selected;$matching['billing']['nif']='87654321X';$read($matching);
check(true,'same explicit fiscal receiver accepted');
$db->readGuard=true;
$matchedIssue=$stager->stageAndEnrich($db,$snapshot,$native,$idpag,true,'INTRANET',$matching);
$db->readGuard=false;
check($matchedIssue['uuid_operation']===$op,'confirmation checks actual selected F1 receiver, not native responsible');
$subset=$selected;$subset['ids']=[102,103];$read($subset);
check(true,'unchanged binding of unselected member remains independent');
$db->exec('DELETE FROM commercial_operation_line_recipient');
$db->exec("DELETE FROM commercial_operation_party WHERE PARTY_ROLE='BILLING_RECIPIENT'");
$before=$db->query('SELECT * FROM commercial_operation_line ORDER BY ORDRE')->fetchAll(PDO::FETCH_ASSOC);
putenv('SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_DEV=0');
blocked(fn()=>$read(),'transitional fence must remain qualified');
putenv('SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_DEV=1');
check($db->query('SELECT * FROM commercial_operation_line ORDER BY ORDRE')->fetchAll(PDO::FETCH_ASSOC)===$before,
    'all admission and rejections leave original product evidence unchanged');
$db->rollBack();
// Also stage an already-disclosed UC088 quote with the real writer. This
// is a different representation, not a manufactured net-only alias.
putenv('SIF_UC088_RECIPIENT_PAYMENTS_ENABLED=1');
$db->beginTransaction();$full=(new SharedRecipientCommercialStager())->stage($db,$snapshot,'GRUP',$idpag,'fixture');
putenv('SIF_UC088_RECIPIENT_PAYMENTS_ENABLED=0');
$read();check(true,'already-disclosed UC088 gross and discount admitted with exact scoped JSON');
$shift=$native;
$shift['lines'][0]['total']='56.99';$shift['lines'][1]['total']='57.01';
blocked(fn()=>$read(null,null,$shift),'unchanged aggregate does not license a shifted member cent');
$db->rollBack();
