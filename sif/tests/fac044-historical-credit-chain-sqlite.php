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
 METODE TEXT,IMPORT TEXT,PROVIDER_REF TEXT,IDEMPOTENCY_KEY TEXT,PAYLOAD_HASH TEXT,IDPAG INTEGER)');
$db->exec('CREATE TABLE payment_allocation (ID INTEGER PRIMARY KEY,UUID_PAYMENT TEXT,UUID_FACTURA TEXT,IMPORT_ASSIGNAT TEXT,TIPUS_ASSIGNACIO TEXT)');
$db->exec('CREATE TABLE factura (UUID_FACTURA TEXT,NUM_VISIBLE TEXT,TOTAL TEXT,ESTAT_FACTURA TEXT,DATA_EMISSIO TEXT,TIPUS_FACTURA TEXT)');
$db->exec('CREATE TABLE factura_rectificacio (UUID_FACTURA_RECTIFICADA TEXT,UUID_FACTURA_RECTIFICATIVA TEXT)');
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
// Transfer read: the same historical receipt remains attached to its original
// fiscal root; the debit and credit use the actual movement/provenance.
$db->beginTransaction();
// The wallet must re-read the actual compensation row beneath the
// CONSUMES projection, retain its credit identity, and use the destination
// fiscal scope for the arrival rather than the original compensation invoice.
$snapshot=\Prisma\Sif\Service\TransitionalEnrollmentFundSnapshot::class;
$readOnly=new \Prisma\Sif\Service\StudentWalletHistoricalReadEvidence(static fn()=>[]);
$storedApp=$db->query("SELECT * FROM enrollment_fund_movement WHERE ID=3")->fetch(PDO::FETCH_ASSOC);
assertSameValue($snapshot::compensationMovement($db,$storedApp+['CONSUMED_IMPORT'=>'10.00','ORIGINAL_UUID_MOVEMENT'=>uuid(3)]),$storedApp);
assertSameValue($readOnly->scope($db,$storedApp),['source'=>null,'destination'=>uuid(22)]);
assertSameValue($readOnly->scope($db,$transfer),['source'=>uuid(22),'destination'=>uuid(23)]);
assertSameValue($readOnly->restricted(),true);
try{$snapshot::compensationMovement($db,array_replace($storedApp,['UUID_CREDIT'=>uuid(99)]));throw new RuntimeException('Expected wallet compensation rejection');}
catch(DomainException){}
assertSameValue($db->query("SELECT * FROM enrollment_fund_movement WHERE ID=3")->fetch(PDO::FETCH_ASSOC),$storedApp);
echo "Wallet: physical compensation context and indirect destination scope verified without writes: OK\n";
foreach(['TIPUS_SERIE TEXT DEFAULT "A"','IDEMPOTENCY_KEY TEXT DEFAULT "legacy"'] as $col)$db->exec('ALTER TABLE factura ADD COLUMN '.$col);
foreach(['ORDRE INT DEFAULT 1','TOTAL TEXT DEFAULT "50.00"'] as $col)$db->exec('ALTER TABLE factura_linia ADD COLUMN '.$col);
$savedEnv=[];foreach(['SIF_ENV'=>'development','SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_DEV'=>'1','SIF_REDSYS_COURSE_CUTOVER_ENABLED'=>'1',
    'SIF_REDSYS_COURSE_LEGACY_DRAIN_CONFIRMED'=>'1','SIF_AEAT_ENABLED'=>'0','SIF_FISCAL_QR_ENABLED'=>'0'] as $k=>$v){$savedEnv[$k]=getenv($k);putenv($k.'='.$v);}
$transferReader=\Prisma\Sif\Service\HistoricalInvoiceTransferReconciliation::class;
$entries=$transferReader::forMembers($db,[102,103]);
assertSameValue($transferReader::deltas($entries,[uuid(22)=>[102=>202],uuid(23)=>[103=>203]]),
    [uuid(22)=>[102=>-1000],uuid(23)=>[103=>1000]]);
assertSameValue($transferReader::deltas($entries,[uuid(23)=>[103=>203]]),[uuid(23)=>[103=>1000]]);
rejects(fn()=>$transferReader::deltas($entries,[uuid(23)=>[103=>999]]));
$db->exec("UPDATE enrollment_fund_movement SET SOURCE_UUID_FACTURA='".uuid(21)."' WHERE ID=4");
rejects(fn()=>$transferReader::forMembers($db,[102,103]));
$db->rollBack();foreach($savedEnv as $k=>$v)putenv($v===false?$k:$k.'='.$v);
echo "Historical invoice transfer: exact source debit, destination credit, isolated sibling and wrong source/line rejection: OK\n";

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

