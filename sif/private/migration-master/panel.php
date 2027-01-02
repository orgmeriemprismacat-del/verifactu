<?php
declare(strict_types=1);
if (!defined('PRISMA_BATCH_PRIVATE')) exit(1);
require_once __DIR__.'/progress.php';

/** Read-only presentation. Never execute a CLI, load runtime secrets, a manifest, or a permit. */
final class MigrationMasterPanel
{
    private const MAX_REPORT = 2097152;
    private const STATES = ['FINISHED','FINISHED_WITH_HOLDS','ERROR','BLOCKED','IN_PROGRESS','RUNNING',
        'READY_NO_WRITES','BACKUP_REQUIRED','WAITING_MIGRATION_LOCK','WAITING_ROW_LOCK','SEALED',
        'APPLY_COMPLETE_RECONCILE_REQUIRED','RECONCILED','REVIEW_REQUIRED','COMPILED_REQUIRES_PROD_PREFLIGHT',
        'PREVIEW_COMPLETE','VERIFIED','NO_GO','SCHEMA_READY_NO_SEND','SCHEMA_DRIFT_INSPECTED','PARTIAL_INSPECTION'];
    private const LOT_ROWS = ['enrollment','plan1','plan2','plan3','plan4','plan5','plan6','plan7'];
    private const FORMATS = [
        'custody-preview'=>'PRISMA_HISTORICAL_CUSTODY_PREVIEW_V1',
        'priority-check'=>'PRISMA_MIGRATION_OPERATIONAL_PRIORITY_V1',
        'coverage'=>'PRISMA_WEB_SIF_MIGRATION_COVERAGE_V1',
        'economics'=>'PRISMA_MIGRATION_ECONOMIC_V1',
        'economic-final'=>'PRISMA_HISTORICAL_ECONOMIC_FINAL_V1',
        'dev-graph-remaining-export'=>'PRISMA_HELD_RESIDUAL_SUPPLEMENT_V1',
        'dev-graph-remaining-preview'=>'PRISMA_HELD_RESIDUAL_SUPPLEMENT_V1',
        'dev-graph-remaining-apply'=>'PRISMA_HELD_RESIDUAL_SUPPLEMENT_V1',
        'dev-graph-remaining-verify'=>'PRISMA_HELD_RESIDUAL_SUPPLEMENT_V1',
        'dev-graph-supplement-export'=>'PRISMA_HELD_SUPPLEMENT_V1',
        'dev-graph-supplement-preview'=>'PRISMA_HELD_SUPPLEMENT_V1',
        'dev-graph-supplement-apply'=>'PRISMA_HELD_SUPPLEMENT_V1',
        'dev-graph-supplement-verify'=>'PRISMA_HELD_SUPPLEMENT_V1',
        'dev-graph-export'=>'PRISMA_DEV_HISTORICAL_GRAPH_V1',
        'dev-graph-hold-review'=>'PRISMA_GRAPH_HOLD_REVIEW_V1',
        'economic-residual-stage'=>'PRISMA_RESIDUAL_STAGE_V1',
        'dev-graph-amount-preview'=>'PRISMA_DEV_HISTORICAL_GRAPH_V1',
        'dev-graph-amount-apply'=>'PRISMA_DEV_HISTORICAL_GRAPH_V1',
        'dev-graph-amount-verify'=>'PRISMA_DEV_HISTORICAL_GRAPH_V1',
        'dev-graph-preview'=>'PRISMA_DEV_HISTORICAL_GRAPH_V1',
        'dev-graph-apply'=>'PRISMA_DEV_HISTORICAL_GRAPH_V1',
        'dev-graph-apply-panel'=>'PRISMA_DEV_HISTORICAL_GRAPH_V1',
        'dev-graph-verify'=>'PRISMA_DEV_HISTORICAL_GRAPH_V1',
        'economic-prepare'=>'PRISMA_ECONOMIC_PREPARATION_V1',
        'economic-dev-export'=>'PRISMA_DEV_ECONOMIC_INCREMENT_V1',
        'audit'=>'PROD_SIF_FINAL_RECONCILIATION_V1',
        'pack-preview'=>'PROD_PACK_FINAL_NORMALIZATION_PREVIEW_V1',
    ];
    public static function h(mixed $v): string {
        return htmlspecialchars((string)$v, ENT_QUOTES|ENT_SUBSTITUTE, 'UTF-8');
    }
    private static function name(mixed $v): bool {
        return is_string($v) && preg_match('/^[a-zA-Z0-9._-]{12,80}$/D',$v)===1 && !str_contains($v,'..');
    }
    private static function digest(mixed $v): bool {
        return is_string($v) && preg_match('/^[a-f0-9]{64}$/D',$v)===1;
    }
    /** Only an allowlisted relative location under the PAY private root. No symlinks,
     * no group/world-readable files, no raw report content returned to HTTP. */
    private static function json(string $private,string $relative,?string $sha=null,int $limit=self::MAX_REPORT): ?array {
        if (!preg_match('~^[A-Za-z0-9_.\-/]+$~D',$relative) || str_contains($relative,'..')) return null;
        $path=$private.'/'.$relative;
        if (realpath($private)!==$private || realpath($path)!==$path || !is_file($path) || is_link($path)) return null;
        $fh=@fopen($path,'rb'); if (!$fh) return null;
        try {
            $st=fstat($fh);
            if (!$st || ($st['mode']&0170000)!==0100000 || ($st['mode']&0077)!==0 ||
                $st['size']<2 || $st['size']>$limit) return null;
            $bytes=stream_get_contents($fh,$limit+1);
            if (!is_string($bytes) || strlen($bytes)!==$st['size'] || ($sha!==null&&!hash_equals($sha,hash('sha256',$bytes)))) return null;
            $r=json_decode($bytes,true,64,JSON_THROW_ON_ERROR);
            return is_array($r)?$r:null;
        } catch (Throwable) {return null;} finally {fclose($fh);}
    }
    // A previous run is only associated with a stage by the operator's exact
    // stored controller hash, never a guess based on a run name or audit input.
    private static function registrations(string $private,string $env): array {
        $r=self::json($private,'migration-master/runs.local.json');
        if (($r['environment']??null)!==$env || !is_array($r['lots']??null)) return [];
        $out=[];$seen=[];
        foreach ($r['lots'] as $id=>$row) {
            if (!in_array($id,self::LOT_ROWS,true) || !is_array($row) || !self::name($row['run']??null)
                || !self::digest($row['controller_plan']??null) || isset($seen[$row['run']])) continue;
            $seen[$row['run']]=true;$out[$id]=$row;
        }
        // Reject ambiguous duplicates as a whole; no arbitrary winner.
        return count($out)===count($r['lots'])?$out:[];
    }
    public static function lotState(array $s): array {
        if (($s['busy']??null)==='write') return ['state'=>'RESULTAT INCERT','detail'=>'Concilia abans de reprendre.'];
        if (!self::digest($s['plan']??null)) return ['state'=>'SENSE EVIDÈNCIA','detail'=>'Cap pla de controlador verificable.'];
        foreach (['done','total','completed','batches'] as $k)
            if (!is_int($s[$k]??null) || $s[$k]<0) return ['state'=>'REVISIÓ','detail'=>'Comptadors no vàlids.'];
        if ($s['done']>$s['total'] || $s['completed']>$s['batches'])
            return ['state'=>'REVISIÓ','detail'=>'Comptadors inconsistents.'];
        $detail=$s['done'].' / '.$s['total'].' unitats · '.$s['completed'].' / '.$s['batches'].' lots';
        if (isset($s['error'])) return ['state'=>'BLOQUEJAT','detail'=>$detail,'progress'=>MigrationMasterProgress::combine(MigrationMasterProgress::lot($s),null)];
        if (($s['phase']??null)==='finished' && ($s['busy']??null)===false
            && $s['total']>0 && $s['batches']>0 && $s['done']===$s['total'] && $s['completed']===$s['batches'])
            return ['state'=>'LOTS FINALITZATS','detail'=>$detail.' · falta conciliació.','progress'=>MigrationMasterProgress::combine(MigrationMasterProgress::lot($s),null)];
        return ['state'=>'EN CURS / ATURAT','detail'=>$detail.' · conserva el run.','progress'=>MigrationMasterProgress::combine(MigrationMasterProgress::lot($s),null)];
    }
    /** Only the exact registered plan/run, not a document manifest hash. */
    private static function registeredLot(string $private,string $env,array $row): ?array {
        $file='migration-data/state/'.hash('sha256',serialize([$env,$row['run']])).'.json';
        $s=self::json($private,$file);
        if (!$s || ($s['plan']??null)!==$row['controller_plan']) return null;
        return self::lotState($s)+['run'=>$row['run']];
    }
    private static function latest(string $private,string $base,string $suffix): ?array {
        $dir=$private.'/'.$base;
        if (realpath($dir)!==$dir || !is_dir($dir)) return null;
        // Bound directory enumeration even if the private vault is large.
        $files=[];$n=0;
        try {
            foreach (new DirectoryIterator($dir) as $entry) {
                if ($entry->isDot()) continue;
                if (++$n>200) return null;
                $run=$entry->getFilename();
                if (!self::name($run) || !$entry->isDir() || $entry->isLink()) continue;
                $rel=$base.'/'.$run.'/'.$suffix;$p=$private.'/'.$rel;
                if (realpath($p)!==$p || !is_file($p)) continue;
                $mtime=@filemtime($p);if ($mtime!==false) $files[]=[$mtime,$run,$rel];
            }
        } catch (Throwable) {return null;}
        // Show only the latest report observed; do not silently fall back to
        // an older successful report if the newest is corrupted or rejected.
        if (!$files) return null;
        rsort($files);
        $r=self::json($private,$files[0][2]);
        if (!$r || (isset($r['run']) && $r['run']!==$files[0][1])) return null;
        return [$r,$files[0][1],$files[0][0]];
    }
    /** Filesystem-only observation. Never starts an APPLY or changes pins. */
    private static function uncertainGraph(string $private,string $env,?array $job):string{
        if($env!=='production'||($job['task']??null)!=='dev-graph-apply-panel'||($job['status']??null)!=='UNCERTAIN'||!self::name($job['run']??null))return '';
        $base='migration-dev-graph-data/'.$job['run'].'/';$h=[self::class,'h'];
        $out='<div style="border:1px solid #d5e0e6;border-radius:8px;padding:.8rem;margin:.75rem 0"><h3>APPLY incert · contrast dels fitxers</h3><ul>';
        $expected=['cron.php'=>'32244248cbb0e3bbbb878dc2e82def358da772fee9a15abf5db259880dbd345f','panel-apply-cron.php'=>'f0fcec66e070eb051b14deec2270ae1f100ce1c6bacd42fa4757bf63e1b7d476','panel-authorization.php'=>'d64e663cc84cc0264cbaf3753fa467c05e5e42c097190f3b22c9685b47bee6e4'];
        foreach($expected as $name=>$sha){
            $path=$private.'/migration-dev-graph/'.$name;$bytes=realpath($path)===$path&&!is_link($path)&&is_file($path)&&filesize($path)<1048576?@file_get_contents($path):false;
            $observed='ABSENT O VERSIÓ DIFERENT';if(is_string($bytes)){
                $raw=hash('sha256',$bytes);$normalized=hash('sha256',str_replace("\r\n","\n",$bytes));
                if($raw===$sha)$observed='VERSIÓ EXACTA';elseif($normalized===$sha)$observed='VERSIÓ EQUIVALENT CRLF';
                elseif($name==='panel-apply-cron.php'&&$normalized==='8fc827fe84b56967edd91e877182dde8e88c44dd26d5e864f1126c69b8cd1424')$observed='VERSIÓ ANTERIOR · cal el pedaç CRLF';
            }$out.='<li>'.$h($name).' · '.$h($observed).'</li>';
        }
        $dir=$private.'/'.rtrim($base,'/');$good=realpath($dir)===$dir&&is_dir($dir)&&(fileperms($dir)&0077)===0&&is_writable($dir);$out.='<li>Directori del run · '.($good?'PRIVAT I ESCRIVIBLE DES DEL PANELL':'REVISAR DIRECTORI/PERMISOS').'</li>';
        foreach(['panel-apply-authorization.json','apply-state.json','apply-report.json','verify-state.json','verify-report.json'] as $name){$path=$private.'/'.$base.$name;$present=is_file($path);$good=$present&&realpath($path)===$path&&!is_link($path)&&(fileperms($path)&0077)===0&&is_readable($path);$out.='<li>'.$h($name).' · '.($good?'PRESENT':($present?'REVISAR PERMISOS':'ABSENT')).'</li>';}
        $r=self::json($private,$base.'apply-report.json');$code=$r['code']??null;if(is_string($code)&&preg_match('/^[A-Z0-9_]{2,100}$/D',$code))$out.='<li>Codi del propietari · '.$h($code).'</li>';
        $s=self::json($private,$base.'apply-state.json');if(is_int($s['cursor']??null)&&$s['cursor']>=0)$out.='<li>Checkpoint privat · '.$h($s['cursor']).' components (no conciliació)</li>';
        $out.='<li>Coordinador carregat · '.(method_exists('MigrationMasterWorkflow','graphCrlfBootRepair')?'PEDAÇ CRLF DISPONIBLE':'PEDAÇ CRLF NO CARREGAT').'</li>';
        // Never render configuration contents or their digests. Compare only
        // the allowlisted paths of the actual descriptor and the existing job.
        try{
            $t=MigrationMasterWorkflow::descriptor('dev-graph-apply-panel',$env,$job['run']);
            $actual=MigrationMasterWorkflow::configPins($private,$t);$prior=$job['pins']??[];$different=[];
            foreach($actual as $rel=>$digest)if(!array_key_exists($rel,$prior)||$prior[$rel]!==$digest)$different[]=$rel;
            $extra=count(array_diff_key($prior,$actual));
            $out.='<li>Pins diferents · '.count($different).($extra?' · '.$extra.' pins antics addicionals':'').'</li>';
            foreach($different as $rel)$out.='<li>Pin diferent · <code>'.$h($rel).'</code></li>';
            if($actual===$prior)$out.='<li>Pins originals · EXACTES</li>';
            elseif(!$different&&!$extra)$out.='<li>Pins originals · MATEIX MAPA, ORDRE DIFERENT</li>';
            elseif(method_exists('MigrationMasterWorkflow','graphCrlfBootRepair'))$out.='<li>Represa CRLF · '.(MigrationMasterWorkflow::graphCrlfBootRepair($private,$job,$actual)?'CANVI AUTORITZABLE AMB LA CONFIRMACIÓ ORIGINAL':'CONFLICTE · no reprenguis').'</li>';
        }catch(Throwable $e){$code=$e instanceof DomainException&&preg_match('/^MASTER_[A-Z0-9_]{2,100}$/D',$e->getMessage())?$e->getMessage():'MASTER_PIN_DIAGNOSTIC';$out.='<li>Contrast de pins · '.$h($code).'</li>';}
        return $out.'</ul><p>Observació del sistema de fitxers, no prova d’absència de commits ni diagnòstic del PHP CLI. No esborrar ni substituir els fitxers segellats. Conservar el mateix run.</p></div>';
    }
    /** Parallel, read-only GESTIO sidecar, outside the single writer queue. */
    private static function originalReview(string $private,string $env):?array{
        if($env!=='production')return null;
        $r=self::json($private,'migration-original-review-data/prod-historical-bulk-20270102-03/report.json');
        if(!$r||($r['format']??null)!=='PRISMA_GRAPH_ORIGINAL_REVIEW_V1'||($r['environment']??null)!=='production'||($r['run']??null)!=='prod-historical-bulk-20270102-03'||($r['preview_sha256']??null)!=='2dfa7bc79bd14aafdcc3d805f473c3c0dbc508f06fcc63799eeba6aa8b42806a'||($r['total']??null)!==56422||($r['database_writes']??null)!==0||($r['flags_changed']??null)!==0||($r['apply_authorized']??null)!==false||!is_int($r['processed']??null)||$r['processed']<0||$r['processed']>56422||!in_array($r['status']??null,['IN_PROGRESS','FINISHED','ERROR'],true))return null;
        if($r['status']!=='ERROR'&&(!is_array($r['route_counts']??null)||array_sum($r['route_counts'])!==$r['processed']||($r['status']==='FINISHED'&&$r['processed']!==$r['total'])))return null;
        return $r;
    }
    private static function originalReviewHtml(?array $r):string{
        $h=[self::class,'h'];$o='<div style="border:1px solid #d5e0e6;border-radius:8px;padding:.8rem;margin:.75rem 0"><h3>Contrast paral·lel · originals retinguts</h3>';
        if(!$r)return $o.'<p>56.422 components GRAPH_ORIGINAL_CHANGED del PREVIEW principal. Diagnòstic de lectura GESTIO, independent de l’APPLY. Pendent d’informe.</p><p>Cron privat: <code>htdocs/private/migration-dev-graph/original-review-cron.php</code></p></div>';
        $pct=number_format(100*$r['processed']/$r['total'],1,',','.');$o.='<p><b>'.$h($r['status']).'</b> · '.$h($pct).'% · '.$h(number_format($r['processed'],0,',','.')).' / 56.422 components · '.$h(number_format($r['total']-$r['processed'],0,',','.')).' pendents.</p><progress value="'.$h($r['processed']).'" max="56422" style="width:100%"></progress>';
        if($r['status']==='ERROR')return $o.'<p>Bloqueig: '.$h($r['code']??'ERROR').'. Conserva el checkpoint; cap escriptura de BD.</p></div>';
        $labels=['ORIGINAL_EXACT_NOW'=>'Original exacte ara (candidat a nou PREVIEW)','AMOUNT_REPRESENTATION_ONLY'=>'Mateixos cèntims; format diferent','PAYMENT_METADATA_ONLY'=>'Només metadades de cobrament (prova pendent)','FISCAL_OR_IDENTITY_DIFFERENCE'=>'Diferència fiscal/identitat (revisió)','ORIGINAL_INVALID_OR_MISSING'=>'Original invàlid o absent'];
        $o.='<ul>';foreach($labels as $key=>$label){$n=$r['route_counts'][$key]??0;if(is_int($n)&&$n>=0)$o.='<li>'.$h($label).' · '.$h(number_format($n,0,',','.')).'</li>';}$o.='</ul>';
        if(is_array($r['field_signatures']??null)){$o.='<p><b>Patrons principals de camps divergents</b></p><ul>';foreach(array_slice($r['field_signatures'],0,8,true) as $k=>$v)if(is_int($v)&&$v>=0)$o.='<li>'.$h($k).' · '.$h(number_format($v,0,',','.')).' components</li>';$o.='</ul>';}
        return $o.'<p>Resultat parcial/rolling. No és READY ni autoritza correccions. Detalls i mostres només al report privat <code>migration-original-review-data/prod-historical-bulk-20270102-03/report.json</code>. No agafa els locks de WEB/SIF.</p></div>';
    }
    public static function report(string $private,string $env,string $id): ?array {
        $paths=[
            'custody-preview'=>['migration-custody-preview-data','report.json'],
            'priority-check'=>['migration-priority-data','report.json'],
            'coverage'=>['migration-coverage-data','report.json'],
            'complement'=>['migration-complement-data','report.json'],
            'economics'=>['migration-economics-data','report.json'],
            'economic-final'=>['migration-economic-final-data','report.json'],
            'dev-graph-remaining-export'=>['migration-residual-supplement-dev-data','report.json'],
            'dev-graph-remaining-preview'=>['migration-residual-supplement-prod-data','preview-report.json'],
            'dev-graph-remaining-apply'=>['migration-residual-supplement-prod-data','apply-report.json'],
            'dev-graph-remaining-verify'=>['migration-residual-supplement-prod-data','verify-report.json'],
            'dev-graph-supplement-export'=>['migration-supplement-dev-data','report.json'],
            'dev-graph-supplement-preview'=>['migration-supplement-prod-data','preview-report.json'],
            'dev-graph-supplement-apply'=>['migration-supplement-prod-data','apply-report.json'],
            'dev-graph-supplement-verify'=>['migration-supplement-prod-data','verify-report.json'],
            'dev-graph-export'=>['migration-dev-graph-export-data','report.json'],
            'dev-graph-hold-review'=>['migration-graph-hold-review-data','report.json'],
            'economic-residual-stage'=>['migration-residual-stage-data','report.json'],
            'dev-graph-amount-preview'=>['migration-amount-residual-data','preview-report.json'],
            'dev-graph-amount-apply'=>['migration-amount-residual-data','apply-report.json'],
            'dev-graph-amount-verify'=>['migration-amount-residual-data','verify-report.json'],
            'dev-graph-preview'=>['migration-dev-graph-data','preview-report.json'],
            'dev-graph-apply'=>['migration-dev-graph-data','apply-report.json'],
            'dev-graph-apply-panel'=>['migration-dev-graph-data','apply-report.json'],
            'dev-graph-verify'=>['migration-dev-graph-data','verify-report.json'],
            'economic-prepare'=>['migration-economic-prepare-data','report.json'],
            'economic-dev-export'=>['migration-economic-dev-export-data','report.json'],
            'audit'=>['migration-data/final-sif-audit','report.json'],
            'web-fields'=>['migration-data/web-prod-phase2','execution/online/report.json'],
            'pack-final'=>['migration-data/pack-final-normalization','reconciliation-report.json'],
            'pack-preview'=>['migration-data/pack-final-normalization','report.json'],
        ];
        $dev=[
            'plan1'=>'sif-dev-transfer','plan2'=>'sif-dev-relations-transfer','plan3'=>'sif-dev-remainder-transfer',
            'plan4'=>'sif-dev-structured-transfer','plan5'=>'sif-dev-historical-links-transfer',
            'plan6'=>'sif-dev-residual-originals-transfer','plan7'=>'d17-complement',
        ];
        $hit=null;
        if ($id==='readiness' && $env==='production') {
            foreach (['logs/production-services-readiness-last.json','production-services-readiness-last.json'] as $rel) {
                if ($r=self::json($private,$rel)) {$hit=[$r,null,@filemtime($private.'/'.$rel)];break;}
            }
        } elseif ($id==='pack-dev' && $env==='development') {
            $rel='pack-final-dev-check-data/report.json';
            if ($r=self::json($private,$rel)) $hit=[$r,null,@filemtime($private.'/'.$rel)];
        } elseif ($env==='development' && isset($dev[$id])) {
            $rel='migration-data/'.$dev[$id].'/report.json';
            if ($r=self::json($private,$rel)) $hit=[$r,self::name($r['run']??null)?$r['run']:null,@filemtime($private.'/'.$rel)];
        } elseif (isset($paths[$id]) && ($env==='production'||!in_array($id,['custody-preview','priority-check','audit','web-fields','pack-final','pack-preview','economic-prepare'],true))) {
            $hit=self::latest($private,...$paths[$id]);
        }
        if (!$hit) return null;
        [$r,$run,$time]=$hit;
        if (isset(self::FORMATS[$id]) && ($r['format']??null)!==self::FORMATS[$id]) return null;
        if (is_string($r['environment']??null) && $r['environment']!==$env) return null;
        $status=$r['status']??null;
        if ($id==='readiness') $status=($r['ok']??false)===true&&($r['environment_verified']??false)===true&&($r['environment']['ini_environment']??null)==='production'?'VERIFIED':'REVIEW_REQUIRED';
        if (!in_array($status,self::STATES,true)) $status='REVISIÓ';
        $detail='Informe observat; no autoritza ni acredita una aplicació.';
        if ($id==='readiness') $detail='Resultat de diagnòstic de serveis; no és GO de producció.';
        if ($id==='custody-preview') {
            if (($r['environment']??null)!=='production'||($r['go']??null)!=='NO_GO'||($r['database_writes']??null)!==0||($r['apply_authorized']??null)!==false) return null;
            $assessment=$r['assessment']??null;
            if(!is_string($assessment)||!preg_match('/^[A-Z0-9_]{2,80}$/D',$assessment))return null;
            $detail=$assessment.' · contrast d’un original privat; no autoritza la custòdia PROD.';
        }
        if ($id==='priority-check') {
            if (($r['environment']??null)!=='production'||($r['go']??null)!=='NO_GO'||($r['database_writes']??null)!==0||($r['apply_authorized']??null)!==false) return null;
            $n=$r['counts']??[];$parts=[];
            foreach(['families'=>'famílies','review'=>'revisió','document_families'=>'documents','economic_families'=>'economia','pack_families'=>'PACK','intent_families'=>'intents'] as $key=>$label){
                if(!is_int($n[$key]??null)||$n[$key]<0)return null;
                $parts[]=$n[$key].' '.$label;
            }
            $nokey=$r['no_key']??null;if(!is_array($nokey))return null;
            foreach($nokey as $v)if(!is_int($v)||$v<0)return null;
            $detail=implode(' · ',$parts).' · '.array_sum($nokey).' files sense IDPAG vàlid (pot haver-hi coincidències entre entorns). Diagnòstic parcial/rolling, no GO. Fitxers per família només a private.';
        }
        if ($id==='web-fields') {
            $label=($r['mode']??null)==='check'?'CHECK · només lectura; no autoritza ni acredita una aplicació.':'Informe WEB fase 2; no és GO.';
            $parts=[$label];
            foreach(['stage'=>'etapa','code'=>'codi'] as $k=>$label){
                if(is_string($r[$k]??null)&&preg_match('/^[A-Z0-9_]{2,100}$/D',$r[$k])===1)$parts[]=$label.' '.$r[$k];
            }
            $proof=$r['proof_evidence']??null;
            foreach(['PREFIX','DIAGNOSTIC','PREVIEW','PLAN'] as $key){
                $match=$proof[$key]['match']??null;
                if(in_array($match,['EXACT','FORMAT_ONLY','TIMESTAMP_OR_FORMAT_ONLY','DOCUMENT_PROGRESS_ONLY','UNREAD','CONTENT_MISMATCH','INVALID_JSON','INVALID_TIMESTAMP'],true))
                    $parts[]=$key.' '.$match;
            }
            $n=$r['checked_batches']??null;$total=$r['total_batches']??null;
            if(is_int($n)&&is_int($total)&&$n>=0&&$n<=$total&&$total===238)$parts[]=$n.' / '.$total.' lots contrastats';
            if(($r['proof_compatibility']??null)==='DIRECT_ONLY')$parts[]='Prova històrica normalitzada: només via simplificada amb còpia i autorització separades; no executar ara.';
            $detail=implode(' · ',$parts);
        }
        if ($id==='audit') {
            $n=is_array($r['plans']??null)?count($r['plans']):0;
            $detail=$n.' / 7 plans observats · '.(($r['plan_chain_complete']??false)===true&&$n===7?'cadena declarada completa':'cadena incompleta').' · conciliació i autorització separades.';
        }
        if(str_starts_with($id,'dev-graph-remaining-')){
            if(($r['flags_changed']??null)!==0)return null;
            $detail='Suplement residual · '.(int)($r['processed']??0).' / '.(int)($r['total']??0).' · '.($r['phase']??'');
            if($id==='dev-graph-remaining-export')$detail.=' · matrícules preparades: '.(int)($r['prepared']??0).' · arrels: '.(int)($r['located']??0).' · retinguts: '.array_sum($r['hold_counts']??[]);
            else $detail.=' · READY: '.(int)($r['ready_count']??0).' · insercions: '.(int)($r['inserted_this_run']??0).' · verificats: '.(int)($r['verified']??0);
            foreach(['manifest_sha256','report_sha256'] as $field)if($status==='FINISHED'&&self::digest($r[$field]??null))$detail.=' · '.$field.': '.$r[$field];
            if($status==='ERROR'&&is_string($r['code']??null)&&preg_match('/^[A-Z0-9_]{2,100}$/D',$r['code']))$detail.=' · '.$r['code'];
        }elseif(str_starts_with($id,'dev-graph-supplement-')){
            if(($r['flags_changed']??null)!==0)return null;
            $detail='Suplement independent · '.(int)($r['processed']??0).' / '.(int)($r['total']??0);
            foreach(['counts','source_counts','pair_routes','hold_counts','source_hold_counts'] as $key)foreach(($r[$key]??[]) as $label=>$n)if(is_int($n)&&$n>=0&&preg_match('/^[A-Z0-9_]{2,100}$/D',$label))$detail.=' · '.$label.': '.$n;
            if($id!=='dev-graph-supplement-export')$detail.=' · matrícules preparades: '.(int)($r['ready_count']??0).' · insercions: '.(int)($r['inserted_this_run']??0).' · verificats: '.(int)($r['verified']??0).' · parelles: plans privats, no APPLY econòmic.';
            foreach(['manifest_sha256','report_sha256'] as $field)if($status==='FINISHED'&&self::digest($r[$field]??null))$detail.=' · '.$field.': '.$r[$field];
            if($status==='ERROR'&&is_string($r['code']??null)&&preg_match('/^[A-Z0-9_]{2,100}$/D',$r['code']))$detail.=' · '.$r['code'];
        }elseif(str_starts_with($id,'dev-graph-')&&$id!=='dev-graph-hold-review'){
            if(($r['flags_changed']??null)!==0)return null;
            $detail=($id==='dev-graph-export'?'Grafs inventariats: '.(int)($r['components']??0):'Grafs preparats: '.(int)($r['ready_count']??0).' · insercions observades: '.(int)($r['inserted_this_run']??0).' · verificats: '.(int)($r['verified']??0)).' · holds: '.array_sum($r['hold_counts']??[]).'.';
            if(str_starts_with($id,'dev-graph-amount-'))$detail.=' · cohort disjunta del primer APPLY; equivalència exacta de cèntims, sense editar originals.';
            if(in_array($id,['dev-graph-preview','dev-graph-amount-preview'],true)&&isset($r['schema_counts'])){
                $detail.=' · esquema: '.(int)($r['schema_counts']['EQUIVALENT']??0).' equivalents, '.(int)($r['schema_counts']['LOGICAL_FK_REQUIRED']??0).' amb relacions lògiques verificables, '.(int)($r['schema_counts']['INCOMPATIBLE']??0).' incompatibles, '.(int)($r['schema_counts']['MISSING_TARGET']??0).' absents. Informe privat schema-report.json.';
            }
            if($id==='dev-graph-preview'&&($r['status']??null)==='FINISHED'&&empty($r['ready_count']))$detail.=' · BLOQUEJAT: cap graf READY, no APPLY.';
            if($id==='dev-graph-export'&&isset($r['bundle_count']))$detail.=' · Paquets gzip: '.(int)$r['bundle_count'].' · Components directes: '.(int)($r['direct_components']??0).' · Cerques agrupades: '.(int)($r['batched_lookups']??0);
            foreach(['manifest_sha256','report_sha256','residual_exclusion_sha256'] as $field)if($status==='FINISHED'&&self::digest($r[$field]??null))$detail.=' · '.$field.': '.$r[$field];
        }
        if (in_array($id,['dev-graph-hold-review','economic-residual-stage'],true)) {
            if(($r['environment']??null)!==($id==='dev-graph-hold-review'?'development':'production')||($r['scope_complete']??null)!==false
                ||($r['apply_authorized']??null)!==false||($r['database_writes']??null)!==0||($r['flags_changed']??null)!==0)return null;
            if($status==='ERROR')$detail='Revisar el report privat del propietari; cap aplicació.';
            else {
                $done=$r['processed']??null;$total=$r['total']??null;
                if(!is_int($done)||!is_int($total)||$done<0||$done>$total)return null;
                $detail=$done.' / '.$total.($id==='dev-graph-hold-review'?' retinguts revisats del snapshot':' originals preparats provisionalment').' · exclusió DEV encara no autoritzada.';
                $counts=$id==='dev-graph-hold-review'?($r['result_counts']??[]):($r['priority_actions']??[]);
                $labels=['RECOVER_EXACT_PARENT'=>'pares a recuperar','RECOVER_ORIGINAL_OR_MEMBER'=>'original/matrícula','CONTRAST_SCOPE_AND_PROVENANCE'=>'abast/procedència','SUPPLEMENTAL_GRAPH_REVIEW'=>'grafs suplementaris candidats','RECOVER_SOURCE_ROOT'=>'arrels no localitzades','OWNER_REVIEW'=>'revisió propietari',
                    'DOCUMENT_PENDING'=>'documents prioritaris pendents','DOCUMENT_REVIEW'=>'documents prioritaris a contrastar','PROVISIONAL_CHARGE'=>'cobraments candidats prioritaris','PROVISIONAL_REFUND'=>'retorns candidats prioritaris','BEFORE_PAYMENT_REVIEW'=>'factura prèvia','SOURCE_REVIEW'=>'font a contrastar'];
                foreach($labels as $key=>$label)if(isset($counts[$key])&&is_int($counts[$key])&&$counts[$key]>=0)$detail.=' · '.$label.': '.$counts[$key];
                if($id==='dev-graph-hold-review')$detail.=' · arrels localitzades: '.(int)($r['located']??0).' · exportació snapshot '.(($r['export_finished']??false)===true?'final':'parcial');
                if($id==='economic-residual-stage')$detail.=' · Espera VERIFY i exclusió definitiva; no usar com a prova de cobrament.';
            }
            $code=$r['code']??null;if(is_string($code)&&preg_match('/^[A-Z0-9_]{2,100}$/D',$code))$detail.=' · '.$code;
        }
        if ($id==='economic-dev-export') {
            if($env!=='development'||($r['database_writes']??null)!==0||($r['flags_changed']??null)!==0||($r['apply_authorized']??null)!==false)return null;
            $detail='Export DEV · '.(int)($r['graphs']??0).' grafs privats · cap aplicació.';
            if($status==='FINISHED'&&self::digest($r['artifact']??null))$detail.=' SHA artefacte: '.$r['artifact'];
        }
        if ($id==='economic-prepare') {
            if (($r['environment']??null)!=='production'||($r['go']??null)!=='NO_GO'||($r['database_writes']??null)!==0||($r['flags_changed']??null)!==0||($r['apply_authorized']??null)!==false)return null;
            $n=$r['sealed_batches']??0;$p=$r['sealed_proofs']??0;$e=$r['evidence_items']??0;
            foreach([$n,$p,$e] as $v)if(!is_int($v)||$v<0||$v>200000)return null;
            $detail=$n.' lots segellats · '.$p.' proves de '.$e.' entrades · cap aplicació.';
            if($n===0&&$status==='REVIEW_REQUIRED')$detail.=' Cap lot executable en aquest abast; consulta els motius i les dependències.';
            $c=$r['code']??null;if(is_string($c)&&preg_match('/^[A-Z0-9_]{2,100}$/D',$c))$detail.=' · '.$c;
        }
        if ($id==='economic-final') {
            $mode=$r['mode']??null;
            if ($mode==='queue') {
                $n=0;foreach(($r['rebuild_routes']??[]) as $count)if(is_int($count)&&$count>=0&&$count<=33)$n+=$count;
                $owners=0;foreach(($r['owner_candidate_counts']??[]) as $count)if(is_int($count)&&$count>=0&&$count<=200000)$owners+=$count;
                $detail='QUEUE · '.($n===33?'33 objectius classificats':'matriu pendent de contrast').' · '.$owners.' candidats de propietari en revisió; cap aplicació.';
            } else {
                $label=in_array($mode,['preview','apply','verify'],true)?strtoupper($mode):'Informe';
                $detail=$label.' del lot observat; no certifica que les 33 projeccions estiguin reconstruïdes.';
            }
        }
        if ($id==='pack-preview') {
            if (($r['scope']??null)!=='OPERATIONAL_UNPAID'||($r['database_writes']??null)!==0||($r['apply_authorized']??null)!==false)return null;
            $n=$r['statuses']['CANDIDATE_COMMERCIAL_ONLY']??0;
            if(!is_int($n)||$n<0)return null;
            $detail='PREVIEW operatiu · '.$n.' candidats al recàlcul · cap aplicació. Consulta el resum PACK per preparar el pla.';
        }
        if ($id==='pack-final' && $status==='RECONCILED') $detail='Reconciliació reportada pel propietari PACK; no és GO global.';
        $task=match($id){
            'readiness'=>'services-check','web-fields'=>(($r['mode']??null)==='apply'?'web-apply':'web-check'),
            'economic-final'=>'economic-'.(in_array($r['mode']??null,['queue','preview','apply','verify'],true)?$r['mode']:'unknown'),
            'pack-final'=>'pack-reconcile',default=>$id,
        };
        $tasks=require __DIR__.'/tasks.php';$done=$tasks[$task]['done']??($env==='development'&&isset($dev[$id])?['FINISHED']:[]);
        $metric=self::progress($private,$env,$task,$run,$r+['status'=>$status],$done);
        return ['state'=>$status,'detail'=>$detail,'run'=>$run,'time'=>is_int($time)?gmdate('Y-m-d H:i',$time).' UTC':null,'progress'=>$metric];
    }
    /** Native counters plus telemetry of the same authenticated private run. */
    private static function progress(string $private,string $env,string $task,?string $run,array $r,array $done,?array $pins=null):array {
        $o=null;
        if(self::name($run)){
            $o=self::json($private,MigrationMasterProgress::relative($env,$task,$run));
            if(($o['format']??null)!==MigrationMasterProgress::FORMAT||($o['environment']??null)!==$env
                ||($o['task']??null)!==$task||($o['run']??null)!==$run
                ||($pins!==null&&($o['pin']??null)!==hash('sha256',serialize($pins))))$o=null;
        }
        return MigrationMasterProgress::combine(MigrationMasterProgress::metric($task,$r,$done),$o,hash('sha256',json_encode($r,JSON_THROW_ON_ERROR)));
    }
    private static function ownerProgress(string $private,string $env,string $id,array $t,?array $j):?array {
        try{
            if(!in_array($env,$t['env'],true))return null;
            // Do not display another run when this owner has an exact queued job.
            if(($j['task']??null)===$id&&($j['environment']??null)===$env){
                $run=$j['run'];
                if(!self::name($run))return null;
                if(($j['recheck']??false)&&($j['status']??null)==='QUEUED'&&($j['ticks']??0)===0)return null;
                $hit=MigrationMasterWorkflow::report($private,$t,$run);
                if(!$hit||($hit['sha']??null)!==($j['report_sha']??null))return null;
                $r=$hit['value'];
            }elseif($t['fixed']!==null){
                $run=$t['fixed'];$hit=MigrationMasterWorkflow::report($private,$t,$run);if(!$hit)return null;$r=$hit['value'];
            }elseif(str_contains($t['report'],'{run}')){
                [$base,$suffix]=explode('/{run}/',$t['report'],2);
                $hit=self::latest($private,$base,$suffix);if(!$hit)return null;
                [$r,$run]=$hit;
            }else{
                $r=self::json($private,$t['report']);$run=$r['run']??null;
                if(!$r||!self::name($run))return null;
            }
            if(isset($r['environment'])&&$r['environment']!==$env)return null;
            if(isset($r['run'])&&$r['run']!==$run)return null;
            if(!MigrationMasterProgress::matches($id,$t,$r))return null;
            $format=self::FORMATS[$id]??(str_starts_with($id,'economic-')?self::FORMATS['economic-final']:null);
            if($format!==null&&($r['format']??null)!==$format)return null;
            // A paused or uncertain job cannot claim a live ETA.
            if(($j['task']??null)===$id&&!in_array($j['status']??null,['QUEUED','RUNNING','FINISHED'],true))$r['status']='PAUSED';
            return ['run'=>$run,'progress'=>self::progress($private,$env,$id,$run,$r,$t['done'],($j['task']??null)===$id?$j['pins']:null),
                'status'=>is_string($r['status']??null)&&preg_match('/^[A-Z0-9_]{2,80}$/D',$r['status'])===1?$r['status']:null,
                'code'=>is_string($r['code']??null)&&preg_match('/^[A-Z0-9_]{2,100}$/D',$r['code'])===1?$r['code']:null];
        }catch(Throwable){return null;}
    }
    private static function allOwners(string $private,string $env):array {
        try{
            require_once __DIR__.'/workflow.php';
            $j=MigrationMasterWorkflow::state($private)['job'];$tasks=MigrationMasterWorkflow::tasks();$out=[];
            if(($j['environment']??null)!==$env)$j=null;
            foreach($tasks as $id=>$t)if(in_array($env,$t['env'],true))
                $out[$id]=self::ownerProgress($private,$env,$id,$t,$j);
            return [$j,$out];
        }catch(Throwable){return [null,[]];}
    }
    private static function incidents(string $private,string $env,?array $job,array $owners):string{
        if($env!=='production')return '';
        $file=__DIR__.'/incidents.php';
        if(!is_file($file)||is_link($file))return '';
        try{
            require_once $file;
            $run=null;$report=null;
            if(($job['task']??null)==='priority-check'&&($job['environment']??null)===$env){
                $run=self::name($job['run']??null)?$job['run']:null;
                if($run!==null)$report=self::json($private,'migration-priority-data/'.$run.'/report.json');
            }else{
                $hit=self::latest($private,'migration-priority-data','report.json');
                if($hit)[$report,$run]=$hit;
            }
            $read=static fn(string $rel)=>self::json($private,$rel,null,str_contains($rel,'/families/')?65536:self::MAX_REPORT);
            $html=MigrationMasterIncidents::render($report,$run,is_array($_GET??null)?$_GET:[],$private,$read);
            // Owner-level blockers are separate from the family counts.
            $h=[self::class,'h'];$issues=[];
            foreach($owners as $id=>$row){
                if($id==='priority-check'||!in_array($row['status']??null,['ERROR','BLOCKED','REVIEW_REQUIRED','FINISHED_WITH_HOLDS','PAUSED','UNCERTAIN','NO_GO'],true))continue;
                $issues[]='<li><b>'.$h($id).'</b> · '.$h($row['status']).(isset($row['run'])?' · '.$h($row['run']):'').(isset($row['code'])?' · '.$h($row['code']):'').' · Revisar el rebut del propietari; no és una correcció automàtica.</li>';
            }
            if($issues)$html.='<details style="border-top:1px solid #d5e0e6;padding:.75rem 0"><summary><b>Altres bloquejos de procés</b> · '.count($issues).'</summary><p>Observacions independents; no se sumen a les famílies.</p><ul>'.implode('',$issues).'</ul></details>';
            return $html;
        }catch(Throwable){return '<p>Incidències: lectura privada temporalment no disponible. El cens i la cua no canvien.</p>';}
    }
    /** Optional exact config snippet for a new INITIAL_DOCUMENTS run.
     * The old controller still validates all manifests and gates at inventory/preview.
     * There is no write, capability, implicit phase advance or approval here. */
    public static function documentFragment(string $private,array $cfg,array $current,array $next): ?string {
        if (($cfg['environment']??null)!=='production' || ($cfg['permit']??null)!==null
            || ($current && (($current['phase']??null)!=='finished'||($current['busy']??null)!==false
                || ($current['auto']??null)!==false || self::lotState($current)['state']!=='LOTS FINALITZATS'))) return null;
        $run=$next['run']??null;$sha=$next['document_plan']??null;
        $engine=$cfg['config']??[];$vault=$engine['private']??null;
        if (!self::name($run)||!self::digest($sha)||$run===($cfg['run']??null)||!is_string($vault)
            || !str_starts_with($vault,$private.'/')||realpath($vault)!==$vault) return null;
        // Never suggest reusing an existing checkpoint, even if it is unreadable.
        $state=$cfg['state']??null;
        if (!is_string($state)||!str_starts_with($state,$private.'/')||realpath($state)!==$state
            || file_exists($state.'/'.hash('sha256',serialize(['production',$run])).'.json')
            || is_link($state.'/'.hash('sha256',serialize(['production',$run])).'.json')) return null;
        $p=self::json($private,substr($vault,strlen($private)+1).'/'.$sha,$sha);
        $m=$p['manifests']??null;
        if (($p['format']??null)!=='SIF_COORDINATED_DOCUMENTS_V1'
            || ($p['status']??null)!=='COMPILED_REQUIRES_PROD_PREFLIGHT'
            || !self::digest($engine['snapshot']??null)||($p['snapshot']??null)!==$engine['snapshot']
            || !is_string($engine['pins']['gestio']['server']??null)
            || ($p['source_server']??null)!==$engine['pins']['gestio']['server']
            || !is_array($m)||!array_is_list($m)||!$m||count($m)>20000) return null;
        $seen=[];
        foreach ($m as $item) {
            if (!self::digest($item)||isset($seen[$item])) return null;
            $seen[$item]=true;
        }
        // Existence only: the existing engine will independently validate every manifest's bytes and ownership.
        foreach ($m as $item) if (realpath($vault.'/'.$item)!==$vault.'/'.$item||!is_file($vault.'/'.$item)) return null;
        $values=['environment'=>'production','run'=>$run,'scope'=>'INITIAL_DOCUMENTS','size'=>20,
            'interval'=>60,'tables'=>[],'initial_manifest'=>null,'document_plan'=>$sha,'manifests'=>$m,'permit'=>null];
        $lines=[];foreach ($values as $key=>$value) $lines[]=var_export($key,true).' => '.var_export($value,true).',';
        return implode("\n",$lines);
    }
    // Presentation only: read the fixed, private coordinator checkpoint.
    // Never call a controller, worker, cron, or owner from the refresh path.
    private static function refreshActive(string $private,array $cfg,array $current): bool {
        $env=$cfg['environment']??null;
        if(!in_array($env,['production','development'],true)||!empty($cfg['form_readonly'])
            ||!empty($current['busy'])||!empty($current['auto'])
            ||(!empty($current['armed'])&&($current['phase']??null)!=='finished')) return false;
        $s=self::json($private,'migration-master-data/state.json');$j=$s['job']??null;
        if(($s['format']??null)!=='PRISMA_MIGRATION_MASTER_V2'||!is_int($s['rev']??null)||!is_array($s['history']??null)||!is_array($j)
            ||($j['environment']??null)!==$env||!is_string($j['task']??null)||!self::name($j['run']??null)
            ||!is_bool($j['write']??null)||!is_array($j['pins']??null)||!is_int($j['expires']??null)||!is_int($j['ticks']??null)
            ||!self::digest($j['key']??null)||!hash_equals(hash('sha256',$env."\0".$j['task']."\0".$j['run']),$j['key']))return false;
        return in_array($j['status']??null,['QUEUED','RUNNING'],true);
    }
    /** Private aggregate only. A preview is not a migration or a permit. */
    private static function packSummary(string $private,string $env):string {
        if($env!=='production')return '';
        $base='migration-data/pack-final-normalization';
        $hit=self::latest($private,$base,'report.json');
        if(!$hit)return '';
        [$r,$run]=$hit;
        if(($r['format']??null)!==self::FORMATS['pack-preview']||($r['run']??null)!==$run
            ||($r['database_writes']??null)!==0||($r['apply_authorized']??null)!==false
            ||($r['flags_changed']??null)!==0||!in_array($r['scope']??null,['OPERATIONAL_UNPAID','HISTORICAL'],true))return '';
        $h=[self::class,'h'];$statuses=$r['statuses']??[];
        if(!is_array($statuses))return '';
        foreach($statuses as $k=>$n)if(!preg_match('/^[A-Z0-9_]{2,100}$/D',(string)$k)||!is_int($n)||$n<0)return '';
        $n=$statuses['CANDIDATE_COMMERCIAL_ONLY']??0;
        $status=in_array($r['status']??null,self::STATES,true)?$r['status']:'REVISIÓ';
        $out='<details open style="border-top:1px solid #dde5ea;padding:.75rem 0"><summary><b>PACK · preparació del recàlcul</b></summary>'
            .'<p>'.$h($run).' · '.$h($r['scope']).' · '.$h($status).'</p>'
            .'<p><b>'.$h($n).' candidats</b> al recàlcul · '.$h($statuses['ALREADY_NORMALIZED']??0).' ja normalitzats · '.$h(array_sum($statuses)).' famílies observades. Cap escriptura de BD.</p>';
        foreach(['reasons'=>'Motius','composition'=>'Proves de composició'] as $key=>$label){
            $counts=$r[$key]??[];
            if(!is_array($counts)||!$counts)continue;
            $out.='<p><b>'.$h($label).'</b></p><ul>';
            foreach(array_slice($counts,0,40,true) as $code=>$count)
                if(is_string($code)&&preg_match('~^[A-Z0-9_/]{2,100}$~D',$code)&&is_int($count)&&$count>=0)$out.='<li>'.$h($code).' · '.$h($count).'</li>';
            $out.='</ul>';
        }
        $deferred=($statuses['DEFERRED_HISTORICAL_MEMBERS']??0)+($statuses['DEFERRED_INACTIVE_PACK']??0);
        $out.='<p><b>'.$h($deferred).' famílies diferides</b> per membres C/X o manca de prova de composició vigent. No es reparteix cap import d’aquestes famílies.</p>';
        if($r['scope']==='HISTORICAL')return $out.'<p>Normalització històrica diferida al circuit de canvi de curs. No facis PREPARE ni APPLY amb aquest informe. Conserva els runs ja aplicats.</p></details>';
        if(($r['version']??null)!=='20270101-PACK-ACTIVE-ONLY-04')
            return $out.'<p>PREVIEW anterior al criteri de només packs actius. Conserva el run i executa un PREVIEW nou; no facis PREPARE ni APPLY amb aquest informe.</p></details>';
        if($status!=='FINISHED')return $out.'<p>Espera el final del PREVIEW.</p></details>';
        if($n===0&&$r['scope']==='OPERATIONAL_UNPAID')return $out.'<p>No hi ha candidats operatius. No facis PREPARE ni APPLY; revisa els motius.</p></details>';
        $prepared=self::latest($private,$base,'prepare-report.json');
        if($prepared&&($prepared[0]['preview_run']??null)===$run&&($prepared[0]['scope']??null)===$r['scope']
            &&($prepared[0]['database_writes']??null)===0&&($prepared[0]['apply_authorized']??null)===false){
            $p=$prepared[0];$ready=$p['counts']['READY']??0;
            if(is_int($ready)&&$ready>=0){
                $ps=in_array($p['status']??null,self::STATES,true)?$p['status']:'REVISIÓ';
                $out.='<p><b>PREPARE · '.$h($prepared[1]).' · '.$h($ps).' · '.$h($ready).' READY</b></p>';
                foreach(array_slice(is_array($p['reasons']??null)?$p['reasons']:[],0,40,true) as $code=>$count)
                    if(is_string($code)&&preg_match('/^[A-Z0-9_]{2,100}$/D',$code)&&is_int($count)&&$count>=0)$out.='<p>'.$h($code).' · '.$h($count).'</p>';
                $execBase=$base.'/'.$prepared[1].'/';
                $ap=self::json($private,$execBase.'apply-report.json');$re=self::json($private,$execBase.'reconciliation-report.json');
                $observed=false;
                foreach([['APPLY',$ap,'acknowledged'],['RECONCILE',$re,'reconciled']] as [$label,$stage,$counter]){
                    if(!$stage||!self::digest($p['plan_sha256']??null)||($stage['plan_sha256']??null)!==$p['plan_sha256']
                        ||($stage['run']??null)!==$prepared[1]||($stage['scope']??null)!==$r['scope']
                        ||!in_array($stage['status']??null,self::STATES,true)||!is_int($stage[$counter]??null)||$stage[$counter]<0||$stage[$counter]>$ready)continue;
                    $out.='<p><b>'.$label.' · '.$h($stage['status']).' · '.$h($stage[$counter]).' / '.$h($ready).' casos</b></p>';$observed=true;
                }
                if($observed)$out.='<p>Ja hi ha evidència d’execució del run. Conserva el pla i continua pel seu estat; no tornis a preparar-lo.</p>';
                elseif(file_exists($private.'/'.$execBase.'apply-report.json')||file_exists($private.'/'.$execBase.'reconciliation-report.json'))$out.='<p>Hi ha un informe d’execució no verificable; no repeteixis APPLY.</p>';
                elseif($ps==='SEALED'&&$ready===0)$out.='<p>Cap cas executable: APPLY bloquejat.</p>';
                elseif($ps==='SEALED'&&$ready>0)$out.='<p>Pla preparat; revisa el SHA, recompte, còpia i permís separat. No és autorització d’APPLY.</p>';
                return $out.'</details>';
            }
        }
        $relative=$base.'/'.$run.'/report.json';
        $sha=@hash_file('sha256',$private.'/'.$relative);
        if(!self::digest($sha)||self::json($private,$relative,$sha)!==$r)
            return $out.'<p>El report ha canviat durant la consulta; actualitza abans de preparar.</p></details>';
        return $out.'<p>PREVIEW finalitzat. PREPARE ha de segellar un run diferent i revalidar originals i dependències. APPLY continua separat.</p>'
            .'<p>preview_run: <code>'.$h($run).'</code><br>preview_report_sha256: <code>'.$h($sha).'</code></p></details>';
    }
    /** Display sealed batch references, never the originals or receipt IDs.
     * Each run/hash is deterministic; completed or uncertain runs are not
     * suggested as a new batch. All owner gates remain in the master. */
    private static function preparedEconomics(string $private,string $env):string {
        if($env!=='production')return '';
        $hit=self::latest($private,'migration-economic-prepare-data','report.json');
        if(!$hit)return '';$r=$hit[0];$run=$hit[1];
        if(($r['format']??null)!==self::FORMATS['economic-prepare']||($r['environment']??null)!==$env
            ||($r['run']??null)!==$run||($r['database_writes']??null)!==0||($r['flags_changed']??null)!==0||($r['apply_authorized']??null)!==false)return '';
        $h=[self::class,'h'];$out='<details style="border-top:1px solid #dde5ea;padding:.75rem 0"><summary><b>Lots econòmics preparats</b></summary>';
        if(in_array($r['legacy_scope']??null,['DEV','RESIDUAL'],true))$out.='<p>Font: '.$h($r['legacy_scope']).' · omesos (fora d’abast o ja presents): '.$h((int)($r['skipped']??0)).' · cap confirmació bancària.</p>';
        if(($r['legacy_scope']??null)==='RESIDUAL'){
            $out.='<p>Originals llegits: '.$h((int)($r['legacy_scanned']??0)).' · coberts/retinguts DEV: '.$h((int)($r['dev_excluded']??0)).' · fora del tall: '.$h((int)($r['outside_cutoff']??0)).' · proves derivades revisades: '.$h((int)($r['derived_reviewed_inputs']??0)).'. No acredita conciliació completa.</p>';
            foreach(['sealed_roles','sealed_kinds'] as $field){
                $summary=[];
                foreach((array)($r[$field]??[]) as $kind=>$n)if(is_string($kind)&&preg_match('/^[A-Z_]{2,40}$/D',$kind)&&is_int($n)&&$n>=0)$summary[]=$h($kind).': '.$h($n);
                if($summary)$out.='<p>'.implode(' · ',$summary).'</p>';
            }
        }
        $counts=$r['priority_requests']??[];
        if(is_array($counts)&&count($counts)===3&&count(array_filter($counts,fn($v)=>is_int($v)&&$v>=0))===3)
            $out.='<p>Peticions de prova: '.$h($counts[0]).' prioritàries amb pendent observat · '.$h($counts[1]).' actives · '.$h($counts[2]).' resta. No acrediten un cobrament.</p>';
        $holds=$r['hold_counts']??[];
        if(is_array($holds))foreach(array_slice($holds,0,30,true) as $code=>$n)
            if(is_string($code)&&preg_match('/^[A-Z0-9_]{2,100}$/D',$code)&&is_int($n)&&$n>=0)$out.='<p>'.$h($code).' · '.$h($n).'</p>';
        if(($r['status']??null)!=='FINISHED'||!self::digest($r['batches_index']??null))
            return $out.'<p>Cap lot disponible per PREVIEW amb aquesta observació; no facis APPLY. Les proves originals i les peticions són privades.</p></details>';
        $index=self::json($private,'migration-economic-prepare-data/'.$run.'/'.$r['batches_index'],$r['batches_index'],8388608);
        if(($index['format']??null)!=='PRISMA_ECONOMIC_SEALED_BATCH_INDEX_V1'||($index['run']??null)!==$run||($index['environment']??null)!==$env
            ||($index['apply_authorized']??null)!==false||!is_array($index['batches']??null)||count($index['batches'])>20000)return $out.'<p>Índex privat no verificable.</p></details>';
        $n=0;
        foreach($index['batches'] as $b){
            if(!is_array($b)||!self::digest($b['batch']??null)||($b['run']??null)!=='econ-batch-'.$b['batch']||!in_array($b['role']??null,['web','factures'],true)
                ||!in_array($b['priority']??null,[0,1,2],true)||!is_int($b['proofs']??null)||$b['proofs']<1||$b['proofs']>50)continue;
            $path='migration-economic-final-data/'.$b['run'].'/report.json';
            // Even a report unreadable by the panel belongs to an existing
            // run and must be reconciled, not automatically selected again.
            if(file_exists($private.'/'.$path)||is_link($private.'/'.$path))continue;
            if(++$n>20)break;
            $out.='<p><b>'.$h(['Actives amb pendent','Actives','Històric'][$b['priority']]).' · '.$h($b['role']).' · '.$h($b['proofs']).' proves</b><br>Run: <code>'.$h($b['run']).'</code><br>Lot: <code>'.$h($b['batch']).'</code><br>Confirmació: <code>PREPARAR economic-preview '.$h($b['run']).'</code></p>';
        }
        return $out.($n===0?'<p>No queda cap lot nou en aquest índex. Contrasta els runs existents.</p>':'<p>Configura economic-final.local.php amb operation=PREVIEW, run i review_batch_sha256 del lot; preview_sha256 buit. No dona permís d’APPLY.</p>').'</details>';
    }
    private static function holdExceptions(string $private,string $env):string {
        if($env!=='development')return '';
        $hit=self::latest($private,'migration-graph-hold-review-data','report.json');
        if(!$hit)return '';
        [$r,$run]=$hit;
        if(($r['format']??null)!=='PRISMA_GRAPH_HOLD_REVIEW_V1'||($r['environment']??null)!=='development'
            ||($r['scope_complete']??null)!==false||($r['apply_authorized']??null)!==false||($r['database_writes']??null)!==0||($r['flags_changed']??null)!==0)return '';
        $x=self::json($private,'migration-graph-hold-review-data/'.$run.'/exception-cases.json');
        if(($x['format']??null)!=='PRISMA_GRAPH_HOLD_EXCEPTION_LIST_V1'||($x['run']??null)!==$run||($x['checkpoint_sha256']??null)!==($r['checkpoint_sha256']??null)
            ||($x['scope_complete']??null)!==false||($x['apply_authorized']??null)!==false||!is_array($x['cases']??null))return '';
        $h=[self::class,'h'];$out='<details style="border-top:1px solid #dde5ea;padding:.75rem 0"><summary><b>Casos excepcionals de DEV</b> · '.$h(count($x['cases'])).'</summary><p>Mostra fins a 100 casos del snapshot. Les claus exactes permeten recuperar els originals; no són una aprovació ni un tancament. Detall íntegre a private/migration-graph-hold-review-data/'.$h($run).'/exception-cases.json.</p>';
        foreach(array_slice($x['cases'],0,100) as $v){
            if(!is_array($v)||!is_string($v['table']??null)||!preg_match('/^[a-z_]{1,80}$/D',$v['table'])||!self::digest($v['case_sha256']??null))continue;
            $out.='<p><b>'.$h($v['table']).' · '.$h(is_scalar($v['pk']??null)?$v['pk']:'arrel no localitzada').'</b> · '.$h(is_string($v['current']??null)?$v['current']:'REVIEW').' · '.$h(is_string($v['route']??null)?$v['route']:'OWNER_REVIEW');
            if(is_string($v['edge']??null))$out.=' · relació '.$h($v['edge']);
            $out.=' · detall privat <code>'.$h($v['case_sha256']).'</code></p>';
        }
        return $out.'</details>';
    }
    public static function render(string $private,array $cfg,array $current): string {
        $env=$cfg['environment']??null;
        if (!in_array($env,['production','development'],true) || realpath($private)!==$private) return '';
        $registered=self::registrations($private,$env);
        $catalog=require __DIR__.'/catalog.php';
        $registry=self::json($private,'migration-master/runs.local.json');
        $h=[self::class,'h'];
        $originalReview=self::originalReview($private,$env);
        $refresh=self::refreshActive($private,$cfg,$current)||($originalReview['status']??null)==='IN_PROGRESS';
        [$job,$owners]=self::allOwners($private,$env);
        $out='<div id="migration-master"'.($refresh?' data-master-refresh="10"':'').' style="padding:1.2rem;background:white;border-radius:12px;margin:1rem 0">'
            .'<h2>Full mestre de migracions · '.$h(strtoupper($env)).'</h2>'
            .($refresh?'<p id="migration-master-refresh-status" role="status" aria-live="polite">Actualització manual disponible.</p>':'')
            .'<p><b>Cap GO automàtic.</b> Els controls de lots de dalt segueixen sent els únics controls del motor de lots. La cua de processos coordina els propietaris independents.</p>';
        if($job){
            $out.='<div style="border:1px solid #d5e0e6;border-radius:8px;padding:.8rem;margin:.75rem 0"><b>Procés encarregat · '.$h($job['task']).'</b> · '.$h($job['run']).' · '.$h($job['status'])
                .MigrationMasterProgress::html($owners[$job['task']]['progress']??null).'</div>';
        }
        $out.=self::uncertainGraph($private,$env,$job);
        if($env==='production')$out.=self::originalReviewHtml($originalReview);
        $out.=self::incidents($private,$env,$job,$owners);
        $out.=self::holdExceptions($private,$env);
        $out.=self::packSummary($private,$env);
        $out.=self::preparedEconomics($private,$env);
        if ($current) {
            $st=self::lotState($current);
            $out.='<p><b>Run del panell:</b> '.$h($cfg['run']??'').' · '.$h($st['state']).' · ' .$h($st['detail']).'</p>'.MigrationMasterProgress::html($st['progress']??null);
        }
        if (($registry['environment']??null)===$env && is_array($registry['next_documents']??null)) {
            $fragment=self::documentFragment($private,$cfg,$current,$registry['next_documents']);
            if ($fragment!==null) $out.='<details style="border-top:1px solid #dde5ea;padding:.75rem 0">'
                .'<summary><b>Configuració del següent pla documental segellat (proposta, no aplica)</b></summary>'
                .'<p>Només després de conciliar l’anterior i aturar el cron. Fusiona aquests camps dins del return de local.php; conserva config, state, secrets i pins. El permís és nul; cal el preflight i una autorització nova. La llista prové del pla exactament identificat pel SHA; encara no acredita els manifests ni el tall.</p><pre style="overflow:auto;max-height:24rem">'.$h($fragment).'</pre></details>';
        }
        foreach ($catalog as $group=>$rows) {
            $out.=$group==='operational'
                ?'<h3>A · Deixar WEB i SIF operatius (prioritat)</h3><p>Executar primer els originals pendents, els lots de reconstrucció amb dependències exactes i la normalització operativa de PACK. QUEUE/PREPARE/PREVIEW preparen; APPLY és la migració real i requereix permís separat. El cens priority-check és contrast posterior, no un prerequisit global. Els plans documentals existents no es reexecuten. Els casos no resolts continuen bloquejats; un manifest segellat no es parteix.</p>'
                :'<h3>B · Històric i reconstrucció de registres</h3><p>Conservar els set plans, ordre i proves existents. No confondre originals importats amb cobraments o registres que s’han de reconstruir. La conciliació final és posterior.</p>';
            foreach ($rows as [$id,$title,$desc,$lane,$cron,$doc,$report]) {
                $known=null;
                if (isset($registered[$id])) {
                    $row=$registered[$id];
                    $known=(($cfg['run']??null)===$row['run']&&($current['plan']??null)===$row['controller_plan'])
                        ?self::lotState($current)+['run'=>$row['run']]
                        :self::registeredLot($private,$env,$row);
                } elseif ($id==='enrollment'&&($cfg['scope']??null)==='INITIAL_WEB'&&($cfg['tables']??null)===['inscripcions']&&$current) {
                    $known=self::lotState($current)+['run'=>$cfg['run']];
                }
                $observed=$report?self::report($private,$env,$report):null;
                if($id==='schema'&&isset($owners['schema-check']['progress']))$observed=['state'=>'DIAGNÒSTIC OBSERVAT','detail'=>'Identitat i connexions; no autoritza l’aplicació.','progress'=>$owners['schema-check']['progress']];
                $metric=$known['progress']??$observed['progress']??null;
                if($report==='priority-check'&&($job['task']??null)==='priority-check'&&($job['run']??null)===($observed['run']??null))$metric=$owners['priority-check']['progress']??$metric;
                $state=$known['state']??$observed['state']??'PENDENT DE CONTRAST';
                $out.='<details style="border-top:1px solid #dde5ea;padding:.75rem 0"><summary style="cursor:pointer"><b>'
                     .$h($title).'</b> · '.$h($state).MigrationMasterProgress::html($metric).'</summary><p>'.$h($desc).'</p>';
                foreach (array_filter([$known,$observed]) as $e) {
                    $out.='<p>'.$h($e['state']).' · '.$h($e['detail'])
                        .(isset($e['run'])?' · Run '.$h($e['run']):'').(isset($e['time'])?' · '.$h($e['time']):'').'</p>';
                }
                $out.='<p><small>'.$h($lane).'</small><br>';
                if ($cron) $out.='Propietari CLI: <code>'.$h(preg_replace('~^sif/~','htdocs/',$cron)).'</code><br>';
                $out.='Procediment: <a target="_blank" rel="noopener noreferrer" href="https://github.com/orgmeriemprismacat-del/verifactu/blob/main/'.$h($doc).'">'.$h(basename($doc)).'</a></p></details>';
            }
        }
        $out.='<details style="border-top:1px solid #dde5ea;padding:.75rem 0"><summary><b>Progrés per procés independent</b></summary>';
        foreach($owners as $id=>$e)$out.='<div style="padding:.4rem 0;border-bottom:1px solid #eef2f4"><b>'.$h($id).'</b>'.(isset($e['run'])?' · '.$h($e['run']):'').MigrationMasterProgress::html($e['progress']??null).'</div>';
        $out.='</details><p><small>Percentatges de la feina observada (o de la fase indicada), mai percentatge de GO. Temps orientatiu amb ritme real i volum disponible; els diagnòstics conclosos no acrediten aplicació. El cens auxiliar de prioritat no toca el checkpoint del propietari.</small></p>';
        return $out.'<p><small>Estats del mateix PAY i última observació disponible. Els altres entorns, informes absents, snapshots antics i autoritzacions s’han de contrastar. Obrir aquesta pantalla no executa cap cron, SQL o escriptura de BD.</small></p></div>';
    }
    // Reuse the already authorized nonce on the original authenticated view.
    // No new public endpoint, global CSP change, or script data from reports.
    private static function refreshScript(string $nonce): string {
        return '<script nonce="'.self::h($nonce).'">'.<<<'JS'
(() => {
    'use strict';
    const interval=10000;
    let timer=null, stopped=false, lastPointer=0;
    const region=()=>document.getElementById('migration-master-live');
    const active=()=>region()?.querySelector('#migration-master[data-master-refresh="10"]');
    const status=(text)=>{const el=document.getElementById('migration-master-refresh-status');if(el)el.textContent=text;};
    const refreshed=()=>status('Actualització automàtica cada 10 s · darrera consulta '+new Date().toLocaleTimeString('ca-ES'));
    const stop=()=>{stopped=true;if(timer!==null)clearTimeout(timer);};
    // Do not replace forms while the operator is editing or submitting them.
    document.addEventListener('submit',stop,true);
    document.addEventListener('pointerdown',e=>{if(e.target instanceof Element&&e.target.closest('form'))lastPointer=performance.now();},true);
    const interacting=()=>document.hidden||Boolean(document.activeElement?.matches('form input:not([type=hidden]),form textarea,form select,form button'))||(lastPointer>0&&performance.now()-lastPointer<1500);
    const schedule=()=>{if(!stopped&&active())timer=setTimeout(tick,interval);};
    const summaryKey=d=>{const s=d.querySelector('summary');return (s?.querySelector('b')?.textContent||s?.textContent||'').trim();};
    async function tick(){
        if(stopped||!active())return;
        if(interacting()){schedule();return;}
        try{
            // GET status only; never submit or replay a POST. The existing
            // authentication and no-store response remain authoritative.
            const url=new URL('./migracio.php',window.location.href);
            const filter=new URL(window.location.href).searchParams;
            for(const key of ['inc_reason','inc_page','inc_idpag']){
                if(filter.has(key))url.searchParams.set(key,filter.get(key));
            }
            const response=await fetch(url,{method:'GET',credentials:'same-origin',cache:'no-store',redirect:'error'});
            if(stopped)return;
            if(response.status===401||response.status===403){status('Sessió no disponible. Actualitza l’estat per tornar a entrar.');stop();return;}
            if(!response.ok)throw new Error('status');
            const page=new DOMParser().parseFromString(await response.text(),'text/html');
            const next=page.getElementById('migration-master-live');
            if(!next||!next.querySelector('#migration-master')||next.querySelector('script,iframe,object,embed')){
                status('Sessió caducada o panell no disponible. Actualitza l’estat manualment.');stop();return;
            }
            if(stopped)return;
            // An action may have started while the GET was in flight.
            if(interacting()){schedule();return;}
            const current=region();if(!current){stop();return;}
            const open=new Set(Array.from(current.querySelectorAll('details[open]'),summaryKey));
            const visible=Array.from(current.querySelectorAll('details')).map(summaryKey);
            for(const details of next.querySelectorAll('details')){
                const key=summaryKey(details);
                if(visible.includes(key))details.open=open.has(key);
            }
            const x=window.scrollX,y=window.scrollY;
            current.replaceWith(document.importNode(next,true));
            window.scrollTo(x,y);
            // When the owner finishes, pauses, or requires review, display
            // the new terminal controls and stop polling automatically.
            if(!active()){stop();return;}
            refreshed();
        }catch(e){if(!stopped)status('Consulta temporalment no disponible; es tornarà a provar en 10 s.');}
        schedule();
    }
    if(active()){refreshed();schedule();}
})();
JS
        .'</script>';
    }
    // Keep the original lot controls, section nodes, JS and CSRF unchanged.
    public static function insert(string $page,string $panel): string {
        if ($panel==='' || !str_contains($page,'</main>')) return $page;
        // Wrap the master dashboard AND coordinator controls, but no original
        // lot/login form. Every response includes the wrapper, even terminal.
        if(str_contains($panel,'id="migration-master"')){
            $active=str_contains($panel,'data-master-refresh="10"');
            $panel='<div id="migration-master-live">'.$panel.'</div>';
            if($active&&preg_match('/<script nonce="([a-f0-9]{32})">/',$page,$m)===1)$panel.=self::refreshScript($m[1]);
        }
        return substr_replace($page,$panel,strrpos($page,'</main>'),0);
    }
}


