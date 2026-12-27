<?php
declare(strict_types=1);
// Exercise the production observation queries against an isolated ledger;
// MySQL row locks and cross-database concurrency require separate integration QA.
require __DIR__.'/manual-historical-consumption-graph-no-db.php';

$db=new PDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$db->exec('CREATE TABLE enrollment_fund_movement (
 ID INTEGER PRIMARY KEY, UUID_MOVEMENT TEXT UNIQUE, MOVEMENT_TYPE TEXT,
 ID_INSC_ORIGEN INTEGER, ID_INSC_DESTI INTEGER, IMPORT TEXT, CURRENCY TEXT,
 UUID_PAYMENT TEXT, UUID_CREDIT TEXT, UUID_FACTURA TEXT, ID_FACTURA_LINIA INTEGER,
 SOURCE_UUID_FACTURA TEXT, DESTINATION_UUID_FACTURA TEXT, REVERSES_UUID_MOVEMENT TEXT
)');
$db->exec('CREATE TABLE enrollment_fund_movement_provenance (
 ID INTEGER PRIMARY KEY, UUID_MOVEMENT TEXT, UUID_SOURCE_MOVEMENT TEXT, RELATION_TYPE TEXT, IMPORT TEXT
)');
$insert=static function(string $table,array $row)use($db):void{
    $q=$db->prepare('INSERT INTO '.$table.' ('.implode(',',array_keys($row)).') VALUES ('.implode(',',array_fill(0,count($row),'?')).')');
    $q->execute(array_values($row));
};
$root=$a;
$external=movement(31,31,'INTERNAL_TRANSFER',101,999,'20.00');
$descendant=movement(32,32,'INTERNAL_TRANSFER',999,998,'15.00');
$return=movement(33,33,'INTERNAL_TRANSFER',998,101,'5.00');
foreach([$root,$external,$descendant,$return] as $row)$insert('enrollment_fund_movement',$row);
foreach([edge(31,1,'20.00'),edge(32,31,'15.00'),edge(33,32,'5.00')] as $i=>$row)$insert('enrollment_fund_movement_provenance',['ID'=>$i+1]+$row);
$initial=$db->query('SELECT * FROM enrollment_fund_movement WHERE ID_INSC_ORIGEN=101 OR ID_INSC_DESTI=101 ORDER BY UUID_MOVEMENT')->fetchAll(PDO::FETCH_ASSOC);
$result=\Prisma\Sif\Service\ManualHistoricalConsumptionGraph::observe($db,$initial,[101],false);
assertSameValue(array_keys($result['graph']['transfers']),[uuid(31),uuid(32),uuid(33)]);
assertSameValue(count($result['lots']),1);
assertSameValue(\Prisma\Sif\Service\ManualHistoricalConsumptionGraph::originalPaid($result['graph'],[101=>'35.00']),[101=>'50.00']);
$insert('enrollment_fund_movement',movement(34,34,'INTERNAL_TRANSFER',998,997,'1.00'));
$insert('enrollment_fund_movement_provenance',['ID'=>4]+edge(34,32,'1.00'));
$insert('enrollment_fund_movement_provenance',['ID'=>5]+edge(34,999,'1.00'));
rejects(fn()=>\Prisma\Sif\Service\ManualHistoricalConsumptionGraph::observe($db,$initial,[101],false));
$db->exec('DELETE FROM enrollment_fund_movement_provenance WHERE ID>=4');
$db->exec('DELETE FROM enrollment_fund_movement WHERE ID=34');
$insert('enrollment_fund_movement',movement(35,35,'NON_RETURN_EXIT',998,null,'1.00'));
$insert('enrollment_fund_movement_provenance',['ID'=>6]+edge(35,32,'1.00'));
rejects(fn()=>\Prisma\Sif\Service\ManualHistoricalConsumptionGraph::observe($db,$initial,[101],false));
$db->exec('DELETE FROM enrollment_fund_movement_provenance WHERE ID>=4');
$db->exec('DELETE FROM enrollment_fund_movement WHERE ID>=34');
// Original root was fiscally attributed after importing the receipt.
// A single append-only binding authorizes the same physical root identity.
$db->exec('CREATE TABLE historical_fund_fiscal_link (UUID_MOVEMENT TEXT,UUID_FACTURA TEXT,ID_FACTURA_LINIA INTEGER)');
$insert('historical_fund_fiscal_link',['UUID_MOVEMENT'=>uuid(1),'UUID_FACTURA'=>uuid(21),'ID_FACTURA_LINIA'=>201]);
$db->exec('UPDATE enrollment_fund_movement SET UUID_FACTURA=NULL,ID_FACTURA_LINIA=NULL WHERE ID=1');
$bound=$initial; // canonical view's projected fiscal pointer
$result=\Prisma\Sif\Service\ManualHistoricalConsumptionGraph::observe($db,$bound,[101],false);
assertSameValue(\Prisma\Sif\Service\ManualHistoricalConsumptionGraph::originalPaid($result['graph'],[101=>'35.00']),[101=>'50.00']);
$db->exec('UPDATE historical_fund_fiscal_link SET ID_FACTURA_LINIA=999');
rejects(fn()=>\Prisma\Sif\Service\ManualHistoricalConsumptionGraph::observe($db,$bound,[101],false));
// Exact split: consume only the first fiscal slice. The physical amount
// stays 50 and fiscal allocations are still read using the physical UUID.
$db->exec('DELETE FROM historical_fund_fiscal_link');
$db->exec('CREATE TABLE historical_fund_fiscal_slice (UUID_MOVEMENT TEXT,UUID_FACTURA TEXT,ID_FACTURA_LINIA INTEGER,IMPORT TEXT,UUID_LOT TEXT)');
$db->exec('ALTER TABLE enrollment_fund_movement_provenance ADD SOURCE_FISCAL_LINE_ID INTEGER');
$split1=\Prisma\Sif\Repository\HistoricalFiscalLotProvenanceRepository::lotUuid(uuid(1),201);
$split2=\Prisma\Sif\Repository\HistoricalFiscalLotProvenanceRepository::lotUuid(uuid(1),202);
foreach([[uuid(21),201,'25.00',$split1],[uuid(22),202,'25.00',$split2]] as [$f,$line,$value,$logical])
    $insert('historical_fund_fiscal_slice',['UUID_MOVEMENT'=>uuid(1),'UUID_FACTURA'=>$f,'ID_FACTURA_LINIA'=>$line,'IMPORT'=>$value,'UUID_LOT'=>$logical]);
