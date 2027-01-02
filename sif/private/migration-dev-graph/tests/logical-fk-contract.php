<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/graph.php';
require_once dirname(__DIR__).'/schema-compat.php';
$n=0;
function fkCheck(bool $ok,string $why):void{global $n;if(!$ok)throw new RuntimeException($why);$n++;}
function fkReject(callable $f,string $code):void{try{$f();}catch(DomainException $e){fkCheck($e->getMessage()===$code,$e->getMessage());return;}throw new RuntimeException('Expected '.$code);}
use DevHistoricalGraphSchemaCompatibility as C;
use DevHistoricalGraph as G;
$policy=C::ABSENT_FK_POLICY;
fkCheck(count($policy)===16&&array_sum(array_map('count',$policy))===32,'exact policy size');
$child='enrollment_import_item';$parent='enrollment_import_run';
$source=[
 $child=>['cols'=>['ID'=>['bigint','NO','auto_increment'],'UUID_IMPORT_RUN'=>['char(36)','YES','']],'keys'=>['PRIMARY'=>['ID']],'auto'=>'ID','refs'=>['fk_dev'=>$policy[$child][0]]],
 $parent=>['cols'=>['UUID_IMPORT_RUN'=>['char(36)','NO','']],'keys'=>['PRIMARY'=>['UUID_IMPORT_RUN']]],
];
$target=$source;unset($target[$child]['refs']);
$comp=C::compare($source,$target);
fkCheck($comp[$child]['status']==='LOGICAL_FK_REQUIRED'&&C::compatible($comp,$child),'known absent FK');
fkCheck($comp[$child]['differences']['references']['target']===[],'physical absence remains transparent');
$extra=$target;$extra[$child]['refs']['unexpected']=['table'=>$parent,'map'=>['ID'=>'UUID_IMPORT_RUN']];
fkCheck(!C::compatible(C::compare($source,$extra),$child),'target extra ref is not equivalent');
$unknown=$source;$unknown[$child]['refs']['unknown']=['table'=>$parent,'map'=>['ID'=>'UUID_IMPORT_RUN']];
fkCheck(!C::compatible(C::compare($unknown,$target),$child),'unapproved FK absence blocked');
$changed=$target;$changed[$child]['cols']['UUID_IMPORT_RUN'][0]='char(20)';
fkCheck(!C::compatible(C::compare($source,$changed),$child),'type change blocked');
$changed=$target;$changed[$parent]['keys']['PRIMARY']=['OTHER'];
fkCheck(!C::compatible(C::compare($source,$changed),$child),'nonunique parent blocked');
$changed=$target;$changed[$parent]['cols']['UUID_IMPORT_RUN'][1]='YES';
fkCheck(!C::compatible(C::compare($source,$changed),$child),'parent schema mismatch blocked');
$changed=$target;unset($changed[$parent]);
fkCheck(!C::compatible(C::compare($source,$changed),$child),'missing parent table blocked');
$a=['ID'=>'17','UUID_IMPORT_RUN'=>'DEV-RUN'];$b=['UUID_IMPORT_RUN'=>'DEV-RUN'];
$ck=G::key($child,$a,$source);$pk=G::key($parent,$b,$source);
$g=['rows'=>[$ck=>['table'=>$child,'row'=>$a],$pk=>['table'=>$parent,'row'=>$b]],'edges'=>[$ck=>[[$pk,['UUID_IMPORT_RUN'=>'UUID_IMPORT_RUN']]]]];
$checks=C::logicalEdges($comp,$target,$g);
fkCheck(count($checks)===1&&$checks[0]['parent']===$pk,'sealed parent edge');
$mapped=[$ck=>['ID'=>'51','UUID_IMPORT_RUN'=>'PROD-RUN'],$pk=>['UUID_IMPORT_RUN'=>'PROD-RUN']];
C::verifyMapped($checks,$mapped);fkCheck(true,'remapped target FK');
$bad=$mapped;$bad[$ck]['UUID_IMPORT_RUN']='DEV-RUN';fkReject(fn()=>C::verifyMapped($checks,$bad),'GRAPH_LOGICAL_FK_TARGET_VALUE');
$bad=$mapped;unset($bad[$pk]);fkReject(fn()=>C::verifyMapped($checks,$bad),'GRAPH_LOGICAL_FK_TARGET_PARENT');
$bad=$mapped;unset($bad[$ck]);fkReject(fn()=>C::verifyMapped($checks,$bad),'GRAPH_LOGICAL_FK_TARGET_CHILD');
$bad=$mapped;$bad[$pk]['UUID_IMPORT_RUN']=null;fkReject(fn()=>C::verifyMapped($checks,$bad),'GRAPH_LOGICAL_FK_TARGET_VALUE');
$bad=$g;unset($bad['edges'][$ck]);fkReject(fn()=>C::logicalEdges($comp,$target,$bad),'GRAPH_LOGICAL_FK_PARENT_MISSING');
$bad=$g;unset($bad['rows'][$pk]);fkReject(fn()=>C::logicalEdges($comp,$target,$bad),'GRAPH_LOGICAL_FK_PARENT_MISSING');
$bad=$g;$wrong=['UUID_IMPORT_RUN'=>'WRONG-RUN'];$wrongKey=G::key($parent,$wrong,$source);$bad['rows'][$wrongKey]=['table'=>$parent,'row'=>$wrong];$bad['edges'][$ck][0][0]=$wrongKey;
fkReject(fn()=>C::logicalEdges($comp,$target,$bad),'GRAPH_LOGICAL_FK_SOURCE_VALUE');
$nullable=$g;$nullable['rows'][$ck]['row']['UUID_IMPORT_RUN']=null;unset($nullable['edges'][$ck]);
$nullChecks=C::logicalEdges($comp,$target,$nullable);fkCheck(count($nullChecks)===1&&$nullChecks[0]['parent']===null,'nullable edge retained as null check');
$nullMapped=$mapped;$nullMapped[$ck]['UUID_IMPORT_RUN']=null;
C::verifyMapped($nullChecks,$nullMapped);fkCheck(true,'target null retained');
fkReject(fn()=>C::verifyMapped($nullChecks,$mapped),'GRAPH_LOGICAL_FK_TARGET_VALUE');
// Composite source-to-target mapping: historical fiscal slice with ID remap.
$child='enrollment_fund_movement_provenance';$parent='historical_fund_fiscal_slice';
$ref=$policy[$child][0];
$s=[
 $child=>['cols'=>['ID'=>['bigint','NO','auto_increment'],'SOURCE_FISCAL_LINE_ID'=>['bigint','YES',''],'UUID_SOURCE_MOVEMENT'=>['char(36)','YES','']],'keys'=>['PRIMARY'=>['ID']],'auto'=>'ID','refs'=>['fk'=>$ref]],
 $parent=>['cols'=>['UUID_MOVEMENT'=>['char(36)','NO',''],'ID_FACTURA_LINIA'=>['bigint','NO','']],'keys'=>['PRIMARY'=>['UUID_MOVEMENT','ID_FACTURA_LINIA']]],
];$t=$s;unset($t[$child]['refs']);$c=C::compare($s,$t);
fkCheck($c[$child]['status']==='LOGICAL_FK_REQUIRED','composite unique PK accepted');
$a=['ID'=>'7','SOURCE_FISCAL_LINE_ID'=>'10','UUID_SOURCE_MOVEMENT'=>'OLD'];$b=['UUID_MOVEMENT'=>'OLD','ID_FACTURA_LINIA'=>'10'];
$ck=G::key($child,$a,$s);$pk=G::key($parent,$b,$s);
$g=['rows'=>[$ck=>['table'=>$child,'row'=>$a],$pk=>['table'=>$parent,'row'=>$b]],'edges'=>[$ck=>[[$pk,array_reverse($ref['map'],true)]]]];
$checks=C::logicalEdges($c,$t,$g);$mapped=[$ck=>['ID'=>'8','SOURCE_FISCAL_LINE_ID'=>'77','UUID_SOURCE_MOVEMENT'=>'NEW'],$pk=>['UUID_MOVEMENT'=>'NEW','ID_FACTURA_LINIA'=>'77']];
C::verifyMapped($checks,$mapped);fkCheck(true,'both components remapped');
$wrong=$mapped;$wrong[$ck]['SOURCE_FISCAL_LINE_ID']='10';fkReject(fn()=>C::verifyMapped($checks,$wrong),'GRAPH_LOGICAL_FK_TARGET_VALUE');
// Every policy relationship must be exactly the allowed shape and unique on
// its parent. Build an artificial schema preserving those exact signatures.
$all=[];$add=function(string $table,string $field)use(&$all){$all[$table]['cols'][$field]??=['char(36)','NO',''];};
foreach($policy as $table=>$refs){
  $add($table,'TEST_ID');$all[$table]['keys']['PRIMARY']=['TEST_ID'];
  foreach($refs as $i=>$r){
    foreach($r['map'] as $c=>$p){$add($table,$c);$add($r['table'],$p);}
    $all[$r['table']]['keys']['uq_'.G::hash(array_values($r['map']))]=array_values($r['map']);
    $all[$table]['refs']['fk'.$i]=$r;
  }
}
foreach($all as &$a)if(!isset($a['keys']['PRIMARY'])){$a['cols']['TEST_ID']=['char(36)','NO',''];$a['keys']['PRIMARY']=['TEST_ID'];}unset($a);
$tr=$all;foreach($tr as &$a)unset($a['refs']);unset($a);
$allcomp=C::compare($all,$tr);
$total=0;$tables=0;foreach($allcomp as $a)if($a['status']==='LOGICAL_FK_REQUIRED'){$tables++;$total+=count($a['logical_foreign_keys']);}
fkCheck($tables===16&&$total===32,'all observed signatures handled');
echo "Logical FK contract: $n PASS\n";
