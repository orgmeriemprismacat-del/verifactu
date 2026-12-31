<?php
declare(strict_types=1);
// CLI: planning only. No PROD connection, no DML or apply. Existing PAY-DEV
// credentials; private artifacts, independent from other migration crons.
if(PHP_SAPI!=='cli'||$argc!==1)exit(1);
define('PRISMA_MIGRATION_ANALYSIS',true);
// Same internal CLI include contract as dev-completion-cron and analysis-cron.
// connection-check.php otherwise exits before any PDO connection is opened.
// This is NOT a fiscal, business or apply flag.
define('PRISMA_BATCH_PRIVATE',true);
ini_set('display_errors','0');umask(0077);
$base=dirname(__DIR__,2).'/migration-data/sif-dev-transfer';
$lock=null;$active=false;$done=false;$run=null;$stage='BOOT';$state=null;$started=microtime(true);
$reserve=str_repeat(' ',65536);
$heartbeat=static function(string $status,?string $code=null,array $details=[])use($base,&$run,&$stage,&$state,$started):void{
    $data=['format'=>'SIF_DEV_TRANSFER_STATUS_V1','status'=>$status,'run'=>$run,'stage'=>$stage,
        'updated'=>gmdate('c'),'go'=>'NO_GO','code'=>$code,'table'=>$state['table']??null,'cursor'=>$state['cursor']??null,
        'counts'=>$state['counts']??[],'pages'=>count($state['pages']??[]),
        'elapsed_seconds'=>round(microtime(true)-$started,2)]+$details;
    // Publish before loading business dependencies as well as after each page.
    $path=$base.'/status.json';$tmp=$path.'.tmp.'.bin2hex(random_bytes(6));
    if(is_link($path))throw new RuntimeException('PATH');
    try{if(file_put_contents($tmp,json_encode($data,JSON_THROW_ON_ERROR),LOCK_EX)===false||!chmod($tmp,0600)||!rename($tmp,$path))throw new RuntimeException('STATUS_WRITE');}
    finally{if(is_file($tmp))unlink($tmp);}
};
register_shutdown_function(static function()use(&$active,&$done,&$reserve,&$stage,$heartbeat):void{
    if(!$active||$done)return;
    $reserve=null;$last=error_get_last();$code='UNEXPECTED_EARLY_EXIT';$details=[];
    if(is_array($last)&&in_array($last['type'],[E_ERROR,E_PARSE,E_CORE_ERROR,E_COMPILE_ERROR,E_USER_ERROR],true)){
        $code='PHP_FATAL_OR_TIMEOUT';$details=['file'=>basename((string)$last['file']),'line'=>(int)$last['line']];
    }
    // exit/die in a dependency bypasses catch/finally. Never leave a stale
    // RUNNING status after that path. No raw exception or database contents.
    try{$heartbeat('ERROR',$code,$details);}catch(Throwable){}
    error_log('MIGRATION_SIF_DEV_TRANSFER '.$code.' '.$stage);
});
try{
    $parent=dirname($base);
    foreach([$parent,$base] as $path){
        if(is_link($path)||(!is_dir($path)&&!mkdir($path,0700))||realpath($path)!==$path||(fileperms($path)&0077)!==0)throw new RuntimeException('PATH');
    }
    if(is_link($base.'/lock'))throw new RuntimeException('PATH');
    $lock=fopen($base.'/lock','c');if(!is_resource($lock))throw new RuntimeException('LOCK');
    if(!flock($lock,LOCK_EX|LOCK_NB)){echo "SIF_DEV_TRANSFER_BUSY\n";exit;}
    $active=true;$heartbeat('RUNNING');
    require_once __DIR__.'/sif-dev-transfer.php';
    $stage='CONFIG';$heartbeat('RUNNING');
    $pay=dirname(__DIR__,3);
    require_once $pay.'/config/load-runtime-secrets.php';
    SifDevTransfer::check(getenv('SIF_ENV')==='development','TRANSFER_DEV_ONLY');
    $config=__DIR__.'/analysis.local.php';MigrationLiveAnalysis::sourceConfigPrivate($config);
    $c=require $config;MigrationLiveAnalysis::validate($c);
    $limit=$c['sif_transfer_batch_rows']??SifDevTransfer::PAGE;SifDevTransfer::check(is_int($limit)&&$limit>=1&&$limit<=1000,'TRANSFER_BATCH_SIZE');
    $run=$c['sif_transfer_run']??$c['run'];SifDevTransfer::check(MigrationLiveAnalysis::validRun($run),'TRANSFER_RUN');
    SifDevTransfer::check(in_array(MigrationLiveAnalysis::sourceMode($c),['direct','direct-existing-account'],true),'TRANSFER_SOURCE_MODE');
    $dir=$base.'/'.$run;MigrationPreparation::privateDir($dir);
    $stage='READ_ONLY_CONNECTIONS';$heartbeat('RUNNING');
    // Reuse the already hardened read-only DEV + GESTIO connector.
    [$db,$pins]=MigrationAnalysisDb::open($c);
    SifDevTransfer::check(isset($db['sif_dev'],$db['gestio'],$db['web_dev']),'TRANSFER_CONNECTIONS');
    $dev=$db['sif_dev'];$gest=$db['gestio'];$web=$db['web_dev'];
    $stage='SESSION_UTC';$heartbeat('RUNNING');
    foreach([$dev,$gest,$web] as $d){
        SifDevTransfer::check($d->exec("SET SESSION time_zone='+00:00'")!==false&&$d->query('SELECT @@session.time_zone')->fetchColumn()==='+00:00','TRANSFER_CLOCK');
        if(!$d->inTransaction())SifDevTransfer::check($d->exec('START TRANSACTION READ ONLY')!==false&&$d->inTransaction(),'TRANSFER_READ_ONLY');
    }
    $stage='SOURCE_PIN';$heartbeat('RUNNING');
    $sourceServer=$gest->query('SELECT @@server_uuid')->fetchColumn();
    SifDevTransfer::check(SifDevTransfer::uuid($sourceServer),'TRANSFER_SOURCE_SERVER');
    $map=MigrationLiveAnalysis::map();$memberColumns=$map['inscripcions']['cols'];
    $binding=SifDevTransfer::hash([$pins['gestio'],$pins['sif_dev'],$pins['web_dev'],$sourceServer,$memberColumns,SifDevTransfer::FORMAT,MigrationDocumentPlan::RECORD_POLICY]);
    $statePath=$dir.'/state.json';
    $stage='INVENTORY';$heartbeat('RUNNING');
    $inventory=[];foreach(SifDevTransfer::read($dev,"SELECT TABLE_NAME,ENGINE,TABLE_ROWS FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_TYPE='BASE TABLE' ORDER BY TABLE_NAME") as $row){
        $t=$row['TABLE_NAME'];$inventory[$t]=['engine'=>$row['ENGINE'],'estimated_rows'=>$row['TABLE_ROWS']===null?null:(int)$row['TABLE_ROWS'],
            'policy'=>in_array($t,SifDevTransfer::PHASES,true)?'SCAN':(in_array($t,['factura_linia','fact_rels','factura_documents','factura_rectificacio','historical_invoice_legacy_coverage','payment_allocation','enrollment_fund_movement_provenance','invoice_before_payment_coverage'],true)?'CANONICAL_PARENT_ONLY':'NO_AUTOMATIC_TRANSFER')];
    }
    $stage='LOAD_STATE';$heartbeat('RUNNING');
    $state=is_file($statePath)?MigrationPreparation::read($statePath):[
        'format'=>SifDevTransfer::FORMAT,'run'=>$run,'binding'=>$binding,'source_server'=>$sourceServer,
        'table'=>0,'cursor'=>0,'pages'=>[],'counts'=>[],'inventory'=>$inventory,'status'=>'SCAN','started'=>gmdate('c')
    ];
    SifDevTransfer::check($state['format']===SifDevTransfer::FORMAT&&$state['run']===$run&&$state['binding']===$binding&&in_array($state['status'],['SCAN','SEAL','FINISHED'],true)&&is_int($state['table'])&&$state['table']>=0&&$state['table']<=count(SifDevTransfer::PHASES)&&is_int($state['cursor'])&&$state['cursor']>=0,'TRANSFER_RESUME_PIN');
    MigrationLiveAnalysis::atomic($statePath,$state);
    while($state['status']==='SCAN'){
        $stage='SCAN';$heartbeat('RUNNING');
        $t=SifDevTransfer::PHASES[$state['table']]??null;
        if($t===null){$state['status']='SEAL';$state['seal_index']=0;MigrationLiveAnalysis::atomic($statePath,$state);break;}
        $page=SifDevTransfer::read($dev,'SELECT * FROM '.ident($t).' WHERE ID>? ORDER BY ID LIMIT '.$limit,[$state['cursor']]);
        if(!$page){$state['table']++;$state['cursor']=0;MigrationLiveAnalysis::atomic($statePath,$state);continue;}
        if($t==='factura')$entries=SifDevTransfer::stepInvoices($dev,$gest,$web,$page,$memberColumns,$pay.'/private/documents',true);
        elseif($t==='payment_transaction')$entries=SifDevTransfer::stepPayments($dev,$gest,$page,$memberColumns);
        elseif($t==='enrollment_fund_movement')$entries=SifDevTransfer::stepFunds($dev,$gest,$page,$memberColumns);
        else $entries=array_map(static fn($r)=>['key'=>'DEV_CREDIT:'.$r['ID'],'status'=>'CREDIT_DEPENDENCY_REVIEW'], $page);
        $after=SifDevTransfer::id($page[count($page)-1]['ID']);SifDevTransfer::check($after>$state['cursor']&&count($entries)>=count($page)&&count($entries)<=2*count($page),'TRANSFER_CURSOR');
        $name=sprintf('page-%07d.json',count($state['pages']));
        $payload=['format'=>SifDevTransfer::FORMAT,'table'=>$t,'from'=>$state['cursor'],'after'=>$after,'entries'=>$entries];
        MigrationLiveAnalysis::atomic($dir.'/'.$name,$payload);
        $idx='index-'.substr($name,5);$compact=[];
        foreach($entries as $e)if($e['status']==='CANDIDATE_REVIEW')$compact[]=['key'=>$e['key'],'dev_digest'=>$e['dev_digest'],'source_digest'=>$e['source_digest']];
        MigrationLiveAnalysis::atomic($dir.'/'.$idx,$compact);
        $state['pages'][]=['file'=>$name,'sha256'=>hash_file('sha256',$dir.'/'.$name),'index'=>$idx,'index_sha256'=>hash_file('sha256',$dir.'/'.$idx),'n'=>count($entries)];
        $state['cursor']=$after;
        foreach($entries as $e){$k=$e['status'];$state['counts'][$t][$k]=($state['counts'][$t][$k]??0)+1;}
        MigrationLiveAnalysis::atomic($statePath,$state);
        $heartbeat('RUNNING');
        if(microtime(true)-$started>=$c['budget_seconds'])break;
    }
    if($state['status']==='SEAL'){
        $stage='SEAL';$heartbeat('RUNNING');
        $i=$state['seal_index'];$end=min(count($state['pages']),$i+100);
        for(;$i<$end;$i++){
            $p=$state['pages'][$i];SifDevTransfer::check(preg_match('/^page-[0-9]{7}\.json$/D',$p['file'])===1&&preg_match('/^index-[0-9]{7}\.json$/D',$p['index'])===1,'TRANSFER_PAGE');MigrationPreparation::read($dir.'/'.$p['file'],33554432,$p['sha256']);MigrationPreparation::read($dir.'/'.$p['index'],2097152,$p['index_sha256']);
            if(microtime(true)-$started>=$c['budget_seconds']){$i++;break;}
        }
        $state['seal_index']=$i;
        if($i===count($state['pages'])){
            $manifest=['format'=>SifDevTransfer::FORMAT,'run'=>$run,'binding'=>$binding,'source_server'=>$sourceServer,
                'record_policy'=>MigrationDocumentPlan::RECORD_POLICY,'pages'=>$state['pages'],'counts'=>$state['counts'],'inventory'=>$state['inventory'],'approved'=>false,'source_frozen'=>false];
            $hash=SifDevTransfer::hash($manifest);
            MigrationLiveAnalysis::atomic($dir.'/manifest.json',$manifest+['manifest'=>$hash]);
            $state['status']='FINISHED';$state['manifest']=$hash;
        }
        MigrationLiveAnalysis::atomic($statePath,$state);
    }
    $stage=$state['status'];$heartbeat($state['status']==='FINISHED'?'FINISHED':'IN_PROGRESS');
    MigrationLiveAnalysis::atomic($base.'/report.json',[
        'format'=>SifDevTransfer::FORMAT,'status'=>$state['status']==='FINISHED'?'FINISHED':'IN_PROGRESS','run'=>$run,'updated'=>gmdate('c'),
        'counts'=>$state['counts'],'inventory'=>$state['inventory'],'pages'=>count($state['pages']),'manifest'=>$state['manifest']??null,
        'source_frozen'=>false,'approved'=>0,'go'=>'NO_GO','production_writes'=>0
    ]);
    $done=true;echo 'SIF_DEV_TRANSFER_'.$state['status']."\n";
}catch(Throwable $e){
    $reason=class_exists('SifDevTransfer',false)?SifDevTransfer::reason($e):'TRANSFER_BOOT_ERROR';
    // Fixed code and source basename/line are safe for the private aggregate.
    if($active)try{$heartbeat('ERROR',$reason,['file'=>basename($e->getFile()),'line'=>$e->getLine()]);}catch(Throwable){}
    $done=true;error_log('MIGRATION_SIF_DEV_TRANSFER '.$reason.' '.$stage);echo 'SIF_DEV_TRANSFER_ERROR '.$reason."\n";exit(1);
}finally{if(is_resource($lock)){flock($lock,LOCK_UN);fclose($lock);}}
