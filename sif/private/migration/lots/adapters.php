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
        $c['environment'],$c['scope'],$c['size'],$c['run'],$c['tables'],$c['manifests'],$c['initial_manifest']??null,$c['document_plan']??null,$c['config']]);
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
                'DOC_FIELDS'=>'ROWS.inscripcions',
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
    $p=$c['config'];$p['migration_scope']=$c['scope'];$groups=[];
    if($c['scope']==='DEV')return lotDevGroups($p);
    if($c['scope']==='INITIAL_WEB'){
        $m=prodEvidence($p['private'],$c['initial_manifest']??'');
        $groups=MigrationInitialSource::groups($m,prodMap(),$p['pins']['gestio']['server']);
        $focused=lotInitialEnrollmentScope($c);
        if($focused)$groups=array_values(array_filter($groups,fn($g)=>$g['table']==='inscripcions'));
        $db=prodConnections($p);$map=prodMap();
        foreach($m['tables'] as $t=>$meta){
            if($focused&&$t!=='inscripcions')continue;
            prodSource($db['gestio'],$t,$map[$t]);schema($db['web'],$t,$map[$t]);schema($db['web'],'prisma_web_origin');
            $n=(int)single($db['gestio'],'SELECT COUNT(*) n FROM '.ident($t))['n'];
            $dst=(int)single($db['web'],'SELECT COUNT(*) n FROM '.ident($t))['n'];
            $claims=(int)single($db['web'],'SELECT COUNT(*) n FROM prisma_web_origin WHERE table_name=?',[$t])['n'];
            lotAssert($n===$meta['count']&&$dst===$claims&&$dst<=$n,'INITIAL_INVENTORY_DRIFT');
        }
        return $groups;
    }
    if(in_array($c['scope'],['DOCUMENTS','INITIAL_DOCUMENTS'],true)){
        $initial=$c['scope']==='INITIAL_DOCUMENTS';$stage=0;$seen=[];
        if($initial){
            $plan=prodCoordinatedDocumentPlan($p,$c['document_plan']??'');
            lotAssert($c['manifests']===$plan['manifests'],'COORDINATED_MANIFEST_ORDER');
        }
        lotAssert(count($c['manifests'])===count(array_unique($c['manifests'])),'DUPLICATE');
        foreach($c['manifests'] as $hash){
            $m=prodEvidence($p['private'],$hash);
            lotAssert($m['environment']==='production'&&$m['snapshot']===$p['snapshot']&&$m['approved']===true
                &&array_is_list($m['entries'])&&$m['entries'],'MANIFEST');
            if($initial)prodInitialDocumentManifest($m,$p);
            else lotAssert(($m['format']??null)!=='GESTIO_INITIAL_DOCUMENTS_V1','INITIAL_DOCUMENT_SCOPE');
            $i=0;
            foreach($m['entries'] as $e){
                if($initial){
                    $order=prodInitialDocumentOrder($e);lotAssert($order>=$stage,'INITIAL_DOCUMENT_ORDER');$stage=$order;
                    $id=MigrationDocumentPlan::key($e);
                    lotAssert(!isset($seen[$id]),'INITIAL_DOCUMENT_DUPLICATE');MigrationDocumentPlan::pendingDisjoint($seen,[$id=>true]);$seen[$id]=true;
                }
                lotAssert(in_array($e['kind'],['INVOICE','BRIDGE','EVENT','PRICE'],true)||($initial&&$e['kind']==='PENDING_ISSUE'),'DOCUMENT');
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
    $p=$c['config'];$p['migration_scope']=$c['scope'];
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
                if($t==='inscripcions')lotAssert((int)single($web,'SELECT LAST_IDPAG n FROM idpag_sequence')['n']>=max((int)single($web,'SELECT MAX(IDPAG) n FROM inscripcions')['n'],(int)single($web,'SELECT MAX(IDPAG) n FROM respGrups')['n']),'SEQUENCE');
            }
            return ['after'=>$r['after'],'n'=>$r['counts']['SAME']];
        }finally{$web->rollBack();}
    }
    $p['authorization']=$write?$s['receipt']:null;
    if($c['scope']==='INITIAL_DOCUMENTS')$p['document_plan']=$c['document_plan']??'';
    $web=in_array($c['scope'],['WEB','INITIAL_WEB'],true);
    $p['request']=$web
        ?['kind'=>$c['scope'],'table'=>$g['table'],'after'=>$g['after'],'limit'=>$g['limit']]
        :['kind'=>$c['scope'],'manifest'=>$g['manifest'],'offset'=>$g['start'],'limit'=>$g['limit']];
    if($c['scope']==='INITIAL_WEB')$p['request']+=['source_digest'=>$g['source_digest'],'sealed_end'=>$g['sealed_end'],'table_count'=>$g['table_count'],'table_end'=>$g['table_end']];
    if(lotInitialEnrollmentScope($c))$p['request']['catalogue_mode']='PREIMPORTED_READ_ONLY';
    $hash=production($p,$write?'apply':'preview');
    $r=prodEvidence($p['private'],$hash);
    $v=$r['results'][0];
    return ['n'=>$web?array_sum($v['counts']):count($r['results']),
        'after'=>$v['after']??[],'receipt'=>$hash,'time'=>$r['time']];
}

