<?php
declare(strict_types=1);
// CLI only; same source credential and READ ONLY transaction as initial-source.
// Optional isolated SIF DEV read for comparison only; never used as production evidence.
// No PROD destination credentials, no compiler, no permit, no apply.
if(PHP_SAPI!=='cli'||$argc!==1)exit(1);
define('PRISMA_MIGRATION_ANALYSIS',true);
ini_set('display_errors','0');umask(0077);
require_once __DIR__.'/production-check.php';
require_once __DIR__.'/initial-evidence.php';
$root=dirname(__DIR__,2).'/migration-data';$base=$root.'/initial-source';$lock=null;$active=false;$run=null;$dir=null;$s=null;$canReport=false;
try{
    $pay=dirname(__DIR__,3);require_once $pay.'/config/load-runtime-secrets.php';
    MigrationInitialEvidence::check(getenv('SIF_ENV')==='development','INITIAL_DEV_ONLY');
    $cfg=__DIR__.'/analysis.local.php';MigrationLiveAnalysis::sourceConfigPrivate($cfg);$c=require $cfg;MigrationLiveAnalysis::validate($c);
    $mode=MigrationLiveAnalysis::sourceMode($c);MigrationInitialEvidence::check(in_array($mode,['direct','direct-existing-account'],true),'INITIAL_SOURCE_MODE');
    $run=$c['initial_run']??$c['run'];MigrationInitialEvidence::check(MigrationLiveAnalysis::validRun($run),'INITIAL_RUN');
    foreach([$root,$base,$base.'/'.$run] as $path)
        MigrationInitialEvidence::check(is_dir($path)&&!is_link($path)&&realpath($path)===$path&&(fileperms($path)&0077)===0,'PATH');
    $canReport=true;
    $dir=$base.'/'.$run.'/'.MigrationInitialEvidence::DIRECTORY;MigrationPreparation::privateDir($dir);
    MigrationInitialEvidence::check(!is_link($dir.'/lock')&&!is_link($dir.'/state.json'),'PATH');
    $lock=fopen($dir.'/lock','c');MigrationInitialEvidence::check(is_resource($lock),'PATH');
    if(!flock($lock,LOCK_EX|LOCK_NB)){echo "INITIAL_EVIDENCE_BUSY\n";exit;}
    $active=true;
    $full=MigrationLiveAnalysis::map();$map=array_map(fn($m)=>['pk'=>$m['pk'],'cols'=>$m['cols']],MigrationProductionCheck::map($full));
    $sourceState=MigrationPreparation::read($base.'/'.$run.'/state.json',33554432);
    $db=MigrationAnalysisDb::connect($c['source'],'gestio',(string)($c['source_ca']??''));
    $pin=MigrationAnalysisDb::prepareSource($db,$mode);
    $identity=MigrationAnalysisDb::query($db,'SELECT @@server_uuid AS server,DATABASE() AS db')[0];
    $manifest=array_intersect_key($sourceState,array_flip(['format','source','server','page_size','map','finished','tables']));
    MigrationInitialSource::groups($manifest,$map,$identity['server']);
    MigrationInitialEvidence::check($identity['db']==='gestio'&&$sourceState['pin']===$pin&&$sourceState['run']===$run,'EVIDENCE_SOURCE_IDENTITY');
    $invoicePages=$sourceState['invoice_pages'];$invoiceTotal=$sourceState['invoice_count'];
    MigrationInitialEvidence::check(is_int($invoiceTotal)&&$invoiceTotal>=0&&is_array($invoicePages)&&array_is_list($invoicePages)
        &&array_sum(array_column($invoicePages,'n'))===$invoiceTotal,'EVIDENCE_INVOICE_INDEX');
    $snapshot=MigrationInitialEvidence::hash([$manifest,$invoicePages,$invoiceTotal,$pin]);
    $statePath=$dir.'/state.json';
    $s=is_file($statePath)?MigrationPreparation::read($statePath,8388608):[
        'format'=>MigrationInitialEvidence::FORMAT,'source'=>'gestio','snapshot'=>$snapshot,'run'=>$run,
        'as_of'=>(new DateTimeImmutable('now',new DateTimeZone('Europe/Madrid')))->format('Y-m-d'),
        'phase'=>'members','index'=>0,'members'=>[],'groups'=>[],'families'=>[],'fiscal'=>[],'member_count'=>0,'group_member_count'=>0,
        'invoice_count'=>0,'group_count'=>0,'lanes'=>[],'price_profiles'=>[],'document_states'=>[],'fiscal_profiles'=>[],'fiscal_reasons'=>[],
        'fiscal_priorities'=>[],'observed_families'=>0,'dev_observations'=>[],'dev_by_document_state'=>[],'dev_pin'=>null,'seconds'=>0.0];
    MigrationInitialEvidence::check($s['format']===MigrationInitialEvidence::FORMAT&&$s['snapshot']===$snapshot&&$s['run']===$run,'EVIDENCE_SNAPSHOT_CHANGED');
    $read=static fn($sql,$args=[])=>MigrationAnalysisDb::query($db,$sql,$args);
    foreach(['inscripcions'=>$manifest['tables']['inscripcions']['count'],'factures'=>$invoiceTotal] as $t=>$count)
        MigrationInitialEvidence::check((int)$read('SELECT COUNT(*) n FROM '.MigrationLiveAnalysis::id($t))[0]['n']===$count,'EVIDENCE_SOURCE_COUNT');
    $enrollmentPages=$manifest['tables']['inscripcions']['pages'];$courses=null;$prices=null;$countCache=[];$familyCache=[];$dev=null;$devAttempted=false;$devError=null;
    $start=microtime(true);
    while($s['phase']!=='finished'&&microtime(true)-$start<$c['budget_seconds']){
        $i=$s['index'];$phase=$s['phase'];
        if($phase==='members'){
            if($i===count($enrollmentPages)){
                MigrationInitialEvidence::check($s['member_count']===$manifest['tables']['inscripcions']['count'],'EVIDENCE_MEMBERS');
                $s['phase']='groups';$s['index']=0;
            }else{
                if($courses===null)[$courses,$prices]=MigrationInitialEvidence::catalogs($db,$manifest,$map);
                $part=MigrationInitialEvidence::page($db,'inscripcions',$map['inscripcions'],$enrollmentPages[$i]);$members=[];
                foreach($part as $r){
                    $key=MigrationLiveAnalysis::key($r,['ANY','MES','CURS']);
                    $members[]=MigrationInitialEvidence::member($r,$map['inscripcions'],$courses[$key]??null,$prices,$s['as_of']);
                }
                $s['members'][]=MigrationInitialEvidence::save($dir,sprintf('members-%06d.json',$i),$members);
                $s['member_count']+=count($members);$s['index']++;
            }
        }elseif($phase==='groups'){
            if($i===MigrationInitialEvidence::SHARDS){
                MigrationInitialEvidence::check($s['group_member_count']===$s['member_count'],'EVIDENCE_GROUP_MEMBERS');
                $s['phase']='fiscal';$s['index']=0;$courses=$prices=null;
            }else{
                $groups=[];$families=[];
                foreach($s['members'] as $f)foreach(MigrationPreparation::read($dir.'/'.$f['file'],4194304,$f['sha256']) as $m){
                    if(MigrationInitialEvidence::shard($m['group'])===$i)$groups[$m['group']][]=$m;
                    if($m['family']!==null&&MigrationInitialEvidence::shard('F:'.$m['family'])===$i){
                        $fkey=$m['family'];$rank=array_search($m['lane'],MigrationProductionCheck::LANES,true);
                        MigrationInitialEvidence::check($rank!==false,'EVIDENCE_LANE');
                        if(!isset($families[$fkey]))$families[$fkey]=['n'=>0,'rank'=>2];
                        $families[$fkey]['n']++;$families[$fkey]['rank']=min($families[$fkey]['rank'],$rank);
                    }
                }
                $out=[];
                foreach($groups as $g){$v=MigrationInitialEvidence::group($g);$out[]=$v;
                    $s['group_count']++;$s['group_member_count']+=$v['member_count'];
                    MigrationInitialEvidence::add($s['price_profiles'],$v['price_profile']);
                    $lane=$v['lane'];$s['lanes'][$lane]??=['groups'=>0,'members'=>0];$s['lanes'][$lane]['groups']++;$s['lanes'][$lane]['members']+=$v['member_count'];
                }
                $s['groups'][]=MigrationInitialEvidence::save($dir,sprintf('groups-%06d.json',$i),$out);
                $s['families'][]=MigrationInitialEvidence::save($dir,sprintf('families-%06d.json',$i),$families);
                $s['observed_families']+=count($families);$s['index']++;
                unset($groups,$families,$out);
            }
        }elseif($phase==='fiscal'){
            if($i===count($invoicePages)){
                MigrationInitialEvidence::check($s['invoice_count']===$invoiceTotal,'EVIDENCE_INVOICE_COUNT');
                $s['phase']='finished';
            }else{
                $p=$invoicePages[$i];MigrationInitialEvidence::check(MigrationInitialSource::hex($p['hash'])&&is_int($p['n'])&&$p['n']>0&&$p['n']<=500,'EVIDENCE_INVOICE_PAGE');
                $part=MigrationPreparation::read($base.'/'.$run.'/invoice-'.$p['hash'].'.json',2097152);
                MigrationInitialEvidence::check(MigrationInitialEvidence::hash($part)===$p['hash']&&$part['format']==='GESTIO_INVOICE_REVIEW_V1'
                    &&$part['source']==='gestio'&&count($part['entries'])===$p['n'],'EVIDENCE_INVOICE_PAGE');
                $keys=array_map(fn($e)=>[(string)$e['invoice']],$part['entries']);[$where,$args]=MigrationLiveAnalysis::filter(['id'],$keys);
                $rows=MigrationLiveAnalysis::index($read('SELECT '.MigrationInitialEvidence::cols($full['factures']).' FROM factures WHERE '.$where,$args),['id']);
                $devRows=null;
                if(!$devAttempted){
                    $devAttempted=true;
                    try{
                        require_once $pay.'/src/autoload.php';
                        require_once dirname(__DIR__).'/incremental-dev/panell/web-scope.php';
                        $runtime=(static function($root){return require $root.'/config/sif.php';})($pay);
                        MigrationInitialEvidence::check(($runtime['env']??null)==='development'&&!Prisma\Sif\Service\FiscalRuntimeFlags::aeatEnabled()
                            &&!Prisma\Sif\Service\FiscalRuntimeFlags::qrEnabled()&&getenv('SIF_AEAT_PRODUCTION_ENABLED')!=='1','DEV_ONLY');
                        SifDatabaseCredentialBoundary::assertSafe($runtime);
                        DevMigrationWebScope::dsn($runtime['db'],$runtime['db'],'sif_dev');
                        $dev=Prisma\Sif\Database\ConnectionFactory::make($runtime);
                        $dp=MigrationAnalysisDb::prepareRead($dev,'sif_dev');
                        MigrationInitialEvidence::check($dev->exec('START TRANSACTION READ ONLY')!==false&&$dev->inTransaction(),'READ_ONLY_FAILED');
                        MigrationInitialEvidence::check(($s['dev_pin']??$dp)===$dp,'DEV_EVIDENCE_IDENTITY_CHANGED');$s['dev_pin']=$dp;
                    }catch(Throwable $e){$dev=null;$devError=$e instanceof DomainException&&$e->getMessage()==='DEV_EVIDENCE_IDENTITY_CHANGED'?'DEV_EVIDENCE_IDENTITY_CHANGED':MigrationAnalysisDb::error($e);}
                }
                if($dev!==null)try{$devRows=MigrationInitialEvidence::devRows($dev,$keys);}
                catch(Throwable $e){$dev=null;$devError=MigrationAnalysisDb::error($e);}

                MigrationInitialEvidence::check(count($rows)===$p['n'],'EVIDENCE_INVOICE_COUNT');$out=[];
                foreach($part['entries'] as $e){
                    $r=$rows[json_encode([(string)$e['invoice']],JSON_THROW_ON_ERROR)]??null;
                    MigrationInitialEvidence::check(is_array($r)&&MigrationInitialSource::invoice($r)===$e['source_digest'],'EVIDENCE_SOURCE_DRIFT');
                    $year=(string)$r['any'];
                    if(!isset($countCache[$year])){
                        // Bounded cache of original fiscal identity counts.
                        if(count($countCache)>=2)$countCache=[];
                        $countCache[$year]=MigrationInitialEvidence::invoiceCounts($db,$year);
                    }
                    $key=MigrationInitialEvidence::identity($r);
                    $v=MigrationInitialEvidence::fiscal($r,$e['source_digest'],$countCache[$year][$key]??0);
                    $v['dev_comparison']=$devRows===null?'DEV_COMPARISON_UNAVAILABLE_REVIEW':MigrationInitialEvidence::devObservation($r,$devRows[(string)$r['id']]??[]);
                    MigrationInitialEvidence::add($s['dev_observations'],$v['dev_comparison']);
                    MigrationInitialEvidence::add($s['dev_by_document_state'],$v['document_state'].'/'.$v['dev_comparison']);
                    if($devError!==null)$s['dev_error']=$devError;
                    $fam=$v['family'];$finfo=null;
                    if($fam!==null&&$fam>0){
                        $shard=MigrationInitialEvidence::shard('F:'.$fam);$f=$s['families'][$shard];
                        if(!isset($familyCache[$shard]))$familyCache[$shard]=MigrationPreparation::read($dir.'/'.$f['file'],4194304,$f['sha256']);
                        $finfo=$familyCache[$shard][$fam]??null;
                    }
                    $v['family_member_count_candidate']=$finfo['n']??0;
                    $v['member_lane_candidate']=$finfo?MigrationProductionCheck::LANES[$finfo['rank']]:'NO_LINKED_ENROLLMENT_REVIEW';
                    MigrationInitialEvidence::add($s['fiscal_priorities'],$v['document_state'].'/'.$v['member_lane_candidate']);
                    MigrationInitialEvidence::add($s['document_states'],$v['document_state']);
                    MigrationInitialEvidence::add($s['fiscal_profiles'],$v['profile']);
                    foreach($v['reasons'] as $reason)MigrationInitialEvidence::add($s['fiscal_reasons'],$reason);
                    $out[]=$v;
                }
                $s['fiscal'][]=MigrationInitialEvidence::save($dir,sprintf('fiscal-%06d.json',$i),$out);
                $s['invoice_count']+=count($out);$s['index']++;
            }
        }else throw new DomainException('EVIDENCE_PHASE');
        MigrationLiveAnalysis::atomic($statePath,$s);
    }
    $s['seconds']+=microtime(true)-$start;MigrationLiveAnalysis::atomic($statePath,$s);
    $scenarios=[];$units=null;
    if($s['phase']==='finished'){
        // Sensitivity analysis only. Count ALL observed generation dates even
        // if a future reconciliation establishes some already exist in PROD.
        $units=['rows'=>array_sum(array_column($manifest['tables'],'count')),
            'invoices'=>$s['document_states']['GENERATION_DATE_OBSERVED']??0,
            'bridges'=>$s['document_states']['GENERATION_DATE_OBSERVED']??0,
            'projections'=>$s['lanes'][MigrationProductionCheck::LANES[0]]['members']??0];
        foreach(['rapid'=>[20,1,5,5],'mitja'=>[10,.5,2,2],'lent'=>[5,.25,1,1]] as $k=>$rates){
            $rate=array_combine(MigrationLiveAnalysis::CLASSES,$rates);
            $scenarios[$k]=['web_only'=>MigrationLiveAnalysis::deadline(['rows'=>$units['rows']],$rate,$c),
                'partial_prod'=>MigrationLiveAnalysis::deadline($units,$rate,$c),'rates'=>$rate];
        }
    }
    $report=['format'=>MigrationInitialEvidence::FORMAT,'evidence_directory'=>MigrationInitialEvidence::DIRECTORY,'status'=>$s['phase']==='finished'?'FINISHED':'IN_PROGRESS','go'=>'NO_GO','run'=>$run,'updated'=>gmdate('c'),
        'phase'=>$s['phase'],'member_count'=>$s['member_count'],'member_target'=>$manifest['tables']['inscripcions']['count'],
        'group_count'=>$s['group_count'],'group_member_count'=>$s['group_member_count'],'invoice_count'=>$s['invoice_count'],'invoice_target'=>$invoiceTotal,
        'lanes'=>$s['lanes'],'price_profiles'=>$s['price_profiles'],'document_states'=>$s['document_states'],'fiscal_profiles'=>$s['fiscal_profiles'],
        'fiscal_reasons'=>$s['fiscal_reasons'],'fiscal_priorities'=>$s['fiscal_priorities'],'observed_families'=>$s['observed_families'],'read_seconds'=>round($s['seconds'],2),
        'approved_documents'=>0,'approved_payments'=>0,'dev_observations'=>$s['dev_observations'],'dev_by_document_state'=>$s['dev_by_document_state'],'dev_error'=>$s['dev_error']??null,
        'scenario_units'=>$units,'scenarios'=>$scenarios,'margin_percent'=>$c['margin_percent'],'reserve_minutes'=>$c['reserve_minutes'],
        'fixed_minutes'=>$c['fixed_minutes']];
    MigrationLiveAnalysis::atomic($base.'/evidence-report.json',$report);
    echo $s['phase']==='finished'?"INITIAL_EVIDENCE_FINISHED\n":"INITIAL_EVIDENCE_IN_PROGRESS\n";
}catch(Throwable $e){
    $code=$e instanceof DomainException&&preg_match('/^[A-Z0-9_]+$/D',$e->getMessage())?$e->getMessage():MigrationAnalysisDb::error($e);
    if($active||$canReport)try{MigrationLiveAnalysis::atomic($base.'/evidence-report.json',['format'=>MigrationInitialEvidence::FORMAT,'status'=>'ERROR','run'=>$run,'code'=>$code,'go'=>'NO_GO']);}catch(Throwable){}
    error_log('MIGRATION_INITIAL_EVIDENCE '.$code);echo "INITIAL_EVIDENCE_ERROR ".$code."\n";exit(1);
}finally{if(is_resource($lock)){flock($lock,LOCK_UN);fclose($lock);}}
