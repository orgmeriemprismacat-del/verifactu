<?php
declare(strict_types=1);
// Biblioteques de validació. No es carrega cap configuració ni cap entrada DEV.
$lib=dirname(__DIR__).'/incremental-dev/panell';
foreach(['base','sif','canvi','preus','IncrementalHistoricalImport'] as $code)
    require_once $lib.'/'.$code.'.php';
require_once __DIR__.'/bulk.php';
require_once dirname(__DIR__).'/lots/initial-source.php';
require_once dirname(__DIR__).'/lots/initial-reconciliation.php';
function prodHash(mixed $v):string {
    return hash('sha256',json_encode($v,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES));
}
/** Initial WEB/SIF and their final CHECK never connect to INTRANET.
 * The legacy standalone engine keeps its original four-role boundary. */
function prodRoles(array $c):array {
    return in_array($c['migration_scope']??null,['INITIAL_WEB','INITIAL_DOCUMENTS','CHECK'],true)
        ?['gestio','web','factures']:['gestio','web','factures','intranet_prisma'];
}
function prodScopePins(array $c):void{
    $roles=prodRoles($c);$pins=array_keys($c['pins']??[]);
    guard(!array_diff($roles,$pins)&&!array_diff($pins,$roles),'PROD_PIN_SCOPE');
}
function prodPin(string $schema,array $actual,array $pin):void {
    // Logical role remains web. An alternative physical schema is valid only
    // when the private production pin explicitly binds it. The same pin is
    // required in the backup receipt and hashed approval; no default switch.
    $physical=$pin['schema']??$schema;
    guard(in_array($schema,['gestio','web','factures','intranet_prisma'],true)
        &&in_array($physical,$schema==='web'?['web','web_prisma']:[$schema],true)
        &&$actual['db']===$physical&&$actual['server']===$pin['server']
        &&$actual['account']===$pin['account']&&$actual['account']!==''
        &&preg_match('/^[a-f0-9-]{36}$/D',$actual['server'])
        &&$actual['cs']==='utf8mb4'&&$actual['fk']&&$actual['uq']
        &&str_contains($actual['modes'],'STRICT_'),'PROD_IDENTITY');
}
function prodMapSpec(string $bytes):array {
    try{$spec=json_decode($bytes,true,64,JSON_THROW_ON_ERROR);}
    catch(JsonException){throw new DomainException('MAP_CONTENT_MISMATCH');}
    // Same pinned catalog identity as the reader; FTP line endings do not alter semantics.
    guard(is_array($spec)&&hash_equals('15f6107b0a13402bf1204538756500d546f25256c34dfa635dd3b767417a507e',
        hash('sha256',json_encode($spec,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES))),'MAP_CONTENT_MISMATCH');
    return $spec;
}
function prodMap():array {
    static $cached=null;if($cached!==null)return $cached;
    $file=dirname(__DIR__).'/incremental-dev/panell/mapa.json';
    guard(is_file($file)&&!is_link($file)&&filesize($file)<262144,'MAP_FILE');
    $bytes=file_get_contents($file);guard(is_string($bytes),'MAP_FILE');
    $spec=prodMapSpec($bytes);
    $out=[];
    foreach($spec as $t=>$r){
        if($r['dest']!=='web_dev'||in_array($t,['params','intranet','facts_rels','fact_rels','factures'],true))continue;
        $out[$t]=['pk'=>$r['pk'],'cols'=>$r['cols']];
    }
    guard(count($out)===62,'MAP_REVIEW');
    return $cached=$out;
}
function disposition(string $source,?string $current,?string $tracked):string {
    if($tracked===null){
        guard($current===null,'UNTRACKED_TARGET');
        return 'INSERT';
    }
    guard($tracked===$current,'TARGET_DRIFT');
    return $source===$tracked?'SAME':'UPDATE';
}
function prodColumns(array $spec):string {
    return implode(',',array_map('ident',$spec['cols']));
}
function prodKey(array $spec,array $row):array {
    $key=[];
    foreach($spec['pk'] as $col){
        guard(isset($row[$col]),'NULL_KEY');
        $key[]=(string)$row[$col];
    }
    return $key;
}
function prodRowHash(array $spec,array $row):string {
    $canonical=[];
    foreach($spec['cols'] as $col){
        guard(array_key_exists($col,$row),'COLUMN_DRIFT');
        $v=$row[$col];
        $canonical[]=$v===null?null:(strtolower($col)==='import'?cents($v):(string)$v);
    }
    return prodHash($canonical);
}
function prodSource(PDO $source,string $t,array $spec):void {
    static $done=null;$done??=new WeakMap();
    if(isset($done[$source][$t]))return;
    $cols=array_column(rows($source,'SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? ORDER BY ORDINAL_POSITION',[$t]),'COLUMN_NAME');
    guard(!array_diff($cols,$spec['cols'])&&!array_diff($spec['cols'],$cols),'LEGACY_SCHEMA_DRIFT');
    $keys=array_column(rows($source,"SELECT COLUMN_NAME FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? AND INDEX_NAME='PRIMARY' ORDER BY SEQ_IN_INDEX",[$t]),'COLUMN_NAME');
    guard($keys===$spec['pk'],'LEGACY_KEY_DRIFT');
    $seen=$done[$source]??[];$seen[$t]=true;$done[$source]=$seen;
}
function prodPage(PDO $source,string $t,array $spec,array $after,int $limit):array {
    guard($limit>=1&&$limit<=1000&&array_is_list($after)&&(!$after||count($after)===count($spec['pk'])),'PAGE');
    $order=implode(',',array_map('ident',$spec['pk']));
    $where=$after?' WHERE ('.$order.') > ('.implode(',',array_fill(0,count($after),'?')).')':'';
    return rows($source,'SELECT '.prodColumns($spec).' FROM '.ident($t).$where.' ORDER BY '.$order.' LIMIT '.$limit,$after);
}
function prodWeb(PDO $src,PDO $web,array $request,bool $write,string $batch,?PDO $sif=null):array {
    $map=prodMap();$t=$request['table'];
    $initial=$request['kind']==='INITIAL_WEB';
    $extra=$initial?['source_digest','sealed_end','table_count','table_end','catalogue_mode']:[];
    $focused=array_key_exists('catalogue_mode',$request);
    guard(!$focused||($initial&&$t==='inscripcions'&&$request['catalogue_mode']==='PREIMPORTED_READ_ONLY'),'INITIAL_CATALOGUE_SCOPE');
    guard(isset($map[$t])&&!array_diff(array_keys($request),['kind','table','after','limit',...$extra]),'WEB_ALLOWLIST');
    $spec=$map[$t];$after=$request['after'];$limit=$request['limit'];
    prodSource($src,$t,$spec);schema($web,$t,$spec);schema($web,'prisma_web_origin');
    if($initial)guard(is_int($request['table_count']??null)&&$request['table_count']>=$limit,'INITIAL_COUNT');
    if(!$after){
        $n=single($web,'SELECT COUNT(*) n FROM '.ident($t));
        $claimed=single($web,'SELECT COUNT(*) n FROM prisma_web_origin WHERE table_name=?',[$t]);
        if($initial){
            guard((int)$n['n']<=$request['table_count']&&(int)$claimed['n']<=(int)$n['n'],'INITIAL_UNOWNED_OR_EXTRA');
            // Full destination-side check before the first page: no partial
            // adoption of a manually imported table with an extra/changed row.
            guard((int)single($src,'SELECT COUNT(*) n FROM '.ident($t))['n']===$request['table_count'],'INITIAL_COUNT_CHANGED');
            if($t==='inscripcions')guard((int)$n['n']===(int)$claimed['n'],'INITIAL_ENROLLMENT_REVIEW');
            if((int)$n['n']>0)
                prodInitialVerifyExisting($src,$web,$t,$spec,(int)$n['n'],(int)$claimed['n'],$request['table_count']);
        }else guard($n['n']===$claimed['n'],'UNOWNED_ROWS');
    }
    $page=prodPage($src,$t,$spec,$after,$limit);
    if($initial){
        guard(count($page)===$limit&&MigrationInitialSource::hex($request['source_digest']??null)
            &&hash_equals($request['source_digest'],MigrationInitialSource::page($page,$spec))
            &&prodKey($spec,end($page))===$request['sealed_end']
            &&is_int($request['table_count'])&&$request['table_count']>=$limit&&is_bool($request['table_end']),'INITIAL_SOURCE_DRIFT');
        if(!$after||$request['table_end'])
            guard((int)single($src,'SELECT COUNT(*) n FROM '.ident($t))['n']===$request['table_count'],'INITIAL_COUNT_CHANGED');
    }
    // Same transaction, digest and approval; only pure insert/unchanged pages use bulk.
    $bulk=prodBulkWeb($src,$web,$sif,$t,$spec,$page,$after,$limit,$write,$batch,$initial,$focused);
    if($initial){
        guard($bulk!==null&&!$bulk['counts']['UPDATE'],'INITIAL_UPDATE_FORBIDDEN');
        if($request['table_end']){
            $n=(int)single($web,'SELECT COUNT(*) n FROM '.ident($t))['n'];
            $claims=(int)single($web,'SELECT COUNT(*) n FROM prisma_web_origin WHERE table_name=?',[$t])['n'];
            // Preview includes the proposed inserts, apply sees committed-in-transaction rows.
            $pending=$write?0:$bulk['counts']['INSERT'];
            $pendingClaims=$write?0:$pending+($bulk['counts']['ADOPT']??0);
            guard($claims+$pendingClaims===$n+$pending&&$n+$pending===$request['table_count'],'INITIAL_TARGET_COUNT');
        }
    }
    if($bulk!==null)return $bulk;
    $counts=['INSERT'=>0,'UPDATE'=>0,'SAME'=>0];$proof=[];$next=$after;
    if($t==='inscripcions'){
        schema($web,'idpag_sequence');
        $seq=single($web,'SELECT ID,LAST_IDPAG FROM idpag_sequence FOR UPDATE');
        $max=(int)$seq['LAST_IDPAG'];
    }
    foreach($page as $r){
        $next=prodKey($spec,$r);$key=prodHash($next);$hash=prodRowHash($spec,$r);
        $where=implode('=? AND ',array_map('ident',$spec['pk'])).'=?';
        $before=lockedRow($web,$t,$spec,json_encode($next,JSON_THROW_ON_ERROR));
        $claim=rows($web,'SELECT row_hash FROM prisma_web_origin WHERE table_name=? AND key_hash=? FOR UPDATE',[$t,$key]);
        $action=disposition($hash,$before===null?null:prodRowHash($spec,$before),$claim[0]['row_hash']??null);
        $proof[]=[$key,$hash,$claim[0]['row_hash']??null];$counts[$action]++;
        if($t==='inscripcions'){
            if($action==='INSERT'){
                foreach(['IDPAG','FACTURA_RELACIONADA'] as $col){
                    if((int)$r[$col]<=0)continue;
                    foreach(rows($web,'SELECT ID FROM inscripcions WHERE '.ident($col).'=? FOR UPDATE',[$r[$col]]) as $member){
                        $prior=single($src,'SELECT * FROM inscripcions WHERE ID=?',[$member['ID']]);
                        guard($prior[$col]===$r[$col],'GROUP_COLLISION');
                        $oldKey=prodKey($spec,$prior);
                        $record=lockedRow($web,$t,$spec,json_encode($oldKey,JSON_THROW_ON_ERROR));
                        $owner=single($web,'SELECT row_hash FROM prisma_web_origin WHERE table_name=? AND key_hash=? FOR UPDATE',[$t,prodHash($oldKey)]);
                        guard($record&&prodRowHash($spec,$record)===$owner['row_hash'],'GROUP_OWNER');
                    }
                }
                foreach(['uc107_enrollment_receipt','course_enrollment_attempt_journal'] as $journal)
                    guard(!rows($web,'SELECT ID_INSC FROM '.ident($journal).' WHERE (IDPAG=? AND IDPAG>0) OR ID_INSC=? LIMIT 1 FOR UPDATE',[$r['IDPAG'],$r['ID']]),'PRIOR_ATTEMPT');
            }
            if($action!=='SAME'){
                $args=[$r['ANY'],$r['MES'],$r['CURS']];
                single($web,'SELECT id_Curs FROM cursos WHERE `ANY`=? AND MES=? AND CURS=? FOR UPDATE',$args);
                if(empty($r['DATA_BAIXA']))guard(!rows($web,'SELECT ID FROM inscripcions WHERE `ANY`=? AND MES=? AND CURS=? AND UPPER(TRIM(DNI))=UPPER(TRIM(?)) AND ID<>? AND DATA_BAIXA IS NULL FOR UPDATE',[...$args,$r['DNI'],$r['ID']]),'DUPLICATE_STUDENT');
                if((int)$r['IDPAG']>0){
                    guard($sif&&!rows($sif,'SELECT UUID_PAYMENT FROM payment_transaction WHERE IDPAG=? LIMIT 1',[$r['IDPAG']])
                        &&!rows($sif,'SELECT UUID_INTENT FROM redsys_payment_intent WHERE IDPAG=? LIMIT 1',[$r['IDPAG']]),'PAYMENT_REVIEW');
                }
            }
            $max=max($max,(int)$r['IDPAG']);
            if($before)guard(matches($before,array_intersect_key($r,array_flip(['DNI','IDPAG','ANY','CURS','MES','FACTURA_RELACIONADA']))),'ENROLLMENT_REVIEW');
        }
        if(!$write||$action==='SAME')continue;
        if($action==='INSERT'){
            insertRow($web,$t,$r);
            execRow($web,'INSERT INTO prisma_web_origin(table_name,key_hash,row_hash,batch_hash) VALUES(?,?,?,?)',[$t,$key,$hash,$batch]);
        }else{
            $values=array_diff_key($r,array_flip($spec['pk']));
            $set=implode('=?,',array_map('ident',array_keys($values))).'=?';
            execRow($web,'UPDATE '.ident($t).' SET '.$set.' WHERE '.$where,[...array_values($values),...$next]);
            execRow($web,'UPDATE prisma_web_origin SET row_hash=?,batch_hash=? WHERE table_name=? AND key_hash=? AND row_hash=?',[$hash,$batch,$t,$key,$claim[0]['row_hash']]);
        }
        $readback=lockedRow($web,$t,$spec,json_encode($next,JSON_THROW_ON_ERROR));
        guard($readback&&$hash===prodRowHash($spec,$readback),'WEB_POSTFLIGHT');
    }
    if($write&&isset($seq)&&$max>(int)$seq['LAST_IDPAG'])
        execRow($web,'UPDATE idpag_sequence SET LAST_IDPAG=? WHERE ID=? AND LAST_IDPAG=?',[$max,$seq['ID'],$seq['LAST_IDPAG']]);
    return ['counts'=>$counts,'after'=>$next,'end'=>count($page)<$limit,'digest'=>prodHash($proof)];
}

