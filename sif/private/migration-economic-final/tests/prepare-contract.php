<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(1);
define('PRISMA_MIGRATION_ANALYSIS',true);
define('PRISMA_BATCH_PRIVATE',true);
$private=dirname(__DIR__,2);
require_once $private.'/migration/lots/analysis-core.php';
require_once $private.'/migration/lots/document-plan.php';
require_once $private.'/migration-coverage/coverage.php';
require_once $private.'/migration-economics/economic.php';
foreach(['batch','private-files','prepare'] as $f)require_once dirname(__DIR__).'/'.$f.'.php';
$n=0;
function prepOk(bool $condition,string $why):void{global $n;if(!$condition)throw new RuntimeException($why);++$n;}
function prepReject(callable $fn,string $code):void{try{$fn();}catch(DomainException $e){prepOk($e->getMessage()===$code,$code);return;}throw new RuntimeException('Expected '.$code);}
$rank=fn($state,$expected,$paid)=>EconomicFinalPreparation::rank([['state'=>$state,'A_PAGAR'=>$expected,'PAGAMENT'=>$paid]]);
foreach(['C','X','D'] as $state)prepOk($rank($state,'100.00','0.00')===2,'historic');
foreach(['0','1','M'] as $state){prepOk($rank($state,'100.00','0.00')===0,'active pending');prepOk($rank($state,'100.00','100.00')===1,'active paid');}
prepOk($rank('M',null,'0.00')===0,'unknown active amount');
$dir=sys_get_temp_dir().'/econ-prep-'.bin2hex(random_bytes(6));mkdir($dir,0700);umask(0077);
try{
    $save=fn($v)=>EconomicFinalFiles::save($dir,$v);
    $input=['format'=>EconomicFinalPreparation::INPUT,'environment'=>'production','reviewed_proofs'=>[],'redsys_exports'=>[]];
    prepOk(EconomicFinalPreparation::intake($dir,'')===[],'empty intake');
    prepOk(EconomicFinalPreparation::intake($dir,$save($input))===[],'empty list');
    $raw='TEST ONLY';$original=hash('sha256',$raw);file_put_contents($dir.'/'.$original,$raw);chmod($dir.'/'.$original,0600);
    $export=['format'=>EconomicFinalPreparation::EXPORT,'environment'=>'production','reviewed'=>false,'reviewer'=>'test','reviewed_at'=>'2027-01-01 00:00:00','original_artifact'=>$original,'receipts'=>[['ref'=>'000000000001','date'=>'2025-01-01 00:00:00','amount'=>'10.00']]];
    $input['redsys_exports']=[$save($export)];
    prepReject(fn()=>EconomicFinalPreparation::intake($dir,$save($input)),'PREPARE_EXPORT');
    $export['reviewed']=true;$eh=$save($export);$input['redsys_exports']=[$eh];
    prepOk(EconomicFinalPreparation::intake($dir,$save($input))===[['export'=>$eh,'row'=>0]],'reviewed envelope');
    $plans=[str_repeat('a',64)];$snapshot=str_repeat('b',64);$m=str_repeat('c',64);
    $row=fn($i,$rank=0,$role='factures',$kind='CHARGE',$docs=[],$single=false,$alias=null)=>['proof'=>hash('sha256','proof'.$i),'key'=>'key'.$i,'alias'=>$alias,'role'=>$role,'kind'=>$kind,'rank'=>$rank,'idpags'=>[$i],'documents'=>$docs,'single'=>$single];
    $rows=[];for($i=1;$i<=51;$i++)$rows[]=$row($i);
    $rows[]=$row(52,1,'web','PRICE');$rows[]=$row(53,2,'factures','BEFORE_PAYMENT',['INVOICE:53'],true);
    $rows[]=$row(54,0,'factures','CHARGE',['INVOICE:54']);
    $rows[]=$row(55,0,'factures','CHARGE',[],false,'abc');
    $rows[]=$row(56,0,'factures','REFUND',[],false,'abc');
    $rows[]=$row(57);$rows[]=$row(58);$rows[count($rows)-1]['key']='key57';
    [$lots,$holds]=EconomicFinalPreparation::seal($rows,['INVOICE:53'=>$m],$plans,$snapshot,$save);
    prepOk(array_column($lots,'proofs')===[50,1,1,1],'bounded and grouped');
    prepOk(array_column($lots,'priority')===[0,0,1,2],'priority order');
    prepOk(count($holds)===5,'missing documents and conflicting proofs');
    prepOk(EconomicFinalPreparation::seal(array_reverse($rows),['INVOICE:53'=>$m],$plans,$snapshot,$save)[0]===$lots,'deterministic');
    foreach($lots as $lot){$b=EconomicFinalBatch::layout(EconomicFinalFiles::json($dir.'/'.$lot['batch'],65536,$lot['batch']));prepOk($lot['run']==='econ-batch-'.$lot['batch']&&count($b['reviewed_proofs'])===$lot['proofs'],'sealed format');}
    $t=require $private.'/migration-master/tasks.php';
    prepOk($t['economic-prepare']['write']===false&&$t['economic-prepare']['done']===['FINISHED','REVIEW_REQUIRED'],'master registration');
    echo "economic preparation $n assertions PASS\n";
}finally{foreach(scandir($dir) as $f)if($f!=='.'&&$f!=='..')unlink($dir.'/'.$f);rmdir($dir);}
