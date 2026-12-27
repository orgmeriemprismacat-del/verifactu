<?php
declare(strict_types=1);
// Real isolated SQLite ledger. Only MySQL locking syntax is stripped;
// no production DB, signature, payment, document or Moodle operation.
require __DIR__.'/manual-historical-consumption-graph-no-db.php';

class Fac044CreditFixturePDO extends PDO {
    public function prepare(string $query,array $options=[]):PDOStatement|false
    {return parent::prepare(preg_replace('/ FOR UPDATE\b/i','',$query),$options);}
}
$db=new Fac044CreditFixturePDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
@$db->sqliteCreateFunction('DATABASE',static fn()=>'fixture',0);
@$db->sqliteCreateFunction('CONCAT',static fn(...$args)=>implode('',$args),-1);
@$db->sqliteCreateFunction('SHA2',static fn($s,$n)=>hash('sha256',$s),2);
@$db->sqliteCreateFunction('JSON_UNQUOTE',static fn($s)=>$s,1);
$db->exec("ATTACH DATABASE ':memory:' AS information_schema");
$db->exec('CREATE TABLE information_schema.VIEWS (TABLE_SCHEMA TEXT,TABLE_NAME TEXT)');
$db->exec('CREATE TABLE information_schema.TABLES (TABLE_SCHEMA TEXT,TABLE_NAME TEXT)');
$db->exec('CREATE TABLE enrollment_fund_movement (
 ID INTEGER PRIMARY KEY, UUID_MOVEMENT TEXT UNIQUE, MOVEMENT_TYPE TEXT, ID_INSC_ORIGEN INTEGER, ID_INSC_DESTI INTEGER,
 IMPORT TEXT,CURRENCY TEXT,UUID_PAYMENT TEXT,UUID_CREDIT TEXT,UUID_FACTURA TEXT,ID_FACTURA_LINIA INTEGER,
 SOURCE_UUID_FACTURA TEXT,DESTINATION_UUID_FACTURA TEXT,REVERSES_UUID_MOVEMENT TEXT)');
$db->exec('CREATE TABLE enrollment_fund_movement_provenance (
 ID INTEGER PRIMARY KEY, ORDRE INTEGER, UUID_MOVEMENT TEXT, UUID_SOURCE_MOVEMENT TEXT, RELATION_TYPE TEXT, IMPORT TEXT)');
$db->exec('CREATE TABLE payment_transaction (ID INTEGER PRIMARY KEY,UUID_PAYMENT TEXT,TIPUS_MOVIMENT TEXT,ESTAT TEXT,
 METODE TEXT,IMPORT TEXT,PROVIDER_REF TEXT,IDEMPOTENCY_KEY TEXT,PAYLOAD_HASH TEXT)');
$db->exec('CREATE TABLE payment_allocation (ID INTEGER PRIMARY KEY,UUID_PAYMENT TEXT,UUID_FACTURA TEXT,IMPORT_ASSIGNAT TEXT,TIPUS_ASSIGNACIO TEXT)');
$db->exec('CREATE TABLE factura (UUID_FACTURA TEXT,NUM_VISIBLE TEXT,TOTAL TEXT,ESTAT_FACTURA TEXT,DATA_EMISSIO TEXT,TIPUS_FACTURA TEXT)');
$db->exec('CREATE TABLE factura_linia (ID INTEGER PRIMARY KEY,UUID_FACTURA TEXT,SOURCE_TYPE TEXT,SOURCE_ID TEXT)');
$db->exec('CREATE TABLE credit_balance (UUID_CREDIT TEXT,UUID_FACTURA_ORIGEN TEXT,UUID_FACTURA_RECTIFICATIVA TEXT,
 HOLDER_TYPE TEXT,HOLDER_ID TEXT,IMPORT_ORIGINAL TEXT,IMPORT_DISPONIBLE TEXT,ESTAT TEXT)');
