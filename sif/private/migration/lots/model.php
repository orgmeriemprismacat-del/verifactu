<?php
declare(strict_types=1);
function lotAssert($ok,string $code):void{
    if(!$ok)throw new DomainException($code);
}
function lotId(mixed $v):string{return hash('sha256',serialize($v));}
/** Explicit existing table selector: full initial migration remains the default. */
function lotInitialEnrollmentScope(array $c):bool{
    if(($c['scope']??null)!=='INITIAL_WEB')return false;
    $tables=$c['tables']??[];
    lotAssert(in_array($tables,[[],['*'],['inscripcions']],true),'INITIAL_WEB_TABLES');
    return $tables===['inscripcions'];
}
function lotValidate(array $c):void{
    lotInitialEnrollmentScope($c);
    $env=$c['environment']??null;$scope=$c['scope']??null;$run=$c['run']??null;
    $size=$c['size']??null;$interval=$c['interval']??null;$margin=$c['margin_percent']??null;$reserve=$c['reserve_minutes']??null;
    lotAssert(in_array($env,['development','production'],true),'CONFIG_ENVIRONMENT');
    lotAssert(in_array($scope,$env==='development'?['DEV']:['WEB','DOCUMENTS','CHECK','INITIAL_WEB','INITIAL_DOCUMENTS'],true),'CONFIG_SCOPE');
    lotAssert(is_string($run)&&preg_match('/^[a-zA-Z0-9._-]{12,80}$/D',$run),'CONFIG_RUN');
    lotAssert(is_int($size)&&$size>=1&&$size<=500&&($scope!=='INITIAL_WEB'||$size===500)
        &&($scope!=='INITIAL_DOCUMENTS'||$size<=20),'CONFIG_SIZE');
    lotAssert(is_int($interval)&&$interval>=0&&$interval<=86400,'CONFIG_INTERVAL');
    lotAssert(is_int($margin)&&$margin>=0,'CONFIG_MARGIN');
    lotAssert($reserve===null||(is_int($reserve)&&$reserve>=0),'CONFIG_RESERVE');
}
function lotPermit(array $c,array $s):bool{
    $p=$c['permit']??null;
    return is_array($p)&&($p['environment']??null)===$c['environment']&&($p['plan']??null)===$s['plan']
        &&is_int($p['expires']??null)&&$p['expires']>time()&&$p['expires']<=time()+86400;
}
function lotInit(array $c,array $groups,string $version):array{
    lotValidate($c);
    $total=0;$batches=0;
    foreach($groups as $g){
        lotAssert(is_int($g['n'])&&$g['n']>0,'SIZE');
        $total+=$g['n'];$batches+=(int)ceil($g['n']/$c['size']);
    }
    lotAssert($batches>0,'EMPTY');
    $plan=lotId([$version,$c['environment'],$c['run'],$c['scope'],$c['size'],$groups]);
    return ['plan'=>$plan,'version'=>$version,'groups'=>$groups,'total'=>$total,'batches'=>$batches,
        'index'=>0,'offset'=>0,'after'=>[],'completed'=>0,'done'=>0,'phase'=>'preview',
        'auto'=>false,'armed'=>false,'busy'=>false,'rev'=>0,'stats'=>[],'receipt'=>null,'until'=>0];
}
function lotCurrent(array $c,array $s):array {
    $g=$s['groups'][$s['index']];
    $g['limit']=min($c['size'],$g['n']-$s['offset']);
    $g['start']=($g['base']??0)+$s['offset'];
    $g['after']=$g['sealed_after']??$s['after'];
    return $g;
}
function lotNext(array &$s,array $g,array $r):void{
    lotAssert($r['n']===$g['limit'],'COUNT_CHANGED');
    $s['done']+=$r['n'];$s['completed']++;$s['offset']+=$r['n'];
    $s['after']=$r['after']??[];
    if($s['offset']===$g['n']){
        $s['index']++;$s['offset']=0;$s['after']=[];
    }
    $s['receipt']=null;$s['until']=0;
    $s['phase']=$s['done']===$s['total']?'finished':'preview';
    if($s['phase']==='finished')$s['auto']=false;
}
function lotStats(array &$s,string $class,string $phase,float $elapsed):void{
    $v=$s['stats'][$class][$phase]??['n'=>0,'seconds'=>0.0];
    $v['n']++;$v['seconds']+=$elapsed;$s['stats'][$class][$phase]=$v;
}
function lotCronCap(array $c):int {
    if($c['environment']==='production'&&in_array($c['scope'],['INITIAL_WEB','INITIAL_DOCUMENTS'],true))return 32;
    return $c['environment']==='production'&&in_array($c['scope'],['WEB','DOCUMENTS'],true)?8:1;
}
/** Model the real controller: a cron tick starts at most cap steps,
 * and does not start one more after 12 s. A running step can overrun.
 * Durations are measured per class/phase, not invented from read speed. */
