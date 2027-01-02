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
$active=row(21,'I',104);$active['ESTAT']='0';$active['A_PAGAR']='60.00';
$c=row(22,'I',104);$c['ESTAT']='C';$x=row(23,'I',104);$x['ESTAT']='X';
$members=[$active,$c,$x];$roots=[$active];
foreach(['DNI','IDPAG'] as $criterion){
    $result=$reader->searchFiltered($criterion,$criterion==='DNI'?'TEST21':'104','ALL');
    check(count($result['scopes'])===1&&$result['requires_review']===0,'C/X ordinary discovery '.$criterion);
    check(count($result['scopes'][0]['members'])===1&&$result['scopes'][0]['members'][0]['enrollment_id']===21
        &&$result['scopes'][0]['pending']==='60.00','only exact active enrollment');
}
$scopeCx=$result['scopes'][0];$sessionCx=[];
$searchCx=ManualInvoiceEnrollmentSelection::remember($sessionCx,'actor-a',[$scopeCx]);
$selectionCx=ManualInvoiceEnrollmentSelection::resolve($sessionCx,'actor-a',$searchCx,$scopeCx['key']);
check($reader->select($selectionCx)===$scopeCx,'C/X ordinary selection/revalidation');
foreach(['0','1','M','D',null] as $state){
    $members[1]['ESTAT']=$state;
    $result=$reader->searchFiltered('IDPAG','104','ALL');
    check($result['scopes']===[]&&$result['requires_review']===1,'competing/unknown sibling stays blocked '.var_export($state,true));
    reject(fn()=>$reader->select($selectionCx),'reactivated sibling invalidates selection');
}
$members=[$active,$c,$x];$roots=[$c];
check($reader->searchFiltered('IDPAG','104','ALL')['scopes']===[],'cancelled root cannot select active sibling');
$members=[$active,$c,$x];$members[0]['PAGAMENT']='2.00';$roots=[$members[0]];
check($reader->searchFiltered('IDPAG','104','EXISTING')['scopes'][0]['paid']==='2.00','existing receipt filter ignores C/X siblings');
$members=[row(24,'P',104),row(25,'P',104)];$members[1]['DNI']=$members[0]['DNI'];$members[1]['ESTAT']='C';$roots=[$members[0]];
check($reader->searchFiltered('IDPAG','104','ALL')['scopes']===[],'shared roster remains strict');

$members=[row(1,'I',105,'95.00')];$roots=$members;
check($reader->search('IDPAG','105')['scopes']===[],'fully paid excluded');
$members=[row(1,'I',105,'100.00')];$roots=$members;
check($reader->search('IDPAG','105')['scopes']===[],'overpayment not silently clipped');
ManualInvoiceEnrollmentSelection::remember($session,'actor-a',[]);
reject(fn()=>ManualInvoiceEnrollmentSelection::resolve($session,'actor-a',$search,$scope['key']),'search replaced');
echo "Manual enrollment search/selection: PASS\n";

