<?php
declare(strict_types=1);
// Independent, private PAY DEV planner; outside lotVersion() and never a writer.
if(PHP_SAPI!=='cli')exit(1);
if(!defined('PRISMA_MIGRATION_ANALYSIS'))define('PRISMA_MIGRATION_ANALYSIS',true);
if(!defined('PRISMA_BATCH_PRIVATE'))define('PRISMA_BATCH_PRIVATE',true);

final class MigrationWebProdPhase2
{
    const FORMAT='WEB_PROD_PHASE2_REVIEW_V1';
    const FIELDS=['TIPUS_DOCUMENT','PAIS_EMISSOR_DOCUMENT','PAIS_DOMICILI','USOC_PAYMENT_MODEL'];
    const DOCUMENT=['TIPUS_DOCUMENT','PAIS_EMISSOR_DOCUMENT'];
    // Natural references, NOT DEV's generated primary identifiers.
    const HISTORY=[
        'course_enrollment_pricing_snapshot'=>['ID_INSC'],
        'usoc_affiliate_enrollment_price_snapshot'=>['ID_INSC'],
        'historical_course_change_evidence'=>['SOURCE_ENROLLMENT_ID','TARGET_ENROLLMENT_ID'],
        'uc020b_pending_enrollment_request'=>['ID_INSC'],
        'uc091_group_quote_snapshot'=>['IDPAG','REVISION'],
    ];
    public static function policies():array{
        return MigrationInitialReconciliation::PROJECTION_POLICY+[
            'course_enrollment_temporal_snapshot'=>'ORIGINAL_TEMPORAL_TERMS_EXPLICIT_PROOF',
            'course_enrollment_stacked_coupon_snapshot'=>'ORIGINAL_COUPON_COMBINATION_EXPLICIT_PROOF',
            'usoc_enrollment_contract_quote'=>'ORIGINAL_USOC_CONTRACT_EXPLICIT_PROOF',
        ];
    }
    public static function check(bool $ok,string $why):void{if(!$ok)throw new DomainException($why);}
    // Keep diagnostics independent of the shared migration dependencies: if a
    // dependency is missing, we can still give the operator a private report.
    public static function bootDir(string $path):void{
        self::check(!is_link($path),'PATH');
        if(!is_dir($path))self::check(@mkdir($path,0700),'PATH_CREATE');
        $perms=fileperms($path);
        self::check(realpath($path)===$path&&is_int($perms)&&($perms&0077)===0&&is_writable($path),'PATH_PERMISSIONS');
    }
    public static function bootReport(string $base,string $status,string $stage,?string $code,?string $run):void{
        $data=['status'=>$status,'stage'=>$stage,'code'=>$code,'run'=>$run,'go'=>'NO_GO','updated_at'=>gmdate('c')];
        $path=$base.'/boot-report.json';self::check(!is_link($path),'PATH');
        $temp=$base.'/.boot-'.bin2hex(random_bytes(8));
        try{
            self::check(file_put_contents($temp,json_encode($data,JSON_THROW_ON_ERROR),LOCK_EX)!==false,'BOOT_REPORT_WRITE');
            self::check(chmod($temp,0600)&&rename($temp,$path),'BOOT_REPORT_WRITE');
        }finally{if(is_file($temp))unlink($temp);}
    }
    public static function dependencies():void{
        foreach([
            'PHASE2_DEP_INITIAL_RECONCILIATION'=>__DIR__.'/../lots/initial-reconciliation.php',
            'PHASE2_DEP_BASE'=>__DIR__.'/../incremental-dev/panell/base.php',
            'PHASE2_DEP_PRODUCTION_CHECK'=>__DIR__.'/../lots/production-check.php',
            'PHASE2_DEP_ANALYSIS_DB'=>__DIR__.'/../lots/analysis-db.php',
        ] as $code=>$file){
            self::check(is_file($file)&&is_readable($file),$code);
            require_once $file;
        }
    }
    // The execution report seals (schema, server UUID, current account).
    // The production census independently seals (hostname, port, db, account).
    // These are different domains and must never be compared to one another.
    public static function executionPin(array $identity,string $schema):string{
        self::check(($identity['db']??null)===$schema&&is_string($identity['server']??null)
            &&preg_match('/^[a-f0-9-]{36}$/D',$identity['server'])===1
            &&is_string($identity['account']??null)&&$identity['account']!=='','PHASE2_PROD_IDENTITY');
        return MigrationInitialSource::hash(['schema'=>$schema,'server'=>$identity['server'],'account'=>$identity['account']]);
    }
    public static function verifyProdPins(string $expectedExecution,string $actualExecution,string $configuredReader,string $actualReader):void{
        self::check(MigrationInitialSource::hex($expectedExecution)&&MigrationInitialSource::hex($actualExecution)
            &&MigrationInitialSource::hex($actualReader)&&($configuredReader===''||MigrationInitialSource::hex($configuredReader)),'PHASE2_PROD_PIN_FORMAT');
        self::check($configuredReader===''||hash_equals($configuredReader,$actualReader),'PHASE2_PROD_READER_PIN');
        self::check(hash_equals($expectedExecution,$actualExecution),'PHASE2_PROD_EXECUTION_PIN');
    }
    public static function blank(mixed $v):bool{return $v===null||$v==='';}
    public static function fields(array $row,array $fields):array{
        $out=[];foreach($fields as $f){self::check(array_key_exists($f,$row),'PHASE2_COLUMNS');$out[$f]=$row[$f];}return $out;
    }
    public static function document(array $source,?array $dev,?array $prod,?string $owner,array $spec):array{
        $id=MigrationInitialSource::key($source,$spec['pk']);
        $hash=MigrationInitialSource::digest($source,$spec['cols']);
        $out=['key'=>$id,'source_hash'=>$hash,'status'=>'','review'=>[]];
        if($prod===null||$owner===null||!hash_equals($hash,$owner)||!hash_equals($hash,MigrationInitialSource::digest($prod,$spec['cols']))){
            $out['status']='PROD_ORIGIN_REVIEW';return $out;
        }
        if($dev===null){$out['status']='DEV_MISSING';return $out;}
        foreach(['DNI','IDPAG','FACTURA_RELACIONADA'] as $f)if($dev[$f]!==$source[$f]){
            $out['status']='DEV_IDENTITY_REVIEW';return $out;
        }
        $type=migrationDocumentType($source['DNI']??null);
        $before=self::fields($prod,self::DOCUMENT);$df=self::fields($dev,self::DOCUMENT);
        foreach(['PAIS_DOMICILI','USOC_PAYMENT_MODEL'] as $f){
            if(!self::blank($dev[$f])||!self::blank($prod[$f])){
                $out['review'][$f]=$dev[$f]===$prod[$f]?'PRESENT_SAME_NOT_CERTIFIED':'EXPLICIT_ORIGINAL_PROOF_REQUIRED';
            }
        }
        if($type===null){$out['status']='DOCUMENT_NOT_INFERABLE';return $out;}
        $after=['TIPUS_DOCUMENT'=>$type,'PAIS_EMISSOR_DOCUMENT'=>'ES'];
        foreach($after as $f=>$v){
            if(!self::blank($df[$f])&&$df[$f]!==$v){$out['status']='DEV_DOCUMENT_CONFLICT';return $out;}
            if(!self::blank($before[$f])&&$before[$f]!==$v){$out['status']='PROD_DOCUMENT_CONFLICT';return $out;}
        }
        if($before===$after){$out['status']='ALREADY_PRESENT';return $out;}
        $out['status']='DOCUMENT_FIELDS_CANDIDATE';
        $out['before']=$before;$out['after']=$after;
        $out['proof']=$df===$after?'ORIGINAL_CHECKSUM_AND_DEV':'ORIGINAL_CHECKSUM';
        return $out;
    }
    public static function q(PDO $d,string $sql,array $args=[]):array{
        self::check($d->inTransaction(),'PHASE2_READ_ONLY');
        return MigrationAnalysisDb::query($d,$sql,$args);
    }
    public static function count(PDO $d,string $t):int{
        return (int)self::q($d,'SELECT COUNT(*) AS n FROM '.MigrationLiveAnalysis::id($t))[0]['n'];
    }
    public static function table(PDO $d,string $t):bool{
        return count(self::q($d,"SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_TYPE='BASE TABLE' AND TABLE_NAME=?",[$t]))===1;
    }
    public static function columns(PDO $d,string $t):array{
        return array_column(self::q($d,'SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? ORDER BY ORDINAL_POSITION',[$t]),'COLUMN_NAME');
    }
    public static function readKeys(PDO $d,string $t,array $cols,array $pk,array $keys):array{
        if(!$keys)return [];
        [$w,$a]=MigrationInitialReconciliation::filter($pk,$keys);
        $rows=self::q($d,'SELECT '.MigrationInitialReconciliation::columns($cols).' FROM '.MigrationLiveAnalysis::id($t).' WHERE '.$w.' LIMIT 501',$a);
        self::check(count($rows)<=500,'PHASE2_PROJECTION_FANOUT');return $rows;
    }
    public static function index(array $rows,array $pk):array{
        $out=[];foreach($rows as $r){$h=MigrationInitialSource::hash(MigrationInitialSource::key($r,$pk));self::check(!isset($out[$h]),'PHASE2_DUPLICATE_KEY');$out[$h]=$r;}return $out;
    }
    public static function references(PDO $source,PDO $prod,array $spec,string $table,array $key):string{
        // Group quotes reference all original members, not a guessed single student.
        if($table==='uc091_group_quote_snapshot'){
            $where=' WHERE IDPAG=? ORDER BY ID LIMIT 501';$args=[$key[0]];
        }else{
            $args=$table==='historical_course_change_evidence'?$key:[$key[0]];
            if(count(array_unique($args))!==count($args))return 'ORIGINAL_REFERENCE_REVIEW';
            $where=' WHERE ID IN ('.implode(',',array_fill(0,count($args),'?')).') ORDER BY ID';
        }
        $select='SELECT '.MigrationInitialReconciliation::columns($spec['cols']).' FROM inscripcions';
        $sr=self::q($source,$select.$where,$args);$pr=self::q($prod,$select.$where,$args);
        if(!$sr||count($sr)>500||count($sr)!==count($pr)||($table!=='uc091_group_quote_snapshot'&&count($sr)!==count($args)))
            return 'ORIGINAL_REFERENCE_REVIEW';
        if(MigrationInitialSource::page($sr,$spec)!==MigrationInitialSource::page($pr,$spec))return 'ORIGINAL_REFERENCE_REVIEW';
        $hs=array_map(fn($v)=>[MigrationInitialSource::hash(MigrationInitialSource::key($v,$spec['pk']))],$sr);
        [$f,$a]=MigrationInitialReconciliation::filter(['key_hash'],$hs);
        $claims=self::q($prod,'SELECT key_hash,row_hash FROM prisma_web_origin WHERE table_name=? AND '.$f,['inscripcions',...$a]);
        $owners=array_column($claims,'row_hash','key_hash');
        if(count($claims)!==count($sr)||count($owners)!==count($sr))return 'ORIGINAL_REFERENCE_REVIEW';
        foreach($sr as $v)if(($owners[MigrationInitialSource::hash(MigrationInitialSource::key($v,$spec['pk']))]??null)!==MigrationInitialSource::digest($v,$spec['cols']))return 'ORIGINAL_REFERENCE_REVIEW';
        return 'ORIGINAL_MEMBERS_AND_OWNERS_MATCH_NOT_DOCUMENTARY_PROOF';
    }
    public static function bump(array &$counts,string $key):void{$counts[$key]=($counts[$key]??0)+1;}
    public static function batch(string $dir,string $file,array $data):array{
        self::check(preg_match('/^(?:doc|projection)-[0-9]{6}\.json$/D',$file)===1,'PHASE2_PATH');
        $path=$dir.'/'.$file;self::check(!is_link($path),'PATH');
        MigrationLiveAnalysis::atomic($path,$data);
        return ['file'=>$file,'sha256'=>hash_file('sha256',$path),'rows'=>count($data['rows'])];
    }
    // Hash individual byte strings (including binary/JSON fields), never export
    // raw documentary evidence or conflate NULL with an empty value.
    public static function projectionHash(array $row,array $cols):string{
        sort($cols,SORT_STRING);$v=[];
        foreach($cols as $c){self::check(array_key_exists($c,$row),'PHASE2_COLUMNS');$v[$c]=$row[$c]===null?null:hash('sha256',(string)$row[$c]);}
        return MigrationInitialSource::hash($v);
    }
    // Diagnostic comparison only: historical evidence must be separately reviewed.
    public static function projectionStatus(array $dev,array $prod,array $cols):string{
        if(count($dev)!==1||count($prod)>1)return 'AMBIGUOUS_NATURAL_KEY';
        if(!$prod)return 'MISSING_PROD_PROOF_REQUIRED';
        return self::projectionHash($dev[0],$cols)===self::projectionHash($prod[0],$cols)
            ?'SAME_COMPARED_VALUES_NOT_CERTIFIED':'PROD_DIFFERENT_REVIEW';
    }
}

