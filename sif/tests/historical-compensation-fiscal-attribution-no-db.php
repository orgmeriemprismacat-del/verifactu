<?php
declare(strict_types=1);
use Prisma\Sif\Service\HistoricalCompensationFiscalAttribution as Attribution;
use Prisma\Sif\Exception\SifException;
require dirname(__DIR__).'/src/autoload.php';
$n=0;function ck(bool $b):void{global $n;if(!$b)throw new RuntimeException('Unexpected attribution '.$n);$n++;}
function reject(Closure $f):void{try{$f();}catch(SifException $e){ck(true);return;}throw new RuntimeException('Expected REVIEW');}
function u(int $i):string{return sprintf('11111111-1111-4111-8111-%012d',$i);}
$a=u(1);$b=u(2);$c=u(3);$x=u(4);$y=u(5);$z=u(6);
// Locally ambiguous A, globally forced by B's original enrollment scope.
ck(Attribution::uniquePartition([$x=>1000,$y=>1000],[$a=>1000,$b=>1000],[$a=>[$x=>1,$y=>2],$b=>[$x=>3]])
    ===[$a=>['UUID_FACTURA'=>$y,'ID_FACTURA_LINIA'=>2],$b=>['UUID_FACTURA'=>$x,'ID_FACTURA_LINIA'=>3]]);
ck(Attribution::uniquePartition([$x=>700,$y=>1300],[$a=>700,$b=>400,$c=>900],
    [$a=>[$x=>1,$y=>2],$b=>[$x=>3,$y=>4],$c=>[$y=>5]])===[$a=>['UUID_FACTURA'=>$x,'ID_FACTURA_LINIA'=>1],
        $b=>['UUID_FACTURA'=>$y,'ID_FACTURA_LINIA'=>4],$c=>['UUID_FACTURA'=>$y,'ID_FACTURA_LINIA'=>5]]);
reject(fn()=>Attribution::uniquePartition([$x=>1000,$y=>1000],[$a=>1000,$b=>1000],[$a=>[$x=>1,$y=>2],$b=>[$x=>3,$y=>4]]));
reject(fn()=>Attribution::uniquePartition([$x=>1000,$y=>1000],[$a=>1000,$b=>999],[$a=>[$x=>1],$b=>[$y=>2]]));
reject(fn()=>Attribution::uniquePartition([$x=>500,$y=>500],[$a=>1000],[$a=>[$x=>1,$y=>2]])); // no invented split
reject(fn()=>Attribution::uniquePartition([$x=>1000],[$a=>1000],[$a=>[$z=>1]]));
// Multiple whole roots cannot overfill one explicit fiscal line.
reject(fn()=>Attribution::uniquePartition([$x=>1000],[$a=>500,$b=>500],[$a=>[$x=>1],$b=>[$x=>1]],[1=>999]));
ck(Attribution::uniquePartition([$x=>1000],[$a=>500,$b=>500],[$a=>[$x=>1],$b=>[$x=>1]],[1=>1000])
    ===[$a=>['UUID_FACTURA'=>$x,'ID_FACTURA_LINIA'=>1],$b=>['UUID_FACTURA'=>$x,'ID_FACTURA_LINIA'=>1]]);

