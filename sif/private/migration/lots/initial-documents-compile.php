<?php
declare(strict_types=1);
// No arguments; no DB connections, DML, approvals, or fiscal service calls.
// Packages explicit reviewed original-document decisions into bounded PROD
// manifests, linked to the source-only GESTIO census. Can run on PAY-DEV.
if(PHP_SAPI!=='cli'||$argc!==1)exit(1);
define('PRISMA_MIGRATION_ANALYSIS',true);
ini_set('display_errors','0');umask(0077);
require_once __DIR__.'/preparation.php';
require_once __DIR__.'/initial-source.php';
require_once __DIR__.'/document-plan.php';
$lock=null;$active=false;$dir=null;
try{
    $pay=dirname(__DIR__,3);require_once $pay.'/config/load-runtime-secrets.php';
    MigrationInitialSource::check(getenv('SIF_ENV')==='development','INITIAL_DEV_ONLY');
    $cfg=__DIR__.'/analysis.local.php';MigrationLiveAnalysis::sourceConfigPrivate($cfg);$c=require $cfg;MigrationLiveAnalysis::validate($c);
    $base=dirname(__DIR__,2).'/migration-data/initial-source';$run=$c['initial_run']??$c['run'];
    MigrationInitialSource::check(MigrationLiveAnalysis::validRun($run),'INITIAL_RUN');
    $dir=$base.'/'.$run;MigrationInitialSource::check(is_dir($dir)&&realpath($dir)===$dir&&!is_link($dir)&&(fileperms($dir)&0077)===0,'PATH');
    MigrationInitialSource::check(!is_link($dir.'/compile.lock'),'PATH');$lock=fopen($dir.'/compile.lock','c');
    MigrationInitialSource::check(is_resource($lock),'PATH');if(!flock($lock,LOCK_EX|LOCK_NB)){echo "INITIAL_DOCUMENTS_BUSY\n";exit;}
    $active=true;
    MigrationLiveAnalysis::atomic($dir.'/compile-status.json',['status'=>'IN_PROGRESS','go'=>'NO_GO']);
    $s=MigrationPreparation::read($dir.'/state.json',33554432);
    MigrationInitialSource::check(($s['format']??null)===MigrationInitialSource::FORMAT&&$s['finished']===true&&$s['source']==='gestio','INITIAL_SOURCE_PENDING');
    // Both files are supplied privately by the document reviewer. No default
    // proof, approval, country, issuer, tax treatment or payment is inferred.
    $infoPath=$dir.'/review-info.json';$linePath=$dir.'/reviewed.jsonl';
    if(!file_exists($infoPath)&&!is_link($infoPath)&&!file_exists($linePath)&&!is_link($linePath)
        &&MigrationInitialSource::hex($c['document_snapshot']??null)){
        // Operator requested the DEV record route. An empty GESTIO index
        // selects no documents or economic events; it is not a review.
        $compiled=$dir.'/compiled';MigrationPreparation::privateDir($compiled);
        if(is_file($compiled.'/index.json')){
            $existing=MigrationPreparation::read($compiled.'/index.json');
            MigrationInitialSource::check(($existing['manifests']??null)===[],'INITIAL_REVIEW_REQUIRED');
        }
        $empty=['format'=>MigrationDocumentPlan::RECORD_POLICY,'snapshot'=>$c['document_snapshot'],'source_server'=>$s['server'],
            'source_run'=>$run,'selection'=>'NO_DIRECT_GESTIO_DECISIONS','apply_authorized'=>false];
        MigrationLiveAnalysis::atomic($compiled.'/empty-selection.json',$empty);
        MigrationLiveAnalysis::atomic($compiled.'/index.json',['status'=>'COMPILED_REQUIRES_PROD_PREFLIGHT','go'=>'NO_GO',
            'snapshot'=>$c['document_snapshot'],'source_server'=>$s['server'],'review_sha256'=>hash_file('sha256',$compiled.'/empty-selection.json'),
            'manifests'=>[],'counts'=>['INVOICE'=>0,'BRIDGE'=>0,'PRICE'=>0,'EVENT'=>0],
            'source_invoices'=>$s['invoice_count'],'invoice_decisions_not_supplied'=>$s['invoice_count'],'bridge_decisions_not_supplied'=>$s['invoice_count']]);
        MigrationLiveAnalysis::atomic($dir.'/compile-status.json',['status'=>'FINISHED','go'=>'NO_GO','index_sha256'=>hash_file('sha256',$compiled.'/index.json')]);
        echo "INITIAL_DOCUMENTS_EMPTY_SELECTION\n";exit;
    }
    MigrationLiveAnalysis::sourceConfigPrivate($infoPath);MigrationLiveAnalysis::sourceConfigPrivate($linePath);
    $info=MigrationPreparation::read($infoPath,16384);
    MigrationInitialSource::check(($info['source']??null)==='gestio'&&($info['environment']??null)==='production'
        &&($info['reviewed']??null)===true&&MigrationInitialSource::hex($info['snapshot']??null)
        &&MigrationInitialSource::hex($info['review_sha256']??null)&&hash_equals($info['review_sha256'],hash_file('sha256',$linePath)),'INITIAL_REVIEW_REQUIRED');
    $source=[];
    foreach($s['invoice_pages'] as $page){
        $part=MigrationPreparation::read($dir.'/invoice-'.$page['hash'].'.json',2097152);
        MigrationInitialSource::check(MigrationInitialSource::hash($part)===$page['hash']&&$part['source']==='gestio'
            &&$part['format']==='GESTIO_INVOICE_REVIEW_V1'&&count($part['entries'])===$page['n'],'INITIAL_INVOICE_INDEX');
        foreach($part['entries'] as $e){
            MigrationInitialSource::check($e['invoice']>0&&!isset($source[$e['invoice']])&&MigrationInitialSource::hex($e['source_digest']),'INITIAL_INVOICE_INDEX');
            $source[$e['invoice']]=$e['source_digest'];
        }
    }
    MigrationInitialSource::check(count($source)===$s['invoice_count'],'INITIAL_INVOICE_INDEX');
    $compiled=$dir.'/compiled';MigrationPreparation::privateDir($compiled);
    $fh=fopen($linePath,'rb');MigrationInitialSource::check(is_resource($fh),'INITIAL_REVIEW_REQUIRED');
    $entries=[];$hashes=[];$seen=[];$last=0;$counts=['INVOICE'=>0,'BRIDGE'=>0,'PRICE'=>0,'EVENT'=>0];
    $flush=static function()use(&$entries,&$hashes,$compiled,$info,$s):void{
        if(!$entries)return;
        $m=['format'=>'GESTIO_INITIAL_DOCUMENTS_V1','source'=>'gestio','source_server'=>$s['server'],'environment'=>'production','snapshot'=>$info['snapshot'],
            'approved'=>true,'review_sha256'=>$info['review_sha256'],'entries'=>$entries];
        $hash=hash('sha256',json_encode($m,JSON_THROW_ON_ERROR));MigrationLiveAnalysis::atomic($compiled.'/'.$hash,$m);$hashes[]=$hash;$entries=[];
    };
    try{
        while(($line=fgets($fh,1048576))!==false){
            MigrationInitialSource::check(str_ends_with($line,"\n"),'INITIAL_REVIEW_LINE');
            $e=json_decode($line,true,64,JSON_THROW_ON_ERROR);$k=$e['kind']??null;$d=$e['decision']??null;
            MigrationInitialSource::check(isset($counts[$k])&&is_array($d)&&($d['approved']??null)===true
                &&MigrationInitialSource::hex($d['proof']??null)&&!isset($e['source'])&&!isset($e['payload']),'INITIAL_REVIEW_ENTRY');
            $stage=match($k){'INVOICE'=>($d['type']??null)==='F1'?0:1,'BRIDGE'=>2,'PRICE'=>3,'EVENT'=>4};
            MigrationInitialSource::check($stage>=$last,'INITIAL_DOCUMENT_ORDER');$last=$stage;
            if(in_array($k,['INVOICE','BRIDGE'],true)){
                $id=$e['invoice']??null;
                MigrationInitialSource::check(is_int($id)&&isset($source[$id])&&(!isset($e['source_digest'])||$e['source_digest']===$source[$id]),'INITIAL_REVIEW_SOURCE');
                $e['source_digest']=$source[$id];
                if($k==='INVOICE'){
                    $family=$d['family_members']??null;$students=$d['students']??null;
                    MigrationInitialSource::check(is_array($family)&&array_is_list($family)&&is_array($students)&&array_is_list($students)
                        &&!array_filter([...$family,...$students],fn($v)=>!is_int($v)||$v<1)
                        &&count($family)===count(array_unique($family))&&count($students)===count(array_unique($students))
                        &&!array_diff($students,$family),'INITIAL_REVIEW_FAMILY');
                }
            }else{
                $id=$d['idpag']??$d['ref']??null;
                $members=$e['member_digests']??null;
                MigrationInitialSource::check(is_array($members)&&!array_filter($members,fn($v)=>!MigrationInitialSource::hex($v)),'INITIAL_REVIEW_MEMBER_DIGESTS');
            }
            MigrationInitialSource::check(is_int($id)||is_string($id),'INITIAL_REVIEW_KEY');
            $key=MigrationDocumentPlan::key($e);MigrationInitialSource::check(!isset($seen[$key]),'INITIAL_DOCUMENT_DUPLICATE');$seen[$key]=true;
            $entries[]=$e;$counts[$k]++;
            if(count($entries)===100)$flush();
        }
        MigrationInitialSource::check(feof($fh)&&hash_equals($info['review_sha256'],hash_file('sha256',$linePath)),'INITIAL_REVIEW_CHANGED');
        $flush();
    }finally{fclose($fh);}
    MigrationLiveAnalysis::atomic($compiled.'/index.json',['status'=>'COMPILED_REQUIRES_PROD_PREFLIGHT','go'=>'NO_GO','snapshot'=>$info['snapshot'],
        'source_server'=>$s['server'],'review_sha256'=>$info['review_sha256'],
        'manifests'=>$hashes,'counts'=>$counts,'source_invoices'=>count($source),'invoice_decisions_not_supplied'=>count($source)-$counts['INVOICE'],
        'bridge_decisions_not_supplied'=>count($source)-$counts['BRIDGE']]);
    MigrationLiveAnalysis::atomic($dir.'/compile-status.json',['status'=>'FINISHED','go'=>'NO_GO','index_sha256'=>hash_file('sha256',$compiled.'/index.json')]);
    echo "INITIAL_DOCUMENTS_COMPILED\n";
}catch(Throwable $e){
    $code=$e instanceof DomainException&&preg_match('/^[A-Z0-9_]+$/D',$e->getMessage())?$e->getMessage():'INITIAL_COMPILE_ERROR';
    if($active&&$dir)try{MigrationLiveAnalysis::atomic($dir.'/compile-status.json',['status'=>'ERROR','code'=>$code,'go'=>'NO_GO']);}catch(Throwable){}
    error_log('MIGRATION_INITIAL_DOCUMENTS '.$code);echo "INITIAL_DOCUMENTS_ERROR ".$code."\n";exit(1);
}finally{if(is_resource($lock)){flock($lock,LOCK_UN);fclose($lock);}}
