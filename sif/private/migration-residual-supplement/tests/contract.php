<?php
declare(strict_types=1);
require dirname(__DIR__,2).'/migration-dev-graph/graph.php';
require dirname(__DIR__,2).'/migration-dev-graph/schema-compat.php';
require dirname(__DIR__,2).'/migration-supplement/supplement.php';
require dirname(__DIR__,2).'/migration-residual-stage/review.php';
require dirname(__DIR__).'/remaining.php';
// Stub only hex validation; no database or writer is opened.
if(!class_exists('MigrationEconomic')){class MigrationEconomic{static function hex($v):bool{return is_string($v)&&preg_match('/^[a-f0-9]{64}$/D',$v)===1;}}}
$n=0;function ck($v,$msg){global $n;if(!$v)throw new RuntimeException($msg);$n++;}
function throws(callable $f,string $code){try{$f();}catch(DomainException $e){ck($e->getMessage()===$code,$e->getMessage());return;}throw new RuntimeException('expected '.$code);}
$a=['cols'=>['ID'=>['bigint','NO','auto_increment'],'P'=>['char(36)','NO','']],'keys'=>['PRIMARY'=>['ID'],'uq_dev'=>['P']],'auto'=>'ID','refs'=>['fk_dev'=>['table'=>'parent','map'=>['P'=>'UUID']]]];
$b=['keys'=>['uq_prod'=>['P'],'PRIMARY'=>['ID']],'cols'=>array_reverse($a['cols'],true),'refs'=>['fk_prod'=>['table'=>'parent','map'=>['P'=>'UUID']]],'auto'=>'ID'];
$compare=fn($x)=>DevHistoricalGraphSchemaCompatibility::compare(['demo'=>$a],['demo'=>$x]);
ck($compare($b)['demo']['status']==='EQUIVALENT','names and ordinal order not identity');
ck($compare($a)['demo']['status']==='IDENTICAL','strict equal');
foreach(['drop_unique','drop_ref','type','nullability','extra_col','pk'] as $case){
 $x=$b;switch($case){case 'drop_unique':unset($x['keys']['uq_prod']);break;case 'drop_ref':unset($x['refs']);break;case 'type':$x['cols']['P'][0]='char(20)';break;case 'nullability':$x['cols']['P'][1]='YES';break;case 'extra_col':$x['cols']['X']=['int','YES',''];break;case 'pk':$x['keys']['PRIMARY']=['P'];break;}
 ck($compare($x)['demo']['status']==='INCOMPATIBLE',$case);
}
ck(!DevHistoricalGraphSchemaCompatibility::compatible(DevHistoricalGraphSchemaCompatibility::compare(['demo'=>$a],[]),'demo'),'missing target');
$h=fn($i)=>hash('sha256',(string)$i);$main=['format'=>DevHistoricalGraph::FORMAT,'run'=>'main','environment'=>'development','cutoff'=>DevHistoricalGraph::CUT,'stable_two_passes'=>true,'database_writes'=>0,'flags_changed'=>0,'components'=>[]];
$prior=['format'=>MigrationSupplement::FORMAT,'environment'=>'development','run'=>'first','export_run'=>'main','stable_two_passes'=>true,'database_writes'=>0,'flags_changed'=>0,'scope_complete'=>false,'apply_authorized'=>false,'source_cases'=>4450,'evidence_sha256'=>$h('e'),'source_checkpoint_sha256'=>$h('c'),'components'=>[],'holds'=>[],'counts'=>['ENROLLMENT_PREPARED'=>4431,'PAIR_PREPARED'=>19]];
$i=0;
foreach(['ENROLLMENT'=>4431,'PAIR'=>19] as $kind=>$count)for($j=0;$j<$count;$j++){
 $x=$h(++$i);$main['components'][]=['sha'=>$x,'hold'=>$kind==='PAIR'?'GRAPH_UNANCHORED':'GRAPH_ENROLLMENT_NOT_HISTORIC'];
 $prior['components'][]=['sha'=>$h('prior'.$i),'held_sha256'=>$x,'kind'=>$kind,'hold'=>null];
}
foreach(MigrationRemainingSupplement::EXPECTED as $code=>$count)for($j=0;$j<$count;$j++)$main['components'][]=['sha'=>$h(++$i),'hold'=>$code];
$main['components'][]=['sha'=>$h(++$i),'hold'=>null];
$rest=MigrationRemainingSupplement::cohort($main,$prior,'main','first');ck(count($rest)===321,'exact cohort');ck(!isset($rest[$prior['components'][0]['held_sha256']]),'prior removed');
$broken=$main;$broken['components'][]=['sha'=>$h(++$i),'hold'=>'GRAPH_UNANCHORED'];throws(fn()=>MigrationRemainingSupplement::cohort($broken,$prior,'main','first'),'REMAINING_COHORT_COUNT');
$wrong=$prior;$wrong['components'][0]['held_sha256']=$h('wrong');throws(fn()=>MigrationRemainingSupplement::cohort($main,$wrong,'main','first'),'REMAINING_PRIOR_OVERLAP');
echo "Remaining/schema contract: $n PASS\n";