reject(fn()=>Attribution::uniquePartition([$x=>1000],[$a=>1000],[$a=>[$x=>0]]));
reject(fn()=>Attribution::uniquePartition([$x=>1000],[$a=>1000],[$a=>[$x=>1],$b=>[$x=>2]]));
ck(Attribution::needsProjection([['UUID_FACTURA'=>null,'ID_FACTURA_LINIA'=>null]]));
ck(!Attribution::needsProjection([['UUID_FACTURA'=>$x,'ID_FACTURA_LINIA'=>1]]));
if(in_array('sqlite',PDO::getAvailableDrivers(),true)){
    $db=new class('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]) extends PDO{
        public function prepare(string $sql,array $opts=[]):PDOStatement|false
        {return parent::prepare(str_replace(' FOR UPDATE','',$sql),$opts);}
    };
    $db->exec("CREATE TABLE factura(UUID_FACTURA TEXT,TIPUS_FACTURA TEXT,ESTAT_FACTURA TEXT);
        CREATE TABLE factura_rectificacio(UUID_FACTURA_RECTIFICADA TEXT,UUID_FACTURA_RECTIFICATIVA TEXT);
        CREATE TABLE factura_linia(ID INTEGER,UUID_FACTURA TEXT,SOURCE_TYPE TEXT,SOURCE_ID TEXT,TOTAL NUMERIC);
        CREATE TABLE factura_registres(UUID_FACTURA TEXT,TIPUS_REGISTRE TEXT);
        CREATE TABLE fact_rels(UUID_FACTURA TEXT,SOURCE_TYPE TEXT,SOURCE_ID TEXT,RELATION_TYPE TEXT);
        CREATE TABLE enrollment_fund_movement(UUID_MOVEMENT TEXT,REVERSES_UUID_MOVEMENT TEXT,ID INTEGER,ID_INSC_ORIGEN INTEGER,CURRENCY TEXT,IMPORT TEXT,MOVEMENT_TYPE TEXT,UUID_FACTURA TEXT,SOURCE_UUID_FACTURA TEXT,DESTINATION_UUID_FACTURA TEXT);
        CREATE TABLE enrollment_fund_movement_provenance(UUID_MOVEMENT TEXT,UUID_SOURCE_MOVEMENT TEXT,RELATION_TYPE TEXT,SOURCE_FISCAL_LINE_ID INTEGER,IMPORT TEXT,ID INTEGER)");
    foreach([$x,$y] as $f){
        $q=$db->prepare("INSERT INTO factura VALUES (?,'F1','ISSUED')");$q->execute([$f]);
        $q=$db->prepare("INSERT INTO factura_registres VALUES (?,'ALTA')");$q->execute([$f]);
    }
    foreach([[1,$x,42],[2,$y,42],[3,$x,43]] as [$line,$f,$id]){
        $q=$db->prepare("INSERT INTO factura_linia VALUES (?,?,'INSCRIPCIO',?,10)");$q->execute([$line,$f,(string)$id]);
        $q=$db->prepare("INSERT INTO fact_rels VALUES (?,'INSCRIPCIO',?,'ORIGIN')");$q->execute([$f,(string)$id]);
    }
    $pay=u(10);$credit=u(11);
    $payment=['UUID_PAYMENT'=>$pay,'TIPUS_MOVIMENT'=>'COMPENSATION','ESTAT'=>'CONFIRMED','METODE'=>'COMPENSACIO',
        'PROVIDER_REF'=>$credit,'PAYLOAD_HASH'=>str_repeat('a',64),'IMPORT'=>'20.00'];
    $rawBase=['UUID_PAYMENT'=>$pay,'UUID_CREDIT'=>$credit,'MOVEMENT_TYPE'=>'COMPENSATION_ALLOCATION','CURRENCY'=>'EUR',
        'ID_INSC_ORIGEN'=>null,'REVERSES_UUID_MOVEMENT'=>null,'SOURCE_UUID_FACTURA'=>null,'DESTINATION_UUID_FACTURA'=>null,
        'UUID_FACTURA'=>null,'ID_FACTURA_LINIA'=>null,'IMPORT'=>'10.00'];
    $rows=[$rawBase+['ID'=>1,'UUID_MOVEMENT'=>$a,'ID_INSC_DESTI'=>42],$rawBase+['ID'=>2,'UUID_MOVEMENT'=>$b,'ID_INSC_DESTI'=>43]];
    $alloc=[['UUID_PAYMENT'=>$pay,'UUID_FACTURA'=>$x,'IMPORT_ASSIGNAT'=>'10.00','TIPUS_ASSIGNACIO'=>'CREDIT_COMPENSATION'],
        ['UUID_PAYMENT'=>$pay,'UUID_FACTURA'=>$y,'IMPORT_ASSIGNAT'=>'10.00','TIPUS_ASSIGNACIO'=>'CREDIT_COMPENSATION']];
    $db->beginTransaction();
    $proof=Attribution::read($db,$payment,$rows,$alloc);
    ck($proof['movements'][0]['UUID_FACTURA']===$y&&$proof['movements'][1]['UUID_FACTURA']===$x);
    ck($rows[0]['UUID_FACTURA']===null&&$rows[1]['ID_FACTURA_LINIA']===null);
    reject(fn()=>Attribution::read($db,array_replace($payment,['ESTAT'=>'PENDING']),$rows,$alloc));
    reject(fn()=>Attribution::read($db,$payment,[array_replace($rows[0],['ID_FACTURA_LINIA'=>2]),$rows[1]],$alloc));
    reject(fn()=>Attribution::read($db,$payment,$rows,[$alloc[0]]));
    // Two members both have two possible fiscal lines. The already recorded
    // scoped downstream consumer singles out A's original invoice.
    $q=$db->prepare("INSERT INTO factura_linia VALUES (4,?,'INSCRIPCIO','43',10)");$q->execute([$y]);
    $q=$db->prepare("INSERT INTO fact_rels VALUES (?,'INSCRIPCIO','43','ORIGIN')");$q->execute([$y]);
    reject(fn()=>Attribution::read($db,$payment,$rows,$alloc));
    $q=$db->prepare("INSERT INTO enrollment_fund_movement(UUID_MOVEMENT,ID,ID_INSC_ORIGEN,CURRENCY,IMPORT,MOVEMENT_TYPE,SOURCE_UUID_FACTURA,DESTINATION_UUID_FACTURA)
        VALUES (?,10,42,'EUR','5.00','INTERNAL_TRANSFER',?,?)");$q->execute([u(91),$y,$z]);
    $q=$db->prepare("INSERT INTO enrollment_fund_movement_provenance VALUES (?,?,'CONSUMES',NULL,'5.00',1)");$q->execute([u(91),$a]);
    $proof=Attribution::read($db,$payment,$rows,$alloc);
    ck($proof['movements'][0]['UUID_FACTURA']===$y&&$proof['movements'][1]['UUID_FACTURA']===$x);
    $db->exec("UPDATE enrollment_fund_movement SET ID_INSC_ORIGEN=99 WHERE ID=10");
    reject(fn()=>Attribution::read($db,$payment,$rows,$alloc));
    $db->exec("UPDATE enrollment_fund_movement SET ID_INSC_ORIGEN=42 WHERE ID=10");
    $q=$db->prepare("INSERT INTO enrollment_fund_movement(UUID_MOVEMENT,ID,ID_INSC_ORIGEN,CURRENCY,IMPORT,MOVEMENT_TYPE,UUID_FACTURA)
        VALUES (?,11,42,'EUR','5.00','CREDIT_CREATE',?)");$q->execute([u(92),$x]);
    $q=$db->prepare("INSERT INTO enrollment_fund_movement_provenance VALUES (?,?,'CONSUMES',NULL,'5.00',2)");$q->execute([u(92),$a]);
    reject(fn()=>Attribution::read($db,$payment,$rows,$alloc));
    $db->exec("DELETE FROM enrollment_fund_movement_provenance WHERE ID=2");

    $db->exec("INSERT INTO enrollment_fund_movement(UUID_MOVEMENT,REVERSES_UUID_MOVEMENT) VALUES ('".u(90)."','".$a."')");
    reject(fn()=>Attribution::read($db,$payment,$rows,$alloc));
    $db->rollBack();
}
echo "Historical compensation fiscal attribution: $n assertions PASS\n";

$pay=u(10);$credit=u(11);
$payment=['UUID_PAYMENT'=>$pay,'TIPUS_MOVIMENT'=>'COMPENSATION','ESTAT'=>'CONFIRMED','METODE'=>'COMPENSACIO',
    'PROVIDER_REF'=>$credit,'PAYLOAD_HASH'=>str_repeat('a',64),'IMPORT'=>'20.00'];
$base=['UUID_PAYMENT'=>$pay,'UUID_CREDIT'=>$credit,'MOVEMENT_TYPE'=>'COMPENSATION_ALLOCATION','CURRENCY'=>'EUR',
    'ID_INSC_ORIGEN'=>null,'REVERSES_UUID_MOVEMENT'=>null,'SOURCE_UUID_FACTURA'=>null,'DESTINATION_UUID_FACTURA'=>null,'IMPORT'=>'10.00'];
$raw=[$base+['ID'=>1,'UUID_MOVEMENT'=>$a,'ID_INSC_DESTI'=>42,'UUID_FACTURA'=>$x,'ID_FACTURA_LINIA'=>1],
    $base+['ID'=>2,'UUID_MOVEMENT'=>$b,'ID_INSC_DESTI'=>43,'UUID_FACTURA'=>$y,'ID_FACTURA_LINIA'=>2]];
$ax=['UUID_PAYMENT'=>$pay,'UUID_FACTURA'=>$x,'IMPORT_ASSIGNAT'=>'4.00','TIPUS_ASSIGNACIO'=>'CREDIT_COMPENSATION'];
$plan=Attribution::exactAllocationPlan($payment,$raw,[$ax]);
ck(array_column($plan['append'],'amount_cents')===[600,1000]);
ck(array_column($plan['after'],'amount_cents')===[1000,1000]);
ck(array_column(Attribution::exactAllocationPlan($payment,$raw,[])['append'],'amount_cents')===[1000,1000]);
reject(fn()=>Attribution::exactAllocationPlan($payment,$raw,[array_replace($ax,['IMPORT_ASSIGNAT'=>'10.01'])]));
reject(fn()=>Attribution::exactAllocationPlan($payment,$raw,[array_replace($ax,['UUID_FACTURA'=>$z])]));
reject(fn()=>Attribution::exactAllocationPlan($payment,$raw,[array_replace($ax,['TIPUS_ASSIGNACIO'=>'INVOICE_PAYMENT'])]));
reject(fn()=>Attribution::exactAllocationPlan($payment,[array_replace($raw[0],['UUID_FACTURA'=>null]),$raw[1]],[]));
reject(fn()=>Attribution::exactAllocationPlan($payment,[array_replace($raw[0],['UUID_CREDIT'=>$z]),$raw[1]],[]));
reject(fn()=>Attribution::exactAllocationPlan($payment,[$raw[0],$raw[0]],[]));
reject(fn()=>Attribution::exactAllocationPlan(array_replace($payment,['IMPORT'=>'20.01']),$raw,[]));
echo "Historical missing compensation allocations: $n assertions PASS (cumulative)\n";
