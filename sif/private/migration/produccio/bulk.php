<?php
declare(strict_types=1);
// Only loaded by the already gated production motor. No connection or execution at include time.
function prodBulkFilter(array $cols,array $keys):array{
    guard($cols&&$keys&&count($keys)<=1000,'BULK_KEYS');
    $tuple=count($cols)>1;$left=implode(',',array_map('ident',$cols));
    $atom=implode(',',array_fill(0,count($cols),'?'));$args=[];
    foreach($keys as $key){guard(count($key)===count($cols),'BULK_KEY_WIDTH');array_push($args,...$key);}
    return [($tuple?'('.$left.')':$left).' IN ('.implode(',',array_fill(0,count($keys),$tuple?'('.$atom.')':$atom)).')',$args];
}
function prodBulkRows(PDO $d,string $t,array $spec,array $keys):array{
    $out=[];$wanted=[];
    foreach($keys as $key){$h=prodHash($key);guard(!isset($wanted[$h]),'BULK_DUPLICATE_KEY');$wanted[$h]=true;}
    foreach(array_chunk($keys,500) as $chunk){
        [$where,$args]=prodBulkFilter($spec['pk'],$chunk);
        foreach(rows($d,'SELECT '.prodColumns($spec).' FROM '.ident($t).' WHERE '.$where.' FOR UPDATE',$args) as $row){
            $h=prodHash(prodKey($spec,$row));
            guard(isset($wanted[$h])&&!isset($out[$h]),'BULK_TARGET_KEY');
            $out[$h]=$row;
        }
    }
    return $out;
}
function prodBulkClaims(PDO $d,string $t,array $keys):array{
    $out=[];$wanted=array_fill_keys($keys,true);
    foreach(array_chunk($keys,500) as $chunk){
        [$where,$args]=prodBulkFilter(['key_hash'],array_map(fn($k)=>[$k],$chunk));
        foreach(rows($d,'SELECT key_hash,row_hash FROM prisma_web_origin WHERE table_name=? AND '.$where.' FOR UPDATE',[$t,...$args]) as $r){
            guard(isset($wanted[$r['key_hash']])&&!isset($out[$r['key_hash']]),'BULK_CLAIM_KEY');
            $out[$r['key_hash']]=$r['row_hash'];
        }
    }
    return $out;
}
/** Chunk by placeholder, row and byte ceilings. No INSERT IGNORE or upsert. */
function prodBulkChunks(array $list,int $packet):array{
    guard($packet>=4096,'BULK_PACKET');
    $budget=min(524288,intdiv($packet,2));$singleBudget=min(8388608,intdiv($packet,2));
    $chunks=[];$chunk=[];$bytes=256;$cols=null;
    foreach($list as $r){
        $cols??=array_keys($r);
        guard(array_keys($r)===$cols&&count($cols)>0&&count($cols)<=6000,'BULK_COLUMNS');
        $cost=32+count($cols)*24;
        foreach($r as $v){guard(is_scalar($v)||$v===null,'BULK_VALUE');$cost+=strlen((string)$v);}
        guard($cost+256<=$singleBudget,'BULK_ROW_PACKET');
        if($chunk&&(count($chunk)>=100||(count($chunk)+1)*count($cols)>6000||$bytes+$cost>$budget)){
            $chunks[]=$chunk;$chunk=[];$bytes=256;
        }
        $chunk[]=$r;$bytes+=$cost;
    }
    if($chunk)$chunks[]=$chunk;
    return $chunks;
}
function prodBulkInsertSql(string $t,array $chunk):array{
    guard($chunk&&count($chunk)<=100,'BULK_ROWS');
    $cols=array_keys($chunk[0]);$args=[];
    guard($cols&&count($cols)*count($chunk)<=6000,'BULK_COLUMNS');
    foreach($chunk as $r){guard(array_keys($r)===$cols,'BULK_COLUMNS');array_push($args,...array_values($r));}
    $atom='('.implode(',',array_fill(0,count($cols),'?')).')';
    return ['INSERT INTO '.ident($t).' ('.implode(',',array_map('ident',$cols)).') VALUES '.implode(',',array_fill(0,count($chunk),$atom)),$args];
}
function prodBulkInsert(PDO $d,string $t,array $list,int $packet):void{
    $map=prodMap();
    guard($d->inTransaction()&&($t==='prisma_web_origin'||isset($map[$t]))&&in_array(single($d,'SELECT DATABASE() db')['db'],['web','web_prisma'],true),'BULK_PERIMETER');
    $cols=$t==='prisma_web_origin'?['table_name','key_hash','row_hash','batch_hash']:$map[$t]['cols'];
    foreach($list as $r)guard(array_keys($r)===$cols,'BULK_COLUMNS');
    foreach(prodBulkChunks($list,$packet) as $chunk){
        [$sql,$args]=prodBulkInsertSql($t,$chunk);
        if(class_exists(DevMigrationWebScope::class,false))DevMigrationWebScope::beforeWrite($d,$sql,$args);
        $q=$d->prepare($sql);$q->execute($args);
        guard($q->rowCount()===count($chunk),'WRITE_COUNT');$q->closeCursor();
        guard(!$d->query('SHOW WARNINGS')->fetch()&&$d->inTransaction(),'SQL_WARNING');
    }
}
function prodBulkPlan(array $spec,array $page,array $current,array $claims):?array{
    $proof=[];$inserts=[];$counts=['INSERT'=>0,'UPDATE'=>0,'SAME'=>0];$seen=[];
    foreach($page as $r){
        $key=prodHash(prodKey($spec,$r));guard(!isset($seen[$key]),'BULK_DUPLICATE_KEY');$seen[$key]=true;
        $hash=prodRowHash($spec,$r);$before=$current[$key]??null;$claim=$claims[$key]??null;
        $action=disposition($hash,$before===null?null:prodRowHash($spec,$before),$claim);
        $proof[]=[$key,$hash,$claim];$counts[$action]++;
        if($action==='INSERT')$inserts[$key]=$r;
    }
    // Preserve the single-row CAS route for any update, not an upsert.
    if($counts['UPDATE'])return null;
    return ['proof'=>$proof,'inserts'=>$inserts,'counts'=>$counts];
}
/** Exact duplicate predicate, restricted to incoming active rows and this page.
 * The target postflight sees the inserted rows and applies its actual collation. */
