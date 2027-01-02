<?php
declare(strict_types=1);
if (!defined('PRISMA_BATCH_PRIVATE')) exit(1);

/** Display-only metrics; a completed observation is not an applied migration. */
final class MigrationMasterProgress
{
    const FORMAT='PRISMA_MASTER_PROGRESS_V1';
    const ACTIVE=['IN_PROGRESS','RUNNING','WAITING_ROW_LOCK','WAITING_MIGRATION_LOCK'];
    static function number(mixed $n):?int{return is_int($n)&&$n>=0?$n:null;}
    static function pair(mixed $done,mixed $total,string $unit,string $scope,string $phase):array{
        $d=self::number($done);$t=self::number($total);
        if($d!==null&&$t!==null&&$d>$t)$t=null;
        return ['done'=>$d,'total'=>$t,'unit'=>$unit,'scope'=>$scope,'phase'=>$phase];
    }
    static function matches(string $id,array $t,array $v):bool{
        if(($t['mode'][0]??null)==='operation')return ($v['mode']??null)===strtolower($t['mode'][1]);
        if(in_array($id,['web-check','web-apply','web-apply-direct'],true))
            return ($v['mode']??null)===($id==='web-check'?'check':'apply')||($id!=='web-check'&&($v['status']??null)==='ALREADY_FINISHED_NO_WRITES');
        return true;
    }
    // A hard, independent child budget. A stalled observation must not hold the master.
    static function supervise(string $file):void{
        if(!is_file($file)||realpath($file)!==$file||!MigrationMasterWorkflow::launchAvailable()||!function_exists('proc_terminate')||!function_exists('proc_get_status'))return;
        $p=@proc_open([PHP_BINARY,$file],[0=>['file','/dev/null','r'],1=>['file','/dev/null','a'],2=>['file','/dev/null','a']],$pipes,dirname($file),null,['bypass_shell'=>true]);
        if(!is_resource($p))return;
        try{
            $end=microtime(true)+5.0;
            while(proc_get_status($p)['running']&&microtime(true)<$end)usleep(25000);
            if(proc_get_status($p)['running'])proc_terminate($p,9);
        }finally{proc_close($p);}
    }
    static function metric(string $task,array $r,array $doneStates=[]):array{
        $status=$r['status']??'';$phase=$r['phase']??$r['stage']??'';
        $p=self::pair(null,null,'unitats','execució observada','unknown');
        if($task==='priority-check')$p=self::pair($r['counts']['families']??null,null,'famílies IDPAG','cens operatiu','priority');
        elseif($task==='dev-graph-hold-review')$p=self::pair($r['processed']??null,$r['total']??null,'components retinguts','revisió del snapshot · '.$phase,'hold-'.$phase);
        elseif($task==='economic-residual-stage')$p=self::pair($r['processed']??null,$r['total']??null,'originals','preparació provisional residual','residual-stage');
        elseif(str_starts_with($task,'dev-graph-remaining-'))$p=self::pair($r['processed']??null,$r['total']??null,'components','suplement residual · '.$phase,'remaining-'.$phase);
        elseif(str_starts_with($task,'dev-graph-supplement-'))$p=self::pair($r['processed']??null,$r['total']??null,'components','suplement · '.$phase,'supplement-'.$phase);
        elseif(str_starts_with($task,'dev-graph-'))$p=self::pair($r['processed']??null,$r['total']??null,$task==='dev-graph-export'&&$phase!=='PACK'?'arrels':'grafs','traspàs històric · '.$phase,'graph-'.$phase);
        elseif($task==='economic-dev-export')$p=self::pair($r['processed']??null,$r['total']??null,'claims','export DEV (dues passades)','dev-export');
        elseif($task==='economic-prepare')$p=self::pair($r['processed']??null,$r['total']??null,$phase==='MANIFESTS'?'manifests':($phase==='PROOFS'?'proves':($phase==='LEGACY'?'originals':($phase==='SEAL'?'candidats':'pàgines'))),'preparació de lots (cap aplicació)','prepare-'.$phase);
        elseif($task==='complement')$p=self::pair($r['task']??null,$r['tasks_total']??null,'tasques','tasques del diagnòstic','complement');
        elseif($task==='coverage'&&$phase==='INVENTORY')$p=self::pair($r['inventory_done']??null,$r['inventory_total']??null,'elements','fase inventari','inventory-'.(int)($r['pass']??0));
        elseif($task==='economics'&&$phase==='REVIEW')$p=self::pair($r['review_examined']??null,$r['review_total']??null,'proves','fase revisió','review');
        elseif($task==='economics'&&$phase==='PROJECTIONS')$p=self::pair($r['projection_observed']??null,$r['projection_targets']??null,'objectius','fase projeccions','projections');
        elseif(in_array($task,['web-apply','web-apply-direct','web-fields'],true)&&($r['mode']??null)==='apply')$p=self::pair($r['state']['rows']??null,$r['total_rows']??null,'files','files de la fase WEB', 'web-'.(($r['mode']??null)==='apply'?'apply':'check'));
        elseif($task==='web-prepare'&&$phase==='documents')$p=self::pair($r['processed']??null,$r['expected_enrollments']??null,'matrícules','fase documental','web-prepare');
        elseif($task==='initial-evidence'&&$phase==='members')$p=self::pair($r['member_count']??null,$r['member_target']??null,'matrícules','fase membres','members');
        elseif($task==='initial-evidence'&&$phase==='invoices')$p=self::pair($r['invoice_count']??null,$r['invoice_target']??null,'factures','fase factures','invoices');
        elseif(in_array($task,['read-1','read-2','read-3','read-4','read-5','read-6-base','read-6','read-7','remainder-inspect','plan1','plan2','plan3','plan4','plan5','plan6','plan7'],true))
            $p=self::pair($r['pages_processed']??null,$r['pages_total']??null,'pàgines','lectura de pàgines','pages');
        elseif($task==='pack-prepare')$p=self::pair($r['processed']??null,$r['total']??null,'famílies','preparació PACK (cap aplicació)','pack-prepare');
        elseif($task==='pack-reconcile')$p=self::pair($r['processed']??null,$r['ready']??null,'famílies','conciliació PACK','pack-reconcile');
        elseif($task==='pack-apply')$p=self::pair($r['acknowledged']??null,$r['ready']??null,'casos','aplicació PACK','pack-apply');
        elseif($task==='audit'&&$phase==='PLAN')$p=self::pair($r['manifest_done']??null,$r['manifest_total']??null,'manifests','fase plans','audit-'.(int)($r['pass']??0));
        elseif($task==='pack-preview')$p=isset($r['processed'])?self::pair($r['processed'],$r['total']??null,'famílies','passada PACK '.(int)($r['pass']??0).($status==='FINISHED'?'':' · volum inicial orientatiu'),'pack-preview-'.(int)($r['pass']??0)):self::pair($r['detail_pages']??null,null,'pàgines','passada PACK '.(int)($r['pass']??0),'pack-preview-'.(int)($r['pass']??0));
        elseif($task==='initial-source')$p=self::pair($r['tables_completed']??null,62,'taules','fase taules WEB','tables');
        // Explicit terminal state is the end of the reported execution only.
        $terminal=in_array($status,$doneStates,true);
        if($terminal){
            if($p['total']!==null&&$p['done']===$p['total']){$p['scope']='execució observada · '.$p['scope'];}
            elseif($task==='priority-check'&&$p['done']!==null)$p['total']=$p['done'];
            else $p=self::pair(null,null,'unitats','execució observada (no conciliació ni GO)','terminal');
        }
        $p['terminal']=$terminal;$p['running']=in_array($status,self::ACTIVE,true);$p['estimated']=false;
        return $p;
    }
    static function lot(array $s):array{
        $p=self::pair($s['done']??null,$s['total']??null,'unitats','lots originals (aplicació)','lots');
        $p['terminal']=($s['phase']??null)==='finished'&&($s['busy']??null)===false&&$p['done']!==null&&$p['done']===$p['total']&&!isset($s['error']);
        $p['running']=!isset($s['error'])&&(!empty($s['busy'])||!empty($s['auto']));$p['estimated']=false;return $p;
    }
    static function key(string $env,string $task,string $run):string{return hash('sha256',$env."\0".$task."\0".$run);}
    static function relative(string $env,string $task,string $run):string{return 'migration-master-progress-data/'.self::key($env,$task,$run).'.json';}
    static function sample(array $p,?array $old,int $now,string $sha):array{
        $n=$p['done'];$prev=$old['sample']??null;
        $sample=['phase'=>$p['phase'],'done'=>$n,'time'=>$now,'sha'=>$sha,'rate'=>null];
        if(is_array($prev)&&($prev['phase']??null)===$p['phase']&&is_int($n)&&is_int($prev['done']??null)&&is_int($prev['time']??null)){
            $elapsed=$now-$prev['time'];$delta=$n-$prev['done'];
            if($delta>0&&$elapsed>0&&$elapsed<=1200)$sample['rate']=$delta/$elapsed;
            elseif($delta===0&&$elapsed>=0&&$elapsed<=1200){
                // Keep the last movement as anchor, but do not manufacture a speed on a stalled tick.
                $sample['time']=$prev['time'];
            }
        }
        return $sample;
    }
    static function combine(array $p,?array $o,?string $sha=null):array{
        $rate=null;$volume=$o['volume']??null;$sample=$o['sample']??null;
        if($sha!==null&&($sample['sha']??null)===$sha&&$p['phase']==='priority'&&!$p['terminal']&&is_array($volume)&&($volume['finished']??false)===true
            &&is_int($volume['total']??null)&&is_int($p['done'])&&$volume['total']>$p['done']&&is_int($volume['observed_at']??null)&&time()-$volume['observed_at']<=3600){
            $p['total']=$volume['total'];$p['estimated']=true;
        }
        if($sha!==null&&is_array($sample)&&($sample['sha']??null)===$sha&&($sample['phase']??null)===$p['phase']&&($sample['done']??null)===$p['done']
            &&is_numeric($sample['rate']??null)&&$sample['rate']>0)$rate=(float)$sample['rate'];
        $d=$p['done'];$t=$p['total'];$remaining=$d!==null&&$t!==null?$t-$d:null;
        $pct=$remaining!==null&&$t>0?min(100,100*$d/$t):null;
        // A rolling census cannot claim 100% before the owner confirms completion.
        if($p['terminal']){$pct=100;$remaining=0;}
        $seconds=$p['running']&&$rate&&$remaining!==null&&$remaining>0?$remaining/$rate:null;
        $eta=$p['terminal']?0:($seconds!==null&&$seconds<=31536000?(int)ceil($seconds):null);
        return $p+['percent'=>$pct,'pending'=>$remaining,'eta'=>$eta];
    }
    static function duration(int $seconds):string{
        return sprintf('%02d h %02d min %02d s',intdiv($seconds,3600),intdiv($seconds%3600,60),$seconds%60);
    }
    static function html(?array $p):string{
        $h=static fn($v)=>htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
        $p=$p??self::combine(self::metric('',[]),null);
        $pct=$p['percent'];$pending=$p['pending'];$eta=$p['eta'];$approx=$p['estimated']?'≈ ':'';
        $value=$pct===null?'no mesurat':$approx.number_format($pct,1,',','.').' %';
        $units=$pending===null?'no mesurades':$approx.number_format($pending,0,',','.').' '.$p['unit'];
        $time=$eta===null?'pendent de volum / mostres':($eta===0?'00 h 00 min 00 s':'≈ '.self::duration($eta));
        if(!$p['running']&&!$p['terminal'])$time='no estimable (sense execució activa)';
        $out='<span style="display:block;margin:.35rem 0;color:#42505b;font-size:.92em"><b>Progrés:</b> '.$h($value);
        if($pct!==null)$out.=' <progress max="100" value="'.$h($pct).'" aria-label="Percentatge del procés observat" style="width:7rem;vertical-align:middle"></progress>';
        $out.=' · <b>Pendents:</b> '.$h($units).' · <b>Temps restant:</b> '.$h($time);
        if($p['done']!==null)$out.=' · '.$h(number_format($p['done'],0,',','.').' / '.($p['total']===null?'?':$approx.number_format($p['total'],0,',','.')).' '.$p['unit']);
        return $out.'<br><small>'.$h($p['scope'].($p['estimated']?' · volum orientatiu de claus observades en producció viva; pot variar.':'')).'</small></span>';
    }
    /** Union of four sorted, distinct, bounded pages. Stop at the earliest
     * saturated frontier, otherwise advancing would skip another source. */
    static function mergePages(array $pages,int $cursor,int $limit):array{
        $frontier=null;$seen=[];
        foreach($pages as $page){
            if(count($page)>$limit)throw new DomainException('PROGRESS_PAGE');
            $prev=$cursor;
            foreach($page as $id){if(!is_int($id)||$id<=$prev)throw new DomainException('PROGRESS_ORDER');$seen[$id]=true;$prev=$id;}
            if(count($page)===$limit)$frontier=$frontier===null?$prev:min($frontier,$prev);
        }
        if($frontier===null)return ['cursor'=>$seen?max(array_keys($seen)):$cursor,'count'=>count($seen),'finished'=>true];
        $count=0;foreach($seen as $id=>$_)if($id<=$frontier)$count++;
        return ['cursor'=>$frontier,'count'=>$count,'finished'=>false];
    }
}
