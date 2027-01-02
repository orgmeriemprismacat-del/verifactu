<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/reader.php';
function packTest(bool $x,string $why):void{if(!$x)throw new RuntimeException($why);}
function packReject(callable $f,string $reason):void{
    try{$f();throw new RuntimeException('accepted '.$reason);}catch(DomainException $e){packTest($e->getMessage()===$reason,'wrong reason '.$e->getMessage());}
}
$wanted=['a','b'];
packTest(PackFinalReader::composition($wanted,['b','a'],[])==='EXACT_CATALOG','original exact');
packTest(PackFinalReader::composition($wanted,['a','b'],[],true)===null,'archived exact not currently offered');
packTest(PackFinalReader::composition($wanted,['a','b'],['b','a'],true)==='EXACT_PUBLISHED_CHECKOUT','raw exact and currently offered');
packTest(PackFinalReader::composition($wanted,['a','b','old'],['b','a'])==='EXACT_PUBLISHED_CHECKOUT','unpublished old edition excluded');
packTest(PackFinalReader::composition($wanted,['a','b','c'],['a','b','c'])===null,'not subset');
packTest(PackFinalReader::composition($wanted,['a','a','b','old'],['a','b'])===null,'raw duplicate not ignored');
packTest(PackFinalReader::composition($wanted,['a','b','old'],['a'])===null,'missing published course');
packReject(fn()=>PackFinalReader::composition(['a','a'],['a'],['a']),'DUPLICATED_COURSE');
$a=['pack_id'=>1,'bases'=>[1=>9000,2=>7000],'pack_tariff'=>['cents'=>12000,'ID'=>'1'],'courses'=>[1=>['course'=>['ID_CURS'=>'a','HORES'=>'10']],2=>['course'=>['ID_CURS'=>'b']]]];
$b=$a;$b['pack_tariff']['ID']='2';$b['courses'][1]['course']['HORES']='11';
packTest(PackFinalReader::equivalent($a,$b),'irrelevant metadata');
packTest(!PackFinalReader::equivalent($a,$b,false),'historical exact');
$b['bases'][1]=9100;packTest(!PackFinalReader::equivalent($a,$b),'different original amount');
$b=$a;$b['courses'][1]['course']['ID_CURS']='other';packTest(!PackFinalReader::equivalent($a,$b),'edition drift');
$member=fn($id,$state,$price,$obs='PACK|10')=>['ID'=>(string)$id,'STATE'=>$state,'DNI'=>'TEST','TIPUS_INSC'=>'P','OBSERVACIONS'=>$obs,'A_PAGAR'=>$price,'PAGAMENT'=>'0.00','FACTURA_RELACIONADA'=>null,'DATA_PAG'=>null,'FORMA_PAGAMENT_PRESENT'=>'0','FRACCIONAT'=>'0'];
$x=$member(1,'0','90.00');$y=$member(2,'M','30.00');$c=$member(3,'C','20.00');$d=$member(4,'D','5.00');
$rows=[$x,$y,$c,$d];
foreach(['C','X'] as $state){
    foreach(['0.00','20.00'] as $archivedPrice){
        $mixed=$rows;$mixed[2]['STATE']=$state;$mixed[2]['A_PAGAR']=$archivedPrice;
        $deferred=PackFinalPlan::scope($mixed,$mixed,true);
        packTest($deferred['status']==='DEFERRED_HISTORICAL_MEMBERS'&&$deferred['rows']===[],'defer ENTIRE mixed family '.$state.' '.$archivedPrice);
    }
}
packTest(PackFinalPlan::scope($rows,$rows,false)['status']==='REVIEW_HISTORICAL_MEMBERS','historical gate');
packTest(PackFinalPlan::scope([$c],[$c],true)['status']==='PRESERVE_HISTORY','only historical preserved');
$sc=PackFinalPlan::scope([$x,$y,$d],[$x,$y,$d],true);
packTest($sc['status']==='ACTIVE'&&array_keys($sc['rows'])===[1,2]&&$sc['history_ids']===[],'exact active scope ignoring duplicate D');
$p=PackFinalPlan::propose($sc['rows'],[1=>9000,2=>7000],12000,[],[]);
packTest($p['status']==='CANDIDATE_COMMERCIAL_ONLY'&&array_column($p['lines'],'after_a_pagar_cents')===[6750,5250]&&$p['totals']['after_a_pagar_cents']===12000&&$p['totals']['proposed_pagament_cents']===0,'proportional original total, zero paid, only 0/M');
foreach(['PAGAMENT'=>'1.00','DNI'=>'OTHER','OBSERVACIONS'=>'PACK|99','FRACCIONAT'=>'1','FACTURA_RELACIONADA'=>'1'] as $k=>$v){
    $bad=$rows;$bad[2][$k]=$v;packTest(PackFinalPlan::scope($bad,$bad,true)['status']==='DEFERRED_HISTORICAL_MEMBERS','protected member '.$k);
}
$bad=$rows;$bad[1]['TIPUS_INSC']='I';packReject(fn()=>PackFinalPlan::scope($bad,$bad,true),'MIXED_OR_DUPLICATED_COHORT');
packReject(fn()=>PackFinalPlan::scope([$x],[$x],true),'INCOMPLETE_PACK');
$bad=$rows;$bad[2]['A_PAGAR']='21.00';packReject(fn()=>PackFinalPlan::scope($rows,$bad,true),'SOURCE_TARGET_DRIFT');
$hash=str_repeat('a',64);
$s1=$member(1,'1','67.50',"PACK|10 PACK_ORDINAL|1 PACK_BASE|90.00 PACK_DISCOUNT|22.50 PACK_DISCOUNT_PCT|25.00 PACK_TOTAL|67.50 RID|fixture RH1|$hash");
$s2=$member(2,'M','52.50',"PACK|10 PACK_ORDINAL|2 PACK_BASE|70.00 PACK_DISCOUNT|17.50 PACK_DISCOUNT_PCT|25.00 PACK_TOTAL|52.50 RID|fixture RH1|$hash");
packTest(PackFinalPlan::snapshotStatus([1=>$s1,2=>$s2])['status']==='ALREADY_NORMALIZED','native snapshot unchanged');
$s1['A_PAGAR']='90.00';packTest(PackFinalPlan::snapshotStatus([1=>$s1,2=>$s2])['status']==='REVIEW_CHECKOUT_SNAPSHOT','immutable drift hold');
packReject(fn()=>PackFinalPlan::snapshotStatus([1=>$s1,2=>$y]),'INCOMPLETE_CHECKOUT_SNAPSHOT');
// Exercise the real observational reader, including its exact checkout
// predicate and source/target comparison. No database or writer is opened.
define('PRISMA_MIGRATION_ANALYSIS',true);
require_once dirname(__DIR__,2).'/migration/lots/analysis-core.php';
final class ActivePackStatement extends PDOStatement {
    private array $rows=[];
    public function __construct(private Closure $fetch){}
    public function execute(?array $params=null):bool{$this->rows=($this->fetch)($params??[]);return true;}
    public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args):array{return $this->rows;}
    public function closeCursor():bool{return true;}
}
final class ActivePackPDO extends PDO {
    public function __construct(private Closure $fetch){}
    public function inTransaction():bool{return true;}
    public function prepare(string $query,array $options=[]):PDOStatement|false{
        return new ActivePackStatement(fn($args)=>($this->fetch)($query,$args));
    }
}
$fixture1=$x+['ANY'=>'2026','MES'=>'10','CURS'=>'ABC','DATA_INSC'=>'2026-10-01 10:00:00'];
$fixture2=$y+['ANY'=>'2026','MES'=>'10','CURS'=>'DEF','DATA_INSC'=>'2026-10-01 10:00:00'];
$fixture3=$c+['ANY'=>'2025','MES'=>'10','CURS'=>'OLD','DATA_INSC'=>'2025-10-01 10:00:00'];
$fixture=[$fixture1,$fixture2];
$catalog=fn(bool $web,bool $current=true,bool $rawExact=false,bool $mixed=false)=>new ActivePackPDO(function($sql,$args)use($fixture,$fixture3,$web,$current,$rawExact,$mixed){
    if(str_contains($sql,'FROM inscripcions'))return $mixed?[...$fixture,$fixture3]:$fixture;
    if(str_contains($sql,'FROM curs WHERE'))return [['ID_CURS'=>$args[2]==='ABC'?'a':'b','ID_PREU'=>$args[2]==='ABC'?'1':'2','HORES'=>$web?'11':'10']];
    if(str_contains($sql,'FROM preu WHERE'))return [['ID'=>$args[0],'IMPORT'=>['1'=>'90.00','2'=>'70.00','3'=>'120.00'][$args[0]],'DATAI'=>'2026-01-01','DATAF'=>null]];
    if(str_contains($sql,'FROM packs WHERE ID_PACK='))return $rawExact?[['ID_CURS'=>'a'],['ID_CURS'=>'b']]:[['ID_CURS'=>'a'],['ID_CURS'=>'b'],['ID_CURS'=>'old']];
    if(str_contains($sql,'FROM packs p JOIN curs c')){
        packTest(str_contains($sql,'p.PUBLIC=1 AND c.PUBLIC=1')&&str_contains($sql,'i.ESTAT=1')&&str_contains($sql,"c.CURS NOT LIKE '%JOR%'"),'exact checkout predicate');
        return $current?[['ID_CURS'=>'a'],['ID_CURS'=>'b']]:[];
    }
    if(str_contains($sql,'FROM info_pack'))return [['ID_PACK'=>'10','ID_PREU'=>'3']];
    throw new RuntimeException('unexpected query '.$sql);
});
$sif=fn(bool $paid)=>new ActivePackPDO(fn($sql,$args)=>[['n'=>$paid&&str_contains($sql,'FROM payment_transaction')?'1':'0']]);
$db=['gestio'=>$catalog(false),'web'=>$catalog(true),'factures'=>$sif(false)];
$observed=PackFinalReader::inspect($db,123,[],true);
packTest($observed['status']==='CANDIDATE_COMMERCIAL_ONLY'&&$observed['history_ids']===[]&&$observed['composition_evidence']['web']==='EXACT_PUBLISHED_CHECKOUT','reader exact operational candidate');
$db['gestio']=$catalog(false,true,false,true);$db['web']=$catalog(true,true,false,true);
packTest(PackFinalReader::inspect($db,123,[],true)['status']==='DEFERRED_HISTORICAL_MEMBERS','mixed family never proposed');
$db['gestio']=$catalog(false,false,true);$db['web']=$catalog(true,false,true);
packTest(PackFinalReader::inspect($db,123,[],true)['status']==='DEFERRED_INACTIVE_PACK','archived exact pack never proposed');
$db['gestio']=$catalog(false,true,true);$db['web']=$catalog(true,false,true);
packTest(PackFinalReader::inspect($db,123,[],true)['status']==='DEFERRED_INACTIVE_PACK','destination current proof mandatory');
$db['gestio']=$catalog(false,true,true);$db['web']=$catalog(true,true,true);
packTest(PackFinalPlan::operationalCandidate(PackFinalReader::inspect($db,123,[],true)),'raw exact with current proof accepted');
$db['factures']=$sif(true);
packTest(PackFinalReader::inspect($db,123,[],true)['status']==='REVIEW_FISCAL_OR_PAYMENT','direct receipt excluded');
echo "OK active PACK composition and price contracts\n";
