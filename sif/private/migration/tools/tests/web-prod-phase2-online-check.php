<?php
declare(strict_types=1);
// Static check of the actual dedicated driver's boundaries and its fixed
// libraries. No cron launch, database or credentials.
$dir=dirname(__DIR__);
$c=file_get_contents($dir.'/web-prod-phase2-online-check-cron.php');
$o=file_get_contents($dir.'/web-prod-phase2-online-cron.php');
$d=file_get_contents($dir.'/web-prod-phase2-online-apply-cron.php');
$n=0;function ck(bool $b,string $label):void{global $n;if(!$b)throw new RuntimeException($label);$n++;echo "PASS $label\n";}
token_get_all($c,TOKEN_PARSE);
ck(str_contains($c,hash('sha256',$o))&&str_contains($c,hash('sha256',$d)),'both library hashes pinned');
ck(strpos($c,"PHP_SAPI!=='cli'")<strpos($c,'require_once $onlineLibrary'),'CLI only');
foreach(['PRISMA_WEB2_ONLINE_LIBRARY','PRISMA_WEB2O_DIRECT_EVIDENCE_LIBRARY'] as $guard)
    ck(str_contains($c,"define('".$guard."',true);"),'no executable library body '.$guard);
ck(str_contains($c,"'WEB2O_MODE_CHECK_ONLY'")&&!str_contains($c,"'mode'=>'apply'"),'mode cannot become apply');
ck(str_contains($c,'MigrationAnalysisDb::prepareSource($src')&&str_contains($c,'MigrationAnalysisDb::prepareRead($web,$schema,true)'),'both connections read only');
foreach(['WebProdPhase2Online::slice(','WebProdPhase2Online::advance(','START TRANSACTION READ WRITE','->commit(','UPDATE inscripcions','FiscalRuntimeFlags::','atomic($statePath','atomic($rp','GET_LOCK('] as $forbid)
    ck(!str_contains($c,$forbid),'no '.$forbid);
foreach(['WebProdPhase2Recovery::proof($prefix,$diag)','WebProdPhase2Execution::plan($p)','WebProdPhase2Online::preview($pr,$recoveryBinding)','WebProdPhase2Online::state($s,$binding)','hash_file(\'sha256\',$onlineLibrary),$recoveryBinding','WEB2O_OTHER_APPLY_ARMED','WEB2O_ORIGINAL_BINDING','WEB2_BATCH_FILE'] as $guard)
    ck(str_contains($c,$guard),'preserved '.$guard);
ck(substr_count($c,'WebProdPhase2DirectEvidence::read(')===4,'each approved proof individually observed');
ck(str_contains($c,"['updated_at','2027-01-01T01:19:01+00:00'],true"),'exact diagnostic normalization policy');
ck(str_contains($c,"'proof_compatibility'=>\$exact?'EXACT':'DIRECT_ONLY'"),'normalized check explicitly distinguishes direct route');
ck(str_contains($c,"if(\$exact&&\$backupHash!==null&&\$status==='READY_NO_WRITES')"),'no legacy permit template for nonexact proofs');
ck(str_contains($c,"'database_writes'=>0")&&str_contains($c,"'go'=>'NO_GO'"),'read result not authorization');
ck(substr_count($c,'MigrationLiveAnalysis::atomic(')===2&&substr_count($c,"MigrationLiveAnalysis::atomic(\$work.'/report.json'")===2,'writes only private report');
echo "$n WEB2 ONLINE CHECK CONTRACT PASS\n";
