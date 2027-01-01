<?php
declare(strict_types=1);
// Only the separately authorized WEB document enrichment; never a SIF lot.
if(PHP_SAPI!=='cli')exit(1);
if(!defined('PRISMA_MIGRATION_ANALYSIS'))define('PRISMA_MIGRATION_ANALYSIS',true);
require_once __DIR__.'/../lots/production-check.php';
require_once __DIR__.'/../lots/initial-reconciliation.php';
require_once __DIR__.'/../incremental-dev/panell/base.php';

final class WebProdPhase2Execution
{
    const RUN='web-prod-phase2-20270101-01';
    const PLAN='908d6e44a3447f95c948c883db86f5edb31de733ba93bd0430318913ae64aea1';
    const SOURCE='bb23f4c638d0c3724d3c054730fb7d57cb8973e06902c355de10b9e3e7950baf';
    const N=118986;
    const CANDIDATES=118137;
    const PAGES=238;
    const DOC=['TIPUS_DOCUMENT','PAIS_EMISSOR_DOCUMENT'];
    const EXTRA=['TIPUS_DOCUMENT','PAIS_EMISSOR_DOCUMENT','PAIS_DOMICILI','USOC_PAYMENT_MODEL'];
    const COUNTS=['DOCUMENT_FIELDS_CANDIDATE'=>118137,'DOCUMENT_NOT_INFERABLE'=>683,'DEV_IDENTITY_REVIEW'=>55,'DEV_MISSING'=>111];
    static function ck(bool $b,string $code):void{if(!$b)throw new DomainException($code);}
    static function plan(array $p):array{
        self::ck(($p['format']??null)==='WEB_PROD_PHASE2_REVIEW_V1'&&($p['run']??null)===self::RUN
            &&($p['source_manifest']??null)===self::SOURCE&&($p['processed']??null)===self::N
            &&($p['authorization']??null)==='NONE'&&($p['executable']??null)===false
            &&($p['document_counts']??null)===self::COUNTS&&MigrationInitialSource::hex($p['prod_pin']??null)
            &&MigrationInitialSource::hex($p['prod_reader_pin']??null)&&($p['modern_columns']['PROD']??null)===self::EXTRA,'WEB2_PLAN');
        self::ck(is_array($p['batches']??null)&&array_is_list($p['batches'])&&count($p['batches'])===301,'WEB2_BATCHES');
        $out=[];foreach($p['batches'] as $i=>$b){
            self::ck(is_array($b)&&MigrationInitialSource::hex($b['sha256']??null)&&is_int($b['rows']??null)&&$b['rows']>0,'WEB2_BATCH');
            if($i<self::PAGES){
                self::ck($b['file']===sprintf('doc-%06d.json',$i)&&$b['rows']===min(500,self::N-$i*500),'WEB2_BATCH');
                $out[]=$b;
            }else self::ck($b['file']===sprintf('projection-%06d.json',$i),'WEB2_PROJECTION');
        }return $out;
    }
    static function query(PDO $d,string $sql,array $args=[]):array{
        $q=$d->prepare($sql);$q->execute($args);$rows=$q->fetchAll(PDO::FETCH_ASSOC);$q->closeCursor();return $rows;
    }
    static function one(PDO $d,string $sql,array $args=[]):array{
        $r=self::query($d,$sql,$args);self::ck(count($r)===1,'WEB2_EXPECTED_ONE');return $r[0];
    }
    static function pin(PDO $d,array $pin,string $role):array{
        $schema=$pin['schema']??$role;
        self::ck(in_array($schema,$role==='web'?['web','web_prisma']:['gestio'],true),'WEB2_SCOPE');
        $v=self::one($d,'SELECT DATABASE() AS db,@@server_uuid AS server,CURRENT_USER() AS account');
        self::ck($v['db']===$schema&&$v['server']===($pin['server']??null)&&$v['account']===($pin['account']??null)
            &&preg_match('/^[a-f0-9-]{36}$/D',$v['server'])===1&&$v['account']!=='','WEB2_PIN');
        return ['schema'=>$schema,'server'=>$v['server'],'account'=>$v['account']];
    }
    static function targetPlanPin(array $writer,array $p,?array $observed):void{
        // A writer may have a different account from the observed reader.
        // Never substitute a different server/schema; an explicitly provided
        // original identity must reproduce the plan hash byte for byte.
        $origin=$observed??$writer;
        self::ck(array_keys($origin)===['schema','server','account']&&$origin['schema']===$writer['schema']
            &&$origin['server']===$writer['server']&&is_string($origin['account'])&&$origin['account']!==''
            &&hash_equals($p['prod_pin'],MigrationInitialSource::hash($origin)),'WEB2_PLAN_TARGET_IDENTITY');
    }
    static function bundle(array $b):array{
        return array_intersect_key($b,array_flip(['dsn','user','password']));
    }
    static function validatePage(array $batch,array $ref,array $after):array{
        $p=$batch['source_page']??null;$rs=$batch['rows']??null;
        self::ck(($batch['kind']??null)==='DOCUMENT_FIELDS_REVIEW'&&is_array($p)&&($p['after']??null)===$after
            &&($p['n']??null)===$ref['rows']&&MigrationInitialSource::hex($p['digest']??null)
            &&is_array($rs)&&array_is_list($rs)&&count($rs)===$ref['rows'],'WEB2_PAGE');
        $seen=[];foreach($rs as $r){
            $k=$r['key']??null;
            self::ck(is_array($k)&&array_is_list($k)&&count($k)===1&&is_string($k[0])&&preg_match('/^[1-9][0-9]{0,18}$/D',$k[0])===1
                &&!isset($seen[$k[0]])&&MigrationInitialSource::hex($r['source_hash']??null)&&isset(self::COUNTS[$r['status']??'']),'WEB2_ROW');
            $seen[$k[0]]=true;
        }
        self::ck($p['end']===end($rs)['key'],'WEB2_PAGE_END');return $p;
    }
    static function decide(array $item,array $original,array $target,string $owner,array $spec):string{
        $h=MigrationInitialSource::digest($original,$spec['cols']);
        self::ck($item['key']===MigrationInitialSource::key($original,$spec['pk'])&&$h===$item['source_hash']
            &&$h===MigrationInitialSource::digest($target,$spec['cols'])&&$h===$owner,'WEB2_ORIGINAL_OR_OWNER_DRIFT');
        if($item['status']!=='DOCUMENT_FIELDS_CANDIDATE')return 'EXCLUDED';
        $after=$item['after']??null;$before=$item['before']??null;
        $type=migrationDocumentType($original['DNI']??null);
        self::ck($type!==null&&$after===['TIPUS_DOCUMENT'=>$type,'PAIS_EMISSOR_DOCUMENT'=>'ES']
            &&is_array($before)&&array_keys($before)===self::DOC
            &&in_array($item['proof']??null,['ORIGINAL_CHECKSUM','ORIGINAL_CHECKSUM_AND_DEV'],true),'WEB2_DOCUMENT_PROOF');
        foreach($after as $f=>$v)self::ck(in_array($before[$f],[null,'',$v],true),'WEB2_BEFORE');
        self::ck($before!==$after,'WEB2_NO_CHANGE');
        $cur=array_intersect_key($target,array_flip(self::DOC));$cur=['TIPUS_DOCUMENT'=>$cur['TIPUS_DOCUMENT'],'PAIS_EMISSOR_DOCUMENT'=>$cur['PAIS_EMISSOR_DOCUMENT']];
        if($cur===$after)return 'PRESENT';
        self::ck($cur===$before,'WEB2_TARGET_DOCUMENT_DRIFT');return 'WRITE';
    }
    static function permit(array $a,string $previewHash):void{
        self::ck(($a['plan_sha256']??null)===self::PLAN&&($a['preview_sha256']??null)===$previewHash
            &&($a['confirmation']??null)==='APLICAR WEB DOC_FIELDS '.$previewHash
            &&($a['writers_stopped']??null)===true&&($a['sif_quiesced']??null)===true
            &&MigrationInitialSource::hex($a['backup_receipt_sha256']??null)
            &&is_int($a['expires_at']??null)&&$a['expires_at']>time()&&$a['expires_at']<=time()+86400,'WEB2_PERMIT');
    }
    static function fresh(string $binding):array{
        return ['binding'=>$binding,'index'=>0,'after'=>[],'rows'=>0,'counts'=>array_fill_keys(array_keys(self::COUNTS),0),'confirmed'=>0,'written'=>0,'present'=>0,'candidates'=>0];
    }
    static function done(array $s):bool{return ($s['index']??null)===self::PAGES&&($s['rows']??null)===self::N&&($s['counts']??null)===self::COUNTS&&($s['candidates']??null)===self::CANDIDATES;}
    static function page(PDO $src,PDO $web,array $spec,array $b,array $p,bool $write):array{
        self::ck($src->inTransaction()&&$web->inTransaction(),'WEB2_TRANSACTION');
        [$where,$args]=MigrationLiveAnalysis::after($spec['pk'],$p['after']?:null);
        $cols=MigrationInitialReconciliation::columns($spec['cols']);
        $sr=self::query($src,'SELECT '.$cols.' FROM inscripcions'.$where.' ORDER BY ID LIMIT 500',$args);
        self::ck(count($sr)===$p['n']&&MigrationInitialSource::page($sr,$spec)===$p['digest']
            &&MigrationInitialSource::key(end($sr),$spec['pk'])===$p['end'],'WEB2_SOURCE_DRIFT');
        $keys=array_map(fn($r)=>$r['key'],$b['rows']);[$w,$a]=MigrationInitialReconciliation::filter(['ID'],$keys);
        $select='SELECT '.$cols.','.MigrationInitialReconciliation::columns(self::EXTRA).' FROM inscripcions WHERE '.$w.' ORDER BY ID';
        $tr=self::query($web,$select.($write?' FOR UPDATE':''),$a);
        $claimKeys=array_map(fn($k)=>[MigrationInitialSource::hash($k)],$keys);[$f,$ca]=MigrationInitialReconciliation::filter(['key_hash'],$claimKeys);
        $claims=self::query($web,'SELECT key_hash,row_hash FROM prisma_web_origin WHERE table_name=? AND '.$f.' ORDER BY key_hash'.($write?' FOR UPDATE':''),['inscripcions',...$ca]);
        $owners=array_column($claims,'row_hash','key_hash');
        self::ck(count($tr)===count($sr)&&count($owners)===count($sr)&&count($claims)===count($sr),'WEB2_TARGET_COUNT');
        $updates=[];$out=['counts'=>array_fill_keys(array_keys(self::COUNTS),0),'candidates'=>0,'confirmed'=>0,'written'=>0,'present'=>0];
        foreach($b['rows'] as $i=>$item){
            self::ck(MigrationInitialSource::key($tr[$i],$spec['pk'])===$item['key'],'WEB2_TARGET_KEY');
            $owner=$owners[MigrationInitialSource::hash($item['key'])]??'';
            $d=self::decide($item,$sr[$i],$tr[$i],$owner,$spec);$out['counts'][$item['status']]++;
            if($d==='EXCLUDED')continue;
            $out['candidates']++;
            if($d==='PRESENT'){$out['present']++;$out['confirmed']++;continue;}
            if(!$write)continue;
            $updates[$item['after']['TIPUS_DOCUMENT']][]=$item['key'][0];$out['written']++;$out['confirmed']++;
        }
        if($write){
            foreach($updates as $type=>$ids){
                $sql='UPDATE inscripcions SET TIPUS_DOCUMENT=?,PAIS_EMISSOR_DOCUMENT=?,antibug=antibug WHERE ID IN ('.implode(',',array_fill(0,count($ids),'?')).')';
                $q=$web->prepare($sql);$q->execute([$type,'ES',...$ids]);$n=$q->rowCount();$q->closeCursor();
                self::ck(migrationLastWriteWarning($web)===false&&$n===count($ids),'WEB2_WRITE_WARNING_OR_COUNT');
            }
            $readback=self::query($web,$select.' FOR UPDATE',$a);self::ck(count($readback)===count($tr),'WEB2_READBACK');
            foreach($readback as $i=>$r){
                $expect=$tr[$i];$item=$b['rows'][$i];
                if($item['status']==='DOCUMENT_FIELDS_CANDIDATE')$expect=array_replace($expect,$item['after']);
                self::ck($r===$expect,'WEB2_READBACK_DRIFT');
            }
        }
        return $out;
    }
}

