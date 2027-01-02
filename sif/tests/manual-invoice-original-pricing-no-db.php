<?php
declare(strict_types=1);
require __DIR__.'/../src/Repository/ManualInvoiceOriginalPricingReader.php';
require __DIR__.'/../../intranet/app/ManualInvoiceOriginalPricingProjection.php';
use Prisma\Sif\Repository\ManualInvoiceOriginalPricingReader as Reader;

function check(bool $ok,string $label):void{if(!$ok)throw new RuntimeException($label);}
function reject(callable $fn,string $label):void{
    try{$fn();}catch(DomainException $e){return;}
    throw new RuntimeException('Expected rejection: '.$label);
}
function row(int $id,string $kind='P'):array{
    return ['ID'=>$id,'IDPAG'=>50,'DNI'=>'TEST-X','TIPUS_INSC'=>$kind,'ANY'=>'2026','MES'=>'12','CURS'=>(string)$id,
        'Grup'=>'1','ESTAT'=>'1','MARKERS'=>'','NET'=>'95.00'];
}
function price(int $id,string $base,string $discount,string $net,string $source,string $origin):array{
    return ['id'=>$id,'base'=>$base,'discount'=>$discount,'net'=>$net,'source'=>$source,
        'components'=>$discount==='0.00'?[]:[['origin'=>$origin,'amount'=>$discount]]];
}
$marks='PACK|10 PACK_ORDINAL|2 PACK_BASE|120.00 PACK_DISCOUNT|25.00 PACK_TOTAL|95.00';
check(Reader::packMarkers($marks)===['pack'=>10,'ordinal'=>2,'base'=>12000,'discount'=>2500,'net'=>9500],'exact pack marks');
reject(fn()=>Reader::packMarkers($marks.' PACK_BASE|120.00'),'duplicate marker');
reject(fn()=>Reader::packMarkers(str_replace('120.00','120.000',$marks)),'subcent marker');
reject(fn()=>Reader::packMarkers(str_replace('120.00','120.01',$marks)),'unbalanced marker');
$members=[row(1),row(2)];$map=Reader::validateScope($members[0],$members);
$rows=[price(1,'120.00','25.00','95.00','PACK_FROZEN_MARKERS','PACK'),
    price(2,'105.00','10.00','95.00','PACK_FROZEN_MARKERS','PACK')];
$reply=Reader::project('P',50,$map,$rows);
check($reply['can_issue_invoice']===false&&$reply['can_register_payment']===false,'read only');
$scope=['kind'=>'PACK','idpag'=>50,'net'=>'190.00','members'=>[
    ['enrollment_id'=>1,'net'=>'95.00','title'=>'Curs 1','student'=>'PERSONA DE PROVA'],
    ['enrollment_id'=>2,'net'=>'95.00','title'=>'Curs 2','student'=>'PERSONA DE PROVA']]];
$p=ManualInvoiceOriginalPricingProjection::apply($scope,$reply);
check($p['original_pricing']['gross']==='225.00'&&$p['original_pricing']['discount']==='35.00','gross and discount');
check($p['original_pricing']['lines']===[
    ['kind'=>'CONCEPT','concept'=>'Curs 1','amount'=>'120.00'],
    ['kind'=>'CONCEPT','concept'=>'Curs 2','amount'=>'105.00'],
    ['kind'=>'DISCOUNT','concept'=>'Descompte del pack','amount'=>'-35.00']
],'one pack discount row after original product rows');
check($p['members'][0]['original_price']==='120.00'&&$p['members'][1]['discount']==='10.00','per member detail');
check(!str_contains(json_encode($p['original_pricing']),'PERSONA DE PROVA'),'student not in concepts');
$bad=$reply;$bad['members'][1]['net']='94.00';
$again=ManualInvoiceOriginalPricingProjection::apply($p,$bad);
check($again['original_pricing']['state']==='REVIEW'&&$again['members'][0]['original_price']===null,'no stale or partial price');
$bad=$reply;$bad['members'][1]['enrollment_id']=1;
check(ManualInvoiceOriginalPricingProjection::apply($scope,$bad)['original_pricing']['state']==='REVIEW','duplicate reply');
$bad=$rows;$bad[1]['net']='94.00';reject(fn()=>Reader::project('P',50,$map,$bad),'net drift');
$bad=$rows;$bad[0]['components'][0]['amount']='24.00';reject(fn()=>Reader::project('P',50,$map,$bad),'discount drift');
$bad=$members;$bad[1]['DNI']='OTHER';reject(fn()=>Reader::validateScope($members[0],$bad),'pack different student');
$bad=$members;$bad[1]['ESTAT']='C';reject(fn()=>Reader::validateScope($members[0],$bad),'changed lineage');
$individual=row(1,'I');$map=Reader::validateScope($individual,[$individual]);
$cancelled=row(2,'I');$cancelled['ESTAT']='C';
$withdrawn=row(3,'I');$withdrawn['ESTAT']='X';
if(Reader::validateScope($individual,[$individual,$cancelled,$withdrawn])!==$map)throw new RuntimeException('C/X siblings must not change ordinary price scope');
foreach(['0','1','M','D',null] as $state){
    $other=$cancelled;$other['ESTAT']=$state;
    reject(fn()=>Reader::validateScope($individual,[$individual,$other]),'ordinary competing/unknown sibling');
}
reject(fn()=>Reader::validateScope($cancelled,[$individual,$cancelled]),'never substitute a cancelled anchor');

