<?php
declare(strict_types=1);
// No execution of the cron, no database, no application entrypoint loaded.
function directOk(bool $b,string $label):void{if(!$b)throw new RuntimeException($label);}
$dir=dirname(__DIR__);
$lib=file_get_contents($dir.'/web-prod-phase2-online-cron.php');
$direct=file_get_contents($dir.'/web-prod-phase2-online-apply-cron.php');
directOk(is_string($lib)&&is_string($direct),'files');
token_get_all($direct,TOKEN_PARSE);
$hash=hash('sha256',$lib);
directOk(str_contains($direct,"hash_equals('".$hash."'"),'exact library pin');
directOk(strpos($direct,"PHP_SAPI!=='cli'")<strpos($direct,'require_once $onlineLibrary'),'CLI only before library');
directOk(str_contains($direct,"define('PRISMA_WEB2_ONLINE_LIBRARY',true);")&&str_contains($direct,'require_once $onlineLibrary;'),'shared online functions');
function section(string $s,string $start,string $end):string{
    $i=strpos($s,$start);$j=strpos($s,$end,$i===false?0:$i);
    directOk($i!==false&&$j!==false&&$j>$i,'section');return substr($s,$i,$j-$i);
}
function norm(string $s):string{return preg_replace('/^\s+/m','',trim($s));}
// All preflight checks on the immutable inputs, source/target identities and
// schemas are the same. The direct driver changes authorization only.
directOk(norm(section($lib,'WebProdPhase2Online::ck($refs[237]',"\$oc=__DIR__"))===norm(section($direct,'WebProdPhase2Online::ck($refs[237]',"// The earlier permitted workflow")),'proof gates and config unchanged');
foreach(['WebProdPhase2Recovery::proof($prefix,$diag)','WebProdPhase2Online::preview($pr,$recoveryBinding)','WebProdPhase2Execution::plan($p)','WebProdPhase2Recovery::PREFIX','WebProdPhase2Recovery::DIAGNOSTIC','WebProdPhase2Online::PREVIEW','WebProdPhase2Execution::PLAN'] as $guard)
    directOk(str_contains($direct,$guard),'original proof contract '.$guard);

$left=section($lib,"\$pc=dirname(__DIR__).'/produccio/config.php'","\$binding=MigrationInitialSource::hash(");
$left=str_replace("if(!\$write)MigrationAnalysisDb::prepareRead(\$web,\$schema,true);",'',$left);
$right=section($direct,"\$pc=dirname(__DIR__).'/produccio/config.php'","// Exactly the previous online binding");
directOk(norm($left)===norm($right),'connections and schema unchanged');
$l=section($lib,"// Session-only:","\$stage='REPORT';");
$l=str_replace('WebProdPhase2Online::permit($permit,$backupHash,$binding,time());','',$l);
$l=preg_replace('/\}\s*$/','',trim($l)); // old outer if/else branch
$r=section($direct,"// Session-only:","\$stage='REPORT';");
directOk(norm($l)===norm($r),'same session, locks, DML, checkpoints and reconciliation');
directOk(str_contains($direct,"hash_file('sha256',\$onlineLibrary),\$recoveryBinding")&&str_contains($direct,"\$work=\$old.'/online'")&&str_contains($direct,"\$statePath=\$work.'/state.json'"),'same engine binding and progress');
directOk(str_contains($direct,"'authorization'=>'EXPLICIT_PRIVATE_APPLY_CRON'")&&str_contains($direct,'OPERATOR_BACKUP_NOT_VERIFIED_BY_CRON')&&!str_contains($direct,'WebProdPhase2Online::permit('),'explicit invocation, no fake backup');
directOk(!str_contains($direct,'UPDATE inscripcions')&&!str_contains($direct,'GET_LOCK('),'no new DML or SIF lock acquisition');
// Exercise the actual read helper without invoking any cron.
define('PRISMA_WEB2O_DIRECT_EVIDENCE_LIBRARY',true);
require $dir.'/web-prod-phase2-online-apply-cron.php';
$f=tempnam(sys_get_temp_dir(),'web2-proof-');$e=[];
try{
    $original=['data'=>['ID'=>'125548','proof'=>true],'updated_at'=>'2027-01-01T01:19:01+00:00'];
    $bytes=json_encode($original,JSON_THROW_ON_ERROR);$approved=hash('sha256',$bytes);
    file_put_contents($f,$bytes);
    directOk(WebProdPhase2DirectEvidence::read($f,65536,$approved,'TEST',$e)===$original&&$e['TEST']['match']==='EXACT','exact proof');
    file_put_contents($f,json_encode($original,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));
    directOk(WebProdPhase2DirectEvidence::read($f,65536,$approved,'TEST',$e)===$original&&$e['TEST']['match']==='FORMAT_ONLY','format only');
    $new=$original;$new['updated_at']='2027-01-01T04:50:01+00:00';
    file_put_contents($f,json_encode($new,JSON_THROW_ON_ERROR));
    directOk(WebProdPhase2DirectEvidence::read($f,65536,$approved,'TEST',$e,['updated_at',$original['updated_at']])===$new&&$e['TEST']['match']==='TIMESTAMP_OR_FORMAT_ONLY','receipt timestamp only');
    directOk(file_get_contents($f)===json_encode($new,JSON_THROW_ON_ERROR),'evidence untouched');
    $new['data']['proof']=false;file_put_contents($f,json_encode($new,JSON_THROW_ON_ERROR));
    try{WebProdPhase2DirectEvidence::read($f,65536,$approved,'TEST',$e,['updated_at',$original['updated_at']]);directOk(false,'accepted actual proof change');}
    catch(DomainException $ex){directOk($ex->getMessage()==='WEB2O_PROOF_TEST_HASH'&&$e['TEST']['match']==='CONTENT_MISMATCH','real change rejected');}
    file_put_contents($f,'{');
    try{WebProdPhase2DirectEvidence::read($f,65536,$approved,'TEST',$e);directOk(false,'accepted malformed proof');}
    catch(DomainException $ex){directOk($ex->getMessage()==='WEB2O_PROOF_TEST_JSON','malformed rejected');}
}finally{unlink($f);}
echo "WEB2 ONLINE DIRECT ENTRY CONTRACT PASS\n";
