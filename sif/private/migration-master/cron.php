<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'||$argc!==1||realpath($_SERVER['SCRIPT_FILENAME']??'')!==realpath(__FILE__))exit(1);
define('PRISMA_BATCH_PRIVATE',true);umask(0077);ini_set('display_errors','0');
$private=dirname(__DIR__);
require_once $private.'/migration/lots/bootstrap.php';
require_once __DIR__.'/workflow.php';
try{
    $c=lotConfig();
    if(($c['form_readonly']??false)===true){echo "MASTER_READ_ONLY\n";exit;}
    $l=MigrationMasterWorkflow::lock($private);
    try{
        $s=MigrationMasterWorkflow::state($private);
        if(MigrationMasterWorkflow::blocked($s)){
            if($s['job']['status']==='QUEUED'){
                $ll=MigrationMasterWorkflow::lotLock($private,$c);
                try{
                    try{MigrationMasterWorkflow::lotIdle($private,$c);}
                    catch(DomainException $e){MigrationMasterWorkflow::finish($private,$s,'PAUSED',$e->getMessage());echo "MASTER_LOT_BLOCKED\n";exit(1);}
                    if(!MigrationMasterWorkflow::launchAvailable())MigrationMasterWorkflow::finish($private,$s,'PAUSED','MASTER_PROCESS_UNAVAILABLE');
                    else MigrationMasterWorkflow::tick($private,$c,$s,[MigrationMasterWorkflow::class,'launch'],time());
                }
                finally{fclose($ll);}
                // Optional, separate telemetry; only after the native tick and
                // outside the lot lock. Failure never changes the queue.
                try{
                    if(is_file(__DIR__.'/progress.php')){
                        require_once __DIR__.'/progress.php';
                        MigrationMasterProgress::supervise(__DIR__.'/progress-cron.php');
                    }
                }catch(Throwable){}
            }
        }else{
            // Exact existing authorization, no change of run or state.
            lotEngine($c);lotControl($c,'cron');
        }
    }finally{fclose($l);}
    echo "MASTER_OK\n";
}catch(Throwable $e){echo "MASTER_STOP\n";exit(1);}

