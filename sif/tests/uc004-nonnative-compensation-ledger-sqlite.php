<?php
declare(strict_types=1);
require dirname(__DIR__).'/src/autoload.php';
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\Uc004NonNativeCompensationLedger as Ledger;
final class NonNativeFixture extends PDO {
    public function __construct(){parent::__construct('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);}
    public function prepare(string $sql,array $options=[]):PDOStatement|false {
        return parent::prepare(str_replace(' FOR UPDATE','',$sql),$options);
    }
    public function query(string $query,?int $fetchMode=null,mixed ...$fetchModeArgs):PDOStatement|false{
        if(str_contains($query,'information_schema.TABLES'))$query="SELECT 'none' WHERE 1=0";
        return $fetchMode===null?parent::query($query):parent::query($query,$fetchMode,...$fetchModeArgs);
    }
}
if(!in_array('sqlite',PDO::getAvailableDrivers(),true))exit(77);
$db=new NonNativeFixture();
foreach([
'factura(UUID_FACTURA TEXT PRIMARY KEY,ESTAT_FACTURA TEXT,TIPUS_FACTURA TEXT,TIPUS_SERIE TEXT,TOTAL TEXT,IDEMPOTENCY_KEY TEXT)',
'factura_linia(ID INTEGER PRIMARY KEY,UUID_FACTURA TEXT,ORDRE INT,SOURCE_TYPE TEXT,SOURCE_ID TEXT,TOTAL TEXT)',
'factura_rectificacio(UUID_FACTURA_RECTIFICADA TEXT,UUID_FACTURA_RECTIFICATIVA TEXT)',
'fact_rels(UUID_FACTURA TEXT,SOURCE_TYPE TEXT,SOURCE_ID TEXT,ID_FACTURA_LINIA INT,IDPAG INT)',
'operation_line_invoice_link(FACTURA_LINE_ID INT,UUID_LINE TEXT,LINK_TYPE TEXT,LINKED_AMOUNT TEXT)',
'commercial_operation_line(UUID_LINE TEXT,UUID_OPERATION TEXT,SNAPSHOT_JSON TEXT,NET_AMOUNT TEXT,ORDRE INT)',
'commercial_operation(UUID_OPERATION TEXT,SOURCE_TYPE TEXT,SOURCE_ID TEXT,NET_AMOUNT TEXT)',
'payment_transaction(UUID_PAYMENT TEXT PRIMARY KEY,TIPUS_MOVIMENT TEXT,ESTAT TEXT,IMPORT TEXT,DATA_MOVIMENT TEXT)',
'payment_allocation(ID INTEGER PRIMARY KEY,UUID_PAYMENT TEXT,UUID_FACTURA TEXT,IMPORT_ASSIGNAT TEXT,TIPUS_ASSIGNACIO TEXT)',
'enrollment_fund_movement(ID INTEGER PRIMARY KEY,UUID_MOVEMENT TEXT,MOVEMENT_TYPE TEXT,UUID_PAYMENT TEXT,UUID_FACTURA TEXT,ID_FACTURA_LINIA INT,ID_INSC_ORIGEN INT,ID_INSC_DESTI INT,IMPORT TEXT,CURRENCY TEXT,REVERSES_UUID_MOVEMENT TEXT,UUID_OPERATION TEXT)',
'uc004_multiline_economic_event(UUID_FACTURA TEXT)',
'shared_receipt_fund_ownership(UUID_MOVEMENT TEXT,UUID_PAYMENT TEXT,SOURCE_TYPE TEXT)'
] as $schema)$db->exec('CREATE TABLE '.$schema);
$db->exec("INSERT INTO factura VALUES('inv','ISSUED','F1','A','180.00','legacy-invoice')");
$db->exec("INSERT INTO factura_linia VALUES(1,'inv',1,'INSCRIPCIO','11','100.00'),(2,'inv',2,'INSCRIPCIO','11','-20.00'),(3,'inv',3,'INSCRIPCIO','12','100.00')");
$db->beginTransaction();
$invoice=['UUID_FACTURA'=>'inv','ESTAT_FACTURA'=>'ISSUED','TIPUS_FACTURA'=>'F1','TIPUS_SERIE'=>'A','TOTAL'=>'180.00'];
function check(mixed $actual,mixed $expected,string $name):void{
    if($actual!==$expected)throw new RuntimeException($name.': '.json_encode($actual));
    echo "[PASS] $name\n";
}
function reject(callable $fn,string $name):void{
    try{$fn();}catch(SifException $e){if($e->getCode()===409){echo "[PASS] $name\n";return;}throw $e;}
    throw new RuntimeException($name);
}
$a=Ledger::read($db,$invoice);
check($a['targets'],[11=>['line'=>1,'due'=>8000,'paid'=>0,'date'=>null],12=>['line'=>3,'due'=>10000,'paid'=>0,'date'=>null]],'two members with exact discount and positive anchor');
$db->exec("INSERT INTO factura_linia VALUES(4,'inv',4,'FREE',NULL,'5.00')");
reject(fn()=>Ledger::read($db,$invoice),'unowned fiscal line rejected');
$db->exec("DELETE FROM factura_linia WHERE ID=4");
$db->exec("INSERT INTO factura VALUES('other','ISSUED','F1','A','20.00','legacy-other')");
$db->exec("INSERT INTO factura_linia VALUES(4,'other',1,'INSCRIPCIO','12','20.00')");
reject(fn()=>Ledger::read($db,$invoice),'unreconciled overlapping fiscal root rejected');
$db->exec("DELETE FROM factura_linia WHERE ID=4");
$db->exec("INSERT INTO payment_transaction VALUES('p','CHARGE','CONFIRMED','60.00','2026-12-28')");
$db->exec("INSERT INTO payment_allocation VALUES(1,'p','inv','60.00','INVOICE_PAYMENT')");
$db->exec("INSERT INTO enrollment_fund_movement VALUES(1,'m1','EXTERNAL_ALLOCATION','p','inv',1,NULL,11,'20.00','EUR',NULL,NULL),(2,'m2','EXTERNAL_ALLOCATION','p','inv',3,NULL,12,'40.00','EUR',NULL,NULL)");
$a=Ledger::read($db,$invoice);
check([$a['targets'][11]['paid'],$a['targets'][12]['paid']],[2000,4000],'one complete receipt attributed to two member anchors');
$db->exec("UPDATE enrollment_fund_movement SET ID_FACTURA_LINIA=2 WHERE ID=1");
reject(fn()=>Ledger::read($db,$invoice),'payment cannot use discount as positive anchor');
$db->exec("UPDATE enrollment_fund_movement SET ID_FACTURA_LINIA=1 WHERE ID=1");
$db->exec("UPDATE enrollment_fund_movement SET IMPORT='39.00' WHERE ID=2");
reject(fn()=>Ledger::read($db,$invoice),'missing receipt cent rejected');
$db->exec("UPDATE enrollment_fund_movement SET IMPORT='40.00' WHERE ID=2");
$db->exec("INSERT INTO factura_rectificacio VALUES('inv','rect')");
reject(fn()=>Ledger::read($db,$invoice),'unreconciled fiscal correction rejected');
$db->rollBack();
$db->beginTransaction();
$db->exec("INSERT INTO commercial_operation VALUES('pack-op','PACK_PAYMENT','IDPAG:901|PACK:42','180.00')");
$db->prepare("INSERT INTO commercial_operation_line VALUES('pack-a','pack-op',?,'80.00',1)")->execute([json_encode(['source_type'=>'INSCRIPCIO','source_id'=>11])]);
$db->prepare("INSERT INTO commercial_operation_line VALUES('pack-b','pack-op',?,'100.00',2)")->execute([json_encode(['source_type'=>'INSCRIPCIO','source_id'=>12])]);
$db->exec("INSERT INTO operation_line_invoice_link VALUES(1,'pack-a','MATERIALISED_AS','80.00'),(3,'pack-b','MATERIALISED_AS','100.00')");
check(Ledger::family($db,'inv',true),['operation'=>'pack-op','kind'=>'PACK','idpag'=>901,'source_id'=>42,'ids'=>[11,12]],'PACK owner derived from both immutable net links');
$family=Ledger::family($db,'inv',true);
$db->exec("INSERT INTO fact_rels VALUES('inv','PACK','42',NULL,901)");
$db->exec("INSERT INTO payment_transaction VALUES('p','CHARGE','CONFIRMED','60.00','2026-12-28')");
$db->exec("INSERT INTO payment_allocation VALUES(1,'p','inv','60.00','INVOICE_PAYMENT')");
$db->exec("INSERT INTO enrollment_fund_movement VALUES(1,'m1','EXTERNAL_ALLOCATION','p','inv',1,NULL,11,'20.00','EUR',NULL,'pack-op'),(2,'m2','EXTERNAL_ALLOCATION','p','inv',3,NULL,12,'40.00','EUR',NULL,'pack-op')");
$db->exec("INSERT INTO shared_receipt_fund_ownership VALUES('m1','p','PACK'),('m2','p','PACK')");
// Policy validates canonical receipt and invoice UUIDs in real operation.
$db->exec("UPDATE factura SET UUID_FACTURA='00000000-0000-4000-8000-000000000101' WHERE UUID_FACTURA='inv'");
$db->exec("UPDATE factura_linia SET UUID_FACTURA='00000000-0000-4000-8000-000000000101' WHERE UUID_FACTURA='inv'");
$db->exec("UPDATE fact_rels SET UUID_FACTURA='00000000-0000-4000-8000-000000000101'");
$db->exec("UPDATE payment_allocation SET UUID_FACTURA='00000000-0000-4000-8000-000000000101',UUID_PAYMENT='00000000-0000-4000-8000-000000000102'");
$db->exec("UPDATE enrollment_fund_movement SET UUID_FACTURA='00000000-0000-4000-8000-000000000101',UUID_PAYMENT='00000000-0000-4000-8000-000000000102',UUID_OPERATION='00000000-0000-4000-8000-000000000103'");
$db->exec("UPDATE payment_transaction SET UUID_PAYMENT='00000000-0000-4000-8000-000000000102'");
$db->exec("UPDATE shared_receipt_fund_ownership SET UUID_PAYMENT='00000000-0000-4000-8000-000000000102'");
$db->exec("UPDATE commercial_operation SET UUID_OPERATION='00000000-0000-4000-8000-000000000103'");
$db->exec("UPDATE commercial_operation_line SET UUID_OPERATION='00000000-0000-4000-8000-000000000103'");
$invoice['UUID_FACTURA']='00000000-0000-4000-8000-000000000101';
$family=Ledger::family($db,$invoice['UUID_FACTURA'],true);
$a=Ledger::read($db,$invoice,$family);
check([$a['targets'][11]['paid'],$a['targets'][12]['paid']],[2000,4000],'PACK root agrees with full specialist receipt and member balances');
$db->exec("DELETE FROM shared_receipt_fund_ownership WHERE UUID_MOVEMENT='m2'");
reject(fn()=>Ledger::read($db,$invoice,$family),'PACK root rejects an unowned commercial lot');
$db->exec("UPDATE operation_line_invoice_link SET LINKED_AMOUNT='81.00' WHERE UUID_LINE='pack-a'");
reject(fn()=>Ledger::family($db,$invoice['UUID_FACTURA'],true),'commercial linked net cannot differ from member fiscal net');
$db->rollBack();
echo "10 PASS / 0 FAIL (UC004 non-native member ledger)\n";
