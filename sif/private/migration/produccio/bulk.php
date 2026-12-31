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
function prodBulkRows(PDO $d,string $t,array $spec,array $keys,array $extras=[]):array{
    $out=[];$wanted=[];
    foreach($keys as $key){$h=prodHash($key);guard(!isset($wanted[$h]),'BULK_DUPLICATE_KEY');$wanted[$h]=true;}
    foreach(array_chunk($keys,500) as $chunk){
        [$where,$args]=prodBulkFilter($spec['pk'],$chunk);
        foreach(rows($d,'SELECT '.implode(',',array_map('ident',[...$spec['cols'],...array_keys($extras)])).' FROM '.ident($t).' WHERE '.$where.' FOR UPDATE',$args) as $row){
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
        guard($q->rowCount()===count($chunk),'WRITE_COUNT');
        guard($q->closeCursor(),'BULK_CURSOR');
        // Same diagnostic path as execRow: native PDO may contaminate SHOW
        // WARNINGS with its own 1295. Read the DML diagnostics in text mode,
        // restore native prepares, and still reject every genuine diagnostic.
        $warning=migrationLastWriteWarning($d);
        if($warning!==false){
            $op=match($t){'inscripcions'=>'ENROLLMENT','prisma_web_origin'=>'ORIGIN',default=>'CATALOGUE'};
            throw new DomainException(str_replace('SQL_WARNING_WRITE_','SQL_WARNING_BULK_'.$op.'_',migrationWriteWarningCode($sql,$warning)));
        }
        guard($d->inTransaction(),'BULK_TRANSACTION');
    }
}
function prodBulkPlan(array $spec,array $page,array $current,array $claims,bool $allowAdopt=false,array $extras=[]):?array{
    $proof=[];$inserts=[];$adopts=[];$counts=['INSERT'=>0,'UPDATE'=>0,'SAME'=>0];$seen=[];
    if($allowAdopt)$counts['ADOPT']=0;
    foreach($page as $r){
        $key=prodHash(prodKey($spec,$r));guard(!isset($seen[$key]),'BULK_DUPLICATE_KEY');$seen[$key]=true;
        $hash=prodRowHash($spec,$r);$before=$current[$key]??null;$claim=$claims[$key]??null;
        $currentHash=$before===null?null:prodRowHash($spec,$before);
        if($allowAdopt&&$before!==null)guard(MigrationInitialReconciliation::defaultOnly($before,$extras),'INITIAL_EXTRA_FIELDS_REVIEW');
        if($allowAdopt&&$claim===null&&$before!==null){
            guard($currentHash===$hash&&MigrationInitialReconciliation::defaultOnly($before,$extras),'INITIAL_ADOPTION_MISMATCH');
            $action='ADOPT';$adopts[$key]=$r;
        }else $action=disposition($hash,$currentHash,$claim);
        // Bind the specific row action, not merely aggregate counts.
        $proof[]=$allowAdopt?[$key,$hash,$claim,$currentHash,$action]:[$key,$hash,$claim];$counts[$action]++;
        if($action==='INSERT')$inserts[$key]=$r;
    }
    // Preserve the single-row CAS route for any update, not an upsert.
    if($counts['UPDATE'])return null;
    return ['proof'=>$proof,'inserts'=>$inserts,'adopts'=>$adopts,'counts'=>$counts];
}
/** Locked, complete comparison of all existing destination rows once at
 * the first authorized initial page. Read-only here, even in apply. This
 * checks original PK, mapped hashes, claims and extra
 * columns before any row in a manually prepopulated table is touched. */
function prodInitialVerifyExisting(PDO $src,PDO $web,string $t,array $spec,int $target,int $owned,int $total):void{
    guard($web->inTransaction()&&$target<=$total&&$owned<=$target,'INITIAL_ADOPTION_SCOPE');
    $extras=MigrationInitialReconciliation::extras($web,$t,$spec);
    $counts=MigrationInitialReconciliation::counts();$after=[];$n=0;$claims=0;$source=0;
    do{
        $p=MigrationInitialReconciliation::page($src,$web,$t,$spec,$extras,$after,true);
        foreach($p['counts'] as $k=>$v)$counts[$k]+=$v;
        $n+=$p['n'];$claims+=$p['claims_seen'];$source+=$p['source_keys_seen'];$after=$p['after'];
        guard($n<=$target,'INITIAL_ADOPTION_COUNT');
    }while(!$p['end']);
    guard($n===$target&&(int)single($web,'SELECT COUNT(*) n FROM '.ident($t))['n']===$target
        &&(int)single($web,'SELECT COUNT(*) n FROM prisma_web_origin WHERE table_name=?',[$t])['n']===$owned,'INITIAL_ADOPTION_COUNT');
    $r=MigrationInitialReconciliation::summarize($total,$target,$owned,$counts,$claims,$source,true);
    guard(in_array($r['status'],['PARTIAL_EXACT','COMPLETE_EXACT'],true),'INITIAL_ADOPTION_REVIEW');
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
/** Initial enrollment copy uses the commercial WEB catalog (curs).
 * Compare exact source and owned target edition sets, including inherited
 * zero/multiple matches. This does not qualify an ambiguous runtime checkout. */
/** Check the dependency only, not ownership/adoption of manually imported
 * catalogue rows. ANTIBUG is retained in both independent full-row proofs;
 * it is not a course-assignment field and never rewritten by this scope. */
function prodInitialManualCatalogueProof(array $source,array $target,array $businessSource,array $businessTarget,array $owners):string{
    guard(prodInitialSameMap($businessSource,$businessTarget)
        &&prodInitialSameMap(array_fill_keys(array_keys($source),true),array_fill_keys(array_keys($target),true)),'INITIAL_EDITION_SOURCE_DRIFT');
    foreach($owners as $key=>$hash)guard(isset($target[$key])&&$target[$key]===$hash,'INITIAL_EDITION_OWNER');
    ksort($source);ksort($target);ksort($owners);
    return prodHash([$source,$target,$owners]);
}
/** Compare physical TIMESTAMP epochs, not merely locally formatted text.
 * The focused mode must not repeat the timezone damage of manual imports. */
function prodFocusTimestampCols(PDO $d,string $t,array $spec):array{
    $cols=array_column(rows($d,"SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? AND DATA_TYPE='timestamp' ORDER BY COLUMN_NAME",[$t]),'COLUMN_NAME');
    return array_values(array_intersect($cols,$spec['cols']));
}
function prodFocusEpochs(PDO $d,string $t,string $pk,array $keys,array $cols,bool $lock=false):array{
    if(!$keys)return [];
    $out=[];$select=ident($pk);
    foreach($cols as $i=>$col)$select.=','.ident($col).',CAST(UNIX_TIMESTAMP('.ident($col).') AS CHAR) AS '.ident('__MIG_EPOCH_'.$i);
    foreach(array_chunk($keys,500) as $chunk){
        [$where,$args]=prodBulkFilter([$pk],array_map(fn($id)=>[$id],$chunk));
        foreach(rows($d,'SELECT '.$select.' FROM '.ident($t).' WHERE '.$where.($lock?' FOR UPDATE':''),$args) as $r){
            $epochs=[];
            foreach($cols as $i=>$col){
                $epoch=$r['__MIG_EPOCH_'.$i];
                guard(($r[$col]===null&&$epoch===null)||($r[$col]!==null&&is_string($epoch)&&preg_match('/^-?[0-9]+(?:\.[0-9]+)?$/D',$epoch)),'INITIAL_TIMESTAMP_UNVERIFIED');
                $epochs[]=$epoch;
            }
            $out[(string)$r[$pk]]=$epochs;
        }
    }
    ksort($out,SORT_STRING);return $out;
}
function prodInitialEditionSet(PDO $src,PDO $web,array $editions,bool $focused=false):?string{
    if(!$editions)return null;
    $spec=prodMap()['curs'];prodSource($src,'curs',$spec);schema($web,'curs',$spec);
    $keys=[];$hashes=[];$targetHashes=[];$businessSource=[];$businessTarget=[];
    $semantic=$spec;$semantic['cols']=array_values(array_diff($spec['cols'],['ANTIBUG']));
    foreach(array_chunk(array_values($editions),250) as $chunk){
        [$where,$args]=prodBulkFilter(['ANY','MES','CURS'],$chunk);
        $sql='SELECT '.prodColumns($spec).' FROM curs WHERE '.$where;
        $a=[];$b=[];
        foreach(rows($src,$sql,$args) as $r){$k=prodKey($spec,$r);$h=prodHash($k);$a[$h]=prodRowHash($spec,$r);$keys[$h]=$k;$hashes[$h]=$a[$h];if($focused)$businessSource[$h]=prodRowHash($semantic,$r);}
        foreach(rows($web,$sql.' FOR UPDATE',$args) as $r){$h=prodHash(prodKey($spec,$r));$b[$h]=prodRowHash($spec,$r);if($focused){$targetHashes[$h]=$b[$h];$businessTarget[$h]=prodRowHash($semantic,$r);}}
        if(!$focused){ksort($a);ksort($b);guard($a===$b,'INITIAL_EDITION_SOURCE_DRIFT');}
    }
    $owned=prodBulkClaims($web,'curs',array_keys($keys));
    if($focused){
        $proof=prodInitialManualCatalogueProof($hashes,$targetHashes,$businessSource,$businessTarget,$owned);
        $cols=prodFocusTimestampCols($src,'curs',$semantic);
        guard($cols===prodFocusTimestampCols($web,'curs',$semantic),'INITIAL_TIMESTAMP_TYPE_DRIFT');
        $ids=array_map(fn($k)=>$k[0],array_values($keys));
        $epochs=prodFocusEpochs($src,'curs','ID_CURS',$ids,$cols);
        guard(count($epochs)===count($ids)&&$epochs===prodFocusEpochs($web,'curs','ID_CURS',$ids,$cols,true),'INITIAL_EDITION_TIMESTAMP_DRIFT');
        return prodHash([$proof,$epochs]);
    }
    guard($hashes===$owned||prodInitialSameMap($hashes,$owned),'INITIAL_EDITION_OWNER');
    return null;
}
function prodInitialSameMap(array $a,array $b):bool{ksort($a);ksort($b);return $a===$b;}
/** Match the exact original enrollment predicate using the collation of
 * each server. A source duplicate is an observed historical fact, never a
 * license for an additional target duplicate. */
function prodInitialPairs(PDO $d,array $active):array{
    $pairs=[];
    foreach(array_chunk($active,500) as $chunk){
        $q=implode(',',array_fill(0,count($chunk),'?'));
        foreach(rows($d,'SELECT a.ID a,b.ID b FROM inscripcions a JOIN inscripcions b ON a.`ANY`=b.`ANY` AND a.MES=b.MES AND a.CURS=b.CURS AND UPPER(TRIM(a.DNI))=UPPER(TRIM(b.DNI)) AND a.ID<>b.ID WHERE a.ID IN ('.$q.') AND b.DATA_BAIXA IS NULL',$chunk) as $r){
            $x=(int)$r['a'];$y=(int)$r['b'];guard($x>0&&$y>0&&$x!==$y,'INITIAL_DUPLICATE_PAIR');
            $pairs[$x.':'.$y]=[$x,$y];guard(count($pairs)<=50000,'INITIAL_DUPLICATE_PAIR_LIMIT');
        }
    }
    return $pairs;
}
function prodInitialExpectedPairs(array $source,array $present):array{
    $ids=array_fill_keys($present,true);return array_filter($source,fn($pair)=>isset($ids[$pair[1]]));
}
function prodInitialAssertPairs(array $source,array $present,array $target):void{
    guard(prodInitialSameMap(prodInitialExpectedPairs($source,$present),$target),'INITIAL_DUPLICATE_SOURCE_DRIFT');
}
/** A prior match must be an original source partner and owned with the
 * unchanged row digest. The exact pair predicate is checked after the
 * insert inside the same transaction, before COMMIT. */
function prodInitialPriorMatches(PDO $src,PDO $web,array $spec,array $matches,array $sourcePairs):void{
    $allowed=array_fill_keys(array_column($sourcePairs,1),true);
    $ids=array_values(array_unique(array_map('intval',array_column($matches,'ID'))));
    foreach($ids as $id)guard(isset($allowed[$id]),'INITIAL_NEW_DUPLICATE');
    foreach(array_chunk($ids,500) as $chunk){
        $originals=prodLookupSource($src,'inscripcions','ID',$chunk);
        $keys=array_map(fn($r)=>prodKey($spec,$r),array_values($originals));
        $target=prodBulkRows($web,'inscripcions',$spec,$keys);$owned=prodBulkClaims($web,'inscripcions',array_map('prodHash',$keys));
        $expected=[];foreach($originals as $r)$expected[prodHash(prodKey($spec,$r))]=prodRowHash($spec,$r);
        $observed=[];foreach($target as $k=>$r)$observed[$k]=prodRowHash($spec,$r);
        guard(prodInitialSameMap($expected,$observed)&&prodInitialSameMap($expected,$owned),'INITIAL_DUPLICATE_OWNER');
    }
}
function prodInitialPostPairs(PDO $web,array $active,array $sourcePairs):void{
    $present=[];
    foreach(array_chunk(array_values(array_unique(array_column($sourcePairs,1))),500) as $chunk){
        [$where,$args]=prodBulkFilter(['ID'],array_map(fn($id)=>[$id],$chunk));
        foreach(rows($web,'SELECT ID FROM inscripcions WHERE '.$where.' FOR UPDATE',$args) as $r)$present[]=(int)$r['ID'];
    }
    prodInitialAssertPairs($sourcePairs,$present,prodInitialPairs($web,$active));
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
function prodBulkEnrollment(PDO $src,PDO $web,?PDO $sif,array $spec,array $inserts,array $page,bool $initial=false,bool $first=false,bool $focused=false):array{
    [$seq,$max]=prodSequenceState($src,$web,$sif,$initial,$first);
    foreach($page as $r)$max=max($max,(int)$r['IDPAG']);
    if(!$inserts)return [$seq,$max,[],[],[],null];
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
    $editionProof=null;
    if($initial)$editionProof=prodInitialEditionSet($src,$web,$editions,$focused);
    else foreach($editions as $edition)
        single($web,'SELECT id_Curs FROM cursos WHERE `ANY`=? AND MES=? AND CURS=? FOR UPDATE',$edition);
    $sourcePairs=$initial?prodInitialPairs($src,$active):[];
    foreach(array_chunk($checks,50) as $chunk){
        $args=[];foreach($chunk as $check)array_push($args,...$check);
        $where=implode(' OR ',array_fill(0,count($chunk),'(`ANY`=? AND MES=? AND CURS=? AND UPPER(TRIM(DNI))=UPPER(TRIM(?)) AND ID<>?)'));
        if($initial)prodInitialPriorMatches($src,$web,$spec,rows($web,'SELECT ID FROM inscripcions WHERE DATA_BAIXA IS NULL AND ('.$where.') FOR UPDATE',$args),$sourcePairs);
        else guard(!rows($web,'SELECT ID FROM inscripcions WHERE DATA_BAIXA IS NULL AND ('.$where.') LIMIT 1 FOR UPDATE',$args),'DUPLICATE_STUDENT');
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
    if(!$initial)prodBulkEnrollmentDuplicates($src,$active,$ids);
    return [$seq,$max,$active,$ids,$sourcePairs,$editionProof];
}
function prodBulkWeb(PDO $src,PDO $web,?PDO $sif,string $t,array $spec,array $page,array $after,int $limit,bool $write,string $batch,bool $initial=false,bool $focused=false):?array{
    if(!$page)return null;
    guard($web->inTransaction(),'BULK_TRANSACTION');
    $keys=array_map(fn($r)=>prodKey($spec,$r),$page);$hashes=array_map('prodHash',$keys);
    $allowAdopt=$initial&&$t!=='inscripcions';
    $extras=$allowAdopt?MigrationInitialReconciliation::extras($web,$t,$spec):[];
    $plan=prodBulkPlan($spec,$page,prodBulkRows($web,$t,$spec,$keys,$extras),prodBulkClaims($web,$t,$hashes),$allowAdopt,$extras);
    if($plan===null)return null;
    $inserts=$plan['inserts'];$adopts=$plan['adopts'];$newOwners=$inserts+$adopts;
    $enrollment=$t==='inscripcions'?prodBulkEnrollment($src,$web,$sif,$spec,$inserts,$page,$initial,!$after,$focused):null;
    $epochs=[];$timeCols=[];$ids=[];
    if($focused){
        guard($initial&&$t==='inscripcions','INITIAL_CATALOGUE_SCOPE');
        $timeCols=prodFocusTimestampCols($src,$t,$spec);
        guard($timeCols===prodFocusTimestampCols($web,$t,$spec),'INITIAL_TIMESTAMP_TYPE_DRIFT');
        $ids=array_column($page,'ID');
        $epochs=prodFocusEpochs($src,$t,'ID',$ids,$timeCols);
        $existing=prodFocusEpochs($web,$t,'ID',$ids,$timeCols,true);
        guard(count($epochs)===count($page)&&count($existing)===count($page)-count($inserts)
            &&array_intersect_key($epochs,$existing)===$existing,'INITIAL_TIMESTAMP_DRIFT');
    }
    if($write&&$newOwners){
        $packet=(int)single($web,'SELECT @@max_allowed_packet n')['n'];
        $journal=[];
        foreach($newOwners as $key=>$r)$journal[]=['table_name'=>$t,'key_hash'=>$key,'row_hash'=>prodRowHash($spec,$r),'batch_hash'=>$batch];
        if($inserts)prodBulkInsert($web,$t,array_values($inserts),$packet);
        prodBulkInsert($web,'prisma_web_origin',$journal,$packet);
        $readback=prodBulkRows($web,$t,$spec,array_map(fn($r)=>prodKey($spec,$r),array_values($newOwners)),$extras);
        $claims=prodBulkClaims($web,$t,array_keys($newOwners));
        guard(count($readback)===count($newOwners)&&count($claims)===count($newOwners),'WEB_POSTFLIGHT');
        foreach($newOwners as $key=>$r){
            $hash=prodRowHash($spec,$r);
            guard(isset($readback[$key])&&$hash===prodRowHash($spec,$readback[$key])&&($claims[$key]??null)===$hash
                &&(!isset($adopts[$key])||MigrationInitialReconciliation::defaultOnly($readback[$key],$extras)),'WEB_POSTFLIGHT');
        }
        if($enrollment){
            if($initial)prodInitialPostPairs($web,$enrollment[2],$enrollment[4]);
            else prodBulkEnrollmentDuplicates($web,$enrollment[2],$enrollment[3]);
        }
    }
    if($focused&&$write)guard($epochs===prodFocusEpochs($web,$t,'ID',$ids,$timeCols,true),'INITIAL_TIMESTAMP_POSTFLIGHT');
    if($write&&$enrollment){
        [$seq,$max]=$enrollment;
        if($seq===null)insertRow($web,'idpag_sequence',['ID'=>1,'LAST_IDPAG'=>$max]);
        elseif($max>(int)$seq['LAST_IDPAG'])
            execRow($web,'UPDATE idpag_sequence SET LAST_IDPAG=? WHERE ID=? AND LAST_IDPAG=?',[$max,$seq['ID'],$seq['LAST_IDPAG']]);
        $confirmed=single($web,'SELECT ID,LAST_IDPAG FROM idpag_sequence FOR UPDATE');
        guard((int)$confirmed['ID']===1&&(int)$confirmed['LAST_IDPAG']===$max,'SEQUENCE_POSTFLIGHT');
    }
    return ['counts'=>$plan['counts'],'after'=>end($keys)?:$after,'end'=>count($page)<$limit,'digest'=>prodHash($focused?[$plan['proof'],$enrollment[5],$epochs]:$plan['proof'])];
}
