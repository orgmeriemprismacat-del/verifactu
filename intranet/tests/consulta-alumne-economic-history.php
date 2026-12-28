<?php
declare(strict_types=1);
// Pure projection fixture only; no DB, HTTP, payment or flag changes.
require_once __DIR__.'/../app/IntranetEnrollmentEconomicHistory.php';

$id=42; $dni='TEST';
$uuid=static fn(int $n):string=>sprintf('%08x-1111-2222-3333-%012x',$n,$n);
$source=static fn(int $id):array=>['SOURCE_TYPE'=>'INSCRIPCIO','SOURCE_ID'=>(string)$id];
$doc=static function(int $n,array $ids,array $flags=[]) use ($uuid,$source):array {
    $rows=array_map($source,$ids);
    return ['ok'=>true,'invoice'=>$flags+['uuid_factura'=>$uuid($n),'num_visible'=>'DOC-'.$n,
        'data_emissio'=>'2026-12-19','estat_factura'=>'ISSUED','estat_cobrament'=>'PENDING',
        'is_rectificative'=>false,'is_rectified_original'=>false,'is_historical'=>false,
        'billing'=>['email'=>'not-for-history@example.test']],
        'relations'=>$rows,'resolved_relations'=>$rows,'lines'=>$rows];
};
$due=static fn(int $n,string $value):array=>['uuid_factura'=>$uuid($n),'outstanding'=>$value,'estat_cobrament'=>'PENDING'];
$pay=static fn(int $n,string $state='CONFIRMED'):array=>['UUID_PAYMENT'=>$uuid($n),'TIPUS_MOVIMENT'=>'CHARGE',
    'ESTAT'=>$state,'METODE'=>'TPV','IMPORT'=>'100.25','IDPAG'=>'999','PROVIDER_REF'=>'PRIVATE'];
$alloc=static fn(int $p,int $d):array=>['UUID_PAYMENT'=>$uuid($p),'UUID_FACTURA'=>$uuid($d),'IMPORT_ASSIGNAT'=>'17.30','TIPUS_ASSIGNACIO'=>'PAYMENT'];
$move=static fn(int $n,?int $origin,?int $destination,int $p):array=>['UUID_MOVEMENT'=>$uuid($n),
    'ID_INSC_ORIGEN'=>$origin,'ID_INSC_DESTI'=>$destination,'UUID_PAYMENT'=>$uuid($p),
    'IMPORT'=>'12.30','CURRENCY'=>'EUR','MOVEMENT_TYPE'=>'INTERNAL_TRANSFER','CREATED_AT'=>'2026-12-19','NOTES'=>'PRIVATE'];
$response=[
    'ok'=>true,'read_only'=>true,'projection'=>'FULL',
    'person'=>['anchor_enrollment_id'=>42,'enrollment_ids'=>[42,43]],
    'enrollments'=>[['ID'=>42,'DNI'=>'TEST'],['ID'=>43,'DNI'=>'TEST']],
    'invoices'=>[$doc(1,[42]),$doc(2,[42,43]),$doc(3,[43]),$doc(4,[42],['is_rectificative'=>true]),
        $doc(5,[42]),$doc(6,[42],['is_historical'=>true]),$doc(7,[42],['estat_factura'=>'RECTIFIED']),
        $doc(8,[42])],
    'invoice_outstanding'=>[$due(1,'25.30'),$due(2,'9999.99'),$due(3,'8888.88'),$due(4,'7777.77'),
        $due(5,'33.30'),$due(6,'6666.66'),$due(7,'5555.55'),$due(8,'5.00')],
    'fund_movements'=>[$move(21,42,44,31),$move(22,43,44,32),
        $move(23,null,null,31)+['REVERSES_UUID_MOVEMENT'=>$uuid(21)]],
    'payments'=>[$pay(31),$pay(32),$pay(33),$pay(34,'PENDING'),$pay(35)],
    'payment_allocations'=>[$alloc(31,1),$alloc(32,2),$alloc(33,3),$alloc(34,5),$alloc(35,8)],
    'pending_review'=>['payment_actions'=>[
        ['UUID_PAYMENT'=>$uuid(31),'ACTION'=>'REFUND','RESULT'=>'REQUESTED'],
        ['UUID_PAYMENT'=>$uuid(32),'ACTION'=>'OTHER','RESULT'=>'REQUESTED']],
        'reconciliation_items'=>[['UUID_FACTURA'=>$uuid(5),'ITEM_TYPE'=>'INVOICE','RESOLUTION_STATUS'=>'OPEN'],
            ['UUID_PAYMENT'=>$uuid(32),'ITEM_TYPE'=>'OTHER','RESOLUTION_STATUS'=>'OPEN']]],
    'summary'=>['invoice_outstanding_total'=>'987654','active_credit'=>'123456','enrollment_fund_available'=>'123456'],
    'credit_balances'=>[['IMPORT_DISPONIBLE'=>'123456']],
];
// Explicit review related to pay 31 suppresses otherwise ordinary invoice 1.
// Payment 35 / invoice 8 is not related by movement but has an exclusive allocation.
$result=IntranetEnrollmentEconomicHistory::project($response,$id,$dni);
$check=static function(bool $ok,string $label):void { if (!$ok) throw new RuntimeException($label); };
$byRef=array_column($result['documents'],null,'reference');
$check(count($byRef)===7&&!isset($byRef['DOC-3']),'exclude unrelated');
$check($byRef['DOC-8']['pending']==='5,00','server document pending unchanged');
$check($byRef['DOC-1']['pending']===null&&$byRef['DOC-1']['scope']==='review','pending review fence');
$check($byRef['DOC-5']['pending']===null&&$byRef['DOC-5']['scope']==='review','unconfirmed payment');
foreach (['DOC-2','DOC-4','DOC-6','DOC-7'] as $name) {
    $check($byRef[$name]['pending']===null&&$byRef[$name]['scope']==='no_attribution',$name);
}
$check(count($result['movements'])===2&&$result['movements'][1]['linked_reversal']===true,'explicit reversal');
$check(count($result['payments'])===3&&count($result['actions'])===2,'movement plus exclusive allocation; no IDPAG inference');
$check($result['payments'][0]['transaction_amount']==='100,25'
    &&$result['payments'][0]['allocations'][0]['amount']==='17,30','whole transaction and document allocation separate');
