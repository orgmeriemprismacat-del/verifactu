<?php
declare(strict_types=1);

use Prisma\Sif\Service\PendingRefundBankReceiptEvidence as Bank;
use Prisma\Sif\Service\PendingRefundApprovedIntake as Intake;
use Prisma\Sif\Service\CourseTermsFundEvidence;
use Prisma\Sif\Service\PendingRefundCases;
require dirname(__DIR__).'/src/autoload.php';
if (!in_array('sqlite',PDO::getAvailableDrivers(),true)) exit(77);

// Real reader SQL on isolated SQLite, only lock syntax and schema metadata
// substituted. This is not a test of physical MySQL DEV or concurrency.
final class BankFixture extends PDO {
    public function __construct(private string $schema) {
        parent::__construct('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
    }
    public function prepare(string $query,array $options=[]):PDOStatement|false {
        if ($query==='SELECT UTC_TIMESTAMP(6)') $query="SELECT '2026-12-20 10:00:00.000000'";
        return parent::prepare(str_replace(' FOR UPDATE','',$query),$options);
    }
    public function getAttribute(int $attribute):mixed {
        return $attribute===PDO::ATTR_DRIVER_NAME?'mysql':parent::getAttribute($attribute);
    }
    public function query(string $query,?int $fetchMode=null,mixed ...$args):PDOStatement|false {
        if ($query==='SELECT DATABASE()') return parent::query("SELECT '".$this->schema."'");
        // The production reader discovers the optional fiscal-link view in
        // MySQL metadata. Report the actual isolated SQLite tables/views
        // using its native catalogue; do not pretend a migration exists or
        // bypass an incomplete schema. All business rows use the real reader.
        $metadata=preg_replace([
            '/^SELECT TABLE_NAME FROM information_schema\.TABLES\s+WHERE\s+TABLE_SCHEMA=DATABASE\(\)\s+AND TABLE_NAME /',
            '/^SELECT TABLE_NAME FROM information_schema\.VIEWS\s+WHERE\s+TABLE_SCHEMA=DATABASE\(\)\s+AND TABLE_NAME /',
        ],[
            "SELECT name AS TABLE_NAME FROM sqlite_master WHERE type IN ('table','view') AND name ",
            "SELECT name AS TABLE_NAME FROM sqlite_master WHERE type='view' AND name ",
        ],$query);
        if (!is_string($metadata)) throw new LogicException('Invalid fixture metadata query');
        return $fetchMode===null?parent::query($metadata):parent::query($metadata,$fetchMode,...$args);
    }
}
function check(bool $valid):void {if (!$valid) throw new RuntimeException('Unexpected FAC044 bank evidence result');}
function keyPair():OpenSSLAsymmetricKey {
    $opts=['private_key_type'=>OPENSSL_KEYTYPE_RSA,'private_key_bits'=>2048];
    if (getenv('FAC044_TEST_OPENSSL_CONFIG')) $opts['config']=getenv('FAC044_TEST_OPENSSL_CONFIG');
    $key=openssl_pkey_new($opts);
    if ($key===false) throw new RuntimeException('Ephemeral signing key unavailable');
    return $key;
}
function signDoc(string $purpose,array $doc,OpenSSLAsymmetricKey $key):array {
    $json=json_encode($doc,JSON_THROW_ON_ERROR);
    check(openssl_sign("SIF/DEV/FAC044/DIRECT/1/$purpose\n".$json,$sig,$key,OPENSSL_ALGO_SHA256));
    return [$json,base64_encode($sig)];
}
putenv('SIF_ENV=development');
$s=new BankFixture('sif_dev');$w=new BankFixture('web_dev');
// Test both catalogue outcomes against the canonical fiscal-link reader.
$links=\Prisma\Sif\Repository\HistoricalFundFiscalLinkRepository::class;
check($links::source($s)==='enrollment_fund_movement');
$s->exec('CREATE TABLE historical_fund_fiscal_link(test_id INTEGER)');
try {
    $links::source($s);
    throw new RuntimeException('Partial fiscal-link migration accepted');
} catch (\Prisma\Sif\Exception\SifException $error) {
    check($error->getCode()===503 && $error->getMessage()==='Incomplete historical fiscal link schema');
}
$s->exec('DROP TABLE historical_fund_fiscal_link');
check($links::source($s)==='enrollment_fund_movement');

$lots=\Prisma\Sif\Repository\HistoricalFiscalLotProvenanceRepository::class;
check(!$lots::installed($s));
$s->exec('CREATE VIEW enrollment_fund_movement_logical_lot AS SELECT 1 AS test_id');
try {
    $lots::installed($s);
    throw new RuntimeException('Partial logical fiscal lot migration accepted');
} catch (\Prisma\Sif\Exception\SifException $error) {
    check($error->getCode()===503 && $error->getMessage()==='Incomplete logical fiscal lot schema');
}
$s->exec('DROP VIEW enrollment_fund_movement_logical_lot');
check(!$lots::installed($s));

$s->exec('CREATE TABLE payment_transaction(UUID_PAYMENT TEXT PRIMARY KEY,TIPUS_MOVIMENT TEXT,ESTAT TEXT,
    METODE TEXT,IMPORT TEXT,DATA_MOVIMENT TEXT,PROVIDER_REF TEXT,DS_ORDER TEXT,IDPAG INTEGER,
    REFERENCIA_BANCARIA TEXT,BANK_NAME TEXT,SOURCE_CHANNEL TEXT)');
$s->exec('CREATE TABLE payment_external_receipt_claim(RECEIPT_KEY TEXT PRIMARY KEY,UUID_PAYMENT TEXT)');
$s->exec('CREATE TABLE enrollment_fund_movement(ID INTEGER PRIMARY KEY,UUID_MOVEMENT TEXT,IDEMPOTENCY_KEY TEXT,
    MOVEMENT_TYPE TEXT,ORDRE TEXT,UUID_PAYMENT TEXT,UUID_FACTURA TEXT,ID_FACTURA_LINIA INTEGER,
    ID_INSC_ORIGEN INTEGER,ID_INSC_DESTI INTEGER,IMPORT TEXT,CURRENCY TEXT,CORRELATION_ID TEXT)');
$s->exec('CREATE TABLE payment_allocation(ID INTEGER PRIMARY KEY,UUID_PAYMENT TEXT,UUID_FACTURA TEXT,
    IMPORT_ASSIGNAT TEXT,TIPUS_ASSIGNACIO TEXT)');
$w->exec('CREATE TABLE inscripcions(ID INTEGER,IDPAG INTEGER,TIPUS_INSC TEXT,PAGAMENT TEXT,A_PAGAR TEXT,`INSC CURS` TEXT)');
$w->exec("INSERT INTO inscripcions VALUES(42,73,'I','100.00','65.00','1')");
$id='11111111-1111-4111-8111-111111111111';
$lot='22222222-2222-4222-8222-222222222222';
$uuid='33333333-3333-4333-8333-333333333333';
$invoice='44444444-4444-4444-8444-444444444444';
$case='55555555-5555-4555-8555-555555555555';
$other='66666666-6666-4666-8666-666666666666';
$s->prepare("INSERT INTO payment_transaction VALUES(?,'CHARGE','CONFIRMED','TRANSFERENCIA','100.00',
    '2026-12-19 10:00:00','provider-private',NULL,73,'bank-private','bank fixture','INTRANET')")->execute([$uuid]);
$claim=$s->prepare('INSERT INTO payment_external_receipt_claim VALUES(?,?)');
foreach (['BANK_REFERENCE|bank-private','BANK_REF|bank-private','PROVIDER_REF|provider-private'] as $key)
    $claim->execute([$key,$uuid]);
$s->prepare("INSERT INTO enrollment_fund_movement(UUID_MOVEMENT,MOVEMENT_TYPE,UUID_PAYMENT,UUID_FACTURA,
    ID_FACTURA_LINIA,ID_INSC_DESTI,IMPORT,CURRENCY) VALUES(?,'EXTERNAL_ALLOCATION',?,?,1,42,'100.00','EUR')")
    ->execute([$lot,$uuid,$invoice]);
$s->prepare("INSERT INTO payment_allocation(UUID_PAYMENT,UUID_FACTURA,IMPORT_ASSIGNAT,TIPUS_ASSIGNACIO)
    VALUES(?,?,'100.00','INVOICE_PAYMENT')")->execute([$uuid,$invoice]);
$source=['enrollment_id'=>42,'idpag'=>73,'state'=>'1','price_cents'=>6500,'payment_cents'=>10000];
$root=['uuid_payment'=>$uuid,'uuid_factura'=>$invoice,'line_id'=>1,'root_movement_uuid'=>$lot,
    'root_enrollment_id'=>42,'remaining_cents'=>10000];
$s->beginTransaction();$w->beginTransaction();
$owner=str_repeat('a',64);
$scope=Bank::scope($s,$lot,$root,$source,$owner,'approved-bank-proof');
check($scope['confirmed_charge_cents']===10000 && $scope['original_lot_cents']===10000);
check(!str_contains(json_encode($scope),'bank-private') && !str_contains(json_encode($scope),'provider-private'));
$signers=['REQUEST'=>keyPair(),'OWNERSHIP'=>keyPair()];
foreach ($signers as $purpose=>$key) putenv('SIF_FAC044_DIRECT_'.$purpose.'_PUBLIC_KEY_B64='
    .base64_encode(openssl_pkey_get_details($key)['key']));
$now=time();
$approval=['request_verified'=>true,'request_id'=>$id,'kind'=>'EXCESS','intent'=>'RETURN_REQUESTED',
    'case_id'=>$case,'enrollment_id'=>42,'uuid_payment'=>$uuid,'uuid_factura'=>$invoice,
    'line_id'=>1,'requested_cents'=>3500,'eligible_cents'=>3500,
    'display'=>['reason'=>'Bank excess fixture','charges'=>[['reference'=>'TEST']]],
    'lots'=>[$lot=>['enrollment_id'=>42,'cents'=>3500]],
    'grants'=>[['actor_id'=>'editor','manage'=>true,'decide'=>false]]];
$protection=['enrollment_id'=>42,'idpag'=>73,'state'=>'1','protected_cents'=>6500,'approved'=>true,
    'basis'=>'VERIFIED_ACTIVE_OBLIGATION','evidence_ref'=>'protection-proof'];
$doc=['schema'=>'FAC044_DIRECT_SOURCE_V2','issued'=>$now,'expires'=>$now+300,'approval'=>$approval,
    'source'=>$source,'protection'=>$protection];
$pair=static function(array $proof)use($signers,$now,$doc,$lot):array {
    [$r,$rs]=signDoc('REQUEST',$doc,$signers['REQUEST']);
    [$o,$os]=signDoc('OWNERSHIP',['issued'=>$now,'expires'=>$now+300,'request_sha256'=>hash('sha256',$r),
        'receipts'=>[$lot=>$proof]],$signers['OWNERSHIP']);
    return ['request'=>$r,'request_signature'=>$rs,'ownership'=>$o,'ownership_signature'=>$os];
};
$intake=Intake::fromPair($pair($scope),$id,'editor');
$read=static fn()=>$intake->ownership($s,$w,$lot,$root,$source,null);
$proof=$read();
check($proof['owner_key']===$owner && $proof['evidence_source']==='ACCOUNTING_APPROVED'
    && !isset($proof['receipt_fingerprint'],$proof['schema']));
check($intake->ownership($s,$w,$lot,$root,$source,['enrollment_id'=>44])===[]);
$shared=CourseTermsFundEvidence::commercialEvidence($w,['protection'=>$intake->protection(...),
    'ownership'=>$intake->ownership(...)]);
$commercial=$shared($s,42,[$lot=>$root],null);
check($commercial['verified_lots']===[$lot=>true] && $commercial['protected_cents']===6500);
$available=['ledger_cents'=>10000,'web_cents'=>$commercial['web_cents'],
    'protected_cents'=>$commercial['protected_cents'],'receipts_verified'=>true,
    'owner_verified'=>$commercial['verified_lots'][$lot],'eligible_lots'=>[$lot=>10000]];
check(PendingRefundCases::availabilityForLots($available,[])['available_cents']===3500);
check(PendingRefundCases::availabilityForLots($available,[$lot=>3500])['available_cents']===0);
$released=array_replace($available,['protected_cents'=>0]);
check(PendingRefundCases::availabilityForLots($released,[$lot=>6500])['available_cents']===3500);

foreach (['remaining_cents'=>9999,'original_idpag'=>74,'confirmed_charge_cents'=>9999,
    'receipt_fingerprint'=>str_repeat('f',64),'evidence_source'=>'PROVIDER_VERIFIED',
    'line_id'=>2,'owner_key'=>'declared-name'] as $field=>$bad) {
    $changed=Intake::fromPair($pair(array_replace($scope,[$field=>$bad])),$id,'editor');
    check($changed->ownership($s,$w,$lot,$root,$source,null)===[]);
}
$unexpected=Intake::fromPair($pair($scope+['consent_verified'=>true]),$id,'editor');
check($unexpected->ownership($s,$w,$lot,$root,$source,null)===[]);
// Tampering with the signed ownership document is not a new attestation.
$tampered=$pair($scope);$tampered['ownership'].=' ';
try {Intake::fromPair($tampered,$id,'editor');throw new RuntimeException('Tampered signature accepted');}
catch (DomainException) {}
// Mutate only synthetic rows, restore each with a savepoint. Re-reading
// the same signed scope must now fail, never silently change ownership.
$mutations=[
    "UPDATE payment_transaction SET METODE='REDSYS'",
    "UPDATE payment_transaction SET TIPUS_MOVIMENT='REFUND'",
    "UPDATE payment_transaction SET ESTAT='PENDING'",
    "UPDATE payment_transaction SET IDPAG=NULL",
    "UPDATE payment_transaction SET IDPAG=74",
    "UPDATE payment_transaction SET DS_ORDER='000000000001'",
    "UPDATE payment_transaction SET IMPORT='99.00'",
    "UPDATE payment_transaction SET BANK_NAME='changed'",
    "UPDATE payment_transaction SET DATA_MOVIMENT='2026-12-19 11:00:00'",
    "DELETE FROM payment_external_receipt_claim WHERE RECEIPT_KEY LIKE 'BANK%'",
    "DELETE FROM payment_external_receipt_claim WHERE RECEIPT_KEY LIKE 'PROVIDER_REF%'",
    "UPDATE payment_external_receipt_claim SET UUID_PAYMENT='$other' WHERE RECEIPT_KEY LIKE 'BANK_REF|%'",
    "INSERT INTO payment_transaction SELECT '$other',TIPUS_MOVIMENT,ESTAT,METODE,IMPORT,DATA_MOVIMENT,
        NULL,DS_ORDER,IDPAG,REFERENCIA_BANCARIA,BANK_NAME,SOURCE_CHANNEL FROM payment_transaction",
    "INSERT INTO payment_transaction SELECT '$other',TIPUS_MOVIMENT,ESTAT,METODE,IMPORT,DATA_MOVIMENT,
        PROVIDER_REF,DS_ORDER,IDPAG,'different',BANK_NAME,SOURCE_CHANNEL FROM payment_transaction",
    "UPDATE enrollment_fund_movement SET ID_FACTURA_LINIA=2",
    "UPDATE enrollment_fund_movement SET ID_INSC_DESTI=44",
    "UPDATE enrollment_fund_movement SET IMPORT='99.00'",
    "UPDATE payment_allocation SET IMPORT_ASSIGNAT='99.00'",
    "UPDATE payment_allocation SET UUID_FACTURA='$other'",
    "UPDATE payment_allocation SET TIPUS_ASSIGNACIO='CHANGED'",
];
foreach ($mutations as $change) {
    $s->exec('SAVEPOINT mutation');$s->exec($change);
    if ($read()!==[]) throw new RuntimeException('Changed receipt accepted: '.$change);
    $s->exec('ROLLBACK TO mutation');$s->exec('RELEASE mutation');
    check($read()===$proof);
}
// Exercise the real custody reader, but in an isolated copy of the exact
// service so the test never reads or writes hosting's actual private records.
$fixtureRoot=rtrim(sys_get_temp_dir(),'/').'/fac044-owner-fixture-'.bin2hex(random_bytes(12));
$serviceDir=$fixtureRoot.'/src/Service';$privateDir=$fixtureRoot.'/private/accounting-owners';
check(mkdir($serviceDir,0700,true) && mkdir($privateDir,0700,true));
$service=$serviceDir.'/AccountingReceiptOwnership.php';$certificate=$privateDir.'/'.$uuid.'.json';
register_shutdown_function(static function()use($service,$certificate,$serviceDir,$privateDir,$fixtureRoot):void {
    foreach ([$certificate,$service] as $path) if (is_file($path)||is_link($path)) unlink($path);
    foreach ([$privateDir,dirname($privateDir),$serviceDir,dirname($serviceDir),$fixtureRoot] as $dir) if (is_dir($dir)) rmdir($dir);
});
check(copy(dirname(__DIR__).'/src/Service/AccountingReceiptOwnership.php',$service));
require $service;
$ownerClass=\Prisma\Sif\Service\AccountingReceiptOwnership::class;
$p=$s->query('SELECT * FROM payment_transaction')->fetch(PDO::FETCH_ASSOC);
$alloc=$s->query('SELECT * FROM enrollment_fund_movement')->fetchAll(PDO::FETCH_ASSOC);
$coverage=$ownerClass::coverage($p,$alloc,42,73);
$record=['coverage_sha256'=>hash('sha256',json_encode($coverage,JSON_THROW_ON_ERROR)),
    'uuid_payment'=>$uuid,'status'=>'APPROVED','verified_by'=>'accounting-test','owner_key'=>$owner,
    'proof_sha256'=>str_repeat('c',64),'verified_at'=>'2026-12-19 10:00:00.000000','valid_until'=>'2026-12-21 10:00:00.000000'];
$write=static function(array $value)use($certificate):void {
    check(file_put_contents($certificate,json_encode($value,JSON_THROW_ON_ERROR))!==false && chmod($certificate,0600));
};
$ref=$ownerClass::attest($coverage,$record,$lot,$root,$source,'2026-12-20 10:00:00.000000')['evidence_ref'];
$accountingScope=Bank::scope($s,$lot,$root,$source,$owner,$ref);
$accountingIntake=Intake::fromPair($pair($accountingScope),$id,'editor');
$readAccounting=static fn()=>$accountingIntake->ownership($s,$w,$lot,$root,$source,null);
check($readAccounting()===[]); // no certificate, despite valid signed pair
$write($record);
check($readAccounting()['owner_key']===$owner && $readAccounting()['evidence_ref']===$ref);
foreach (['status'=>'REVOKED','valid_until'=>'2026-12-20 10:00:00.000000','owner_key'=>str_repeat('e',64),
    'proof_sha256'=>str_repeat('f',64)] as $key=>$value) {
    $write(array_replace($record,[$key=>$value]));
    check($readAccounting()===[]); // signed pair may still be in date
    $write($record);check($readAccounting()['evidence_ref']===$ref);
}
check(chmod($certificate,0644));clearstatcache(true,$certificate);check($readAccounting()===[]);
check(chmod($certificate,0600));clearstatcache(true,$certificate);check($readAccounting()['evidence_ref']===$ref);
check(unlink($certificate));clearstatcache(true,$certificate);check($readAccounting()===[]);
check($read()===$proof); // other independently signed scopes preserved

// Historical single alias is legal but a second alias can never conflict.
$s->exec("DELETE FROM payment_external_receipt_claim WHERE RECEIPT_KEY='BANK_REF|bank-private'");
check($read()===$proof);
check($intake->ownership($s,$w,$lot,array_replace($root,['remaining_cents'=>9999]),$source,null)===[]);
check($intake->ownership($s,$w,$lot,array_replace($root,['root_movement_uuid'=>$other]),$source,null)===[]);
$w->rollBack();$s->rollBack();
echo "PASS FAC044 signed bank CHARGE ownership, exact original receipt and shared commercial evidence (SQLite fixture, no real MySQL)\n";
