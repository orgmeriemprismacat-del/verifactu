<?php
declare(strict_types=1);
// Only aggregate observations of the sealed third plan's unresolved entries.
// No migration candidates, raw DETAILS, UUIDs, IDs or database writes.
final class SifDevRemainderInspect
{
    const FORMAT='SIF_DEV_REMAINDER_INSPECT_V1';
    static function add(array &$c,string $k,int $n=1):void{$c[$k]=($c[$k]??0)+$n;}
    static function targets(array $page):array{
        SifDevTransfer::check(($page['table']??null)==='factura'&&is_array($page['entries']??null),'REMAINDER_INSPECT_PAGE');
        return array_values(array_filter($page['entries'],fn($e)=>!in_array($e['status'],['CANDIDATE_REVIEW','SUPPLEMENT_PRIOR_SELECTED'],true)));
    }
    static function key(string $k):string{
        // Keys are metadata only when they are conventional identifiers; omit
        // dynamic keys and do not emit any string or number value from DETAILS.
        if(strlen($k)<=50&&preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/D',$k)
            &&preg_match('/(?:factur|rectif|origin|parent|source|legacy|historic|migr|uuid|(?:^|_)id(?:_|$)|idpag|num|data|date|time|tipus|type|mod|rea|motiu|detail|import|amount|total|iva|base|status|estat|version|reference|referencia|order|comanda|payment|cobrament|inscrip|line|linia|family|familia|note|descrip|proof|evid|hash|relation|link|target|method|metode|country|pais|code|codi|discount|desc|currency|before|after|reason|user|actor|channel|amount|sum|count)/i',$k))return $k;
        return '<other-key>';
    }
    static function scalar(mixed $v,array $refs):string{
        if(is_string($v)){
            if(preg_match('/[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}/i',$v)){
                if($v===($refs['child_uuid']??null))return 'CHILD_UUID';
                if($v===($refs['parent_uuid']??null))return 'PARENT_UUID';
                return 'OTHER_OR_EMBEDDED_UUID';
            }
            if(preg_match('/^\d{1,18}$/D',$v))return 'NUMERIC_STRING';
            if(preg_match('/^[A-Z]\d{4}\/\d+$/D',$v))return 'DOCUMENT_NUMBER';
            if(preg_match('/^\d{4}-\d{2}-\d{2}(?:[ T].*)?$/D',$v))return 'DATE_STRING';
            return $v===''?'EMPTY_STRING':'STRING';
        }
        return $v===null?'NULL':(is_int($v)?'INTEGER':(is_float($v)?'DECIMAL':(is_bool($v)?'BOOLEAN':'OTHER')));
    }
    static function scanValue(mixed $v,string $path,array $refs,array &$fields,int &$budget,int $depth=0):void{
        if($budget<=0)return;$budget--;
        if($depth>8){self::add($fields,$path.':DEPTH_LIMIT');return;}
        if(is_object($v)){
            self::add($fields,$path.':OBJECT');
            foreach(get_object_vars($v) as $k=>$x)self::scanValue($x,$path.'.'.self::key((string)$k),$refs,$fields,$budget,$depth+1);
        }elseif(is_array($v)){
            self::add($fields,$path.':LIST');
            foreach($v as $x)self::scanValue($x,$path.'[]',$refs,$fields,$budget,$depth+1);
        }else self::add($fields,$path.':'.self::scalar($v,$refs));
    }
    static function detail(mixed $v,array $refs):array{
        if($v===null)return ['kind'=>'ABSENT','fields'=>[]];
        if(!is_string($v)||strlen($v)>65535||preg_match('//u',$v)!==1)return ['kind'=>'INVALID_TEXT','fields'=>[]];
        if(!preg_match('/^\s*[\[{]/',$v))return ['kind'=>MigrationDocumentPlan::historicalRectificationDetail($v)?'TEXT_PRESERVABLE':'TEXT_REVIEW','fields'=>[]];
        try{$parsed=json_decode($v,false,32,JSON_THROW_ON_ERROR);}catch(JsonException){return ['kind'=>'INVALID_JSON','fields'=>[]];}
        if(!is_array($parsed)&&!is_object($parsed))return ['kind'=>'INVALID_JSON','fields'=>[]];
        $budget=300;$fields=[];self::scanValue($parsed,'$', $refs,$fields,$budget);
        ksort($fields,SORT_STRING);
        return ['kind'=>$budget<=0?'STRUCTURE_LIMIT':'STRUCTURED','fields'=>$fields];
    }
    static function memberRelation(?array $m,array $link,int $family):string{
        if($m===null)return 'ABSENT';
        $f=(int)$m['FACTURA_RELACIONADA'];$l=(int)$link['family'];
        $side=$f===$family?'SOURCE_FAMILY':($f===$l?'LINK_FAMILY':'OTHER_FAMILY');
        return $side.((int)$m['IDPAG']===(int)$link['idpag']?'_IDPAG_MATCH':'_IDPAG_DIFFERS');
    }
    static function familySide(int $family,int $link):string{
        return ($family>0?'SOURCE_POSITIVE':'SOURCE_ZERO').($link>0?'_LINK_POSITIVE':'_LINK_ZERO');
    }
    static function inspect(PDO $dev,PDO $gest,PDO $web,array $targets,array &$counts):void{
        $reviews=[];
        foreach($targets as $i=>$e){
            $status=$e['status'];SifDevTransfer::check(is_string($status)&&preg_match('/^[A-Z][A-Z0-9_]{2,100}$/D',$status),'REMAINDER_INSPECT_STATUS');
            self::add($counts['entries'],$status);
            $r=$e['review']??[];
            if(!isset($r['dev_id'])||!is_int($r['dev_id'])||$r['dev_id']<1){self::add($counts['no_dev_identity'],$status);continue;}
            $reviews[$i]=$r;
        }
        if(!$reviews)return;
        $f=array_column(SifDevTransfer::select($dev,'factura','ID',array_column($reviews,'dev_id')),null,'ID');
        $uuids=array_column($f,'UUID_FACTURA');
        $claims=SifDevTransfer::group(SifDevTransfer::select($dev,'historical_invoice_legacy_coverage','UUID_FACTURA',$uuids),'UUID_FACTURA');
        $sourceIds=array_values(array_unique(array_filter(array_column($reviews,'source_id'),fn($id)=>is_int($id)&&$id>0)));
        $sources=array_column(SifDevTransfer::select($gest,'factures','id',$sourceIds),null,'id');
        $families=SifDevPendingReview::selectFamilies($gest,array_column($sources,'factura_relacionada'));
        $rects=SifDevTransfer::group(SifDevTransfer::select($dev,'factura_rectificacio','UUID_FACTURA_RECTIFICATIVA',$uuids),'UUID_FACTURA_RECTIFICATIVA');
        $memberIds=[];
        foreach($reviews as $r)foreach($r['different_links']??[] as $l)
            if(($l['source_type']??null)==='INSCRIPCIO')$memberIds[]=SifDevTransfer::id($l['source_id']);
        $gm=array_column(SifDevTransfer::select($gest,'inscripcions','ID',$memberIds),null,'ID');
        $wm=array_column(SifDevTransfer::select($web,'inscripcions','ID',$memberIds),null,'ID');
        foreach($reviews as $i=>$r){
            $status=$targets[$i]['status'];$row=$f[$r['dev_id']]??null;
            $source=$sources[$r['source_id']??'']??null;
            $uuid=$row['UUID_FACTURA']??'';$claim=$claims[$uuid]??[];
            if($row===null||$source===null||count($claim)!==1||$claim[0]['SOURCE_TYPE']!=='HISTORIC_WEB_FACTURES'||(int)$claim[0]['SOURCE_ID']!==$r['source_id']){
                self::add($counts['observation_drift'],$status);continue;
            }
            $family=(int)$source['factura_relacionada'];
            if($family!==(int)($r['family']??-1)){self::add($counts['observation_drift'],$status);continue;}
            if($status==='LEGACY_INVOICE'){
                $codes=SifDevPendingReview::classify(['kind'=>'INVOICE','status'=>$status],$row,$claim,$source,[],[],isset($families[$family]),[],[]);
                foreach($codes as $k)self::add($counts['legacy_reasons'],$k);
            }
            if($status==='TRANSFER_LINK_EXTRA'){
                if(!$r['different_links'])self::add($counts['family_patterns'],'NO_FAMILY_DIFFERENCE_IN_SEALED_REVIEW');
                foreach($r['different_links'] as $l){
                    $type=match($l['source_type']??''){'HISTORIC_WEB_FACTURES'=>'HISTORIC','INSCRIPCIO'=>'MEMBER',default=>'OTHER'};
                    $side=self::familySide($family,(int)$l['family']);self::add($counts['family_patterns'],$type.'_'.$side);
                    if($type==='HISTORIC'&&(int)$l['family']===(int)$source['id'])self::add($counts['family_patterns'],'HISTORIC_LINK_EQUALS_SOURCE_ID');
                    if($type==='MEMBER'){
                        $id=(int)$l['source_id'];
                        self::add($counts['member_legacy'],'GESTIO_'.self::memberRelation($gm[$id]??null,$l,$family));
                        self::add($counts['member_legacy'],'WEB_DEV_'.self::memberRelation($wm[$id]??null,$l,$family));
                    }
                }
            }
            if($status==='TRANSFER_BRIDGE_REVIEW'){
                $method=MigrationDocumentPlan::originalMethod($source)!==null?'METHOD_AVAILABLE':'METHOD_MISSING';
                $membership=isset($families[$family])?'MEMBERS_PRESENT':'MEMBERS_ABSENT';
                self::add($counts['bridge_patterns'],$method.'_'.$membership);
            }
            if($status==='TRANSFER_RECTIFICATION_METADATA'||$status==='TRANSFER_RECTIFICATION_PARENT'||$status==='TRANSFER_RECTIFICATION_REVIEW'){
                $rs=$rects[$uuid]??[];
                if(!$rs)self::add($counts['rectification_kinds'],'NO_LINK');
                foreach($rs as $x){
                    $mode=in_array($x['MODE_RECTIFICACIO'],['DIFERENCIES','SUBSTITUCIO'],true)?$x['MODE_RECTIFICACIO']:'OTHER_MODE';
                    self::add($counts['rectification_modes'],$mode);
                    $d=self::detail($x['DETAILS'],['child_uuid'=>$uuid,'parent_uuid'=>$x['UUID_FACTURA_RECTIFICADA']]);
                    self::add($counts['rectification_kinds'],$d['kind']);
                    foreach($d['fields'] as $k=>$n){
                        if(count($counts['details_fields'])>=500&&!isset($counts['details_fields'][$k]))$k='OTHER_PATH_LIMIT';
                        self::add($counts['details_fields'],$k,$n);
                    }
                }
            }
        }
    }
    static function emptyCounts():array{
        return array_fill_keys(['entries','no_dev_identity','observation_drift','legacy_reasons','family_patterns','member_legacy','bridge_patterns','rectification_modes','rectification_kinds','details_fields'],[]);
    }
    static function reconcile(array $counts,array $manifest):void{
        $expected=$manifest['counts']['factura'];unset($expected['CANDIDATE_REVIEW'],$expected['SUPPLEMENT_PRIOR_SELECTED']);
        $actual=$counts['entries'];ksort($expected);ksort($actual);
        SifDevTransfer::check($actual===$expected,'REMAINDER_INSPECT_COUNT');
    }
}
if(realpath($_SERVER['SCRIPT_FILENAME']??'')!==__FILE__)return;
if(PHP_SAPI!=='cli'||$argc!==1)exit(1);
define('PRISMA_MIGRATION_ANALYSIS',true);define('PRISMA_BATCH_PRIVATE',true);
ini_set('display_errors','0');umask(0077);
require_once __DIR__.'/sif-dev-transfer.php';require_once __DIR__.'/sif-dev-pending-review-cron.php';
$C=SifDevRemainderInspect::class;
$root=null;$state=null;$run=null;$lock=null;$active=false;$done=false;$stage='BOOT';$digest=null;
$report=static function(string $status,?string $code=null)use(&$root,&$state,&$run,&$stage,&$digest,$C):void{
    MigrationLiveAnalysis::atomic($root.'/report.json',['format'=>$C::FORMAT,'status'=>$status,'go'=>'NO_GO','run'=>$run,
        'stage'=>$stage,'code'=>$code,'manifest'=>$digest,'pages_processed'=>$state['cursor']??0,'pages_total'=>$state['total']??null,
        'counts'=>$state['counts']??[],'source_frozen'=>false,'production_writes'=>0,'approvals'=>0]);
};
register_shutdown_function(static function()use(&$active,&$done,$report):void{if($active&&!$done)try{$report('ERROR','UNEXPECTED_EXIT');}catch(Throwable){}});
try{
    $parent=dirname(__DIR__,2).'/migration-data';MigrationPreparation::privateDir($parent);
    $root=$parent.'/sif-dev-remainder-inspect';MigrationPreparation::privateDir($root);
    SifDevTransfer::check(!is_link($root.'/lock'),'PATH');$lock=fopen($root.'/lock','c');SifDevTransfer::check(is_resource($lock),'LOCK');
    if(!flock($lock,LOCK_EX|LOCK_NB)){echo "SIF_DEV_REMAINDER_INSPECT_BUSY\n";exit;}
    $active=true;$stage='CONFIG';$report('IN_PROGRESS');
    $pay=dirname(__DIR__,3);require_once $pay.'/config/load-runtime-secrets.php';
    SifDevTransfer::check(getenv('SIF_ENV')==='development','TRANSFER_DEV_ONLY');
    $cfg=__DIR__.'/analysis.local.php';MigrationLiveAnalysis::sourceConfigPrivate($cfg);$c=require $cfg;MigrationLiveAnalysis::validate($c);
    $run=$c['sif_remainder_run']??null;SifDevTransfer::check(MigrationLiveAnalysis::validRun($run),'TRANSFER_RUN');
    SifDevTransfer::check(in_array(MigrationLiveAnalysis::sourceMode($c),['direct','direct-existing-account'],true),'TRANSFER_SOURCE_MODE');
    $stage='SEALED_INPUT';$base=$parent.'/sif-dev-transfer';
    $sealed=static function(string $id)use($base):array{
        SifDevTransfer::check(MigrationLiveAnalysis::validRun($id),'TRANSFER_RUN');$dir=$base.'/'.$id;
        foreach([$base,$dir] as $path)SifDevTransfer::check(is_dir($path)&&realpath($path)===$path&&!is_link($path)&&(fileperms($path)&0077)===0,'PATH');
        MigrationLiveAnalysis::sourceConfigPrivate($dir.'/manifest.json');$m=MigrationPreparation::read($dir.'/manifest.json');
        $d=$m['manifest']??null;unset($m['manifest']);
        SifDevTransfer::check($m['format']===SifDevTransfer::FORMAT&&$m['run']===$id&&$m['approved']===false
            &&($m['record_policy']??null)===MigrationDocumentPlan::RECORD_POLICY&&$d===SifDevTransfer::hash($m)
            &&array_is_list($m['pages']),'TRANSFER_MANIFEST');
        return [$dir,$m,$d];
    };
    [$dir,$manifest,$digest]=$sealed($run);
    [, $first,$firstHash]=$sealed($manifest['supplement_source_run']??'');
    [, $second,$secondHash]=$sealed($manifest['supplement_previous_run']??'');
    SifDevTransfer::check(($manifest['supplement_of']??null)===$firstHash&&($manifest['supplement_previous']??null)===$secondHash
        &&($second['supplement_of']??null)===$firstHash&&$first['source_server']===$manifest['source_server']
        &&$manifest['binding']===SifDevTransfer::hash(['SIF_DEV_REMAINDER_TRANSFER_V1',$firstHash,$run,$secondHash]),'REMAINDER_INSPECT_BINDING');
    $work=$root.'/'.$run;MigrationPreparation::privateDir($work);$statePath=$work.'/'.$digest.'.json';
    $state=is_file($statePath)?MigrationPreparation::read($statePath):['manifest'=>$digest,'cursor'=>0,'total'=>count($manifest['pages']),'counts'=>$C::emptyCounts()];
    SifDevTransfer::check($state['manifest']===$digest&&$state['total']===count($manifest['pages'])&&is_int($state['cursor'])
        &&$state['cursor']>=0&&$state['cursor']<=$state['total'],'REMAINDER_INSPECT_RESUME');
    if($state['cursor']<$state['total']){
        $stage='READ_ONLY_CONNECTIONS';$report('IN_PROGRESS');
        [$db,$pins]=MigrationAnalysisDb::open($c);$dev=$db['sif_dev'];$gest=$db['gestio'];$web=$db['web_dev'];
        foreach([$dev,$gest,$web] as $d){
            SifDevTransfer::check($d->exec("SET SESSION time_zone='+00:00'")!==false&&$d->query('SELECT @@session.time_zone')->fetchColumn()==='+00:00','TRANSFER_CLOCK');
            if(!$d->inTransaction())SifDevTransfer::check($d->exec('START TRANSACTION READ ONLY')!==false&&$d->inTransaction(),'TRANSFER_READ_ONLY');
        }
        $server=$gest->query('SELECT @@server_uuid')->fetchColumn();$map=MigrationLiveAnalysis::map();$cols=$map['inscripcions']['cols'];
        $pin=SifDevTransfer::hash([$pins['gestio'],$pins['sif_dev'],$pins['web_dev'],$server,$cols,SifDevTransfer::FORMAT,MigrationDocumentPlan::RECORD_POLICY]);
        SifDevTransfer::check($server===$first['source_server']&&$pin===$first['binding'],'REMAINDER_INSPECT_PIN');
        $stage='SCAN';$start=microtime(true);
        while($state['cursor']<$state['total']){
            $cursor=$state['cursor'];$targets=[];
            // Bound and group tiny residual pages so that remote database
            // round-trips are not repeated for each individual old page.
            do{
                $p=$manifest['pages'][$cursor];SifDevTransfer::check(preg_match('/^page-[0-9]{7}\.json$/D',$p['file'])===1,'TRANSFER_PAGE');
                $page=MigrationPreparation::read($dir.'/'.$p['file'],33554432,$p['sha256']);
                SifDevTransfer::check($page['format']===SifDevTransfer::FORMAT&&count($page['entries'])===$p['n'],'TRANSFER_PAGE');
                array_push($targets,...$C::targets($page));$cursor++;
            }while($cursor<$state['total']&&count($targets)<100&&$cursor-$state['cursor']<20);
            $C::inspect($dev,$gest,$web,$targets,$state['counts']);
            $state['cursor']=$cursor;MigrationLiveAnalysis::atomic($statePath,$state);
            if(microtime(true)-$start>=min(12,$c['budget_seconds']))break;
        }
    }
    if($state['cursor']===$state['total']){
        $stage='RECONCILE';$C::reconcile($state['counts'],$manifest);$report('FINISHED');$done=true;echo "SIF_DEV_REMAINDER_INSPECT_FINISHED\n";
    }else{$done=true;$report('IN_PROGRESS');echo "SIF_DEV_REMAINDER_INSPECT_IN_PROGRESS\n";}
}catch(Throwable $e){
    $code=SifDevTransfer::reason($e);
    if($active&&$root)try{$report('ERROR',$code);}catch(Throwable){}
    $done=true;error_log('SIF_DEV_REMAINDER_INSPECT '.$code.' '.$stage);echo "SIF_DEV_REMAINDER_INSPECT_ERROR ".$code."\n";exit(1);
}finally{if(is_resource($lock)){flock($lock,LOCK_UN);fclose($lock);}}