$json=json_encode($result,JSON_THROW_ON_ERROR);
foreach (['9999.99','8888.88','7777.77','6666.66','5555.55','987654','123456','PRIVATE','not-for-history','"DNI"','OTHER'] as $secret) {
    $check(!str_contains($json,$secret),'unrelated/forbidden field: '.$secret);
}
foreach ([['projection'=>'MINIMAL'],['read_only'=>false],['person'=>['anchor_enrollment_id'=>43,'enrollment_ids'=>[42,43]]],
    ['enrollments'=>[['ID'=>42,'DNI'=>'OTHER']]],['enrollments'=>[['ID'=>42,'DNI'=>'TEST'],['ID'=>42,'DNI'=>'TEST']]],
    ['invoices'=>null],['pending_review'=>null]] as $change) {
    try { IntranetEnrollmentEconomicHistory::project(array_replace($response,$change),$id,$dni); }
    catch (RuntimeException $e) { continue; }
    throw new RuntimeException('Scope or malformed data unexpectedly accepted');
}
$empty=$response;
foreach (['invoices','invoice_outstanding','fund_movements','payments','payment_allocations'] as $key) $empty[$key]=[];
$empty['pending_review']=['payment_actions'=>[],'reconciliation_items'=>[]];
$check(IntranetEnrollmentEconomicHistory::project($empty,42,'TEST')['documents']===[],'empty read does not invent amounts');
$selected=$response;
$selected['coverage']='SELECTED_DOCUMENTS';
$selected['person']['enrollment_ids']=[42];
$selected['enrollments']=[['ID'=>42,'DNI'=>'TEST']];
$selected['invoices']=[
    $doc(1,[42],['totals'=>['total'=>'1234.56']])+['documents'=>[['UUID_FACTURA'=>$uuid(1),'TIPUS'=>'PDF','ESTAT'=>'READY','ID'=>17]]],
    $doc(2,[42],['totals'=>['total'=>'-1.20']])+['documents'=>[['UUID_FACTURA'=>$uuid(2),'TIPUS'=>'PDF','ESTAT'=>'PENDING','ID'=>18]]],
    $doc(3,[42],['totals'=>['total'=>'not-amount']]),
];
$selectedResult=IntranetEnrollmentEconomicHistory::project($selected,42,'TEST',true);
$rows=array_column($selectedResult['documents'],null,'reference');
$check($rows['DOC-1']['invoice_total']==='1234.56' && $rows['DOC-1']['pdf_diagnostic']==='READY' && $rows['DOC-1']['pdf_ids']===[17],'selected PDF and fiscal total');
$check($rows['DOC-2']['invoice_total']==='-1.20' && $rows['DOC-2']['pdf_diagnostic']==='NOT_READY' && $rows['DOC-2']['pdf_ids']===[],'non-ready PDF');
$check($rows['DOC-3']['invoice_total']===null && $rows['DOC-3']['pdf_diagnostic']==='NO_RECORD','missing PDF and invalid total');
$check(!array_key_exists('invoice_total',$byRef['DOC-8']),'economic history projection unchanged');
$legacy=IntranetEnrollmentEconomicHistory::projectLegacyReference([
    ['LEGACY_GROUP'=>'123','REFERENCE'=>'A2023/10','ISSUED_DATE'=>'2023-10-01','GENERATED'=>'2023-10-01']]);
$check($legacy['status']==='LINKED' && $legacy['references'][0]['reference']==='A2023/10','Original group is reference evidence only');
$check(IntranetEnrollmentEconomicHistory::projectLegacyReference([['LEGACY_GROUP'=>'0']])['status']==='NONE','Zero is not a group');
$check(IntranetEnrollmentEconomicHistory::projectLegacyReference([['LEGACY_GROUP'=>'123'],['LEGACY_GROUP'=>'456']])['status']==='UNAVAILABLE','Mixed group rejected');
echo "Consulta alumne selected economic history: PASS\n";
