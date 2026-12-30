<?php
declare(strict_types=1);
function lotVersion(array $c):string{
    $front=dirname(__DIR__,3).'/public/migracio.php';
    lotAssert(is_file($front),'PAY_LAYOUT');
    $files=[$front=>hash_file('sha256',$front)];
    foreach([__DIR__,dirname(__DIR__).'/incremental-dev/panell',dirname(__DIR__).'/produccio'] as $dir){
        foreach(glob($dir.'/*.php') as $f){
            if(!in_array(basename($f),['local.php','local.example.php','config.example.php'],true))$files[$f]=hash_file('sha256',$f);
        }
    }
    return lotId([$files,hash_file('sha256',dirname(__DIR__).'/incremental-dev/panell/mapa.json'),
        $c['environment'],$c['scope'],$c['size'],$c['run'],$c['tables'],$c['manifests'],$c['config']]);
}
function lotDevGroups(array $p):array{
    $f=fopen($p['plan'],'rb');$groups=[];$i=0;
    lotAssert($f&&flock($f,LOCK_SH|LOCK_NB),'PLAN_BUSY');
    try{
        $hash=hash_init('sha256');
        while(($line=fgets($f))!==false){
            hash_update($hash,$line);
            $job=json_decode($line,true,128,JSON_THROW_ON_ERROR);
            $class=match($job['kind']){
                'ROWS'=>'ROWS.'.$job['items'][0]['table'],
                'EVENT'=>'EVENT.'.$job['event']['kind'],
                'INVOICE','BRIDGE','PRICE'=>$job['kind'],
                default=>throw new DomainException('JOB')
            };
            lotAssert(preg_match('/^[a-zA-Z0-9_.-]+$/D',$class)&&preg_match('/^[a-f0-9]{64}$/D',$job['id']),'FORMAT');
            if(!$groups||end($groups)['class']!==$class)$groups[]=['class'=>$class,'base'=>$i,'n'=>0];
            $groups[array_key_last($groups)]['n']++;$i++;
        }
        lotAssert(feof($f)&&hash_equals($p['sha256'],hash_final($hash)),'PLAN_HASH');
    }finally{fclose($f);}
    return $groups;
}
function lotInventory(array $c):array{
    $p=$c['config'];$groups=[];
    if($c['scope']==='DEV')return lotDevGroups($p);
    if($c['scope']==='DOCUMENTS'){
        lotAssert(count($c['manifests'])===count(array_unique($c['manifests'])),'DUPLICATE');
        foreach($c['manifests'] as $hash){
            $m=prodEvidence($p['private'],$hash);
            lotAssert($m['environment']==='production'&&$m['snapshot']===$p['snapshot']&&$m['approved']===true
                &&array_is_list($m['entries'])&&$m['entries'],'MANIFEST');
            $i=0;
            foreach($m['entries'] as $e){
                lotAssert(in_array($e['kind'],['INVOICE','BRIDGE','EVENT','PRICE'],true),'DOCUMENT');
                $key=$e['kind']==='EVENT'?'EVENT.'.$e['decision']['kind']:$e['kind'];
                if(!$i||end($groups)['class']!==$key)$groups[]=['class'=>$key,'manifest'=>$hash,'base'=>$i,'n'=>0];
                $groups[array_key_last($groups)]['n']++;$i++;
            }
        }
        return $groups;
    }
    $map=prodMap();$tables=$c['tables'];
    if($tables===['*']){
        $first=['curs','preu','perfils','provincies','personal','cursos','packs','descomptes','promocions','info_pack','descomptes_grup','respGrups'];
        $tables=[...$first,...array_diff(array_keys($map),$first,['inscripcions']),'inscripcions'];
    }
    lotAssert($tables&&!array_diff($tables,array_keys($map))&&count(array_unique($tables))===count($tables),'TABLES');
    $db=prodConnections($p);
    foreach($tables as $t){
        prodSource($db['gestio'],$t,$map[$t]);schema($db['web'],$t,$map[$t]);
        $n=(int)single($db['gestio'],'SELECT COUNT(*) n FROM '.ident($t))['n'];
        if($n)$groups[]=['class'=>'WEB.'.$t,'table'=>$t,'n'=>$n];
        else{
            lotAssert(!(int)single($db['web'],'SELECT COUNT(*) n FROM '.ident($t))['n'],'EXTRA_ROWS');
            if($c['scope']==='CHECK')lotAssert(!(int)single($db['web'],'SELECT COUNT(*) n FROM prisma_web_origin WHERE table_name=?',[$t])['n'],'ORPHAN');
        }
    }
    return $groups;
}
function lotExecute(array $c,array $s,array $g,bool $write):array{
    $p=$c['config'];
    if($c['scope']==='DEV'){
        $p['start']=$g['start']+1;$p['limit']=$g['limit'];
        $p['apply_digest']=null;unset($p['receipt']);
        if($write){
            $p['receipt']=$s['receipt'];
            $p['apply_digest']=$p['sha256'].':'.$p['start'].':'.$p['limit'];
        }
        $r=devBatch($p,$write);
        return ['n'=>count($r['results']),'receipt'=>hash('sha256',json_encode($r,JSON_THROW_ON_ERROR)),'time'=>$r['time']];
    }
    if($c['scope']==='CHECK'){
        lotAssert(!$write,'READ_ONLY');
        $db=prodConnections($p);$src=$db['gestio'];$web=$db['web'];$t=$g['table'];
        $web->beginTransaction();
        try{
            $r=prodWeb($src,$web,['kind'=>'WEB','table'=>$t,'after'=>$g['after'],'limit'=>$g['limit']],false,'');
            lotAssert(!$r['counts']['INSERT']&&!$r['counts']['UPDATE'],'DIFFERENCE');
            if($s['offset']+$g['limit']===$g['n']){
                foreach([$src,$web] as $d)lotAssert((int)single($d,'SELECT COUNT(*) n FROM '.ident($t))['n']===$g['n'],'COUNT');
                lotAssert((int)single($web,'SELECT COUNT(*) n FROM prisma_web_origin WHERE table_name=?',[$t])['n']===$g['n'],'ORPHAN');
                if($t==='inscripcions')lotAssert((int)single($web,'SELECT LAST_IDPAG n FROM idpag_sequence')['n']>=(int)single($web,'SELECT MAX(IDPAG) n FROM inscripcions')['n'],'SEQUENCE');
            }
            return ['after'=>$r['after'],'n'=>$r['counts']['SAME']];
        }finally{$web->rollBack();}
    }
    $p['authorization']=$write?$s['receipt']:null;
    $p['request']=$c['scope']==='WEB'
        ?['kind'=>'WEB','table'=>$g['table'],'after'=>$g['after'],'limit'=>$g['limit']]
        :['kind'=>'DOCUMENTS','manifest'=>$g['manifest'],'offset'=>$g['start'],'limit'=>$g['limit']];
    $hash=production($p,$write?'apply':'preview');
    $r=prodEvidence($p['private'],$hash);
    $v=$r['results'][0];
    return ['n'=>$c['scope']==='WEB'?array_sum($v['counts']):count($r['results']),
        'after'=>$v['after']??[],'receipt'=>$hash,'time'=>$r['time']];
}