function lotPackedSeconds(array $steps,int $interval,int $cap):int{
    $elapsed=0.0;$tick=0.0;$n=0;
    foreach($steps as $seconds){
        lotAssert(is_numeric($seconds)&&$seconds>0,'ESTIMATE_SAMPLE');
        if($n&&($n===$cap||$tick>=12)){
            $elapsed+=max($interval,ceil($tick/max(1,$interval))*$interval);
            $tick=0.0;$n=0;
        }
        $tick+=$seconds;$n++;
    }
    return (int)ceil($elapsed+$tick);
}
function lotEta(array $c,array $s):array {
    $out=[];$steps=[];$pending=$s['batches']-$s['completed'];
    $ready=$s['phase']==='apply'&&$s['until']>time();
    $packed=$c['interval']>0&&lotCronCap($c)>1;
    $raw=['preview'=>0.0,'apply'=>0.0];$missing=['preview'=>[],'apply'=>[]];
    foreach($s['groups'] as $i=>$g){
        if($i<$s['index'])continue;
        $n=(int)ceil(($g['n']-($i===$s['index']?$s['offset']:0))/$c['size']);
        $samples=[];
        foreach(['preview','apply'] as $phase){
            if($phase==='apply'&&$c['scope']==='CHECK')continue;
            $count=$n-(int)($i===$s['index']&&$ready&&$phase==='preview');
            if(!$count)continue;
            $key=$g['class'];$v=$s['stats'][$key][$phase]??null;
            $sample=$v?$v['seconds']/$v['n']:($c['samples'][$key][$phase]??null);
            if(!is_numeric($sample)||!is_finite((float)$sample)||$sample<=0){$missing[$phase][$key]=true;continue;}
            $samples[$phase]=(float)$sample;
            $raw[$phase]+=$count*($packed?$sample:($c['interval']?max(1,ceil($sample/$c['interval']))*$c['interval']:($sample+0.3)));
        }
        if($packed)for($j=0;$j<$n;$j++){
            if(!($i===$s['index']&&$j===0&&$ready)&&isset($samples['preview']))$steps[]=$samples['preview'];
            if(isset($samples['apply']))$steps[]=$samples['apply'];
        }
    }
    foreach(['preview','apply'] as $phase){
        $out[$phase]=$missing[$phase]?null:(int)ceil($raw[$phase]);
        $out[$phase.'_missing']=array_keys($missing[$phase]);
    }
    $out['steps']=max(0,$pending*($c['scope']==='CHECK'?1:2)-(int)$ready);
    $out['cron_cap']=lotCronCap($c);
    $out['cron_floor']=max(0,(int)ceil($out['steps']/$out['cron_cap'])-1)*$c['interval'];
    $out['wall_seconds']=isset($out['preview'],$out['apply'])
        ?($packed?lotPackedSeconds($steps,$c['interval'],$out['cron_cap']):$out['preview']+$out['apply']):null;
    $out['minutes']=isset($out['wall_seconds'],$c['reserve_minutes'])
        ?(int)ceil($out['wall_seconds']*(1+$c['margin_percent']/100)/60)+$c['reserve_minutes']:null;
    return $out;
}