$parts=[];
foreach($bound as $row){
    if($row['UUID_MOVEMENT']!==uuid(1)){$parts[]=$row;continue;}
    foreach([[uuid(21),201],[uuid(22),202]] as [$f,$line])
        $parts[]=array_replace($row,['UUID_FACTURA'=>$f,'ID_FACTURA_LINIA'=>$line,'IMPORT'=>'25.00','ORIGINAL_AMOUNT'=>'50.00','FISCAL_SLICE_ID'=>uuid(1).':'.$line]);
}
rejects(fn()=>\Prisma\Sif\Service\ManualHistoricalConsumptionGraph::observe($db,$parts,[101],false));
$db->exec('UPDATE enrollment_fund_movement_provenance SET SOURCE_FISCAL_LINE_ID=201 WHERE ID=1');
$result=\Prisma\Sif\Service\ManualHistoricalConsumptionGraph::observe($db,$parts,[101],false);
assertSameValue(count($result['lots']),2);
assertSameValue($result['graph']['edges'][0]['UUID_SOURCE_MOVEMENT'],$split1);
assertSameValue(\Prisma\Sif\Service\ManualHistoricalConsumptionGraph::originalPaid($result['graph'],[101=>'35.00']),[101=>'50.00']);
$db->exec('UPDATE enrollment_fund_movement_provenance SET SOURCE_FISCAL_LINE_ID=999 WHERE ID=1');
rejects(fn()=>\Prisma\Sif\Service\ManualHistoricalConsumptionGraph::observe($db,$parts,[101],false));
$db->exec('UPDATE enrollment_fund_movement_provenance SET SOURCE_FISCAL_LINE_ID=201 WHERE ID=1');
$db->exec("UPDATE historical_fund_fiscal_slice SET IMPORT='19.99' WHERE ID_FACTURA_LINIA=201");
rejects(fn()=>\Prisma\Sif\Service\ManualHistoricalConsumptionGraph::observe($db,$parts,[101],false));
echo "Historical external transfer, untouched sibling and exact derived slice SQL observation: OK\n";