// Foreign charge with no ledger fiscal pointer, but existing exact fiscal
// allocation and immutable issuance/member relation. The same receipt has
// another purchase. Neither physical root may become a local receipt.
$db->exec('CREATE TABLE factura_registres (UUID_FACTURA TEXT,TIPUS_REGISTRE TEXT)');
$db->exec('CREATE TABLE fact_rels (UUID_FACTURA TEXT,SOURCE_TYPE TEXT,SOURCE_ID TEXT,RELATION_TYPE TEXT)');
foreach([[24,104,204],[25,105,205],[26,106,206],[27,104,207]] as [$f,$id,$line]){
    $put('factura',['UUID_FACTURA'=>uuid($f),'NUM_VISIBLE'=>(string)$f,'TOTAL'=>'50.00','ESTAT_FACTURA'=>'ISSUED','DATA_EMISSIO'=>'2026-01-01','TIPUS_FACTURA'=>'F1']);
    $put('factura_linia',['ID'=>$line,'UUID_FACTURA'=>uuid($f),'SOURCE_TYPE'=>'INSCRIPCIO','SOURCE_ID'=>(string)$id]);
    $put('factura_registres',['UUID_FACTURA'=>uuid($f),'TIPUS_REGISTRE'=>'ALTA']);
    $put('fact_rels',['UUID_FACTURA'=>uuid($f),'SOURCE_TYPE'=>'INSCRIPCIO','SOURCE_ID'=>(string)$id,'RELATION_TYPE'=>'ORIGIN']);
}
$unbound=array_replace(movement(10,10,'EXTERNAL_ALLOCATION',null,104,'20.00'),['UUID_PAYMENT'=>uuid(13)]);
$other=array_replace(movement(11,11,'EXTERNAL_ALLOCATION',null,106,'30.00'),['UUID_PAYMENT'=>uuid(13),'UUID_FACTURA'=>uuid(26),'ID_FACTURA_LINIA'=>206]);
$move=array_replace(movement(12,12,'INTERNAL_TRANSFER',104,105,'15.00'),['SOURCE_UUID_FACTURA'=>uuid(24),'DESTINATION_UUID_FACTURA'=>uuid(25)]);
foreach([$unbound,$other,$move] as $m)$put('enrollment_fund_movement',$m);
$put('enrollment_fund_movement_provenance',['ID'=>10,'ORDRE'=>1]+edge(12,10,'15.00'));
$put('payment_transaction',['ID'=>3,'UUID_PAYMENT'=>uuid(13),'TIPUS_MOVIMENT'=>'CHARGE','ESTAT'=>'CONFIRMED','METODE'=>'TRANSFERENCIA','IMPORT'=>'50.00','PROVIDER_REF'=>'bank-2','IDEMPOTENCY_KEY'=>'c2','PAYLOAD_HASH'=>str_repeat('c',64)]);
foreach([[3,24,'20.00'],[4,26,'30.00']] as [$i,$f,$n])$put('payment_allocation',['ID'=>$i,'UUID_PAYMENT'=>uuid(13),'UUID_FACTURA'=>uuid($f),'IMPORT_ASSIGNAT'=>$n,'TIPUS_ASSIGNACIO'=>'INVOICE_PAYMENT']);
$unlinked=static fn()=>\Prisma\Sif\Service\ManualHistoricalConsumptionGraph::observe($db,
    $db->query('SELECT * FROM enrollment_fund_movement WHERE ID_INSC_DESTI=105 OR ID_INSC_ORIGEN=105')->fetchAll(PDO::FETCH_ASSOC),[105],false);