$promo=price(1,'120.00','25.00','95.00','CURS_FROZEN_PROMOTION','PROMOCIO_TEMPORAL');
$promo['components']=[['origin'=>'PROMOCIO_TEMPORAL','amount'=>'10.00'],['origin'=>'CODI_PROMO','amount'=>'15.00']];
$reply=Reader::project('I',50,$map,[$promo]);
$c=ManualInvoiceOriginalPricingProjection::apply(['kind'=>'CURS','idpag'=>50,'net'=>'95.00','members'=>[$scope['members'][0]]],$reply);
check(count($c['original_pricing']['lines'])===3&&$c['original_pricing']['lines'][2]['amount']==='-15.00','two stacked promotional discounts');
$doc=price(1,'120.00','25.00','95.00','CURS_VERIFIED_DOCUMENTARY','DESCOMPTE');
$reply=Reader::project('I',50,$map,[$doc]);
$cScope=['kind'=>'CURS','idpag'=>50,'net'=>'95.00','members'=>[$scope['members'][0]]];
$c=ManualInvoiceOriginalPricingProjection::apply($cScope,$reply);
check($c['original_pricing']['lines']===[
    ['kind'=>'CONCEPT','concept'=>'Curs 1','amount'=>'120.00'],
    ['kind'=>'DISCOUNT','concept'=>'Descompte aplicat','amount'=>'-25.00']
],'documentary discount is neutral and separated');
$bad=$doc;$bad['components'][0]['origin']='ALUMNE_PRISMA';
reject(fn()=>Reader::project('I',50,$map,[$bad]),'documentary price cannot change provenance');
$bad=$reply;$bad['members'][0]['components'][0]['origin']='ALUMNE_PRISMA';
check(ManualInvoiceOriginalPricingProjection::apply($cScope,$bad)['original_pricing']['state']==='REVIEW','projection rejects inconsistent discount');
$ap=price(1,'120.00','25.00','95.00','CURS_VERIFIED_AP','ALUMNE_PRISMA');
check(ManualInvoiceOriginalPricingProjection::apply($cScope,Reader::project('I',50,$map,[$ap]))['original_pricing']['lines'][1]['amount']==='-25.00','AP split');
$ordinary=price(1,'95.00','0.00','95.00','CURS_VERIFIED_ORDINARY','');
check(count(ManualInvoiceOriginalPricingProjection::apply($cScope,Reader::project('I',50,$map,[$ordinary]))['original_pricing']['lines'])===1,'ordinary no fake discount');
$group=[row(1,'G'),row(2,'G'),row(3,'G')];foreach($group as &$r)$r['CURS']='1';unset($r);
$map=Reader::validateScope($group[0],$group);
$reply=Reader::project('G',50,$map,array_map(fn($i)=>price($i,'120.00','25.00','95.00','GRUP_ACCEPTED_QUOTE','GRUP'),[1,2,3]));
check(count($reply['members'])===3,'accepted group prices');
$gScope=['kind'=>'GRUP','idpag'=>50,'net'=>'285.00','members'=>array_map(fn($i)=>['enrollment_id'=>$i,'net'=>'95.00','title'=>'Curs'],[1,2,3])];
$g=ManualInvoiceOriginalPricingProjection::apply($gScope,$reply);
check(count($g['original_pricing']['lines'])===4&&$g['original_pricing']['lines'][3]['amount']==='-75.00','whole group discount');
echo "Manual original pricing and concept projection: PASS\n";
