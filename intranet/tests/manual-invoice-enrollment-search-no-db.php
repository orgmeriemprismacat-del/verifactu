<?php
declare(strict_types=1);
require_once __DIR__.'/../app/ManualInvoiceEnrollmentReadModel.php';
require_once __DIR__.'/../app/ManualInvoiceEnrollmentSelection.php';

function check(bool $ok,string $label):void { if(!$ok)throw new RuntimeException($label); }
function reject(callable $fn,string $label):void {
    try {$fn();} catch (RuntimeException|InvalidArgumentException $expected) {return;}
    throw new RuntimeException('Expected rejection: '.$label);
}
function row(int $id,string $kind='I',int $idpag=101,string $paid='0.00'):array {
    return ['ID'=>$id,'DNI'=>'TEST'.$id,'NOM'=>'Mostra','COGNOMS'=>'Prova',
        'ANY'=>'2026','MES'=>'12','CURS'=>'1','Grup'=>'1','TIPUS_INSC'=>$kind,
        'IDPAG'=>$idpag,'ESTAT'=>'1','MARKERS'=>'','ENTITAT'=>'TEST-CIF',
        'A_PAGAR'=>'95.00','PAGAMENT'=>$paid,'FACTURA_RELACIONADA'=>null,
        'TITOL'=>'Curs de prova','DATAI'=>'2026-12-01','DATAF'=>'2026-12-20'];
}
$members=[row(1)];$roots=$members;$queries=[];$entityQueries=[];$evidenceState='NO_CANONICAL';
$contacts=[['NOM'=>'Responsable','COGNOMS'=>'Prova','DNI'=>'TEST-R','CORREU'=>'example@example.invalid']];
$web=static function(string $sql,string $types,array $params)use(&$members,&$roots,&$queries,&$contacts):array {
    $queries[]=[$sql,$types,$params];
    if(str_contains($sql,'FROM respGrups WHERE'))return $contacts;
    if(str_contains($sql,'WHERE i.IDPAG=? ORDER'))return array_values(array_filter($members,fn($r)=>$r['IDPAG']===$params[0]));
    if(str_contains($sql,'WHERE i.ID=? LIMIT'))return array_values(array_filter($members,fn($r)=>$r['ID']===$params[0]));
    return $roots;
};
$intra=static function(string $sql,string $types,array $params)use(&$entityQueries):array {
    $entityQueries[]=[$sql,$types,$params];return [['CIF'=>'TEST-CIF']];
};
$family=static function(int $id)use(&$members,&$evidenceState,&$contacts):array {
    $state=['state'=>$evidenceState,'fingerprint'=>IntranetEnrollmentKindReader::familyFingerprint($members)];
    if($evidenceState==='VERIFIED'){
        $state['origins']=array_map(fn($r)=>['id'=>$r['ID'],'origin'=>$r['ID']],$members);
        $state['contact_fingerprint']=hash('sha256',json_encode(array_values($contacts[0]),JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE));
    }
    return $state;
};
$readAllowed=true;$readCalls=[];
$requireRead=static function(array $ids)use(&$readAllowed,&$readCalls):void {
    $readCalls[]=$ids;
    if(!$readAllowed)throw new RuntimeException('FULL scope required',403);
};
$reader=new ManualInvoiceEnrollmentReadModel($web,$intra,$family,$requireRead,static fn(string $term):array=>['OLD-DNI']);
foreach(['NAME'=>['Mos','%Mos%'],'SURNAME'=>['Pro','%Pro%'],'DNI'=>['TEST','TEST%'],
    'PHONE'=>['600123','%600123%'],'IDPAG'=>['101',101],'SCHOOL'=>['Escola','TEST-CIF']] as $criterion=>[$term,$value]){
    $queries=[];
    $result=$reader->search($criterion,$term);
    check(count($result['scopes'])===1,'criterion '.$criterion);
    check($queries[0][2][0]===$value,'bound criterion '.$criterion);
    check(str_contains($queries[0][0],'i.A_PAGAR>i.PAGAMENT'),'only pending');
    check($result['scopes'][0]['can_issue_invoice']===false&&$result['scopes'][0]['can_register_payment']===false,'discovery not authority');
}
check($entityQueries[0][2]===['Escola%','Escola'],'school uses CIF');
foreach([false,true] as $historical){
    $queries=[];
    $reader->search('EMAIL','qa_user@example.invalid',$historical);
    check($queries[0][1]==='ss'&&$queries[0][2]===['%qa!_user@example.invalid%','%qa!_user@example.invalid%'],'email substring bound with escaped underscore');
    check(str_contains($queries[0][0],'i.CORREU LIKE ?')&&str_contains($queries[0][0],'r.CORREU LIKE ?'),'email matches student and GRUP responsible');
    check(str_contains($queries[0][0],$historical?'i.PAGAMENT>0':'i.A_PAGAR>i.PAGAMENT'),'email uses correct monetary filter');
}
check(ManualInvoiceEnrollmentReadModel::validateSearch('EMAIL','qa')===['EMAIL','qa'],'partial email');
reject(fn()=>$reader->search('EMAIL','q'),'one-character email');
foreach([['INVALID','Mostra'],['NAME','a'],['NAME','a%'],['NAME','a_'],['NAME','a\\b'],
    ['PHONE','abcd'],['IDPAG','101 OR 1=1'],['IDPAG','2147483648']] as [$criterion,$term])
    reject(fn()=>$reader->search($criterion,$term),'invalid '.$criterion);