// The hosting cron may invoke PHP directly or through a private CLI wrapper.
// Tests alone opt into library mode; including via a CLI wrapper must not
// silently return without starting. Nothing here is an HTTP endpoint.
if(defined('PRISMA_WEB_PHASE2_LIBRARY')&&PRISMA_WEB_PHASE2_LIBRARY===true){
    MigrationWebProdPhase2::dependencies();return;
}
if(isset($argc)&&$argc!==1){error_log('MIGRATION_WEB_PHASE2 stage=ENTRY code=PHASE2_ARGUMENTS');echo "WEB_PHASE2_ERROR PHASE2_ARGUMENTS\n";exit(1);}
ini_set('display_errors','0');umask(0077);
$lots=__DIR__.'/../lots';$root=dirname(__DIR__,2).'/migration-data';
$dir=null;$base=null;$bootLock=null;$lock=null;$active=false;$bootActive=false;$done=false;$stage='RUNTIME';$run=null;
$boot=static function(string $status,?string $code=null)use(&$base,&$bootActive,&$stage,&$run):void{
    if($bootActive&&$base!==null)MigrationWebProdPhase2::bootReport($base,$status,$stage,$code,$run);
};
$diagnose=static function(string $code)use(&$stage,$boot):void{
    try{$boot('ERROR',$code);}catch(Throwable){}
    error_log('MIGRATION_WEB_PHASE2 stage='.$stage.' code='.$code);
    echo "WEB_PHASE2_ERROR ".$stage.' '.$code."\n";
};
register_shutdown_function(static function()use(&$done,&$stage,$diagnose):void{
    // A dependency/config can still exit() or fail outside Throwable; no silent cron.
    if(!$done)$diagnose('PHASE2_INTERRUPTED');
});
try{
    $pay=dirname(__DIR__,3);
    MigrationWebProdPhase2::check(is_file($pay.'/config/load-runtime-secrets.php'),'PHASE2_RUNTIME_MISSING');
    require_once $pay.'/config/load-runtime-secrets.php';
    MigrationWebProdPhase2::check(getenv('SIF_ENV')==='development','PHASE2_DEV_ONLY');
    $stage='BOOT_DIRECTORY';
    MigrationWebProdPhase2::bootDir($root);$base=$root.'/web-prod-phase2';MigrationWebProdPhase2::bootDir($base);
    MigrationWebProdPhase2::check(!is_link($base.'/boot.lock'),'PATH');
    $bootLock=fopen($base.'/boot.lock','c');MigrationWebProdPhase2::check(is_resource($bootLock),'PATH');
    if(!flock($bootLock,LOCK_EX|LOCK_NB)){$done=true;echo "WEB_PHASE2_BUSY\n";exit;}
    $bootActive=true;$stage='DEPENDENCIES';$boot('STARTING');
    MigrationWebProdPhase2::dependencies();
    $stage='PHASE2_CONFIG';$boot('STARTING');
    $cfg=__DIR__.'/web-prod-phase2.local.php';
    MigrationWebProdPhase2::check(is_file($cfg),'PHASE2_CONFIG_MISSING');
    MigrationLiveAnalysis::sourceConfigPrivate($cfg);$r=require $cfg;
    MigrationWebProdPhase2::check(is_array($r)&&MigrationLiveAnalysis::validRun($r['run']??null),'PHASE2_RUN_CONFIG');
    // Once the run identifier is valid, make its report visible even if the
    // rest of its configuration or upstream credentials are rejected.
    $run=$r['run'];$dir=$base.'/'.$run;MigrationWebProdPhase2::bootDir($dir);
    foreach(['lock','state.json','report.json','plan.json'] as $f)MigrationWebProdPhase2::check(!is_link($dir.'/'.$f),'PATH');
    $lock=fopen($dir.'/lock','c');MigrationWebProdPhase2::check(is_resource($lock),'PATH');
    if(!flock($lock,LOCK_EX|LOCK_NB)){$done=true;echo "WEB_PHASE2_BUSY\n";exit;}$active=true;
    MigrationWebProdPhase2::check(MigrationLiveAnalysis::validRun($r['refresh_run']??null)
        &&MigrationInitialSource::hex($r['web_manifest']??null)&&MigrationInitialSource::hex($r['expected_web_pin']??null)
        &&is_int($r['expected_enrollments']??null)&&$r['expected_enrollments']>0,'PHASE2_CONFIG');
    $stage='GESTIO_CONFIG';$boot('STARTING');
    $ac=$lots.'/analysis.local.php';MigrationWebProdPhase2::check(is_file($ac),'PHASE2_GESTIO_CONFIG_MISSING');
    MigrationLiveAnalysis::sourceConfigPrivate($ac);$c=require $ac;
    MigrationWebProdPhase2::check(is_array($c),'PHASE2_SOURCE_CONFIG');
    $mode=MigrationLiveAnalysis::sourceMode($c);MigrationWebProdPhase2::check(in_array($mode,['direct','direct-existing-account'],true),'PHASE2_SOURCE_MODE');
    // This tool only needs a validated source connection and its time budget;
    // unrelated census estimates do not determine the identity of this run.
    MigrationWebProdPhase2::check(is_array($c['source']??null)&&is_string($c['source_ca']??'')
        &&is_int($c['budget_seconds']??null)&&$c['budget_seconds']>=1&&$c['budget_seconds']<=20,'PHASE2_SOURCE_CONFIG');
    MigrationLiveAnalysis::sourceDsn($c['source'],'gestio');
    $stage='PROD_CONFIG';$boot('STARTING');
    $pc=$lots.'/production-check.local.php';MigrationWebProdPhase2::check(is_file($pc),'PHASE2_PROD_CONFIG_MISSING');
    MigrationLiveAnalysis::sourceConfigPrivate($pc);$p=require $pc;
    MigrationWebProdPhase2::check(is_array($p)&&is_array($p['web']??null),'PHASE2_PROD_CONFIG');
    $schema=MigrationProductionCheck::schema($p,'web');
    $readerPin=$p['web']['pin']??'';MigrationWebProdPhase2::check(is_string($readerPin)&&($readerPin===''||MigrationInitialSource::hex($readerPin))
        &&is_string($p['web']['ca']??''),'PHASE2_PROD_CONFIG');
    MigrationLiveAnalysis::sourceDsn($p['web'],$schema);
    $stage='MANIFEST';$boot('STARTING');
    $map=array_map(fn($m)=>['pk'=>$m['pk'],'cols'=>$m['cols']],MigrationProductionCheck::map(MigrationLiveAnalysis::map()));
    $spec=$map['inscripcions'];
    $refresh=$root.'/web-manifest-refresh/'.$r['refresh_run'];MigrationWebProdPhase2::check(realpath($refresh)===$refresh,'PHASE2_MANIFEST_PATH');
    $manifest=MigrationPreparation::read($refresh.'/web-'.$r['web_manifest'].'.json',33554432,$r['web_manifest']);
    $stage='CONNECT_GESTIO';$boot('STARTING');
    $source=MigrationAnalysisDb::connect($c['source'],'gestio',(string)($c['source_ca']??''));$sourcePin=MigrationAnalysisDb::prepareSource($source,$mode);
    $server=MigrationWebProdPhase2::q($source,'SELECT @@server_uuid AS server')[0]['server'];
    MigrationInitialSource::groups($manifest,$map,$server);
    $enroll=$manifest['tables']['inscripcions'];
    MigrationWebProdPhase2::check($enroll['count']===$r['expected_enrollments'],'PHASE2_ENROLLMENT_COUNT');
    $stage='CONNECT_WEB_DEV';$boot('STARTING');
    require_once $pay.'/src/autoload.php';require_once $lots.'/connection-check.php';require_once __DIR__.'/../incremental-dev/panell/web-scope.php';
    $runtime=require $pay.'/config/sif.php';
    $dev=DevMigrationWebScope::open($runtime,$runtime['legacy_db']??[]);$devPin=MigrationAnalysisDb::prepareRead($dev,'web_dev');
    MigrationWebProdPhase2::check($dev->exec('START TRANSACTION READ ONLY')!==false&&$dev->inTransaction(),'PHASE2_READ_ONLY');
    $stage='CONNECT_WEB_PROD';$boot('STARTING');
    // No application-data read until both independent pin checks pass.
    [$prod,$prodReaderPin]=MigrationAnalysisDb::productionRead($p['web'],$schema,(string)($p['web']['ca']??''));
    $stage='VERIFY_WEB_PROD_PINS';$boot('STARTING');
    $prodIdentity=MigrationWebProdPhase2::q($prod,'SELECT DATABASE() AS db,@@server_uuid AS server,CURRENT_USER() AS account')[0];
    $prodPin=MigrationWebProdPhase2::executionPin($prodIdentity,$schema);
    MigrationWebProdPhase2::verifyProdPins($r['expected_web_pin'],$prodPin,$readerPin,$prodReaderPin);
    $stage='STATE_AND_SCHEMA';$boot('STARTING');
    $binding=MigrationInitialSource::hash([MigrationWebProdPhase2::FORMAT,hash_file('sha256',__FILE__),$r,$sourcePin,$devPin,$prodPin,$prodReaderPin,$server,MigrationInitialSource::hash($map)]);
    $sp=$dir.'/state.json';
    $s=is_file($sp)?MigrationPreparation::read($sp,33554432):['binding'=>$binding,'phase'=>'documents','page'=>0,'processed'=>0,'counts'=>[],'field_review'=>[],'batches'=>[],'projection_index'=>0,'projection_cursor'=>[],'projections'=>[]];
    MigrationWebProdPhase2::check($s['binding']===$binding&&$s['phase']!=='failed','PHASE2_NEW_RUN_REQUIRED');
    $cols=[...$spec['cols'],...MigrationWebProdPhase2::FIELDS];
    foreach([$source,$dev,$prod] as $db)MigrationAnalysisDb::schema($db,'inscripcions',$spec);
    foreach([$dev,$prod] as $db)MigrationWebProdPhase2::check(!array_diff($cols,MigrationWebProdPhase2::columns($db,'inscripcions')),'PHASE2_COLUMNS');
    $extra=[];foreach(['DEV'=>$dev,'PROD'=>$prod] as $name=>$db)$extra[$name]=array_values(array_diff(MigrationWebProdPhase2::columns($db,'inscripcions'),$spec['cols']));
    $stage='PREPARE';$boot('RUNNING');
    $start=microtime(true);
    while($s['phase']!=='finished'&&microtime(true)-$start<min(12,$c['budget_seconds'])){
        if($s['phase']==='documents'){
            $i=$s['page'];$page=$enroll['pages'][$i]??null;
            MigrationWebProdPhase2::check($page!==null,'PHASE2_SOURCE_PAGE');
            [$w,$args]=MigrationLiveAnalysis::after($spec['pk'],$page['after']?:null);
            $rows=MigrationWebProdPhase2::q($source,'SELECT '.MigrationInitialReconciliation::columns($spec['cols']).' FROM `inscripcions`'.$w.' ORDER BY `ID` LIMIT 500',$args);
            MigrationWebProdPhase2::check(count($rows)===$page['n']&&MigrationInitialSource::key(end($rows),$spec['pk'])===$page['end']
                &&hash_equals($page['digest'],MigrationInitialSource::page($rows,$spec)),'PHASE2_SOURCE_DRIFT');
            $keys=array_map(fn($x)=>MigrationInitialSource::key($x,$spec['pk']),$rows);
            $ds=MigrationWebProdPhase2::index(MigrationWebProdPhase2::readKeys($dev,'inscripcions',$cols,$spec['pk'],$keys),$spec['pk']);
            $ps=MigrationWebProdPhase2::index(MigrationWebProdPhase2::readKeys($prod,'inscripcions',$cols,$spec['pk'],$keys),$spec['pk']);
            $claimKeys=array_map(fn($k)=>[MigrationInitialSource::hash($k)],$keys);
            [$f,$a]=MigrationInitialReconciliation::filter(['key_hash'],$claimKeys);
            $claims=MigrationWebProdPhase2::q($prod,'SELECT key_hash,row_hash FROM prisma_web_origin WHERE table_name=? AND '.$f,['inscripcions',...$a]);
            $owners=array_column($claims,'row_hash','key_hash');MigrationWebProdPhase2::check(count($claims)===count($owners),'PHASE2_DUPLICATE_OWNER');
            $items=[];
            foreach($rows as $row){
                $h=MigrationInitialSource::hash(MigrationInitialSource::key($row,$spec['pk']));
                $item=MigrationWebProdPhase2::document($row,$ds[$h]??null,$ps[$h]??null,$owners[$h]??null,$spec);
                MigrationWebProdPhase2::bump($s['counts'],$item['status']);
                foreach($item['review'] as $field=>$reason)MigrationWebProdPhase2::bump($s['field_review'],$field.':'.$reason);
                $items[]=$item;
            }
            $s['batches'][]=MigrationWebProdPhase2::batch($dir,sprintf('doc-%06d.json',$i),['kind'=>'DOCUMENT_FIELDS_REVIEW','source_page'=>$page,'rows'=>$items]);
            $s['processed']+=count($rows);$s['page']++;
            if($s['page']===count($enroll['pages'])){
                MigrationWebProdPhase2::check($s['processed']===$enroll['count']&&MigrationWebProdPhase2::count($source,'inscripcions')===$enroll['count'],'PHASE2_SOURCE_DRIFT');
                $s['web_counts']=['prod_enrollments'=>MigrationWebProdPhase2::count($prod,'inscripcions'),
                    'prod_claims'=>(int)MigrationWebProdPhase2::q($prod,'SELECT COUNT(*) AS n FROM prisma_web_origin WHERE table_name=?',['inscripcions'])[0]['n'],
                    'dev_enrollments'=>MigrationWebProdPhase2::count($dev,'inscripcions')];
                $s['phase']='projections';
            }
        }else{
            $policies=MigrationWebProdPhase2::policies();$tables=array_keys($policies);$t=$tables[$s['projection_index']];
            $policy=$policies[$t];
            if(!isset($s['projections'][$t])){
                $hasDev=MigrationWebProdPhase2::table($dev,$t);$hasProd=MigrationWebProdPhase2::table($prod,$t);
                $s['projections'][$t]=['policy'=>$policy,'dev_count'=>$hasDev?MigrationWebProdPhase2::count($dev,$t):null,
                    'prod_count'=>$hasProd?MigrationWebProdPhase2::count($prod,$t):null,'counts'=>[],'reference_counts'=>[],'dev_rows_scanned'=>0,
                    'disposition'=>isset(MigrationWebProdPhase2::HISTORY[$t])?'ORIGINAL_PROOF_REVIEW':(str_starts_with($policy,'NEW_')?'NO_HISTORICAL_BACKFILL':(in_array($t,['fact_rels','web_sif_resource_link'],true)?'DEFER_REAL_PROD_SIF':'ORIGINAL_PROOF_INVENTORY_ONLY'))];
            }
            $entry=&$s['projections'][$t];$keys=MigrationWebProdPhase2::HISTORY[$t]??null;$done=true;
            if($keys!==null&&($entry['dev_count']??0)>0){
                $dc=MigrationWebProdPhase2::columns($dev,$t);$pc=($entry['prod_count']!==null)?MigrationWebProdPhase2::columns($prod,$t):[];
                $dc=array_combine(array_map('strtoupper',$dc),$dc);$pc=$pc?array_combine(array_map('strtoupper',$pc),$pc):[];
                if(array_diff($keys,array_keys($dc))||($pc&&array_diff($keys,array_keys($pc))))$entry['disposition']='SCHEMA_REVIEW';
                else{
                    $dk=array_map(fn($k)=>$dc[$k],$keys);$pk=$pc?array_map(fn($k)=>$pc[$k],$keys):[];
                    [$where,$args]=MigrationLiveAnalysis::after($dk,$s['projection_cursor']?:null);
                    $keyRows=MigrationWebProdPhase2::q($dev,'SELECT DISTINCT '.MigrationInitialReconciliation::columns($dk).' FROM '.MigrationLiveAnalysis::id($t).$where.' ORDER BY '.MigrationInitialReconciliation::columns($dk).' LIMIT 20',$args);
                    $items=[];
                    foreach($keyRows as $keyRow){
                        $key=MigrationInitialSource::key($keyRow,$dk);
                        // Only numeric enrollment/payment/revision references are exported.
                        MigrationWebProdPhase2::check(!array_filter($key,fn($v)=>!preg_match('/^[0-9]{1,20}$/D',$v)),'PHASE2_PROJECTION_KEY');
                        $drows=MigrationWebProdPhase2::readKeys($dev,$t,array_values($dc),$dk,[$key]);
                        $prows=$pk?MigrationWebProdPhase2::readKeys($prod,$t,array_values($pc),$pk,[$key]):[];
                        $normalize=static function(array $rs):array{return array_map(fn($v)=>array_change_key_case($v,CASE_UPPER),$rs);};
                        $drows=$normalize($drows);$prows=$normalize($prows);
                        $compare=array_values(array_diff(array_intersect(array_keys($dc),array_keys($pc)),['ID','CREATED_AT','UPDATED_AT','UUID','UUID_EVENT','UUID_FACTURA','UUID_PAYMENT']));
                        $status=$pk&&(array_diff(array_keys($dc),array_keys($pc))||array_diff(array_keys($pc),array_keys($dc)))?'SCHEMA_REVIEW':MigrationWebProdPhase2::projectionStatus($drows,$prows,$compare);
                        $items[]=['key'=>$key,'dev_hash'=>MigrationInitialSource::hash(array_map(fn($v)=>MigrationWebProdPhase2::projectionHash($v,array_keys($v)),$drows)),'dev_matches'=>count($drows),'prod_matches'=>count($prows),'status'=>$status,'original_references'=>MigrationWebProdPhase2::references($source,$prod,$spec,$t,$key)];
                        $entry['dev_rows_scanned']+=count($drows);
                        MigrationWebProdPhase2::bump($entry['counts'],$status);
                        MigrationWebProdPhase2::bump($entry['reference_counts'],$items[array_key_last($items)]['original_references']);
                    }
                    if($items){$s['batches'][]=MigrationWebProdPhase2::batch($dir,sprintf('projection-%06d.json',count($s['batches'])),['kind'=>'HISTORICAL_PROJECTION_REVIEW','table'=>$t,'key_columns'=>$keys,'policy'=>$policy,'rows'=>$items]);$s['projection_cursor']=end($items)['key'];}
                    $done=count($keyRows)<20;
                    if($done&&($entry['dev_rows_scanned']!==$entry['dev_count']||MigrationWebProdPhase2::count($dev,$t)!==$entry['dev_count']))
                        $entry['disposition']='PROJECTION_DEV_DRIFT_REVIEW';
                }
            }
            unset($entry);
            if($done){$s['projection_index']++;$s['projection_cursor']=[];if($s['projection_index']===count($tables))$s['phase']='finished';}
        }
        MigrationLiveAnalysis::atomic($sp,$s);
    }
    $report=['status'=>$s['phase']==='finished'?'FINISHED':'IN_PROGRESS','phase'=>$s['phase'],'run'=>$r['run'],'source_manifest'=>$r['web_manifest'],
        'expected_enrollments'=>$enroll['count'],'processed'=>$s['processed'],'web_counts'=>$s['web_counts']??null,'pages'=>$s['page'],'document_counts'=>$s['counts'],
        'field_review'=>$s['field_review'],'modern_columns'=>$extra,'projections'=>$s['projections'],'go'=>'NO_GO','updated_at'=>gmdate('c')];
    if($s['phase']==='finished'){
        foreach($s['batches'] as $b)MigrationPreparation::read($dir.'/'.$b['file'],16777216,$b['sha256']);
        $plan=['format'=>MigrationWebProdPhase2::FORMAT,'run'=>$r['run'],'binding'=>$binding,'source_manifest'=>$r['web_manifest'],'prod_pin'=>$prodPin,'prod_reader_pin'=>$prodReaderPin,
            'processed'=>$s['processed'],'web_counts'=>$s['web_counts'],'document_counts'=>$s['counts'],'field_review'=>$s['field_review'],'modern_columns'=>$extra,'projections'=>$s['projections'],
            'batches'=>$s['batches'],'authorization'=>'NONE','executable'=>false];
        MigrationLiveAnalysis::atomic($dir.'/plan.json',$plan);$report['plan_sha256']=hash_file('sha256',$dir.'/plan.json');
        $report['batch_count']=count($s['batches']);
    }
    MigrationLiveAnalysis::atomic($dir.'/report.json',$report);$stage='PREPARE';$boot($report['status']);$done=true;echo $s['phase']==='finished'?"WEB_PHASE2_FINISHED\n":"WEB_PHASE2_IN_PROGRESS\n";
}catch(Throwable $e){
    $code=$e instanceof DomainException&&preg_match('/^[A-Z0-9_]+$/D',$e->getMessage())?$e->getMessage():(($e instanceof ParseError)?'PHASE2_PHP_PARSE':(class_exists('MigrationAnalysisDb',false)?MigrationAnalysisDb::error($e):'PHASE2_ERROR'));
    if($active&&$dir!==null)try{
        if(isset($s)&&$code==='PHASE2_SOURCE_DRIFT'){$s['phase']='failed';MigrationLiveAnalysis::atomic($dir.'/state.json',$s);}
        MigrationLiveAnalysis::atomic($dir.'/report.json',['status'=>'ERROR','stage'=>$stage,'code'=>$code,'run'=>$run,'go'=>'NO_GO','updated_at'=>gmdate('c')]);
    }catch(Throwable){}
    $diagnose($code);$done=true;exit(1);
}finally{
    if(is_resource($lock)){flock($lock,LOCK_UN);fclose($lock);}
    if(is_resource($bootLock)){flock($bootLock,LOCK_UN);fclose($bootLock);}
}