if(defined('PRISMA_WEB_PROD_PHASE2_EXECUTION_LIBRARY')&&PRISMA_WEB_PROD_PHASE2_EXECUTION_LIBRARY===true)return;
if(isset($argc)&&$argc!==1)exit(1);
ini_set('display_errors','0');umask(0077);
$stage='RUNTIME';$work=null;$lock=null;$web=null;$src=null;$active=false;$locked=false;$s=null;
try{
    $pay=dirname(__DIR__,3);require_once $pay.'/config/load-runtime-secrets.php';
    WebProdPhase2Execution::ck(getenv('SIF_ENV')==='production','WEB2_PROD_ONLY');
    $root=dirname(__DIR__,2).'/migration-data';MigrationPreparation::privateDir($root);
    $base=$root.'/web-prod-phase2';MigrationPreparation::privateDir($base);
    $input=$base.'/'.WebProdPhase2Execution::RUN;MigrationPreparation::privateDir($input);
    $work=$input.'/execution';MigrationPreparation::privateDir($work);WebProdPhase2Execution::ck(!is_link($work.'/lock'),'PATH');
    $lock=fopen($work.'/lock','c');WebProdPhase2Execution::ck(is_resource($lock),'PATH');
    if(!flock($lock,LOCK_EX|LOCK_NB)){echo "WEB2_BUSY\n";exit;}$active=true;
    $stage='CONFIG';$cfg=__DIR__.'/web-prod-phase2-execute.local.php';MigrationLiveAnalysis::sourceConfigPrivate($cfg);$c=require $cfg;
    WebProdPhase2Execution::ck(is_array($c)&&in_array($c['mode']??null,['preview','apply'],true)&&is_int($c['budget_seconds']??null)&&$c['budget_seconds']>=1&&$c['budget_seconds']<=12,'WEB2_CONFIG');
    $write=$c['mode']==='apply';
    if($write){
        require_once $pay.'/src/autoload.php';
        WebProdPhase2Execution::ck(!Prisma\Sif\Service\FiscalRuntimeFlags::aeatEnabled()
            &&!Prisma\Sif\Service\FiscalRuntimeFlags::qrEnabled()&&getenv('SIF_AEAT_PRODUCTION_ENABLED')!=='1','WEB2_TRANSITIONAL_ONLY');
    }
    $stage='PLAN';$p=MigrationPreparation::read($input.'/plan.json',16777216,WebProdPhase2Execution::PLAN);
    $refs=WebProdPhase2Execution::plan($p);
    foreach($refs as $ref){$path=$input.'/'.$ref['file'];WebProdPhase2Execution::ck(is_file($path)&&!is_link($path)&&filesize($path)<16777216&&hash_equals($ref['sha256'],hash_file('sha256',$path)),'WEB2_BATCH_FILE');}
    $stage='CONNECTIONS';$pc=dirname(__DIR__).'/produccio/config.php';WebProdPhase2Execution::ck(is_file($pc)&&!is_link($pc),'WEB2_PRODUCTION_CONFIG');
    MigrationLiveAnalysis::sourceConfigPrivate($pc);$prod=require $pc;
    WebProdPhase2Execution::ck(is_array($prod)&&is_array($prod['connections']['gestio']??null)&&is_array($prod['connections']['web']??null)
        &&is_array($prod['pins']['gestio']??null)&&is_array($prod['pins']['web']??null),'WEB2_PRODUCTION_CONFIG');
    $schema=$prod['pins']['web']['schema']??'web';WebProdPhase2Execution::ck(in_array($schema,['web','web_prisma'],true),'WEB2_SCOPE');
    $sourceBundle=WebProdPhase2Execution::bundle($prod['connections']['gestio']);$webBundle=WebProdPhase2Execution::bundle($prod['connections']['web']);
    $src=MigrationAnalysisDb::connect($sourceBundle,'gestio',(string)($c['source_ca']??''));MigrationAnalysisDb::prepareSource($src,'direct-existing-account');
    $srcIdentity=WebProdPhase2Execution::pin($src,$prod['pins']['gestio'],'gestio');
    $web=MigrationAnalysisDb::connect($webBundle,$schema,(string)($c['web_ca']??''),true);
    $webIdentity=WebProdPhase2Execution::pin($web,$prod['pins']['web'],'web');
    WebProdPhase2Execution::targetPlanPin($webIdentity,$p,$c['observed_read_identity']??null);
    MigrationInitialSource::prepareSession($web);
    if(!$write)MigrationAnalysisDb::prepareRead($web,$schema,true);
    $map=array_map(fn($m)=>['pk'=>$m['pk'],'cols'=>$m['cols']],MigrationProductionCheck::map(MigrationLiveAnalysis::map()));$spec=$map['inscripcions'];
    WebProdPhase2Execution::ck($spec['pk']===['ID']&&in_array('antibug',$spec['cols'],true),'WEB2_MAP');
    $stage='SCHEMA';MigrationAnalysisDb::schema($src,'inscripcions',$spec);schema($web,'inscripcions',$spec);schema($web,'prisma_web_origin');
    $columns=array_column(WebProdPhase2Execution::query($web,'SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? ORDER BY ORDINAL_POSITION',['inscripcions']),'COLUMN_NAME');
    WebProdPhase2Execution::ck(!array_diff([...$spec['cols'],...WebProdPhase2Execution::EXTRA],$columns)&&!array_diff($columns,[...$spec['cols'],...WebProdPhase2Execution::EXTRA]),'WEB2_SCHEMA');
    WebProdPhase2Execution::ck(!WebProdPhase2Execution::query($web,'SELECT TRIGGER_NAME FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA=DATABASE() AND EVENT_OBJECT_TABLE=?',['inscripcions']),'WEB2_TRIGGER_REVIEW');
    $binding=MigrationInitialSource::hash([WebProdPhase2Execution::PLAN,hash_file('sha256',__FILE__),$srcIdentity,$webIdentity,$spec]);
    $statePath=$work.'/'.$c['mode'].'-state.json';$receipt=$work.'/preview.json';
    $previewHash=null;
    if($write){
        $stage='PERMIT';$ap=$work.'/permit.json';MigrationLiveAnalysis::sourceConfigPrivate($ap);
        $permit=MigrationPreparation::read($ap,65536);$pr=MigrationPreparation::read($receipt,65536);$previewHash=hash_file('sha256',$receipt);
        WebProdPhase2Execution::ck(($pr['binding']??null)===$binding&&($pr['status']??null)==='FINISHED'&&($pr['plan_sha256']??null)===WebProdPhase2Execution::PLAN
            &&WebProdPhase2Execution::done($pr['state']??[]),'WEB2_PREVIEW_REQUIRED');
        WebProdPhase2Execution::permit($permit,$previewHash);
        MigrationPreparation::read($work.'/backup-receipt.json',1048576,$permit['backup_receipt_sha256']);
        // Same named WEB lock as the running SIF motor. No SIF state or lock file is changed.
        $locked=(int)WebProdPhase2Execution::one($web,'SELECT GET_LOCK(?,0) AS l',['prisma.migration.prod.web'])['l']===1;
        WebProdPhase2Execution::ck($locked,'WEB2_WEB_BUSY');
        $binding=MigrationInitialSource::hash([$binding,$previewHash]);
    }
    $s=is_file($statePath)?MigrationPreparation::read($statePath,65536):WebProdPhase2Execution::fresh($binding);
    WebProdPhase2Execution::ck(($s['binding']??null)===$binding&&is_int($s['index']??null)&&$s['index']>=0&&$s['index']<=WebProdPhase2Execution::PAGES
        &&($s['rows']??null)===min(WebProdPhase2Execution::N,$s['index']*500)&&is_array($s['counts']??null)
        &&array_keys($s['counts'])===array_keys(WebProdPhase2Execution::COUNTS)&&array_sum($s['counts'])===$s['rows'],'WEB2_BINDING');
    $stage='CENSUS';
    WebProdPhase2Execution::ck((int)WebProdPhase2Execution::one($src,'SELECT COUNT(*) AS n FROM inscripcions')['n']===WebProdPhase2Execution::N
        &&(int)WebProdPhase2Execution::one($web,'SELECT COUNT(*) AS n FROM inscripcions')['n']===WebProdPhase2Execution::N
        &&(int)WebProdPhase2Execution::one($web,'SELECT COUNT(*) AS n FROM prisma_web_origin WHERE table_name=?',['inscripcions'])['n']===WebProdPhase2Execution::N,'WEB2_CENSUS_DRIFT');
    $stage='PAGES';$start=microtime(true);
    while($s['index']<WebProdPhase2Execution::PAGES&&microtime(true)-$start<$c['budget_seconds']){
        if($write)WebProdPhase2Execution::permit($permit,$previewHash);
        $ref=$refs[$s['index']];$b=MigrationPreparation::read($input.'/'.$ref['file'],16777216,$ref['sha256']);
        $page=WebProdPhase2Execution::validatePage($b,$ref,$s['after']);
        WebProdPhase2Execution::ck($web->exec($write?'START TRANSACTION READ WRITE':'START TRANSACTION READ ONLY')!==false&&$web->inTransaction(),'WEB2_TRANSACTION');
        try{$r=WebProdPhase2Execution::page($src,$web,$spec,$b,$page,$write);WebProdPhase2Execution::ck($web->commit(),'WEB2_COMMIT');}
        catch(Throwable $e){if($web->inTransaction())$web->rollBack();throw $e;}
        foreach($r['counts'] as $k=>$n)$s['counts'][$k]+=$n;
        foreach(['candidates','confirmed','written','present'] as $k)$s[$k]+=$r[$k];
        $s['index']++;$s['rows']+=$ref['rows'];$s['after']=$page['end'];MigrationLiveAnalysis::atomic($statePath,$s);
    }
    $finished=$s['index']===WebProdPhase2Execution::PAGES;
    if($finished){
        $stage='FINAL_COUNTS';WebProdPhase2Execution::ck(WebProdPhase2Execution::done($s)&&(!$write||$s['confirmed']===WebProdPhase2Execution::CANDIDATES),'WEB2_TOTALS');
        if(!$write){
            if(!is_file($receipt))MigrationLiveAnalysis::atomic($receipt,['status'=>'FINISHED','plan_sha256'=>WebProdPhase2Execution::PLAN,'binding'=>$binding,'state'=>$s,'completed_at'=>gmdate('c'),'authorization'=>'NONE']);
            $rr=MigrationPreparation::read($receipt,65536);
            WebProdPhase2Execution::ck(($rr['binding']??null)===$binding&&($rr['state']??null)===$s,'WEB2_PREVIEW_RECEIPT_DRIFT');
        }
    }
    $report=['status'=>$finished?'FINISHED':'IN_PROGRESS','mode'=>$c['mode'],'stage'=>$stage,'run'=>WebProdPhase2Execution::RUN,'plan_sha256'=>WebProdPhase2Execution::PLAN,
        'pages'=>$s['index'],'rows'=>$s['rows'],'counts'=>$s['counts'],'candidates'=>$s['candidates'],'confirmed'=>$s['confirmed'],'written'=>$s['written'],'present'=>$s['present'],
        'preview_sha256'=>is_file($receipt)?hash_file('sha256',$receipt):null,'authorization'=>$write?'PRIVATE_PERMIT':'NONE','updated_at'=>gmdate('c')];
    MigrationLiveAnalysis::atomic($work.'/report.json',$report);echo 'WEB2_'.$report['status']."\n";
}catch(Throwable $e){
    $code=$e instanceof DomainException&&preg_match('/^[A-Z0-9_]+$/D',$e->getMessage())?$e->getMessage():MigrationAnalysisDb::error($e);
    if($web instanceof PDO&&$web->inTransaction())$web->rollBack();
    if($active&&$work!==null)try{MigrationLiveAnalysis::atomic($work.'/report.json',['status'=>'ERROR','stage'=>$stage,'code'=>$code,'pages'=>$s['index']??0,'updated_at'=>gmdate('c')]);}catch(Throwable){}
    error_log('MIGRATION_WEB2_EXEC stage='.$stage.' code='.$code);echo "WEB2_ERROR ".$stage.' '.$code."\n";exit(1);
}finally{
    if($locked&&$web instanceof PDO)try{WebProdPhase2Execution::one($web,'SELECT RELEASE_LOCK(?) AS l',['prisma.migration.prod.web']);}catch(Throwable){}
    if(is_resource($lock)){flock($lock,LOCK_UN);fclose($lock);}
}