$db->exec('CREATE TABLE sif_audit_event (ID INTEGER PRIMARY KEY,RESOURCE_TYPE TEXT,CHANGESET_JSON TEXT)');
$put=static function(string $table,array $row)use($db):void{
    $q=$db->prepare('INSERT INTO '.$table.' ('.implode(',',array_keys($row)).') VALUES ('.implode(',',array_fill(0,count($row),'?')).')');
    $q->execute(array_values($row));
};
foreach([[21,101,201],[22,102,202],[23,103,203]] as [$f,$id,$line]){
    $put('factura',['UUID_FACTURA'=>uuid($f),'NUM_VISIBLE'=>(string)$f,'TOTAL'=>'50.00','ESTAT_FACTURA'=>'ISSUED','DATA_EMISSIO'=>'2026-01-01','TIPUS_FACTURA'=>'F1']);
    $put('factura_linia',['ID'=>$line,'UUID_FACTURA'=>uuid($f),'SOURCE_TYPE'=>'INSCRIPCIO','SOURCE_ID'=>(string)$id]);
}
$charge=array_replace(movement(1,1,'EXTERNAL_ALLOCATION',null,101,'50.00'),['UUID_PAYMENT'=>uuid(11),'UUID_FACTURA'=>uuid(21),'ID_FACTURA_LINIA'=>201]);
$create=array_replace(movement(2,2,'CREDIT_CREATE',101,null,'20.00'),['UUID_CREDIT'=>uuid(61),'UUID_FACTURA'=>uuid(21)]);
$app=array_replace(movement(3,3,'COMPENSATION_ALLOCATION',null,102,'15.00'),['UUID_PAYMENT'=>uuid(12),'UUID_CREDIT'=>uuid(61),'UUID_FACTURA'=>uuid(22),'ID_FACTURA_LINIA'=>202]);
$transfer=array_replace(movement(4,4,'INTERNAL_TRANSFER',102,103,'10.00'),['SOURCE_UUID_FACTURA'=>uuid(22),'DESTINATION_UUID_FACTURA'=>uuid(23)]);
foreach([$charge,$create,$app,$transfer] as $m)$put('enrollment_fund_movement',$m);
foreach([edge(2,1,'20.00'),edge(4,3,'10.00')] as $i=>$e)$put('enrollment_fund_movement_provenance',['ID'=>$i+1,'ORDRE'=>1]+$e);
$put('payment_transaction',['ID'=>1,'UUID_PAYMENT'=>uuid(11),'TIPUS_MOVIMENT'=>'CHARGE','ESTAT'=>'CONFIRMED','METODE'=>'TRANSFERENCIA','IMPORT'=>'50.00','PROVIDER_REF'=>'bank-1','IDEMPOTENCY_KEY'=>'c1','PAYLOAD_HASH'=>str_repeat('a',64)]);
$put('payment_transaction',['ID'=>2,'UUID_PAYMENT'=>uuid(12),'TIPUS_MOVIMENT'=>'COMPENSATION','ESTAT'=>'CONFIRMED','METODE'=>'COMPENSACIO','IMPORT'=>'15.00','PROVIDER_REF'=>uuid(61),'IDEMPOTENCY_KEY'=>'app1','PAYLOAD_HASH'=>str_repeat('b',64)]);
$put('payment_allocation',['ID'=>1,'UUID_PAYMENT'=>uuid(11),'UUID_FACTURA'=>uuid(21),'IMPORT_ASSIGNAT'=>'50.00','TIPUS_ASSIGNACIO'=>'INVOICE_PAYMENT']);
$put('payment_allocation',['ID'=>2,'UUID_PAYMENT'=>uuid(12),'UUID_FACTURA'=>uuid(22),'IMPORT_ASSIGNAT'=>'15.00','TIPUS_ASSIGNACIO'=>'CREDIT_COMPENSATION']);
$put('credit_balance',['UUID_CREDIT'=>uuid(61),'UUID_FACTURA_ORIGEN'=>uuid(21),'UUID_FACTURA_RECTIFICATIVA'=>null,
    'HOLDER_TYPE'=>'STUDENT','HOLDER_ID'=>'fixture','IMPORT_ORIGINAL'=>'20.00','IMPORT_DISPONIBLE'=>'5.00','ESTAT'=>'ACTIVE']);
$read=static fn()=>\Prisma\Sif\Service\ManualHistoricalConsumptionGraph::observe($db,
    $db->query('SELECT * FROM enrollment_fund_movement WHERE ID_INSC_DESTI=102 OR ID_INSC_ORIGEN=102 ORDER BY UUID_MOVEMENT')->fetchAll(PDO::FETCH_ASSOC),[102],false);
$history=$read();
assertSameValue(\Prisma\Sif\Service\ManualHistoricalConsumptionGraph::originalPaid($history['graph'],[102=>'5.00']),[102=>'15.00']);
$proof=$history['graph']['credit_proof'][uuid(61)];
assertSameValue($proof['native_lineage']['original_receipts'],[uuid(11)]);
$out=\Prisma\Sif\Service\ManualHistoricalConsumptionGraph::observe($db,
    $db->query('SELECT * FROM enrollment_fund_movement WHERE ID_INSC_DESTI=101 OR ID_INSC_ORIGEN=101 ORDER BY UUID_MOVEMENT')->fetchAll(PDO::FETCH_ASSOC),[101],false);