// Three filters share the same scope reader/selection boundary. The fixture
// deliberately returns every matched root; final scope eligibility must
// still be enforced even when query results contain an ineligible row.
$members=[row(10,'I',210),row(11,'I',211,'30.00'),row(12,'I',212,'95.00'),row(13,'I',213,'100.00'),row(14,'I',214)];
$members[4]['A_PAGAR']='0.00';$roots=$members;
$keys=static fn(array $result):array=>array_column($result['scopes'],'key');
foreach(['ALL'=>['I:10','I:11','I:12'],'PENDING'=>['I:10','I:11'],'EXISTING'=>['I:11','I:12']] as $filter=>$expected){
    $queries=[];
    $result=$reader->searchFiltered('NAME','Mostra',$filter);
    check($keys($result)===$expected,'exact filter set '.$filter);
    check($result['requires_review']===1,'overpayment requires review '.$filter);
    $discovery=array_values(array_filter($queries,static fn($q)=>str_contains($q[0],'ORDER BY i.COGNOMS')));
    check(count($discovery)===1,'one bounded discovery query '.$filter);
    check(str_contains($discovery[0][0],'LIMIT 51'),'candidate cap retained');
    if($filter==='ALL'){
        check(str_contains($discovery[0][0],'i.A_PAGAR>i.PAGAMENT) OR i.PAGAMENT>0'),'combined root predicate');
        check(str_contains($discovery[0][0],'m.A_PAGAR>m.PAGAMENT) OR m.PAGAMENT>0'),'combined family predicate');
    }
    foreach($result['scopes'] as $candidate){
        $historical=$filter==='EXISTING'||$candidate['pending']==='0.00';
        check(($candidate['historical_search']??false)===$historical,'historical-only classification '.$filter.' '.$candidate['key']);
        check($candidate['can_issue_invoice']===false&&$candidate['can_register_payment']===false,'discovery not authority');
        $search=ManualInvoiceEnrollmentSelection::remember($session,'actor-a',[$candidate]);
        $selection=ManualInvoiceEnrollmentSelection::resolve($session,'actor-a',$search,$candidate['key']);
        check(($selection['historical_search']??false)===$historical,'server-bound original route');
        check($reader->select($selection)===$candidate,'scope classification survives revalidation');
    }
}
$members=[row(21,'G',222,'95.00'),row(22,'G',222,'0.00')];$roots=$members;
foreach(['ALL','PENDING','EXISTING'] as $filter){
    $result=$reader->searchFiltered('IDPAG','222',$filter);
    check($keys($result)===['G:222'],'shared operation deduplicated '.$filter);
    check($result['scopes'][0]['paid']==='95.00'&&$result['scopes'][0]['pending']==='95.00','whole-group monetary filter');
    check(($result['scopes'][0]['historical_search']??false)===($filter==='EXISTING'),'shared scope preserves correct terminal');
}
$body=['action'=>'SEARCH_ENROLLMENTS','criterion'=>'NAME','term'=>'Mostra'];
foreach(['ALL','PENDING','EXISTING'] as $filter)
    check(ManualInvoiceEnrollmentReadModel::filterForRequest($body+['filter'=>$filter])===$filter,'valid request filter');
check(ManualInvoiceEnrollmentReadModel::filterForRequest($body)==='ALL','old normal payload compatible');
check(ManualInvoiceEnrollmentReadModel::filterForRequest(array_replace($body,['action'=>'SEARCH_HISTORICAL_ENROLLMENTS']))==='EXISTING','old historical payload compatible');
foreach(['INVALID',null,false,[],1] as $filter)
    reject(fn()=>ManualInvoiceEnrollmentReadModel::filterForRequest($body+['filter'=>$filter]),'invalid filter');
reject(fn()=>ManualInvoiceEnrollmentReadModel::filterForRequest($body+['filter'=>'ALL','extra'=>true]),'unexpected field');
foreach(['REGALA','INVOICE'] as $exact){
    $exactBody=array_replace($body,['criterion'=>$exact]);
    reject(fn()=>ManualInvoiceEnrollmentReadModel::filterForRequest($exactBody+['filter'=>'PENDING']),'exact lookup incompatible filter');
    check(ManualInvoiceEnrollmentReadModel::filterForRequest($exactBody+['filter'=>'ALL'])==='ALL','exact lookup unchanged');
}
foreach([['0.00','90.00'],['30.00','60.00'],['90.00','0.00']] as [$paid,$pending]){
    $item=['paid'=>$paid,'pending'=>$pending];
    check(ManualInvoiceEnrollmentReadModel::matchesSpecialistFilter($item,'ALL')===true,'all specialist');
    check(ManualInvoiceEnrollmentReadModel::matchesSpecialistFilter($item,'EXISTING')===($paid!=='0.00'),'specialist existing');
    check(ManualInvoiceEnrollmentReadModel::matchesSpecialistFilter($item,'PENDING')===($pending!=='0.00'),'specialist pending');
}
check(ManualInvoiceEnrollmentReadModel::matchesSpecialistFilter(['pending'=>null],'PENDING')===null,'unknown is not pending');
check(ManualInvoiceEnrollmentReadModel::matchesSpecialistFilter(['paid'=>'?'],'EXISTING')===null,'unknown is not paid');
check(ManualInvoiceEnrollmentReadModel::matchesSpecialistFilter([], 'ALL')===true,'unknown review visible in all');
echo "PASS all/pending/existing search, complete families, session routes, exact criteria and specialist filters\n";
