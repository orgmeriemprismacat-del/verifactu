<?php
declare(strict_types=1);
function lotAssert($ok,string $code):void{
    if(!$ok)throw new DomainException($code);
}
function lotId(mixed $v):string{return hash('sha256',serialize($v));}
function lotValidate(array $c):void{
    lotAssert(in_array($c['environment'],['development','production'],true)
        &&in_array($c['scope'],$c['environment']==='development'?['DEV']:['WEB','DOCUMENTS','CHECK','INITIAL_WEB','INITIAL_DOCUMENTS'],true)
        &&preg_match('/^[a-zA-Z0-9._-]{12,80}$/D',$c['run'])
        &&is_int($c['size'])&&$c['size']>=1&&$c['size']<=500
        &&($c['scope']!=='INITIAL_WEB'||$c['size']===500)
        &&($c['scope']!=='INITIAL_DOCUMENTS'||$c['size']<=20)
        &&is_int($c['interval'])&&$c['interval']>=0&&$c['interval']<=86400
        &&is_int($c['margin_percent'])&&$c['margin_percent']>=0
        &&($c['reserve_minutes']===null||(is_int($c['reserve_minutes'])&&$c['reserve_minutes']>=0)),'CONFIG');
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
function lotEta(array $c,array $s):array {
    $out=[];
    foreach(['preview','apply'] as $phase){
        $seconds=0;$missing=[];
        foreach($s['groups'] as $i=>$g){
            if($i<$s['index'])continue;
            $n=(int)ceil(($g['n']-($i===$s['index']?$s['offset']:0))/$c['size']);
            if($i===$s['index']&&$s['phase']==='apply'&&$phase==='preview'&&$s['until']>time())$n--;
            if(!$n)continue;
            $key=$g['class'];$v=$s['stats'][$key][$phase]??null;
            $sample=$v?$v['seconds']/$v['n']:($c['samples'][$key][$phase]??null);
            if(!is_numeric($sample)||$sample<=0){$missing[$key]=true;continue;}

            $seconds+=$n*($c['interval']?max(1,ceil($sample/$c['interval']))*$c['interval']:($sample+0.3));
        }
        $out[$phase]=$missing?null:(int)ceil($seconds);
        $out[$phase.'_missing']=array_keys($missing);
    }
    if($c['scope']==='CHECK')$out['apply']=0;
    $pending=$s['batches']-$s['completed'];
    $ready=$s['phase']==='apply'&&$s['until']>time();
    $out['steps']=max(0,$pending*($c['scope']==='CHECK'?1:2)-(int)$ready);
    $out['cron_cap']=lotCronCap($c);
    $out['cron_floor']=max(0,(int)ceil($out['steps']/$out['cron_cap'])-1)*$c['interval'];
    $out['minutes']=isset($out['preview'],$out['apply'],$c['reserve_minutes'])
        ?(int)ceil(($out['preview']+$out['apply'])*(1+$c['margin_percent']/100)/60)+$c['reserve_minutes']:null;
    return $out;
}