$before=$db->query('SELECT * FROM enrollment_fund_movement ORDER BY ID')->fetchAll(PDO::FETCH_ASSOC);
$ev=$unlinked();
assertSameValue($ev['lots'],[]);
assertSameValue(array_keys($ev['graph']['external_roots']),[uuid(10)]);
assertSameValue($ev['graph']['external_roots'][uuid(10)]['UUID_FACTURA'],uuid(24));
assertSameValue(count($ev['graph']['external_cash_receipts'][uuid(13)]['physical_movements']),2);
assertSameValue(\Prisma\Sif\Service\ManualHistoricalConsumptionGraph::originalPaid($ev['graph'],[105=>'15.00']),[105=>'0.00']);
assertSameValue($db->query('SELECT * FROM enrollment_fund_movement ORDER BY ID')->fetchAll(PDO::FETCH_ASSOC),$before);
$db->exec("UPDATE fact_rels SET RELATION_TYPE='OTHER' WHERE UUID_FACTURA='".uuid(24)."'");
rejects($unlinked);
$db->exec("UPDATE fact_rels SET RELATION_TYPE='ORIGIN' WHERE UUID_FACTURA='".uuid(24)."'");
$db->exec("UPDATE payment_allocation SET IMPORT_ASSIGNAT='19.99' WHERE ID=3");
rejects($unlinked);
$db->exec("UPDATE payment_allocation SET IMPORT_ASSIGNAT='20.00' WHERE ID=3");
$put('factura_linia',['ID'=>208,'UUID_FACTURA'=>uuid(24),'SOURCE_TYPE'=>'INSCRIPCIO','SOURCE_ID'=>'104']);
rejects($unlinked);$db->exec('DELETE FROM factura_linia WHERE ID=208');
$db->exec("UPDATE enrollment_fund_movement_provenance SET IMPORT='20.01' WHERE ID=10");
rejects($unlinked);$db->exec("UPDATE enrollment_fund_movement_provenance SET IMPORT='15.00' WHERE ID=10");
// Later append-only single binding: it takes precedence over derivation.
$db->exec('CREATE TABLE historical_fund_fiscal_link (UUID_MOVEMENT TEXT,UUID_FACTURA TEXT,ID_FACTURA_LINIA INTEGER)');
$put('historical_fund_fiscal_link',['UUID_MOVEMENT'=>uuid(10),'UUID_FACTURA'=>uuid(24),'ID_FACTURA_LINIA'=>204]);
$db->exec("CREATE VIEW enrollment_fund_movement_fiscal AS SELECT m.ID,m.UUID_MOVEMENT,m.MOVEMENT_TYPE,m.ID_INSC_ORIGEN,m.ID_INSC_DESTI,
    m.IMPORT,m.CURRENCY,m.UUID_PAYMENT,m.UUID_CREDIT,COALESCE(m.UUID_FACTURA,l.UUID_FACTURA) AS UUID_FACTURA,
    COALESCE(m.ID_FACTURA_LINIA,l.ID_FACTURA_LINIA) AS ID_FACTURA_LINIA,m.SOURCE_UUID_FACTURA,m.DESTINATION_UUID_FACTURA,m.REVERSES_UUID_MOVEMENT
    FROM enrollment_fund_movement m LEFT JOIN historical_fund_fiscal_link l ON l.UUID_MOVEMENT=m.UUID_MOVEMENT");
foreach(['historical_fund_fiscal_link','enrollment_fund_movement_fiscal'] as $name)$put('information_schema.TABLES',['TABLE_SCHEMA'=>'fixture','TABLE_NAME'=>$name]);
$ev=$unlinked();
assertSameValue($ev['graph']['external_cash_receipts'][uuid(13)]['fiscal_bindings'][uuid(10)][0]['UUID_FACTURA'],uuid(24));
$db->exec('UPDATE historical_fund_fiscal_link SET ID_FACTURA_LINIA=206');rejects($unlinked);
$db->exec('UPDATE historical_fund_fiscal_link SET ID_FACTURA_LINIA=204');
echo "External unlinked CASH: exact pre-existing fiscal allocation, mixed bank receipt and immutable single link; no writes: OK\n";
$db->exec('DELETE FROM historical_fund_fiscal_link');
$db->exec('CREATE TABLE historical_fund_fiscal_slice (UUID_MOVEMENT TEXT,UUID_FACTURA TEXT,ID_FACTURA_LINIA INTEGER,IMPORT TEXT,UUID_LOT TEXT)');
$db->exec('CREATE VIEW historical_fund_fiscal_binding AS SELECT UUID_MOVEMENT,UUID_FACTURA,ID_FACTURA_LINIA,IMPORT FROM historical_fund_fiscal_slice');
$db->exec("CREATE VIEW enrollment_fund_movement_fiscal_attribution AS
    SELECT m.*,NULL AS ORIGINAL_AMOUNT,NULL AS FISCAL_SLICE_ID FROM enrollment_fund_movement_fiscal m
        WHERE NOT EXISTS (SELECT 1 FROM historical_fund_fiscal_slice s WHERE s.UUID_MOVEMENT=m.UUID_MOVEMENT)
    UNION ALL SELECT m.ID,m.UUID_MOVEMENT,m.MOVEMENT_TYPE,m.ID_INSC_ORIGEN,m.ID_INSC_DESTI,
        s.IMPORT,m.CURRENCY,m.UUID_PAYMENT,m.UUID_CREDIT,s.UUID_FACTURA,s.ID_FACTURA_LINIA,
        m.SOURCE_UUID_FACTURA,m.DESTINATION_UUID_FACTURA,m.REVERSES_UUID_MOVEMENT,
        m.IMPORT,m.UUID_MOVEMENT||':'||s.ID_FACTURA_LINIA
        FROM enrollment_fund_movement m JOIN historical_fund_fiscal_slice s ON s.UUID_MOVEMENT=m.UUID_MOVEMENT");
$db->exec("CREATE VIEW enrollment_fund_movement_logical_lot AS
    SELECT a.ID,COALESCE(s.UUID_LOT,a.UUID_MOVEMENT) AS UUID_MOVEMENT,a.MOVEMENT_TYPE,a.ID_INSC_ORIGEN,a.ID_INSC_DESTI,
        a.IMPORT,a.CURRENCY,a.UUID_PAYMENT,a.UUID_CREDIT,a.UUID_FACTURA,a.ID_FACTURA_LINIA,
        a.SOURCE_UUID_FACTURA,a.DESTINATION_UUID_FACTURA,a.REVERSES_UUID_MOVEMENT,
        a.UUID_MOVEMENT AS ORIGINAL_UUID_MOVEMENT,s.ID_FACTURA_LINIA AS SOURCE_FISCAL_LINE_ID
        FROM enrollment_fund_movement_fiscal_attribution a LEFT JOIN historical_fund_fiscal_slice s
        ON a.UUID_MOVEMENT=s.UUID_MOVEMENT AND a.ID_FACTURA_LINIA=s.ID_FACTURA_LINIA");
$db->exec('ALTER TABLE enrollment_fund_movement_provenance ADD SOURCE_FISCAL_LINE_ID INTEGER');
$db->exec("CREATE VIEW enrollment_fund_provenance_logical_lot AS SELECT p.ID,p.ORDRE,p.UUID_MOVEMENT,
    COALESCE(s.UUID_LOT,p.UUID_SOURCE_MOVEMENT) AS UUID_SOURCE_MOVEMENT,p.RELATION_TYPE,p.IMPORT,p.SOURCE_FISCAL_LINE_ID,
    p.UUID_SOURCE_MOVEMENT AS ORIGINAL_UUID_SOURCE_MOVEMENT FROM enrollment_fund_movement_provenance p
    LEFT JOIN historical_fund_fiscal_slice s ON s.UUID_MOVEMENT=p.UUID_SOURCE_MOVEMENT AND s.ID_FACTURA_LINIA=p.SOURCE_FISCAL_LINE_ID");
foreach(['historical_fund_fiscal_slice','historical_fund_fiscal_binding','enrollment_fund_movement_fiscal_attribution'] as $name)$put('information_schema.TABLES',['TABLE_SCHEMA'=>'fixture','TABLE_NAME'=>$name]);
foreach(['enrollment_fund_movement_logical_lot','enrollment_fund_provenance_logical_lot'] as $name)$put('information_schema.VIEWS',['TABLE_SCHEMA'=>'fixture','TABLE_NAME'=>$name]);
$split1=\Prisma\Sif\Repository\HistoricalFiscalLotProvenanceRepository::lotUuid(uuid(10),204);
$split2=\Prisma\Sif\Repository\HistoricalFiscalLotProvenanceRepository::lotUuid(uuid(10),207);
foreach([[24,204,'15.00',$split1],[27,207,'5.00',$split2]] as [$f,$line,$n,$logical])$put('historical_fund_fiscal_slice',[
    'UUID_MOVEMENT'=>uuid(10),'UUID_FACTURA'=>uuid($f),'ID_FACTURA_LINIA'=>$line,'IMPORT'=>$n,'UUID_LOT'=>$logical]);
$db->exec("UPDATE payment_allocation SET IMPORT_ASSIGNAT='15.00' WHERE ID=3");
$put('payment_allocation',['ID'=>5,'UUID_PAYMENT'=>uuid(13),'UUID_FACTURA'=>uuid(27),'IMPORT_ASSIGNAT'=>'5.00','TIPUS_ASSIGNACIO'=>'INVOICE_PAYMENT']);
// Original scoped consumer now uniquely identifies the missing source line
// for contextual observation; no raw edge or physical movement is rewritten.
$inferred=$unlinked();
assertSameValue($inferred['graph']['edges'][0]['UUID_SOURCE_MOVEMENT'],$split1);
assertSameValue($inferred['graph']['edges'][0]['CONTEXTUAL_SOURCE_FISCAL_LINE_ID'],204);
assertSameValue($db->query('SELECT SOURCE_FISCAL_LINE_ID FROM enrollment_fund_movement_provenance WHERE ID=10')->fetchColumn(),null);
assertSameValue(\Prisma\Sif\Service\ManualHistoricalConsumptionGraph::originalPaid($inferred['graph'],[105=>'15.00']),[105=>'0.00']);
$db->exec('UPDATE enrollment_fund_movement_provenance SET SOURCE_FISCAL_LINE_ID=204 WHERE ID=10');
$ev=$unlinked();
assertSameValue($ev['graph']['external_roots'][$split2]['IMPORT'],'5.00');
assertSameValue($ev['graph']['edges'][0]['UUID_SOURCE_MOVEMENT'],$split1);
assertSameValue(\Prisma\Sif\Service\ManualHistoricalConsumptionGraph::originalPaid($ev['graph'],[105=>'15.00']),[105=>'0.00']);
$db->exec('UPDATE enrollment_fund_movement_provenance SET SOURCE_FISCAL_LINE_ID=207 WHERE ID=10');rejects($unlinked);
$db->exec('UPDATE enrollment_fund_movement_provenance SET SOURCE_FISCAL_LINE_ID=204 WHERE ID=10');
$db->exec("UPDATE historical_fund_fiscal_slice SET IMPORT='4.99' WHERE ID_FACTURA_LINIA=207");rejects($unlinked);
echo "Foreign split fiscal attribution: exact physical source line and complete receipt conservation: OK\n";
$db->exec("UPDATE historical_fund_fiscal_slice SET IMPORT='5.00' WHERE ID_FACTURA_LINIA=207");
$db->beginTransaction();
try{
    $cash=\Prisma\Sif\Service\RefundRegistrationMonetaryLineage::inspectExternalHistoricalCashReceipt($db,uuid(13));
    $partition=\Prisma\Sif\Service\RefundRegistrationMonetaryLineage::partitionHistoricalCashReceipt($cash,[$other],[106],[uuid(26)]);
    assertSameValue($partition['local_cents'],3000);
    assertSameValue($partition['receipt']['IMPORT'],'50.00');
    assertSameValue(array_column($partition['local_allocations'],'UUID_FACTURA'),[uuid(26)]);
    $localAlloc=array_map(static fn($a)=>['UUID_PAYMENT'=>$a['UUID_PAYMENT'],'UUID_FACTURA'=>$a['UUID_FACTURA'],
        'IMPORT_ASSIGNAT'=>$a['IMPORT_ASSIGNAT'],'TIPUS_ASSIGNACIO'=>$a['TIPUS_ASSIGNACIO']],$partition['local_allocations']);
    $lines=[206=>['uuid_factura'=>uuid(26),'id_insc'=>106,'net_cents'=>5000]];
    $invoices=[uuid(26)=>['net_cents'=>5000,'issue_order'=>1]];
    $family=\Prisma\Sif\Service\ManualHistoricalReceiptFamily::reconcile([uuid(13)=>$partition['receipt']],[$other],
        [uuid(13)=>$localAlloc],[106=>'30.00'],$lines,$invoices,[uuid(13)=>$partition]);
    assertSameValue($family['allocated'][uuid(13)][uuid(26)],3000);
    rejects(fn()=>\Prisma\Sif\Service\ManualHistoricalReceiptFamily::route(uuid(13),$family,$lines));
    rejects(fn()=>\Prisma\Sif\Service\ManualHistoricalReceiptFamily::reconcile([uuid(13)=>$partition['receipt']],[$other],
        [],[106=>'30.00'],$lines,$invoices,[uuid(13)=>$partition]));

    rejects(fn()=>\Prisma\Sif\Service\RefundRegistrationMonetaryLineage::partitionHistoricalCashReceipt($cash,[$other],[104,106],[uuid(24),uuid(26),uuid(27)]));
    $cash['receipt']['IDPAG']=3000;
    rejects(fn()=>\Prisma\Sif\Service\RefundRegistrationMonetaryLineage::partitionHistoricalCashReceipt($cash,[$other],[106],[uuid(26)]));
}finally{$db->rollBack();}
echo "Already allocated mixed CHARGE: context partition leaves other purchase's fiscal capacity untouched: OK\n";

use Prisma\Sif\Repository\HistoricalFiscalLotProvenanceRepository as Durable;
$db->exec('UPDATE enrollment_fund_movement_provenance SET SOURCE_FISCAL_LINE_ID=NULL WHERE ID=10');
$local=\Prisma\Sif\Service\ManualHistoricalConsumptionGraph::observe($db,
    $db->query('SELECT * FROM enrollment_fund_movement_fiscal_attribution WHERE ID_INSC_DESTI IN (104,106) OR ID_INSC_ORIGEN IN (104,106) ORDER BY UUID_MOVEMENT,ID_FACTURA_LINIA')->fetchAll(PDO::FETCH_ASSOC),[104,106],false);
$scopes=Durable::consumptionCandidates($local['graph'],uuid(13),[104,106]);
assertSameValue(count($scopes),1);
assertSameValue($scopes[0]['logical_lot'],$split1);
assertSameValue(Durable::consumptionCandidates($inferred['graph'],uuid(13),[105]),[]);
assertSameValue(Durable::consumptionCandidates($local['graph'],uuid(11),[104,106]),[]);
$db->beginTransaction();rejects(fn()=>Durable::lockEnrollment($db,104));$db->rollBack();
$db->exec('CREATE TABLE historical_fund_consumption_scope(PROVENANCE_ID INTEGER PRIMARY KEY,UUID_SOURCE_MOVEMENT TEXT,ID_FACTURA_LINIA INTEGER,COMMAND_ID TEXT,EVIDENCE_SHA256 TEXT)');
$put('information_schema.TABLES',['TABLE_SCHEMA'=>'fixture','TABLE_NAME'=>'historical_fund_consumption_scope']);
$db->exec('DROP VIEW enrollment_fund_provenance_logical_lot');
$db->exec("CREATE VIEW enrollment_fund_provenance_logical_lot AS SELECT p.ID,p.ORDRE,p.UUID_MOVEMENT,
    COALESCE(s.UUID_LOT,p.UUID_SOURCE_MOVEMENT) AS UUID_SOURCE_MOVEMENT,p.RELATION_TYPE,p.IMPORT,
    COALESCE(p.SOURCE_FISCAL_LINE_ID,h.ID_FACTURA_LINIA) AS SOURCE_FISCAL_LINE_ID,
    p.UUID_SOURCE_MOVEMENT AS ORIGINAL_UUID_SOURCE_MOVEMENT FROM enrollment_fund_movement_provenance p
    LEFT JOIN historical_fund_consumption_scope h ON h.PROVENANCE_ID=p.ID AND h.UUID_SOURCE_MOVEMENT=p.UUID_SOURCE_MOVEMENT
    LEFT JOIN historical_fund_fiscal_slice s ON s.UUID_MOVEMENT=p.UUID_SOURCE_MOVEMENT AND s.ID_FACTURA_LINIA=COALESCE(p.SOURCE_FISCAL_LINE_ID,h.ID_FACTURA_LINIA)");
$db->beginTransaction();
rejects(fn()=>Durable::appendConsumptionScopes($db,uuid(100),[array_replace($scopes[0],['cents'=>1499])]));
Durable::appendConsumptionScopes($db,uuid(100),$scopes);
assertSameValue(Durable::committedConsumptionScopes($db,uuid(100),$scopes),true);
assertSameValue(Durable::pendingConsumptionScopes($db,$local['graph'],uuid(13),[104,106]),[]);
assertSameValue($db->query('SELECT SOURCE_FISCAL_LINE_ID FROM enrollment_fund_movement_provenance WHERE ID=10')->fetchColumn(),null);
Durable::lockEnrollment($db,104);
assertSameValue($db->query('SELECT IMPORT FROM enrollment_fund_provenance_logical_lot WHERE ID=10')->fetchColumn(),'15.00');
rejects(fn()=>Durable::appendConsumptionScopes($db,uuid(101),$scopes));
$db->rollBack();
assertSameValue(Durable::committedConsumptionScopes($db,uuid(100),$scopes),false);
echo "Durable historical consumption: exact scope, replay, immutable original, rollback: OK\n";

use Prisma\Sif\Service\HistoricalCompensationFiscalAttribution as Comp;
putenv("SIF_ENV=development");
$db->exec("UPDATE enrollment_fund_movement_provenance SET IMPORT='25.00' WHERE ID=3");
$db->exec('ALTER TABLE factura_linia ADD TOTAL TEXT');
$db->exec("UPDATE factura_linia SET TOTAL='50.00'");
$put('factura_registres',['UUID_FACTURA'=>uuid(22),'TIPUS_REGISTRE'=>'ALTA']);
$put('fact_rels',['UUID_FACTURA'=>uuid(22),'SOURCE_TYPE'=>'INSCRIPCIO','SOURCE_ID'=>'102','RELATION_TYPE'=>'ORIGIN']);
$db->exec('UPDATE enrollment_fund_movement SET UUID_FACTURA=NULL,ID_FACTURA_LINIA=NULL WHERE ID=3');
$historical=$read();
$ev=['payment'=>$db->query('SELECT * FROM payment_transaction WHERE ID=2')->fetch(PDO::FETCH_ASSOC),
    'scope'=>['member_ids'=>[102]],'lots'=>$historical['lots'],'consumption_graph'=>$historical['graph']];
$bindings=Comp::candidates($db,$ev);
assertSameValue(count($bindings),1);
assertSameValue($bindings[0]['uuid_factura'],uuid(22));
assertSameValue($bindings[0]['amount_cents'],1500);
rejects(fn()=>Comp::candidates($db,array_replace($ev,['scope'=>['member_ids'=>[103]]])));
$db->exec('CREATE TABLE historical_compensation_fiscal_binding(UUID_MOVEMENT TEXT PRIMARY KEY,UUID_FACTURA TEXT,ID_FACTURA_LINIA INTEGER,COMMAND_ID TEXT,EVIDENCE_SHA256 TEXT)');
$put('information_schema.TABLES',['TABLE_SCHEMA'=>'fixture','TABLE_NAME'=>'historical_compensation_fiscal_binding']);
$db->exec('DROP VIEW enrollment_fund_movement_fiscal');
$db->exec("CREATE VIEW enrollment_fund_movement_fiscal AS SELECT m.ID,m.UUID_MOVEMENT,m.MOVEMENT_TYPE,m.ID_INSC_ORIGEN,m.ID_INSC_DESTI,
    m.IMPORT,m.CURRENCY,m.UUID_PAYMENT,m.UUID_CREDIT,COALESCE(m.UUID_FACTURA,l.UUID_FACTURA,c.UUID_FACTURA) AS UUID_FACTURA,
    COALESCE(m.ID_FACTURA_LINIA,l.ID_FACTURA_LINIA,c.ID_FACTURA_LINIA) AS ID_FACTURA_LINIA,m.SOURCE_UUID_FACTURA,m.DESTINATION_UUID_FACTURA,m.REVERSES_UUID_MOVEMENT
    FROM enrollment_fund_movement m LEFT JOIN historical_fund_fiscal_link l ON l.UUID_MOVEMENT=m.UUID_MOVEMENT
    LEFT JOIN historical_compensation_fiscal_binding c ON c.UUID_MOVEMENT=m.UUID_MOVEMENT");
$before=$db->query('SELECT * FROM enrollment_fund_movement ORDER BY ID')->fetchAll(PDO::FETCH_ASSOC);
$db->beginTransaction();
$unscopedApp=$db->query('SELECT * FROM enrollment_fund_movement WHERE ID=3')->fetch(PDO::FETCH_ASSOC);
assertSameValue($unscopedApp['UUID_FACTURA'],null);
$contextApp=$snapshot::compensationMovement($db,$unscopedApp+['CONSUMED_IMPORT'=>'10.00']);
assertSameValue($contextApp['UUID_FACTURA'],uuid(22));
assertSameValue((int)$contextApp['ID_FACTURA_LINIA'],202);
assertSameValue($db->query('SELECT * FROM enrollment_fund_movement WHERE ID=3')->fetch(PDO::FETCH_ASSOC),$unscopedApp);
rejects(fn()=>Comp::append($db,uuid(105),$ev,[array_replace($bindings[0],['amount_cents'=>1499])]));
Comp::append($db,uuid(105),$ev,$bindings);
assertSameValue(Comp::committed($db,uuid(105),$bindings),true);
assertSameValue(Comp::candidates($db,$ev),[]);
assertSameValue($db->query('SELECT UUID_FACTURA FROM enrollment_fund_movement_logical_lot WHERE ID=3')->fetchColumn(),uuid(22));
assertSameValue($db->query('SELECT * FROM enrollment_fund_movement ORDER BY ID')->fetchAll(PDO::FETCH_ASSOC),$before);
rejects(fn()=>Comp::append($db,uuid(106),$ev,$bindings));
$db->rollBack();
assertSameValue(Comp::committed($db,uuid(105),$bindings),false);
echo "Durable historical compensation: exact original receipt, immutable raw ledger, replay and rollback: OK\n";

// Missing fiscal allocation, but the immutable native application already
// pins the original F1/line. Only an explicit selected historical observer
// may propose the gap, and the original credit graph must still close.
$db->prepare('UPDATE enrollment_fund_movement SET UUID_FACTURA=?,ID_FACTURA_LINIA=202 WHERE ID=3')->execute([uuid(22)]);
$db->exec("UPDATE payment_allocation SET IMPORT_ASSIGNAT='10.00' WHERE ID=2");
$project=static fn()=>\Prisma\Sif\Service\ManualHistoricalConsumptionGraph::observe($db,
    $db->query('SELECT * FROM enrollment_fund_movement WHERE ID_INSC_DESTI=102 OR ID_INSC_ORIGEN=102 ORDER BY UUID_MOVEMENT')->fetchAll(PDO::FETCH_ASSOC),
    [102],false,uuid(12));
rejects($read);
$history=$project();
assertSameValue(\Prisma\Sif\Service\ManualHistoricalConsumptionGraph::originalPaid($history['graph'],[102=>'5.00']),[102=>'15.00']);
$plan=Comp::recoveryForPayment($db,uuid(12));
assertSameValue($plan['append'],[['uuid_factura'=>uuid(22),'amount_cents'=>500,'allocation_type'=>'CREDIT_COMPENSATION']]);
assertSameValue($db->query('SELECT IMPORT_ASSIGNAT FROM payment_allocation WHERE ID=2')->fetchColumn(),'10.00');
$db->exec("UPDATE credit_balance SET IMPORT_DISPONIBLE='4.99'");rejects($project);
$db->exec("UPDATE credit_balance SET IMPORT_DISPONIBLE='5.00'");
$db->exec("UPDATE factura SET ESTAT_FACTURA='RECTIFIED' WHERE UUID_FACTURA='".uuid(22)."'");rejects($project);
$db->exec("UPDATE factura SET ESTAT_FACTURA='ISSUED' WHERE UUID_FACTURA='".uuid(22)."'");
$db->exec("DELETE FROM payment_allocation WHERE ID=2");rejects($read);
$history=$project();
assertSameValue(Comp::recoveryForPayment($db,uuid(12))['append'][0]['amount_cents'],1500);
assertSameValue((int)$db->query('SELECT COUNT(*) FROM payment_allocation WHERE UUID_PAYMENT="'.uuid(12).'"')->fetchColumn(),0);
echo "Missing compensation allocation: selected exact projection; preserves credit and WEB cents, rejects incomplete credit and closed F1: OK\n";

// Both fiscal columns and assignment missing: an explicit native consumer
// fixes the source invoice; neither a spare sibling invoice nor balance can.
$db->exec('UPDATE enrollment_fund_movement SET UUID_FACTURA=NULL,ID_FACTURA_LINIA=NULL WHERE ID=3');
rejects($read);
$history=$project();
$ev=['payment'=>$db->query('SELECT * FROM payment_transaction WHERE ID=2')->fetch(PDO::FETCH_ASSOC),
    'scope'=>['member_ids'=>[102]],'lots'=>$history['lots'],'consumption_graph'=>$history['graph']];
assertSameValue(Comp::recoveryForPayment($db,uuid(12))['append'][0]['amount_cents'],1500);
$both=Comp::candidates($db,$ev,uuid(12));
assertSameValue($both[0]['uuid_factura'],uuid(22));
assertSameValue($both[0]['invoice_line_id'],202);
assertSameValue($db->query('SELECT UUID_FACTURA FROM enrollment_fund_movement WHERE ID=3')->fetchColumn(),null);
$db->exec("UPDATE enrollment_fund_movement SET SOURCE_UUID_FACTURA=NULL,DESTINATION_UUID_FACTURA=NULL WHERE ID=4");
rejects($project);
$db->prepare("UPDATE enrollment_fund_movement SET SOURCE_UUID_FACTURA=?,DESTINATION_UUID_FACTURA=? WHERE ID=4")->execute([uuid(22),uuid(23)]);
// Native persisted evidence can now support the existing append-only binding
// terminal, which independently observes the original immutable graph.
$db->beginTransaction();
$put('payment_allocation',['ID'=>2,'UUID_PAYMENT'=>uuid(12),'UUID_FACTURA'=>uuid(22),'IMPORT_ASSIGNAT'=>'15.00','TIPUS_ASSIGNACIO'=>'CREDIT_COMPENSATION']);
$persisted=$read();
$ev['lots']=$persisted['lots'];$ev['consumption_graph']=$persisted['graph'];
Comp::append($db,uuid(108),$ev,$both);
assertSameValue(Comp::committed($db,uuid(108),$both),true);
$db->rollBack();
assertSameValue(Comp::committed($db,uuid(108),$both),false);
echo "Missing compensation pointer AND allocation: exact consumer determines both; ambiguity and rollback verified: OK\n";

// A rectified F1 is never new capacity. A pre-existing compensation
// application with its original physical pointer and both frozen ALTA
// records can restore only the original missing allocation.
$f22='00000022-1111-4222-8333-000000000022';
$f28='00000028-1111-4222-8333-000000000028';
foreach(['factura'=>['UUID_FACTURA'],'factura_linia'=>['UUID_FACTURA'],'factura_registres'=>['UUID_FACTURA'],
    'fact_rels'=>['UUID_FACTURA'],'enrollment_fund_movement'=>['UUID_FACTURA','SOURCE_UUID_FACTURA','DESTINATION_UUID_FACTURA']] as $table=>$columns)
    foreach($columns as $column)$db->prepare("UPDATE $table SET $column=? WHERE $column=?")->execute([$f22,uuid(22)]);
foreach(['TIPUS_SERIE TEXT','ANY_FACT INTEGER','ESTAT_COBRAMENT TEXT','ESTAT_AEAT TEXT'] as $column)
    $db->exec('ALTER TABLE factura ADD '.$column);
foreach(['ID INTEGER','FISCAL_ORDER INTEGER','HASH_FACT TEXT','HASH_FACT_ANT TEXT','PAYLOAD_JSON TEXT','DATE_CREATED TEXT'] as $column)
    $db->exec('ALTER TABLE factura_registres ADD '.$column);
foreach(['ID INTEGER','MOTIU TEXT','MODE_RECTIFICACIO TEXT'] as $column)
    $db->exec('ALTER TABLE factura_rectificacio ADD '.$column);
$db->exec('ALTER TABLE enrollment_fund_movement ADD CREATED_AT TEXT');
$db->exec('CREATE TABLE operation_line_invoice_link (FACTURA_LINE_ID INTEGER, LINKED_AMOUNT TEXT)');
$db->exec("UPDATE factura SET TIPUS_SERIE='A',ANY_FACT=2026,ESTAT_COBRAMENT='PARTIAL',ESTAT_AEAT='PENDING'");
$db->exec("UPDATE enrollment_fund_movement SET CREATED_AT='2026-01-02 12:00:00'");
$db->prepare("UPDATE enrollment_fund_movement SET UUID_FACTURA=?,ID_FACTURA_LINIA=202 WHERE ID=3")->execute([$f22]);
$db->prepare("UPDATE factura SET ESTAT_FACTURA='RECTIFIED' WHERE UUID_FACTURA=?")->execute([$f22]);
$put('factura',['UUID_FACTURA'=>$f28,'NUM_VISIBLE'=>'R28','TOTAL'=>'-10.00','ESTAT_FACTURA'=>'ISSUED',
    'DATA_EMISSIO'=>'2026-01-03','TIPUS_FACTURA'=>'R1','TIPUS_SERIE'=>'R','ANY_FACT'=>2026,'ESTAT_COBRAMENT'=>'PENDING','ESTAT_AEAT'=>'PENDING']);
$put('factura_rectificacio',['ID'=>1,'UUID_FACTURA_RECTIFICADA'=>$f22,'UUID_FACTURA_RECTIFICATIVA'=>$f28,
    'MODE_RECTIFICACIO'=>'DIFERENCIES','MOTIU'=>'CORRECCIO']);
$record=static function(string $uuid,string $number,string $type,int $order,string $time,string $total,?array $rect=null)use($db,$put):array{
    $invoice=['number'=>$number,'type'=>$type,'billing'=>['nif'=>'TEST'],
        'totals'=>['total'=>$total],'lines'=>[['source_type'=>'INSCRIPCIO','source_id'=>'102','total'=>$total]]];
    if($rect!==null)$invoice['rectification']=$rect;
    $body=['uuid_factura'=>$uuid,'num_visible'=>$number,'fiscal_snapshot'=>['invoice'=>$invoice]]+$invoice;
    $hash=(new \Prisma\Sif\Domain\HashCalculator())->calculate($body,null);
    $db->prepare('DELETE FROM factura_registres WHERE UUID_FACTURA=?')->execute([$uuid]);
    $put('factura_registres',['ID'=>$order,'UUID_FACTURA'=>$uuid,'TIPUS_REGISTRE'=>'ALTA','FISCAL_ORDER'=>$order,
        'HASH_FACT'=>$hash,'HASH_FACT_ANT'=>null,'PAYLOAD_JSON'=>json_encode($body,JSON_THROW_ON_ERROR),'DATE_CREATED'=>$time]);
    return $body;
};
$record($f22,'22','F1',22,'2026-01-01 10:00:00','50.00');
$record($f28,'R28','R1',28,'2026-01-03 10:00:00','-10.00',[
    'mode'=>'DIFERENCIES','reason'=>'CORRECCIO','original_invoice_uuid'=>$f22,
    'original_invoice_number'=>'22','invoices'=>[['number'=>'22','issue_date'=>'2026-01-01']]]);
$plan=Comp::recoveryForPayment($db,uuid(12));
assertSameValue($plan['append'],[['uuid_factura'=>$f22,'amount_cents'=>1500,'allocation_type'=>'CREDIT_COMPENSATION']]);
$history=$project();
assertSameValue(\Prisma\Sif\Service\ManualHistoricalConsumptionGraph::originalPaid($history['graph'],[102=>'5.00']),[102=>'15.00']);
$put('payment_allocation',['ID'=>2,'UUID_PAYMENT'=>uuid(12),'UUID_FACTURA'=>$f22,'IMPORT_ASSIGNAT'=>'10.00','TIPUS_ASSIGNACIO'=>'CREDIT_COMPENSATION']);
assertSameValue(Comp::recoveryForPayment($db,uuid(12))['append'][0]['amount_cents'],500);
$db->exec("UPDATE enrollment_fund_movement SET CREATED_AT='2026-01-03 10:00:00' WHERE ID=3");
rejects(fn()=>Comp::recoveryForPayment($db,uuid(12)));
$db->exec("UPDATE enrollment_fund_movement SET CREATED_AT='2026-01-02 12:00:00' WHERE ID=3");
$db->exec('UPDATE enrollment_fund_movement SET UUID_FACTURA=NULL,ID_FACTURA_LINIA=NULL WHERE ID=3');
// Native scoped consumer predated the correction; the raw row is never modified.
assertSameValue(Comp::recoveryForPayment($db,uuid(12))['append'][0]['amount_cents'],500);
$project();
assertSameValue($db->query('SELECT UUID_FACTURA FROM enrollment_fund_movement WHERE ID=3')->fetchColumn(),null);
$db->exec("UPDATE payment_allocation SET IMPORT_ASSIGNAT='15.00' WHERE ID=2");
$read(); // No missing allocation; still requires a pre-correction consumer.
$db->exec("UPDATE enrollment_fund_movement SET CREATED_AT='2026-01-03 10:00:00' WHERE ID=4");
rejects($read);
$db->exec("UPDATE payment_allocation SET IMPORT_ASSIGNAT='10.00' WHERE ID=2");
rejects(fn()=>Comp::recoveryForPayment($db,uuid(12)));
$db->exec("UPDATE enrollment_fund_movement SET CREATED_AT='2026-01-02 12:00:00' WHERE ID=4");
$db->prepare('UPDATE enrollment_fund_movement SET UUID_FACTURA=?,ID_FACTURA_LINIA=202 WHERE ID=3')->execute([$f22]);
$db->prepare("UPDATE factura_registres SET HASH_FACT=? WHERE UUID_FACTURA=?")->execute([str_repeat('a',64),$f28]);
rejects(fn()=>Comp::recoveryForPayment($db,uuid(12)));
assertSameValue($db->query('SELECT IMPORT_ASSIGNAT FROM payment_allocation WHERE ID=2')->fetchColumn(),'10.00');
echo "Rectified F1: original compensation predated frozen correction; only original gap; pre-correction consumer proves absent pointer; rejects late and tampered ALTA: OK\n";

// One historical compensation receipt can span original member invoices.
// Recover exact gaps per frozen member, never assign all to the first F1.
$record($f28,'R28','R1',28,'2026-01-03 10:00:00','-10.00',[
    'mode'=>'DIFERENCIES','reason'=>'CORRECCIO','original_invoice_uuid'=>$f22,
    'original_invoice_number'=>'22','invoices'=>[['number'=>'22','issue_date'=>'2026-01-01']]]);
$db->exec("UPDATE enrollment_fund_movement SET IMPORT='10.00' WHERE ID=3");
$db->exec("UPDATE payment_allocation SET IMPORT_ASSIGNAT='7.50' WHERE ID=2");
$db->prepare("UPDATE factura_linia SET SOURCE_TYPE='ENROLLMENT' WHERE UUID_FACTURA=?")->execute([uuid(23)]);
$put('fact_rels',['UUID_FACTURA'=>uuid(23),'SOURCE_TYPE'=>'ENROLLMENT','SOURCE_ID'=>'103','RELATION_TYPE'=>'ORIGIN']);
$put('factura_registres',['UUID_FACTURA'=>uuid(23),'TIPUS_REGISTRE'=>'ALTA']);
$second=array_replace($app,['ID'=>100,'UUID_MOVEMENT'=>uuid(190),'UUID_FACTURA'=>uuid(23),'ID_FACTURA_LINIA'=>203,
    'ID_INSC_DESTI'=>103,'IMPORT'=>'5.00','CREATED_AT'=>'2026-01-02 12:00:00']);
$put('enrollment_fund_movement',$second);
$multi=Comp::recoveryForPayment($db,uuid(12));
assertSameValue($multi['append'],[
    ['uuid_factura'=>$f22,'amount_cents'=>250,'allocation_type'=>'CREDIT_COMPENSATION'],
    ['uuid_factura'=>uuid(23),'amount_cents'=>500,'allocation_type'=>'CREDIT_COMPENSATION']]);
$db->exec('UPDATE enrollment_fund_movement SET ID_INSC_DESTI=102 WHERE ID=100');
rejects(fn()=>Comp::recoveryForPayment($db,uuid(12)));
assertSameValue($db->query("SELECT SUM(IMPORT_ASSIGNAT) FROM payment_allocation WHERE UUID_PAYMENT='".uuid(12)."'")->fetchColumn(),7.5);
echo "Mixed-member compensation: exact original rectified F1 and separate ENROLLMENT invoice; rejects switched member: OK\n";