$members=[row(1,'G',102,'95.00'),row(2,'G',102)];$roots=$members;
$result=$reader->search('IDPAG','102');
check(count($result['scopes'])===1,'whole group deduplicated');
$scope=$result['scopes'][0];
check(count($scope['members'])===2&&$scope['net']==='190.00'&&$scope['paid']==='95.00'&&$scope['pending']==='95.00','full group totals');
check($scope['subject']==='Responsable Prova','group responsible');
$session=[];
$search=ManualInvoiceEnrollmentSelection::remember($session,'actor-a',[$scope]);
$selection=ManualInvoiceEnrollmentSelection::resolve($session,'actor-a',$search,$scope['key']);
check($reader->select($selection)===$scope,'scope roundtrip');
reject(fn()=>ManualInvoiceEnrollmentSelection::resolve($session,'actor-b',$search,$scope['key']),'actor mismatch');
reject(fn()=>ManualInvoiceEnrollmentSelection::resolve($session,'actor-a',$search,'G:999'),'unknown scope');
reject(fn()=>ManualInvoiceEnrollmentSelection::resolve($session,'actor-a','forged',$scope['key']),'unknown search');
$readAllowed=false;
reject(fn()=>$reader->search('IDPAG','102'),'no FULL read for candidate');
reject(fn()=>$reader->select($selection),'no FULL read for selection');
$readAllowed=true;
check(in_array([1,2],$readCalls,true)&&in_array([1],$readCalls,true),'server-bound read scope');
$members[1]['A_PAGAR']='90.00';
reject(fn()=>$reader->select($selection),'changed amount');
$roots=$members;
$evidenceState='VERIFIED';
check(count($reader->search('IDPAG','102')['scopes'])===1,'verified group');
$evidenceState='REVIEW';
$result=$reader->search('IDPAG','102');
check($result['scopes']===[]&&$result['requires_review']===1,'unconfirmed group never disclosed');
$evidenceState='NO_CANONICAL';
$contacts[]=$contacts[0];
check($reader->search('IDPAG','102')['scopes']===[],'ambiguous responsible fails closed');
array_pop($contacts);
$members=[row(1,'P',103),row(2,'P',103)];
$members[1]['DNI']=$members[0]['DNI'];$members[1]['CURS']='2';$roots=$members;
check(count($reader->search('IDPAG','103')['scopes'][0]['members'])===2,'pack with two different courses');
$members[1]['DNI']='OTHER';$roots=$members;
check($reader->search('IDPAG','103')['scopes']===[],'pack different student');
$members=[row(1,'I',104),row(2,'G',104)];$roots=[$members[0]];
check($reader->search('IDPAG','104')['scopes']===[],'individual shared IDPAG');
$members=[row(1,'I',105,'95.00')];$roots=$members;
check($reader->search('IDPAG','105')['scopes']===[],'fully paid excluded');
$members=[row(1,'I',105,'100.00')];$roots=$members;
check($reader->search('IDPAG','105')['scopes']===[],'overpayment not silently clipped');
ManualInvoiceEnrollmentSelection::remember($session,'actor-a',[]);
reject(fn()=>ManualInvoiceEnrollmentSelection::resolve($session,'actor-a',$search,$scope['key']),'search replaced');
echo "Manual enrollment search/selection: PASS\n";