function prodEvidence(string $dir,string $hash):array {
    guard(preg_match('/^[a-f0-9]{64}$/D',$hash),'PROOF_FORMAT');
    $file=$dir.'/'.$hash;
    guard(is_file($file)&&!is_link($file),'PROOF_MISSING');
    $bytes=file_get_contents($file);
    guard(hash_equals($hash,hash('sha256',$bytes)),'PROOF_CHANGED');
    return json_decode($bytes,true,128,JSON_THROW_ON_ERROR);
}
function prodFreeze(array $b,array $c):void {
    guard($b['environment']==='production'&&$b['phase']==='OFFLINE_BEFORE_OPEN'
        &&$b['pins']===$c['pins']&&$b['release']===$c['release']&&$b['snapshot']===$c['snapshot']
        &&$b['restore_tested']===true&&$b['frozen']===true&&$b['writers_stopped']===true
        &&$b['expires']>time()&&$b['expires']<=time()+86400,'BACKUP_OR_FREEZE');
    $copies=['gestio','web','factures','files','config'];
    if(count(prodRoles($c))===4)$copies[]='intranet_prisma';
    else{
        // Do not require the future INTRANET schema if it is not part of this
        // cutover. Still require real rollback evidence for the old service.
        $legacy=$b['old_intranet']??null;
        guard(is_array($legacy)&&in_array($legacy['database']??null,['gestio','separate'],true)
            &&($legacy['files_and_config_included']??null)===true,'LEGACY_ROLLBACK_SCOPE');
        if($legacy['database']==='separate')$copies[]='legacy_intranet';
    }
    foreach($copies as $name)
        guard(is_string($b['copies'][$name]??null)&&preg_match('/^[0-9a-f]{64}$/D',$b['copies'][$name]),'BACKUP_HASH');
}
function prodApproval(array $r,string $plan):void {
    guard($r['mode']==='preview'&&hash_equals($plan,$r['plan'])&&$r['time']<=time()
        &&$r['time']>=time()-1800&&$r['results']!==[],'STALE_PREVIEW');
}
function prodReconcile(PDO $src,PDO $web,string $table):array {
    guard(isset(prodMap()[$table]),'TABLE');
    $n=0;$after=[];$hash=hash_init('sha256');
    do{
        $web->beginTransaction();
        try{$r=prodWeb($src,$web,['kind'=>'WEB','table'=>$table,'after'=>$after,'limit'=>500],false,'');}
        finally{if($web->inTransaction())$web->rollBack();}
        guard(!$r['counts']['INSERT']&&!$r['counts']['UPDATE'],'NOT_EQUAL');
        $n+=$r['counts']['SAME'];$after=$r['after'];hash_update($hash,$r['digest']);
    }while(!$r['end']);
    foreach([$src,$web] as $db)guard((int)single($db,'SELECT COUNT(*) n FROM '.ident($table))['n']===$n,'EXTRA_ROWS');
    guard((int)single($web,'SELECT COUNT(*) n FROM prisma_web_origin WHERE table_name=?',[$table])['n']===$n,'STALE_CLAIM');
    if($table==='inscripcions')guard((int)single($web,'SELECT LAST_IDPAG n FROM idpag_sequence')['n']>=(int)single($web,'SELECT MAX(IDPAG) n FROM inscripcions')['n'],'SEQUENCE');
    return ['matched'=>$n,'digest'=>hash_final($hash)];
}