assertSameValue(\Prisma\Sif\Service\ManualHistoricalConsumptionGraph::originalPaid($out['graph'],[101=>'30.00']),[101=>'50.00']);
assertSameValue(array_keys($out['graph']['credit_proof'][uuid(61)]['external_history'][uuid(3)]['movements']),[uuid(3),uuid(4)]);
$db->exec("UPDATE payment_allocation SET IMPORT_ASSIGNAT='14.99' WHERE ID=2");
rejects($read);
$db->exec("UPDATE payment_allocation SET IMPORT_ASSIGNAT='15.00' WHERE ID=2");
$db->exec("UPDATE credit_balance SET IMPORT_DISPONIBLE='4.99'");
rejects($read);
$db->exec("UPDATE credit_balance SET IMPORT_DISPONIBLE='5.00'");
$db->exec("UPDATE enrollment_fund_movement SET SOURCE_UUID_FACTURA='".uuid(21)."' WHERE ID=4");
rejects($read);
echo "Native incoming compensation, exact credit balance, assigned receipt and scoped successive transfer: OK\n";

$db->exec("UPDATE enrollment_fund_movement SET SOURCE_UUID_FACTURA='".uuid(22)."' WHERE ID=4");
$incoming=static fn()=>\Prisma\Sif\Service\ManualHistoricalConsumptionGraph::observe($db,
    $db->query('SELECT * FROM enrollment_fund_movement WHERE ID_INSC_DESTI=103 OR ID_INSC_ORIGEN=103 ORDER BY UUID_MOVEMENT')->fetchAll(PDO::FETCH_ASSOC),[103],false);
$history=$incoming();
assertSameValue($history['lots'],[]);
assertSameValue(array_keys($history['graph']['external_roots']),[uuid(3)]);
assertSameValue(\Prisma\Sif\Service\ManualHistoricalConsumptionGraph::originalPaid($history['graph'],[103=>'10.00']),[103=>'0.00']);
$second=array_replace(movement(5,5,'INTERNAL_TRANSFER',101,103,'25.00'),['SOURCE_UUID_FACTURA'=>uuid(21),'DESTINATION_UUID_FACTURA'=>uuid(23)]);
$put('enrollment_fund_movement',$second);
$put('enrollment_fund_movement_provenance',['ID'=>3,'ORDRE'=>1]+edge(5,1,'25.00'));
$history=$incoming();
// Original charge backing shares a credit exit; both histories are closed.
assertSameValue($history['lots'],[]);
assertSameValue(array_keys($history['graph']['external_roots']),[uuid(1),uuid(3)]);
assertSameValue(\Prisma\Sif\Service\ManualHistoricalConsumptionGraph::originalPaid($history['graph'],[103=>'35.00']),[103=>'0.00']);
assertSameValue(\Prisma\Sif\Service\ManualHistoricalConsumptionGraph::externalIngressCents($history['graph'],[103=>'35.00']),3500);
$db->exec("UPDATE payment_transaction SET PAYLOAD_HASH=NULL WHERE ID=1");
rejects($incoming);
$db->exec("UPDATE payment_transaction SET PAYLOAD_HASH='".str_repeat('a',64)."' WHERE ID=1");
$db->exec("UPDATE payment_allocation SET IMPORT_ASSIGNAT='49.99' WHERE ID=1");
rejects($incoming);
$db->exec("UPDATE payment_allocation SET IMPORT_ASSIGNAT='50.00' WHERE ID=1");
$db->exec("UPDATE enrollment_fund_movement SET SOURCE_UUID_FACTURA=NULL,DESTINATION_UUID_FACTURA=NULL WHERE ID=5");
rejects($incoming);
$db->exec("UPDATE enrollment_fund_movement SET SOURCE_UUID_FACTURA='".uuid(21)."',DESTINATION_UUID_FACTURA='".uuid(23)."' WHERE ID=5");
$db->exec("UPDATE enrollment_fund_movement_provenance SET IMPORT='31.00' WHERE ID=3");
rejects($incoming);
echo "Foreign charge and compensation roots remain contextual; rejects incomplete receipt, unscoped and overdrawn transfers: OK\n";
