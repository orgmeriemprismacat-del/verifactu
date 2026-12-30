<?php
declare(strict_types=1);
require __DIR__.'/../src/autoload.php';
use Prisma\Sif\Repository\EnrollmentFamilyHistoryEvidenceReader as Reader;

function check(bool $valid,string $label):void{
    if(!$valid)throw new RuntimeException($label);
    echo "PASS $label\n";
}
function reject(callable $run,string $label):void{
    try{$run();}catch(DomainException|JsonException $e){check(true,$label);return;}
    throw new RuntimeException('Unexpected success: '.$label);
}
$ids=[12=>'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee',24=>'bbbbbbbb-bbbb-cccc-dddd-eeeeeeeeeeee'];
$members=[
    12=>['ANY'=>2026,'MES'=>12,'CURS'=>'TEST'],24=>['ANY'=>2026,'MES'=>12,'CURS'=>'TEST']
];
$account=['targets'=>[],'events'=>[]];$lines=[];$parties=[];$names=[];
foreach($ids as $id=>$uuid){
    $amount=$id===12?'40.00':'60.00';
    $account['targets']['M:'.$id]=['kind'=>'MEMBER','id_insc'=>$id,'idpag'=>101,'total'=>$id===12?4000:6000];
    $lines[]=['UUID_LINE'=>$uuid,'LINE_TYPE'=>'PRODUCT','PRODUCT_TYPE'=>'CURS','PRODUCT_CODE'=>'TEST','PRODUCT_EDITION'=>'2026/12',
        'PARTICIPANT_PARTY_KEY'=>'enrollment:'.$id,'PRICE_RULE_VERSION'=>'UC088-SCOPED-V1','NET_AMOUNT'=>$amount,
        'SNAPSHOT_JSON'=>json_encode(['source_type'=>'INSCRIPCIO','source_id'=>$id,'idpag'=>101])];
    $parties[]=['PARTY_KEY'=>'enrollment:'.$id,'PARTY_ROLE'=>'PARTICIPANT','NIF_CIF'=>null,'NOM_RAO'=>'Fixture '.$id,
        'LINE_AMOUNT'=>$amount,'SNAPSHOT_JSON'=>json_encode(['source_type'=>'INSCRIPCIO','source_id'=>$id])];
    $names[]=['ID'=>$id,'NOM'=>'Fixture','COGNOMS'=>(string)$id];
}
check(Reader::lineIds($lines,$members,101,null)===$ids,'exact original commercial lines and edition');
Reader::assertScopedUc004Participants($account,101,$ids,$lines,$parties,$names);
check(true,'native UC088 group with two enrollment-keyed participants and no PAYER');
foreach(['PARTY_KEY'=>'legacy-inscription:12','PARTY_ROLE'=>'PAYER','NIF_CIF'=>'unexpected','NOM_RAO'=>'wrong name','LINE_AMOUNT'=>'39.00',
'SNAPSHOT_JSON'=>'{}'] as $field=>$value){
    $bad=$parties;$bad[0][$field]=$value;
    reject(fn()=>Reader::assertScopedUc004Participants($account,101,$ids,$lines,$bad,$names),'reject mismatching party '.$field);
}
foreach(['UUID_LINE'=>'foreign','PARTICIPANT_PARTY_KEY'=>'enrollment:24','PRICE_RULE_VERSION'=>'LEGACY','NET_AMOUNT'=>'41.00',
'SNAPSHOT_JSON'=>'{"source_type":"INSCRIPCIO","source_id":12,"idpag":102}'] as $field=>$value){
    $bad=$lines;$bad[0][$field]=$value;
    reject(fn()=>Reader::assertScopedUc004Participants($account,101,$ids,$bad,$parties,$names),'reject mismatching line '.$field);
}
$bad=$parties;$bad[]=$parties[0];
reject(fn()=>Reader::assertScopedUc004Participants($account,101,$ids,$lines,$bad,$names),'reject additional participant');
$bad=$parties;$bad[1]=$bad[0];
reject(fn()=>Reader::assertScopedUc004Participants($account,101,$ids,$lines,$bad,$names),'reject duplicated participant');
$bad=$account;$bad['targets']['M:12']['idpag']=999;
reject(fn()=>Reader::assertScopedUc004Participants($bad,101,$ids,$lines,$parties,$names),'reject transferred member');
$bad=$account;$bad['targets']['M:12']['total']=3999;
reject(fn()=>Reader::assertScopedUc004Participants($bad,101,$ids,$lines,$parties,$names),'reject unbalanced cents');
$bad=$account;unset($bad['targets']['M:24']);$bad['targets']['E:9']=['kind'=>'ENTITY','total'=>6000];
reject(fn()=>Reader::assertScopedUc004Participants($bad,101,$ids,$lines,$parties,$names),'reject entity instead of member');
$bad=$account;$bad['events']=[['kind'=>'CORRECTION']];
reject(fn()=>Reader::assertScopedUc004Participants($bad,101,$ids,$lines,$parties,$names),'reject corrected root');
$bad=$lines;$bad[0]['PRODUCT_EDITION']='2026/11';
reject(fn()=>Reader::lineIds($bad,$members,101,null),'reject another edition');
$source=file_get_contents(__DIR__.'/../src/Repository/EnrollmentFamilyHistoryEvidenceReader.php');
check(str_contains($source,"count(\$parties)!==count(\$ids)+1"),'legacy responsible proof kept');
check(str_contains($source,'Uc004MultilineCommercialBinding::assertLinked')&&str_contains($source,'!$sif->inTransaction()'),'real route requires verified binding and transaction');
echo "UC004 scoped group family regression: PASS\n";
