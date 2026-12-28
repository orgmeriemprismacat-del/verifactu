<?php
declare(strict_types=1);
require __DIR__.'/../src/autoload.php';
require __DIR__.'/../../web/app/inc/Uc091GroupTierQuotePolicy.php';
require __DIR__.'/../../web/app/inc/Uc091GroupTierQuoteSeal.php';

use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\GroupInvoiceCommercialStager;
use Prisma\Sif\Service\LegacyGroupInvoicePayloadBuilder;
use Prisma\Sif\Service\Uc091FrozenGroupQuoteContract;
use Prisma\Sif\Service\Uc091FrozenGroupSnapshotEnricher;
use Prisma\Sif\Service\InvoiceBeforePaymentIssueReadiness;

// Isolated SQL regression, not MySQL locking, DEV, fiscal issuance or payment.
final class GroupReadSqlite extends PDO {
    public bool $readGuard = false;
    public function prepare(string $query, array $options=[]): PDOStatement|false {
        if ($this->readGuard && !preg_match('/^\s*SELECT\s/i',$query))
            throw new RuntimeException('Unexpected mutation during group preflight/reuse');
        return parent::prepare(preg_replace('/\s+FOR UPDATE\s*$/i','',$query),$options);
    }
}
function check(bool $ok,string $label): void {
    if (!$ok) throw new RuntimeException($label);
    echo "PASS $label\n";
}
function blocked(callable $fn,string $label): void {
    try {$fn();} catch (SifException $e) {
        check($e->getCode()===409 && InvoiceBeforePaymentIssueReadiness::conflictCode($e)==='UC004_CONFLICT_COMMERCIAL_EVIDENCE',$label);
        return;
    }
    throw new RuntimeException('Unexpected admission: '.$label);
}
// Process-local test settings; no actual deployment flags are changed.
foreach(['SIF_ENV'=>'development','SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_DEV'=>'1','SIF_REDSYS_COURSE_CUTOVER_ENABLED'=>'1',
    'SIF_REDSYS_COURSE_LEGACY_DRAIN_CONFIRMED'=>'1','SIF_AEAT_ENABLED'=>'0','SIF_FISCAL_QR_ENABLED'=>'0'] as $k=>$v) putenv("$k=$v");

$idpag=77; $ids=[101,102,103]; $items=[];
foreach($ids as $id) $items[]=['inscription'=>['ID'=>$id,'IDPAG'=>$idpag,'CURS'=>'G01','ANY'=>2026,'MES'=>'10',
    'TIPUS_INSC'=>'G','INSC CURS'=>'0','A_PAGAR'=>'57.00','PAGAMENT'=>'0.00','NOM'=>'Participant','COGNOMS'=>(string)$id,
    'DNI'=>'TEST-'.$id,'CORREU'=>'fixture@example.invalid'],'course'=>['NOM_CURS'=>'Course','ID_PREU'=>33]];
$raw=['items'=>$items,'payment'=>['idpag'=>$idpag],'responsible'=>['NOM'=>'Group','COGNOMS'=>'Payer','DNI'=>'TEST-PAYER','CORREU'=>'fixture@example.invalid']];
$quote=Uc091GroupTierQuotePolicy::resolve(33,3,'70.00','2026-01-01',null,[['ID_PREU'=>33,'NUM_ALUMN_MIN'=>3,'NUM_ALUMN_MAX'=>4,
    'PREU'=>'57.00','DATAI'=>'2026-01-01','DATAF'=>null]],'2026-10-24 15:00:00');
$quote['edition']=['course_code'=>'G01','year'=>2026,'month'=>'10','id_preu'=>33];
$quote['group_payload_sha256']=str_repeat('f',64);$quote['group_quoted_snapshot_sha256']=str_repeat('c',64);
$sealed=Uc091GroupTierQuoteSeal::seal($quote,$ids);
$scope=['idpag'=>$idpag,'inscription_ids'=>$ids,'commercial_total'=>'171.00','pricing'=>$sealed['pricing'],'quote_sha256'=>$sealed['snapshot_sha256']];
$snapshot=Uc091FrozenGroupSnapshotEnricher::enrichOriginal($raw,['quote'=>$sealed,'scope'=>$scope,'acceptance_token_sha256'=>str_repeat('a',64)],$idpag);
$builder=new LegacyGroupInvoicePayloadBuilder();
$legacy=$builder->build($raw);$native=$builder->build($snapshot);
check([$legacy['totals']['import_base'],$legacy['totals']['discount'],$legacy['totals']['total']]===['171.00','0.00','171.00']
    && [$native['totals']['import_base'],$native['totals']['discount'],$native['totals']['total']]===['210.00','39.00','171.00'],
    'actual legacy and accepted quote builders preserve same net with different presentation');
