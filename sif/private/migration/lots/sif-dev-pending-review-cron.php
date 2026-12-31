<?php
declare(strict_types=1);
// Independent, observation-only diagnosis of the *excluded* cohorts of the
// sealed SIF transfer. Never rebuild a plan, approve an entry or write a DB.
final class SifDevPendingReview
{
    const FORMAT='SIF_DEV_PENDING_REVIEW_V1';
    static function targets(array $page):array{
        if(($page['table']??null)!=='factura')return [];
        $out=[];
        foreach($page['entries'] as $e){
            if($e['status']==='CANDIDATE_REVIEW')continue;
            SifDevTransfer::check(preg_match('/^DEV_(INVOICE|BRIDGE):([1-9][0-9]{0,17})$/D',$e['key'],$m)===1,'PENDING_TARGET');
            $id=SifDevTransfer::id($m[2]);
            SifDevTransfer::check($id>$page['from']&&$id<=$page['after']&&!isset($out[$e['key']]),'PENDING_TARGET');
            SifDevTransfer::check(preg_match('/^[A-Z][A-Z0-9_]{2,100}$/D',$e['status'])===1
                &&($m[1]==='BRIDGE')===($e['status']==='TRANSFER_BRIDGE_REVIEW'),'PENDING_STATUS');
            $out[$e['key']]=['id'=>$id,'kind'=>$m[1],'status'=>$e['status']];
        }
        return $out;
    }
    static function add(array &$labels,string $label,bool $if):void{if($if)$labels[$label]=true;}
    static function blank(mixed $v):bool{return !is_string($v)||$v==='';}
    static function originalReasons(array $s,array $f):array{
        $r=[];$fields=['num'=>'NUM_VISIBLE','data'=>'DATA_EMISSIO','E_FACT'=>'E_FACT','rao'=>'BILLING_NOM_RAO',
            'cif'=>'BILLING_NIF_CIF','adreca'=>'BILLING_ADRECA','cp'=>'BILLING_CP','poblacio'=>'BILLING_POBLACIO'];
        foreach($fields as $from=>$to){
            $a=$s[$from]??null;$b=$f[$to]??null;
            if($from==='data'&&MigrationPreparation::date($a)&&$b===$a.' 00:00:00')continue;
            self::add($r,'ORIGINAL_DIFF_'.$to,($a===null)!==($b===null)||(string)$a!==(string)$b);
        }
        // Match the exact representation rules of devObservation().
        $cents=static function(mixed $v):?int{
            if(!preg_match('/^(-?)([0-9]{1,10})(?:\.([0-9]{1,2}))?$/D',(string)$v,$m))return null;
            return ($m[1]==='-'?-1:1)*((int)$m[2]*100+(int)str_pad($m[3]??'',2,'0'));
        };
        $a=$cents($s['import']??null);$b=$cents($f['TOTAL']??null);
        self::add($r,'ORIGINAL_TOTAL_MISMATCH_OR_FORMAT',$a===null||$b===null||$a!==$b);
        return $r;
    }
    static function linkReasons(array $links,int $family):array{
        $r=[];
        foreach($links as $l){
            self::add($r,'LINK_LINE_REFERENCE',($l['ID_FACTURA_LINIA']??null)!==null);
            self::add($r,'LINK_DS_ORDER_PRESENT',($l['DS_ORDER']??null)!==null);
            self::add($r,'LINK_VISIBILITY_NONZERO',(int)($l['VISIBLE_ALUMNE']??0)!==0);
            self::add($r,'LINK_FAMILY_DIFFERS',(int)($l['FACTURA_RELACIONADA']??0)!==$family);
        }
        return $r;
    }
    static function bridgeReasons(array $bridges,int $family,bool $members):array{
        $r=[];
        self::add($r,'BRIDGE_ABSENT',count($bridges)===0);
        self::add($r,'BRIDGE_MULTIPLE_ROWS',count($bridges)>1);
        self::add($r,'BRIDGE_SOURCE_FAMILY_ABSENT',$family<=0);
        self::add($r,'BRIDGE_SOURCE_MEMBERS_ABSENT',!$members);
        foreach($bridges as $b){
            self::add($r,'BRIDGE_FAMILY_DIFFERS',(int)($b['FACTURA_RELACIONADA']??0)!==$family);
            self::add($r,'BRIDGE_DOCUMENT_MISSING',self::blank($b['TIPUS_DOCUMENT']??null));
            self::add($r,'BRIDGE_PAYMENT_METHOD_MISSING',self::blank($b['FORMA_PAGAMENT']??null));
        }
        return $r;
    }
    static function rectReasons(array $f,array $rects,array $parents,int $id):array{
        $r=[];
        self::add($r,'RECTIFICATION_RELATION_OR_TYPE',(bool)$rects!==str_starts_with((string)($f['TIPUS_FACTURA']??''),'R'));
        foreach($rects as $x){
            $p=$parents[$x['UUID_FACTURA_RECTIFICADA']]??null;
            self::add($r,'RECTIFICATION_PARENT_MISSING_OR_AMBIGUOUS',$p===null);
            self::add($r,'RECTIFICATION_PARENT_DIFFERS',$p!==null&&!$p['historical']);
            self::add($r,'RECTIFICATION_SELF_REFERENCE',$p!==null&&$p['source_id']===$id);
            self::add($r,'RECTIFICATION_MODE',!in_array($x['MODE_RECTIFICACIO']??null,['I','S'],true));
            self::add($r,'RECTIFICATION_REASON_MISSING',!is_string($x['MOTIU']??null)||trim($x['MOTIU'])==='');
            self::add($r,'RECTIFICATION_DETAILS_PRESENT',($x['DETAILS']??null)!==null);
        }
        return $r;
    }
    static function classify(array $target,?array $f,array $claims,?array $s,array $links,array $bridges,bool $members,array $rects,array $parents):array{
        $status=$target['status'];$r=[];
        if($f===null)return ['DEV_ROW_NO_LONGER_PRESENT'];
        if($status==='EXCLUDED_NATIVE_OR_TEST')return ['EXCLUDED_BY_EXISTING_POLICY'];
        if(count($claims)!==1||($claims[0]['SOURCE_TYPE']??null)!=='HISTORIC_WEB_FACTURES'||$s===null)return ['ORIGINAL_CLAIM_MISSING_OR_AMBIGUOUS'];
        $id=(int)$s['id'];$family=(int)$s['factura_relacionada'];
        if($target['kind']==='BRIDGE')$r=self::bridgeReasons($bridges,$family,$members);
        elseif($status==='TRANSFER_LINK_EXTRA')$r=self::linkReasons($links,$family);
        elseif($status==='TRANSFER_ORIGINAL_DIFFERS'){
            if(!SifDevTransfer::originalMatch($s,$f))$r=self::originalReasons($s,$f)?:['ORIGINAL_STATUS_OR_OTHER_MISMATCH'=>true];
        }elseif($status==='TRANSFER_EXTRA_FISCAL_FIELDS_REVIEW'){
            foreach(['DATA_OPERACIO','BILLING_PROVINCIA','BILLING_EMAIL','DESCRIPCIO_OPERACIO'] as $k)
                self::add($r,'EXTRA_'.$k,!array_key_exists($k,$f)||$f[$k]!==null);
        }elseif($status==='TRANSFER_RECTIFICATION_REVIEW')$r=self::rectReasons($f,$rects,$parents,$id);
        elseif($status==='LEGACY_INVOICE'){
            self::add($r,'LEGACY_EXCLUDED_2015_SL',($s['any']??null)==='2015'&&strtoupper((string)$s['entitat'])==='SL');
            self::add($r,'LEGACY_INVALID_SEQUENCE',(int)($s['ordre']??0)<=0||$s['num']!==$s['tipus'].$s['any'].'/'.(int)$s['ordre']);
            self::add($r,'LEGACY_DATE_YEAR_MISMATCH',substr((string)$s['data'],0,4)!==$s['any']);
            self::add($r,'LEGACY_E_FACT_FORMAT',!in_array($s['E_FACT'],['0','1'],true));
            self::add($r,'LEGACY_BEFORE_PAYMENT_MEMBER_CHECK',(int)$f['EMESA_ABANS_COBRAMENT']===1&&!$members);
        }else $r=['OTHER_EXISTING_GUARD'=>true];
        $codes=array_keys($r);sort($codes,SORT_STRING);
        // Changed observations cannot convert an exclusion into an approval.
        return $codes?:['NOT_REPRODUCED_OR_OTHER_GUARD_REQUIRES_NEW_REVIEW'];
    }
    static function aggregate(array &$counts,array $target,array $codes):void{
        $kind=$target['kind'];$status=$target['status'];$c=&$counts[$kind][$status];
        $c['records']=($c['records']??0)+1;
        foreach($codes as $k)$c['reasons'][$k]=($c['reasons'][$k]??0)+1;
        $combo=implode('+',$codes);$c['combinations'][$combo]=($c['combinations'][$combo]??0)+1;
    }
    static function selectFamilies(PDO $g,array $families):array{
        $out=[];
        foreach(array_chunk(array_values(array_unique(array_filter($families,fn($v)=>(int)$v>0))),200) as $ids){
            $rows=SifDevTransfer::read($g,'SELECT DISTINCT FACTURA_RELACIONADA FROM inscripcions WHERE FACTURA_RELACIONADA IN ('.implode(',',array_fill(0,count($ids),'?')).')',$ids);
            foreach($rows as $r)$out[(int)$r['FACTURA_RELACIONADA']]=true;
        }
        return $out;
    }
    static function inspect(PDO $dev,PDO $gest,PDO $web,array $targets,array &$counts):void{
        if(!$targets)return;
        $f=array_column(SifDevTransfer::select($dev,'factura','ID',array_column($targets,'id')),null,'ID');
        $uuids=array_column($f,'UUID_FACTURA');
        $claims=SifDevTransfer::group(SifDevTransfer::select($dev,'historical_invoice_legacy_coverage','UUID_FACTURA',$uuids),'UUID_FACTURA');
        $flat=array_merge(...array_values($claims?:[[]]));
        $sources=array_column(SifDevTransfer::select($gest,'factures','id',array_column($flat,'SOURCE_ID')),null,'id');
        $families=self::selectFamilies($gest,array_column($sources,'factura_relacionada'));
        $links=SifDevTransfer::group(SifDevTransfer::select($dev,'fact_rels','UUID_FACTURA',$uuids),'UUID_FACTURA');
        $bridges=SifDevTransfer::group(SifDevTransfer::select($web,'fact_rels','SIF_UUID_FACTURA',$uuids),'SIF_UUID_FACTURA');
        $rects=SifDevTransfer::group(SifDevTransfer::select($dev,'factura_rectificacio','UUID_FACTURA_RECTIFICATIVA',$uuids),'UUID_FACTURA_RECTIFICATIVA');
        $parentIds=array_unique(array_column(array_merge(...array_values($rects?:[[]])),'UUID_FACTURA_RECTIFICADA'));
        $pf=array_column(SifDevTransfer::select($dev,'factura','UUID_FACTURA',$parentIds),null,'UUID_FACTURA');
        $pc=SifDevTransfer::group(SifDevTransfer::select($dev,'historical_invoice_legacy_coverage','UUID_FACTURA',$parentIds),'UUID_FACTURA');
        $ps=array_column(SifDevTransfer::select($gest,'factures','id',array_column(array_merge(...array_values($pc?:[[]])),'SOURCE_ID')),null,'id');
        $parents=[];
        foreach($pc as $uuid=>$c)if(count($c)===1&&isset($pf[$uuid],$ps[$c[0]['SOURCE_ID']]))$parents[$uuid]=[
            'source_id'=>(int)$c[0]['SOURCE_ID'],'historical'=>SifDevTransfer::originalMatch($ps[$c[0]['SOURCE_ID']],$pf[$uuid])];
        foreach($targets as $target){
            $row=$f[$target['id']]??null;$u=$row['UUID_FACTURA']??'';
            $c=$claims[$u]??[];$source=count($c)===1?($sources[$c[0]['SOURCE_ID']]??null):null;
            $codes=self::classify($target,$row,$c,$source,$links[$u]??[],$bridges[$u]??[],
                isset($families[(int)($source['factura_relacionada']??0)]),$rects[$u]??[],$parents);
            self::aggregate($counts,$target,$codes);
        }
    }
    static function reconcile(array $counts,array $sealed):void{
        $expected=$sealed['factura']??[];unset($expected['CANDIDATE_REVIEW']);
        $actual=[];
        foreach($counts as $kind=>$cohorts)foreach($cohorts as $k=>$v){
            SifDevTransfer::check(!isset($actual[$k])&&$v['records']===array_sum($v['combinations']),'PENDING_COUNT');
            $actual[$k]=$v['records'];
        }
        ksort($expected);ksort($actual);SifDevTransfer::check($expected===$actual,'PENDING_COUNT');
    }
}
// Include the pure diagnostic class in tests without entering the CLI.
if(realpath($_SERVER['SCRIPT_FILENAME']??'')!==__FILE__)return;
if(PHP_SAPI!=='cli'||$argc!==1)exit(1);
define('PRISMA_MIGRATION_ANALYSIS',true);
define('PRISMA_BATCH_PRIVATE',true);
ini_set('display_errors','0');umask(0077);
$lock=null;$active=false;$root=null;$run=null;$stage='BOOT';$state=null;$done=false;
require_once __DIR__.'/sif-dev-transfer.php';
$C=SifDevPendingReview::class;
$report=static function(string $status,?string $code=null)use(&$root,&$run,&$stage,&$state,$C):void{
    MigrationLiveAnalysis::atomic($root.'/report.json',['format'=>$C::FORMAT,'status'=>$status,'go'=>'NO_GO',
        'run'=>$run,'stage'=>$stage,'code'=>$code,'manifest'=>$state['manifest']??null,'pages_processed'=>$state['page']??0,
        'pages_total'=>$state['total']??null,'counts'=>$state['counts']??[],'source_frozen'=>false,'production_writes'=>0,'approvals'=>0]);
};
register_shutdown_function(static function()use(&$active,&$done,&$stage,$report):void{
    if($active&&!$done)try{$report('ERROR','UNEXPECTED_EXIT');}catch(Throwable){}
});
try{
    $parent=dirname(__DIR__,2).'/migration-data';MigrationPreparation::privateDir($parent);
    $root=$parent.'/sif-dev-pending-review';MigrationPreparation::privateDir($root);
    SifDevTransfer::check(!is_link($root.'/lock'),'PATH');$lock=fopen($root.'/lock','c');
    SifDevTransfer::check(is_resource($lock),'LOCK');if(!flock($lock,LOCK_EX|LOCK_NB)){echo "SIF_DEV_PENDING_REVIEW_BUSY\n";exit;}
    $active=true;$report('IN_PROGRESS');
    $stage='CONFIG';$pay=dirname(__DIR__,3);require_once $pay.'/config/load-runtime-secrets.php';
    SifDevTransfer::check(getenv('SIF_ENV')==='development','TRANSFER_DEV_ONLY');
    $cfg=__DIR__.'/analysis.local.php';MigrationLiveAnalysis::sourceConfigPrivate($cfg);$c=require $cfg;MigrationLiveAnalysis::validate($c);
    $run=$c['sif_transfer_run']??$c['run'];SifDevTransfer::check(MigrationLiveAnalysis::validRun($run),'TRANSFER_RUN');
    SifDevTransfer::check(in_array(MigrationLiveAnalysis::sourceMode($c),['direct','direct-existing-account'],true),'TRANSFER_SOURCE_MODE');
    $stage='SEALED_INPUT';$dir=$parent.'/sif-dev-transfer/'.$run;
    foreach([$parent.'/sif-dev-transfer',$dir] as $path)
        SifDevTransfer::check(is_dir($path)&&realpath($path)===$path&&!is_link($path)&&(fileperms($path)&0077)===0,'PATH');
    MigrationLiveAnalysis::sourceConfigPrivate($dir.'/manifest.json');
    $manifest=MigrationPreparation::read($dir.'/manifest.json');$digest=$manifest['manifest']??null;unset($manifest['manifest']);
    SifDevTransfer::check($manifest['format']===SifDevTransfer::FORMAT&&$manifest['run']===$run
        &&$manifest['approved']===false&&($manifest['record_policy']??null)===MigrationDocumentPlan::RECORD_POLICY
        &&$digest===SifDevTransfer::hash($manifest)&&is_array($manifest['pages']??null)&&array_is_list($manifest['pages']),'TRANSFER_MANIFEST');
    $work=$root.'/'.$run;MigrationPreparation::privateDir($work);$statePath=$work.'/'.$digest.'.json';
    $state=is_file($statePath)?MigrationPreparation::read($statePath):['manifest'=>$digest,'page'=>0,'total'=>count($manifest['pages']),'counts'=>[]];
    SifDevTransfer::check($state['manifest']===$digest&&$state['total']===count($manifest['pages'])
        &&is_int($state['page'])&&$state['page']>=0&&$state['page']<=$state['total'],'PENDING_RESUME');
    if($state['page']<$state['total']){
        $stage='READ_ONLY_CONNECTIONS';$report('IN_PROGRESS');
        [$db,$pins]=MigrationAnalysisDb::open($c);
        $dev=$db['sif_dev'];$gest=$db['gestio'];$web=$db['web_dev'];
        foreach([$dev,$gest,$web] as $d){
            SifDevTransfer::check($d->exec("SET SESSION time_zone='+00:00'")!==false&&$d->query('SELECT @@session.time_zone')->fetchColumn()==='+00:00','TRANSFER_CLOCK');
            if(!$d->inTransaction())SifDevTransfer::check($d->exec('START TRANSACTION READ ONLY')!==false&&$d->inTransaction(),'TRANSFER_READ_ONLY');
        }
        $server=$gest->query('SELECT @@server_uuid')->fetchColumn();
        $map=MigrationLiveAnalysis::map();$memberColumns=$map['inscripcions']['cols'];
        $pin=SifDevTransfer::hash([$pins['gestio'],$pins['sif_dev'],$pins['web_dev'],$server,$memberColumns,SifDevTransfer::FORMAT,MigrationDocumentPlan::RECORD_POLICY]);
        SifDevTransfer::check($server===$manifest['source_server']&&$pin===$manifest['binding'],'PENDING_SOURCE_PIN');
        $stage='SCAN';$start=microtime(true);
        while($state['page']<$state['total']){
            $p=$manifest['pages'][$state['page']];
            SifDevTransfer::check(preg_match('/^page-[0-9]{7}\.json$/D',$p['file'])===1,'TRANSFER_PAGE');
            $page=MigrationPreparation::read($dir.'/'.$p['file'],33554432,$p['sha256']);
            SifDevTransfer::check($page['format']===SifDevTransfer::FORMAT&&count($page['entries'])===$p['n'],'TRANSFER_PAGE');
            $C::inspect($dev,$gest,$web,$C::targets($page),$state['counts']);
            $state['page']++;MigrationLiveAnalysis::atomic($statePath,$state);$report('IN_PROGRESS');
            if(microtime(true)-$start>=min(12,$c['budget_seconds']))break;
        }
    }
    if($state['page']===$state['total']){
        $stage='RECONCILE';$C::reconcile($state['counts'],$manifest['counts']);$report('FINISHED');
        $done=true;echo "SIF_DEV_PENDING_REVIEW_FINISHED\n";
    }else{$done=true;$report('IN_PROGRESS');echo "SIF_DEV_PENDING_REVIEW_IN_PROGRESS\n";}
}catch(Throwable $e){
    $code=SifDevTransfer::reason($e);
    if($active&&$root)try{$report('ERROR',$code);}catch(Throwable){}
    $done=true;error_log('SIF_DEV_PENDING_REVIEW '.$code.' '.$stage);echo "SIF_DEV_PENDING_REVIEW_ERROR ".$code."\n";exit(1);
}finally{if(is_resource($lock)){flock($lock,LOCK_UN);fclose($lock);}}
