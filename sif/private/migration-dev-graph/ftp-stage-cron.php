<?php
declare(strict_types=1);
// Materialize only the sealed transport objects in a small FTP directory.
// This entrypoint is outside devGraphCode(): no change to the export binding.
if(PHP_SAPI!=='cli'||$argc!==1||realpath($_SERVER['SCRIPT_FILENAME']??'')!==realpath(__FILE__))exit(1);
$root=null;$lock=null;$cfg=[];$s=null;$name=null;
try{
    require __DIR__.'/bootstrap.php';
    $cfg=devGraphConfig(__DIR__.'/export.local.php','development');
    [$root,$lock]=devGraphLock($private,'migration-dev-graph-ftp-data',$cfg['run']);
    $source=$private.'/migration-dev-graph-export-data/'.$cfg['run'];
    EconomicFinalFiles::dir($source);
    $report=EconomicFinalFiles::json($source.'/report.json',4194304);
    DevHistoricalGraph::need(($report['status']??null)==='FINISHED'&&($report['run']??null)===$cfg['run']&&($report['environment']??null)==='development'
        &&($report['format']??null)===DevHistoricalGraph::FORMAT&&($report['database_writes']??null)===0&&($report['flags_changed']??null)===0
        &&MigrationEconomic::hex($report['manifest_sha256']??null),'FTP_STAGE_EXPORT_NOT_FINISHED');
    $hash=$report['manifest_sha256'];$name=$hash;
    DevHistoricalGraph::need(is_file($source.'/'.$hash),'FTP_STAGE_SOURCE_MANIFEST_MISSING');
    $m=EconomicFinalFiles::json($source.'/'.$hash,67108864,$hash);
    DevHistoricalGraph::need(($m['format']??null)===DevHistoricalGraph::FORMAT&&($m['environment']??null)==='development'
        &&($m['run']??null)===$cfg['run']&&($m['stable_two_passes']??null)===true&&($m['database_writes']??null)===0&&($m['flags_changed']??null)===0
        &&($m['transport']??null)===DevHistoricalGraphTransport::FORMAT&&is_array($m['components']??null)&&array_is_list($m['components'])
        &&count($m['components'])===($report['components']??null),'FTP_STAGE_MANIFEST');
    $files=[];$seen=[];
    foreach($m['components'] as $x){
        $sha=$x['sha']??null;$gz=$x['bundle']??null;
        DevHistoricalGraph::need(MigrationEconomic::hex($sha)&&!isset($seen[$sha])&&array_key_exists('bundle',$x)&&($gz===null||MigrationEconomic::hex($gz)),'FTP_STAGE_COMPONENT');
        $seen[$sha]=true;
        if($gz===null)$files[$sha]=['sha'=>$sha,'limit'=>DevHistoricalGraphTransport::MAX_COMPONENT];
        else $files[$gz.'.gz']=['sha'=>$gz,'limit'=>DevHistoricalGraphTransport::MAX_COMPRESSED];
    }
    $components=count($m['components']);unset($m,$seen);
    ksort($files,SORT_STRING);
    DevHistoricalGraph::need(!isset($files[$hash]),'FTP_STAGE_MANIFEST_COLLISION');
    $files[$hash]=['sha'=>$hash,'limit'=>67108864]; // manifest copied LAST
    $names=array_keys($files);$count=count($names);
    $binding=DevHistoricalGraph::hash([$cfg['run'],$hash,$names]);
    $dest=$root.'/files';EconomicFinalFiles::dir($dest,true);
    $state=$root.'/state.json';
    $s=is_file($state)?EconomicFinalFiles::json($state,65536):['binding'=>$binding,'cursor'=>0];
    DevHistoricalGraph::need(($s['binding']??null)===$binding&&is_int($s['cursor']??null)&&$s['cursor']>=0&&$s['cursor']<=$count,'FTP_STAGE_STATE');
    $deadline=microtime(true)+$cfg['budget_seconds'];
    while($s['cursor']<$count&&microtime(true)<$deadline){
        $name=$names[$s['cursor']];$f=$files[$name];$path=$dest.'/'.$name;
        DevHistoricalGraph::need(is_file($source.'/'.$name),'FTP_STAGE_SOURCE_OBJECT_MISSING');
        $body=EconomicFinalFiles::bytes($source.'/'.$name,$f['limit'],$f['sha']);
        if(file_exists($path)||is_link($path))EconomicFinalFiles::bytes($path,$f['limit'],$f['sha']);
        else{
            $tmp=tempnam($dest,'stage-');DevHistoricalGraph::need(is_string($tmp),'FTP_STAGE_DEST_WRITE');
            try{
                DevHistoricalGraph::need(chmod($tmp,0600)&&file_put_contents($tmp,$body,LOCK_EX)===strlen($body),'FTP_STAGE_DEST_WRITE');
                DevHistoricalGraph::need(hash_file('sha256',$tmp)===$f['sha']&&rename($tmp,$path),'FTP_STAGE_DEST_HASH');
            }finally{if(is_file($tmp))unlink($tmp);}
        }
        unset($body);$s['cursor']++;
    }
    MigrationLiveAnalysis::atomic($state,$s);
    EconomicFinalFiles::report($root,['format'=>'PRISMA_GRAPH_FTP_STAGE_V1','environment'=>'development','run'=>$cfg['run'],
        'status'=>$s['cursor']===$count?'FINISHED':'IN_PROGRESS','processed'=>$s['cursor'],'total'=>$count,'components'=>$components,
        'manifest_sha256'=>$hash,'folder'=>'migration-dev-graph-ftp-data/'.$cfg['run'].'/files/','database_writes'=>0,'flags_changed'=>0,'updated_utc'=>gmdate('c')]);
    exit(0);
}catch(Throwable $e){
    $code=function_exists('devGraphError')?devGraphError($e):'FTP_STAGE_BOOT';
    if($root&&$lock)try{EconomicFinalFiles::report($root,['format'=>'PRISMA_GRAPH_FTP_STAGE_V1','environment'=>'development','run'=>$cfg['run'],'status'=>'ERROR','code'=>$code,
        'processed'=>$s['cursor']??0,'object'=>$name,'database_writes'=>0,'flags_changed'=>0,'updated_utc'=>gmdate('c')]);}catch(Throwable){}
    fwrite(STDERR,$code.PHP_EOL);exit(1);
}finally{if(is_resource($lock))fclose($lock);}