$db=new GroupReadSqlite('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$db->exec('CREATE TABLE commercial_operation(UUID_OPERATION TEXT,IDEMPOTENCY_KEY TEXT,SOURCE_TYPE TEXT,SOURCE_ID TEXT,PRODUCT_TYPE TEXT,CURRENCY TEXT,
    GROSS_AMOUNT TEXT,DISCOUNT_AMOUNT TEXT,NET_AMOUNT TEXT,PRICE_SNAPSHOT_JSON TEXT,OPERATION_TYPE TEXT,CLASSIFICATION TEXT,CLASSIFICATION_REASON TEXT,
    PRODUCT_CODE TEXT,PRODUCT_EDITION TEXT,TAX_SNAPSHOT_JSON TEXT)');
$db->exec('CREATE TABLE commercial_operation_party(UUID_OPERATION TEXT,PARTY_KEY TEXT,PARTY_ROLE TEXT,NIF_CIF TEXT,NOM_RAO TEXT,
    PRODUCT_CODE TEXT,PRODUCT_EDITION TEXT,LINE_AMOUNT TEXT,SNAPSHOT_JSON TEXT)');
$db->exec('CREATE TABLE commercial_operation_line(UUID_LINE TEXT,UUID_OPERATION TEXT,ORDRE INTEGER,PRODUCT_CODE TEXT,PRODUCT_EDITION TEXT,
    PARTICIPANT_PARTY_KEY TEXT,GROSS_AMOUNT TEXT,DISCOUNT_AMOUNT TEXT,NET_AMOUNT TEXT,PRICE_RULE_VERSION TEXT,LINE_TYPE TEXT,
    PRODUCT_TYPE TEXT,PARENT_UUID_LINE TEXT,QUANTITY TEXT,UNIT_PRICE TEXT,TAX_REGIME TEXT,TAX_RATE TEXT,TAX_AMOUNT TEXT,
    EXEMPTION_OR_NON_SUBJECT_REASON TEXT,SNAPSHOT_JSON TEXT)');
$db->exec('CREATE TABLE invoice_before_payment_coverage(SOURCE_TYPE TEXT,SOURCE_ID INTEGER,UUID_FACTURA TEXT,IDEMPOTENCY_KEY TEXT)');
$op='11111111-1111-4111-8111-111111111111';
$price=static fn($gross,$discount,$net)=>json_encode(['line_count'=>3,'source'=>'legacy_group_authoritative_snapshot','gross_amount'=>$gross,
    'discount_amount'=>$discount,'net_amount'=>$net,'idpag'=>77],JSON_THROW_ON_ERROR);
$tax=json_encode(['regime'=>'EXEMPT','rate'=>'0.00','tax_amount'=>'0.00','exemption_reason'=>'E1']);
$db->prepare("INSERT INTO commercial_operation VALUES(?, 'UC016|GROUP_INVOICE|IDPAG:77','GRUP_INVOICE','IDPAG:77','GRUP','EUR',
    '171.00','0.00','171.00',?,'GROUP_INVOICE','BILLABLE','GROUP_OBLIGATION','GRUP-77',NULL,?)")->execute([$op,$price('171.00','0.00','171.00'),$tax]);
$db->prepare("INSERT INTO commercial_operation_party VALUES(?,'group-responsible-idpag:77','PAYER','TEST-PAYER','Group Payer','GRUP-77',NULL,'171.00',?)")
    ->execute([$op,json_encode(['source'=>'legacy_respGrups','idpag'=>77])]);
foreach($ids as $index=>$id) {
    $party='legacy-inscription:'.$id;
    $db->prepare("INSERT INTO commercial_operation_party VALUES(?,?,'PARTICIPANT',?,?,'G01','2026/10','57.00',?)")
        ->execute([$op,$party,'TEST-'.$id,'Participant '.$id,json_encode(['source'=>'legacy_inscripcions','source_id'=>$id])]);
    $db->prepare("INSERT INTO commercial_operation_line VALUES(?,?,?,'G01','2026/10',?,'57.00','0.00','57.00','legacy-group-v1',
        'PRODUCT','CURS',NULL,'1.00','57.00','EXEMPT','0.00','0.00','E1',?)")
        ->execute(['line-'.$id,$op,$index+1,$party,json_encode(['source_type'=>'INSCRIPCIO','source_id'=>$id,'ordinal'=>$index+1,'idpag'=>77,
            'discount_origin'=>null,'discount_text'=>null])]);
}
$stager=new GroupInvoiceCommercialStager(new UuidGenerator());
$read=static function()use($db,$stager,$snapshot,$native,$idpag):void{
    $db->readGuard=true;
    try {$stager->assertExistingSnapshot($db,$snapshot,$native,$idpag);}
    finally {$db->readGuard=false;}
};
$db->beginTransaction();$read();
check(true,'net-only complete family satisfies read-only initial V7 admission');
$db->readGuard=true;
$staged=$stager->stageAndEnrich($db,$snapshot,$native,$idpag,true,'INTRANET');
$db->readGuard=false;
check($staged['uuid_operation']===$op && $staged['totals']===$native['totals']
    && array_column($staged['lines'],'uuid_operation_line')===['line-101','line-102','line-103'],
    'existing operation and member keys reused; fiscal 210 - 39 = 171 unchanged');
check($db->query('SELECT GROSS_AMOUNT FROM commercial_operation')->fetchColumn()==='171.00'
    && $db->query('SELECT COUNT(*) FROM commercial_operation')->fetchColumn()==3-2,
    'no historical price rewrite or duplicated commercial operation');
$unproven=$snapshot;unset($unproven['uc091_acceptance_token_sha256']);
blocked(fn()=>$stager->assertExistingSnapshot($db,$unproven,$native,$idpag),'unproven tariff cannot reuse net-only operation');
blocked(fn()=>$stager->stageAndEnrich($db,$snapshot,$native,$idpag,false,'INTRANET'),'unqualified legacy caller retains strict gross comparison');
foreach([
    ["UPDATE commercial_operation SET NET_AMOUNT='170.99'",'one-cent net discrepancy'],
    ["UPDATE commercial_operation SET GROSS_AMOUNT='172.00',DISCOUNT_AMOUNT='1.00'",'nonzero historical discount is not a net-only alias'],
    ["UPDATE commercial_operation_line SET NET_AMOUNT='56.99' WHERE ORDRE=1",'member net discrepancy'],
    ["UPDATE commercial_operation_line SET PRODUCT_CODE='OTHER' WHERE ORDRE=1",'foreign course'],
    ["UPDATE commercial_operation_line SET SNAPSHOT_JSON='{}' WHERE ORDRE=1",'missing line provenance'],
    ["UPDATE commercial_operation_party SET NOM_RAO='Different' WHERE PARTY_ROLE='PAYER'",'different payer'],
    ["DELETE FROM commercial_operation_line WHERE ORDRE=3",'missing commercial member'],
    ["INSERT INTO commercial_operation_line SELECT 'alien',UUID_OPERATION,4,PRODUCT_CODE,PRODUCT_EDITION,PARTICIPANT_PARTY_KEY,GROSS_AMOUNT,DISCOUNT_AMOUNT,NET_AMOUNT,PRICE_RULE_VERSION,LINE_TYPE,PRODUCT_TYPE,PARENT_UUID_LINE,QUANTITY,UNIT_PRICE,TAX_REGIME,TAX_RATE,TAX_AMOUNT,EXEMPTION_OR_NON_SUBJECT_REASON,SNAPSHOT_JSON FROM commercial_operation_line WHERE ORDRE=1",'extra commercial member'],
] as [$sql,$label]) {
    $db->exec('SAVEPOINT testcase');$db->exec($sql);blocked($read,$label);$db->exec('ROLLBACK TO testcase');$db->exec('RELEASE testcase');
}
putenv('SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_DEV=0');
blocked($read,'no compatibility when transitional fence is closed');
putenv('SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_DEV=1');
$db->prepare("UPDATE commercial_operation SET GROSS_AMOUNT='210.00',DISCOUNT_AMOUNT='39.00',PRICE_SNAPSHOT_JSON=?")->execute([$price('210.00','39.00','171.00')]);
$db->exec("UPDATE commercial_operation_line SET GROSS_AMOUNT='70.00',UNIT_PRICE='70.00',DISCOUNT_AMOUNT='13.00'");
$read();check(true,'exact already-disclosed gross and discount still admitted');
$db->rollBack();
check(InvoiceBeforePaymentIssueReadiness::groupConflictReason(SifException::conflict('Group commercial operation net conflicts with authoritative snapshot'))==='NET_AMOUNT'
    && InvoiceBeforePaymentIssueReadiness::groupConflictReason(new RuntimeException('private payload'))==='NONE',
    'fixed diagnostic categories disclose no raw data');
