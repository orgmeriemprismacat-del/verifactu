<?php
declare(strict_types=1);
require __DIR__.'/../src/autoload.php';
use Prisma\Sif\Domain\HashCalculator;
use Prisma\Sif\Service\ManualUsocStudentInstallment as U;
use Prisma\Sif\Exception\SifException;
function check(bool $ok,string $label):void{if(!$ok)throw new RuntimeException($label);}
function reject(callable $fn,string $label):void{try{$fn();}catch(SifException){return;}throw new RuntimeException($label);}
$db=new PDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
foreach([
 'commercial_operation'=>'UUID_OPERATION TEXT, SOURCE_TYPE TEXT,SOURCE_ID TEXT,OPERATION_TYPE TEXT,SOURCE_CHANNEL TEXT,STATUS TEXT,UUID_INTENT TEXT,UUID_FACTURA TEXT,UUID_PAYMENT TEXT,IDEMPOTENCY_KEY TEXT,GROSS_AMOUNT TEXT,DISCOUNT_AMOUNT TEXT,NET_AMOUNT TEXT,CURRENCY TEXT,PRICE_SNAPSHOT_JSON TEXT',
 'factura'=>'UUID_FACTURA TEXT,IDEMPOTENCY_KEY TEXT,TOTAL TEXT,ESTAT_FACTURA TEXT,ESTAT_COBRAMENT TEXT,TIPUS_FACTURA TEXT,TIPUS_SERIE TEXT,SOURCE_CHANNEL TEXT,NUM_VISIBLE TEXT,ANY_FACT INT,DATA_EMISSIO TEXT,ESTAT_AEAT TEXT',
 'factura_registres'=>'ID INT,UUID_FACTURA TEXT,FISCAL_ORDER INT,TIPUS_REGISTRE TEXT,HASH_FACT TEXT,HASH_FACT_ANT TEXT,PAYLOAD_JSON TEXT,DATE_CREATED TEXT',
 'factura_rectificacio'=>'UUID_FACTURA_RECTIFICADA TEXT',
 'fact_rels'=>'UUID_FACTURA TEXT,SOURCE_TYPE TEXT,SOURCE_ID TEXT,IDPAG INT,RELATION_TYPE TEXT,VISIBLE_ALUMNE INT',
 'factura_linia'=>'ID INT,UUID_FACTURA TEXT,SOURCE_TYPE TEXT,SOURCE_ID TEXT,TOTAL TEXT',
 'payment_transaction'=>'UUID_PAYMENT TEXT,IDEMPOTENCY_KEY TEXT,TIPUS_MOVIMENT TEXT,ESTAT TEXT,SOURCE_CHANNEL TEXT,METODE TEXT,BANK_NAME TEXT,REFERENCIA_BANCARIA TEXT,IDPAG INT,IMPORT TEXT,DATA_MOVIMENT TEXT',
 'payment_allocation'=>'UUID_PAYMENT TEXT,UUID_FACTURA TEXT,IMPORT_ASSIGNAT TEXT,TIPUS_ASSIGNACIO TEXT',
 'enrollment_fund_movement'=>'UUID_MOVEMENT TEXT,UUID_PAYMENT TEXT,MOVEMENT_TYPE TEXT,UUID_CREDIT TEXT,ID_INSC_ORIGEN INT,UUID_FACTURA TEXT,ID_FACTURA_LINIA INT,ID_INSC_DESTI INT,IMPORT TEXT,CURRENCY TEXT,UUID_OPERATION TEXT,REVERSES_UUID_MOVEMENT TEXT',
 'enrollment_fund_movement_provenance'=>'UUID_MOVEMENT TEXT,UUID_SOURCE_MOVEMENT TEXT',
 'redsys_payment_intent'=>'UUID_INTENT TEXT,IDPAG INT,SOURCE_TYPE TEXT,SOURCE_ID TEXT',
 'invoice_before_payment_coverage'=>'SOURCE_TYPE TEXT,SOURCE_ID INT,UUID_FACTURA TEXT,IDEMPOTENCY_KEY TEXT',
] as $t=>$schema)$db->exec("CREATE TABLE $t ($schema)");
function insert(PDO $db,string $t,array $v):void{$db->prepare("INSERT INTO $t VALUES (".implode(',',array_fill(0,count($v),'?')).")")->execute($v);}
function fraction(PDO $db,int $seq,int $before,string $amount):string{
    $id=5;$idpag=42;$uuid=sprintf('12345678-1234-4234-8234-%012d',$seq);
    $payment='payment-'.$seq;$op='op-'.$seq;$lot='lot-'.$seq;$ref='BANK-'.$seq;
    $key=U::issueKey($idpag,$before,$ref);
    $source="ID_INSC:$id|IDPAG:$idpag|FRACTION:$before";
    $price=['student_installment_before'=>$before,'id_insc'=>$id,'idpag'=>$idpag,'net_amount'=>$amount,
        'approved_contract'=>['student_amount'=>'10.00','entity_amount'=>'90.00']];
    insert($db,'commercial_operation',[$op,'USOC_ALUMNE',$source,'USOC_STUDENT_INVOICE','INTRANET','INVOICED',null,$uuid,$payment,
        'UC019A|USOC_STUDENT_INSTALLMENT|'.$source,$amount,'0.00',$amount,'EUR',json_encode($price)]);
    $number='A-2026-'.$seq;
    insert($db,'factura',[$uuid,$key,$amount,'ISSUED','PAID','F1','A','INTRANET',$number,2026,'2026-10-01','PENDING']);
    $p=['uuid_factura'=>$uuid,'num_visible'=>$number,'type'=>'F1','billing'=>['nif'=>'12345678Z','name'=>'Student'],
        'totals'=>['total'=>$amount],'lines'=>[['source_type'=>'INSCRIPCIO','source_id'=>$id,'total'=>$amount]],
        'relations'=>[['source_type'=>'INSCRIPCIO','source_id'=>$id,'idpag'=>$idpag,'relation_type'=>'ORIGIN','visible_alumne'=>1]]];
    $p['fiscal_snapshot']['invoice']=['number'=>$number]+array_intersect_key($p,array_flip(['type','billing','totals','lines']));
    insert($db,'factura_registres',[$seq,$uuid,$seq,'ALTA',(new HashCalculator())->calculate($p,null),null,json_encode($p),'2026-10-01']);
    insert($db,'fact_rels',[$uuid,'INSCRIPCIO',(string)$id,$idpag,'ORIGIN',1]);
    insert($db,'factura_linia',[$seq,$uuid,'INSCRIPCIO',(string)$id,$amount]);
    insert($db,'payment_transaction',[$payment,'USOC_STUDENT_TRANSFER|'.hash('sha256',$key),'CHARGE','CONFIRMED','INTRANET','TRANSFERENCIA','BBVA',$ref,$idpag,$amount,'2026-10-01']);
    insert($db,'payment_allocation',[$payment,$uuid,$amount,'INVOICE_PAYMENT']);
    insert($db,'enrollment_fund_movement',[$lot,$payment,'EXTERNAL_ALLOCATION',null,null,$uuid,$seq,$id,$amount,'EUR',$op,null]);
    return $uuid;
}
check(U::ledger($db,5,42,'10.00')['paid']==='0.00','empty ledger');
$first=fraction($db,1,0,'3.50');check(U::ledger($db,5,42,'10.00')['pending']==='6.50','partial ledger');
reject(fn()=>U::assertComplete($db,$first,5,42,'10.00'),'no entity until full');
$second=fraction($db,2,350,'6.50');U::assertComplete($db,$first,5,42,'10.00');
reject(fn()=>U::assertComplete($db,$second,5,42,'10.00'),'wrong anchor');
$db->exec("INSERT INTO enrollment_fund_movement_provenance VALUES ('foreign','lot-1')");
reject(fn()=>U::ledger($db,5,42,'10.00'),'prior consumption');
$db->exec('DELETE FROM enrollment_fund_movement_provenance');
$db->exec("INSERT INTO redsys_payment_intent VALUES ('foreign',42,'USOC_ALUMNE','5')");
reject(fn()=>U::ledger($db,5,42,'10.00'),'conflicting TPV');
$db->exec('DELETE FROM redsys_payment_intent');
$db->exec("INSERT INTO payment_allocation VALUES ('payment-1','foreign','1.00','INVOICE_PAYMENT')");
reject(fn()=>U::ledger($db,5,42,'10.00'),'foreign allocation');
$db->exec("DELETE FROM payment_allocation WHERE UUID_FACTURA='foreign'");
insert($db,'factura',['entity','INTRANET|USOC_ENTITAT|ID_INSC:5|FACT_ALUMNE:'.$first,'90.00','ISSUED','PENDING','F1','A','INTRANET','A-2026-3',2026,'2026-10-02','PENDING']);
insert($db,'fact_rels',['entity','INSCRIPCIO','5',42,'USOC_ENTITY',0]);
U::assertComplete($db,$first,5,42,'10.00');
check(U::ledger($db,5,42,'10.00',false,true)['paid']==='10.00','entity excluded from student total');
echo "PASS SQLite USOC student ledger, immutable anchors, conflicts and entity isolation\n";
