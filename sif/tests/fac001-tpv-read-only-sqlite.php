<?php
declare(strict_types=1);
// Isolated fixture: actual prepared SELECTs/LEFT JOIN and chunking, no hosting data.
require __DIR__.'/../src/Exception/SifException.php';
require __DIR__.'/../src/Service/TpvMovementInspection.php';
use Prisma\Sif\Service\TpvMovementInspection;
$db=new PDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$db->exec('CREATE TABLE payment_transaction (UUID_PAYMENT TEXT,TIPUS_MOVIMENT TEXT,METODE TEXT,IMPORT TEXT,DATA_MOVIMENT TEXT,DS_ORDER TEXT,ESTAT TEXT,SOURCE_CHANNEL TEXT);
CREATE TABLE redsys_notifications (DS_ORDER TEXT,IMPORT TEXT,RESPONSE_CODE TEXT,STATUS TEXT,SIGNATURE_VALID INT,PAYLOAD_HASH TEXT);
CREATE TABLE redsys_signed_callback_evidence (DS_ORDER TEXT,PAYLOAD_HASH TEXT,IMPORT TEXT,RESPONSE_CODE TEXT,STATUS TEXT);
CREATE TABLE payment_allocation (UUID_PAYMENT TEXT,UUID_FACTURA TEXT,IMPORT_ASSIGNAT TEXT);
CREATE TABLE factura (UUID_FACTURA TEXT)');
$db->exec("INSERT INTO payment_transaction VALUES ('uuid1','CHARGE','REDSYS','50.00','2026-12-24','00000201','CONFIRMED','REDSYS_CALLBACK');
INSERT INTO payment_transaction VALUES ('uuid2','CHARGE','REDSYS','50.00','2026-12-24','00000200','CONFIRMED','MIGRATION');
INSERT INTO payment_transaction VALUES ('uuid3','CHARGE','REDSYS','50.00','2026-12-24','00000199','CONFIRMED','REDSYS_CALLBACK');
INSERT INTO redsys_notifications VALUES ('00000201','50.00','0000','VALIDATED',1,'hash');
INSERT INTO redsys_signed_callback_evidence VALUES ('00000201','hash','50.00','0000','CAPTURED');
INSERT INTO factura VALUES ('f1'),('f2');
INSERT INTO payment_allocation VALUES ('uuid1','f1','20.00'),('uuid1','f2','30.00'),('uuid2','f1','50.00'),('uuid3','f1','50.00')");
$rows=[];
for($i=1;$i<=201;$i++) $rows[]=['source_line'=>$i,'ds_order'=>str_pad((string)$i,8,'0',STR_PAD_LEFT),'movement_type'=>'CHARGE','amount'=>'50.00','movement_date'=>'2026-12-24'];
$db->exec('PRAGMA query_only=ON');
$items=(new TpvMovementInspection())->inspect($db,$rows);
if(count($items)!==201 || $items[0]['status']!=='MISSING_SOURCE'||$items[200]['status']!=='MATCHED')
    throw new RuntimeException('Batched read failed: '.json_encode([$items[0],$items[200]]));
if($items[199]['status']!=='MATCHED'||$items[199]['difference_code']!=='SIF_HISTORICAL_NO_TPV_EVIDENCE'||$items[198]['difference_code']!=='SIF_CHARGE_WITH_UNCONFIRMED_SOURCE') throw new RuntimeException('Historical origin classification');
$rows[]=$rows[200]; $rows[201]['source_line']=202;
$items=(new TpvMovementInspection())->inspect($db,$rows);
if($items[200]['status']!=='DUPLICATE'||$items[201]['status']!=='DUPLICATE') throw new RuntimeException('Duplicate CSV not detected');
echo "PASS FAC001 SQL fixture: 201 orders, multi-invoice allocation, duplicate, query-only DB\n";