function prodBulkEnrollmentDuplicates(PDO $d,array $active,array $ids):void{
    if(!$active||!$ids)return;
    foreach(array_chunk($active,500) as $chunk){
        $a=implode(',',array_fill(0,count($chunk),'?'));$b=implode(',',array_fill(0,count($ids),'?'));
        guard(!rows($d,'SELECT a.ID FROM inscripcions a JOIN inscripcions b ON a.`ANY`=b.`ANY` AND a.MES=b.MES AND a.CURS=b.CURS AND UPPER(TRIM(a.DNI))=UPPER(TRIM(b.DNI)) AND a.ID<>b.ID WHERE a.ID IN ('.$a.') AND b.ID IN ('.$b.') AND b.DATA_BAIXA IS NULL LIMIT 1',[...$chunk,...$ids]),'DUPLICATE_STUDENT');
    }
}
/** Batch only absence/unchanged pages; validate the same membership, attempts,
 * payment and course invariants before any bulk write. */
/** Exact canonical singleton (WEB migration 2026_10_14). During an
 * INITIAL_WEB page only, a structure-only import may have no seed row.
 * Preview observes it; the same authorized transaction seeds/raises it.
 * The full source max includes orphan GRUP payers, not just enrollments. */
function prodSequenceState(PDO $src,PDO $web,?PDO $sif,bool $initial,bool $first):array{
    schema($web,'idpag_sequence');
    $list=rows($web,'SELECT ID,LAST_IDPAG FROM idpag_sequence FOR UPDATE');
    guard(count($list)<=1&&($list?(string)$list[0]['ID']==='1':$initial),'SEQUENCE_SINGLETON');
    $seq=$list[0]??null;
    $max=(int)($seq['LAST_IDPAG']??0);
    if($initial&&($first||$seq===null)){
        foreach([$src,$web] as $db)foreach(['inscripcions','respGrups'] as $t)
            $max=max($max,(int)single($db,'SELECT COALESCE(MAX(IDPAG),0) n FROM '.ident($t))['n']);
        guard($sif!==null,'PAYMENT_REVIEW');
        foreach(['payment_transaction','redsys_payment_intent'] as $t)
            $max=max($max,(int)single($sif,'SELECT COALESCE(MAX(IDPAG),0) n FROM '.ident($t))['n']);
    }
    return [$seq,$max];
}
function prodBulkEnrollment(PDO $src,PDO $web,?PDO $sif,array $spec,array $inserts,array $page,bool $initial=false,bool $first=false):array{
    [$seq,$max]=prodSequenceState($src,$web,$sif,$initial,$first);
    foreach($page as $r)$max=max($max,(int)$r['IDPAG']);
    if(!$inserts)return [$seq,$max,[],[]];
    $groups=['IDPAG'=>[],'FACTURA_RELACIONADA'=>[]];$editions=[];$ids=[];$idpags=[];$active=[];$checks=[];
    foreach($inserts as $r){
        $ids[]=$r['ID'];if((int)$r['IDPAG']>0)$idpags[(string)$r['IDPAG']]=$r['IDPAG'];
        foreach(array_keys($groups) as $col)if((int)$r[$col]>0)$groups[$col][(string)$r[$col]]=$r[$col];
        $args=[$r['ANY'],$r['MES'],$r['CURS']];$editions[prodHash($args)]=$args;
        if(empty($r['DATA_BAIXA'])){$active[]=$r['ID'];$checks[]=[...$args,$r['DNI'],$r['ID']];}
    }
    // Same exact predicates, but fetch all prior family members/owners per
    // group-window. No N+1 network calls and no change to the collation rules.
    foreach($groups as $col=>$values){
        foreach(array_chunk(array_values($values),250) as $chunk){
            [$where,$args]=prodBulkFilter([$col],array_map(fn($v)=>[$v],$chunk));
            $members=rows($web,'SELECT ID,'.ident($col).' FROM inscripcions WHERE '.$where.' FOR UPDATE',$args);
            foreach(array_chunk($members,500) as $part){
                $originals=prodLookupSource($src,'inscripcions','ID',array_map('intval',array_column($part,'ID')));
                $keys=[];foreach($part as $member){
                    $prior=$originals[(int)$member['ID']];
                    guard((string)$prior[$col]===(string)$member[$col],'GROUP_COLLISION');
                    $keys[]=prodKey($spec,$prior);
                }
                $records=prodBulkRows($web,'inscripcions',$spec,$keys);$owners=prodBulkClaims($web,'inscripcions',array_map('prodHash',$keys));
                foreach($records as $key=>$record)guard(isset($owners[$key])&&prodRowHash($spec,$record)===$owners[$key],'GROUP_OWNER');
                guard(count($records)===count($keys)&&count($owners)===count($keys),'GROUP_OWNER');
            }
        }
    }
    foreach($editions as $edition)
        single($web,'SELECT id_Curs FROM cursos WHERE `ANY`=? AND MES=? AND CURS=? FOR UPDATE',$edition);
    foreach(array_chunk($checks,50) as $chunk){
        $args=[];foreach($chunk as $check)array_push($args,...$check);
        $where=implode(' OR ',array_fill(0,count($chunk),'(`ANY`=? AND MES=? AND CURS=? AND UPPER(TRIM(DNI))=UPPER(TRIM(?)) AND ID<>?)'));
        guard(!rows($web,'SELECT ID FROM inscripcions WHERE DATA_BAIXA IS NULL AND ('.$where.') LIMIT 1 FOR UPDATE',$args),'DUPLICATE_STUDENT');
    }
    foreach(['uc107_enrollment_receipt','course_enrollment_attempt_journal'] as $journal){
        schema($web,$journal);
        foreach([['ID_INSC',$ids],['IDPAG',array_values($idpags)]] as [$field,$values]){
            foreach(array_chunk($values,500) as $chunk){
                [$where,$args]=prodBulkFilter([$field],array_map(fn($x)=>[$x],$chunk));
                guard(!rows($web,'SELECT ID_INSC FROM '.ident($journal).' WHERE '.$where.' LIMIT 1 FOR UPDATE',$args),'PRIOR_ATTEMPT');
            }
        }
    }
    if($idpags){
        guard($sif!==null,'PAYMENT_REVIEW');
        foreach(['payment_transaction'=>'UUID_PAYMENT','redsys_payment_intent'=>'UUID_INTENT'] as $table=>$field){
            foreach(array_chunk(array_values($idpags),500) as $chunk){
                [$where,$args]=prodBulkFilter(['IDPAG'],array_map(fn($x)=>[$x],$chunk));
                guard(!rows($sif,'SELECT '.ident($field).' FROM '.ident($table).' WHERE '.$where.' LIMIT 1',$args),'PAYMENT_REVIEW');
            }
        }
    }
    prodBulkEnrollmentDuplicates($src,$active,$ids);
    return [$seq,$max,$active,$ids];
}
function prodBulkWeb(PDO $src,PDO $web,?PDO $sif,string $t,array $spec,array $page,array $after,int $limit,bool $write,string $batch,bool $initial=false):?array{
    if(!$page)return null;
    guard($web->inTransaction(),'BULK_TRANSACTION');
    $keys=array_map(fn($r)=>prodKey($spec,$r),$page);$hashes=array_map('prodHash',$keys);
    $plan=prodBulkPlan($spec,$page,prodBulkRows($web,$t,$spec,$keys),prodBulkClaims($web,$t,$hashes));
    if($plan===null)return null;
    $inserts=$plan['inserts'];
    $enrollment=$t==='inscripcions'?prodBulkEnrollment($src,$web,$sif,$spec,$inserts,$page,$initial,!$after):null;
    if($write&&$inserts){
        $packet=(int)single($web,'SELECT @@max_allowed_packet n')['n'];
        $journal=[];
        foreach($inserts as $key=>$r)$journal[]=['table_name'=>$t,'key_hash'=>$key,'row_hash'=>prodRowHash($spec,$r),'batch_hash'=>$batch];
        prodBulkInsert($web,$t,array_values($inserts),$packet);
        prodBulkInsert($web,'prisma_web_origin',$journal,$packet);
        $readback=prodBulkRows($web,$t,$spec,array_map(fn($r)=>prodKey($spec,$r),array_values($inserts)));
        $claims=prodBulkClaims($web,$t,array_keys($inserts));
        guard(count($readback)===count($inserts)&&count($claims)===count($inserts),'WEB_POSTFLIGHT');
        foreach($inserts as $key=>$r){
            $hash=prodRowHash($spec,$r);
            guard(isset($readback[$key])&&$hash===prodRowHash($spec,$readback[$key])&&($claims[$key]??null)===$hash,'WEB_POSTFLIGHT');
        }
        if($enrollment)prodBulkEnrollmentDuplicates($web,$enrollment[2],$enrollment[3]);
    }
    if($write&&$enrollment){
        [$seq,$max]=$enrollment;
        if($seq===null)insertRow($web,'idpag_sequence',['ID'=>1,'LAST_IDPAG'=>$max]);
        elseif($max>(int)$seq['LAST_IDPAG'])
            execRow($web,'UPDATE idpag_sequence SET LAST_IDPAG=? WHERE ID=? AND LAST_IDPAG=?',[$max,$seq['ID'],$seq['LAST_IDPAG']]);
        $confirmed=single($web,'SELECT ID,LAST_IDPAG FROM idpag_sequence FOR UPDATE');
        guard((int)$confirmed['ID']===1&&(int)$confirmed['LAST_IDPAG']===$max,'SEQUENCE_POSTFLIGHT');
    }
    return ['counts'=>$plan['counts'],'after'=>end($keys)?:$after,'end'=>count($page)<$limit,'digest'=>prodHash($plan['proof'])];
}
