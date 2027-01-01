<?php
declare(strict_types=1);
function guard($ok,string $why):void {if(!$ok)throw new DomainException($why);}
function rows(PDO $db,string $sql,array $args=[]):array{
    $q=$db->prepare($sql);$q->execute($args);return $q->fetchAll(PDO::FETCH_ASSOC);
}
function single(PDO $db,string $sql,array $args=[]):array{
    $r=rows($db,$sql,$args);guard(count($r)===1,'EXPECTED_ONE');return $r[0];
}
function migrationWriteWarningCode(string $sql,array $warning):string{
    // Do not expose SQL arguments, SQL text or the server's potentially personal message.
    $op=match(true){
        $sql==='UPDATE `inscripcions` SET `TIPUS_DOCUMENT`=?,`PAIS_EMISSOR_DOCUMENT`=?,`antibug`=`antibug` WHERE `ID`=?'=>'DOC_FIELDS_UPDATE',
        str_starts_with($sql,'INSERT INTO `prisma_migration_v3` ')=>'MIGRATION_LEDGER_INSERT',
        default=>'WRITE'
    };
    $level=strtoupper((string)($warning[0]??''));
    if(!in_array($level,['NOTE','WARNING','ERROR'],true))$level='UNKNOWN';
    $n=(string)($warning[1]??'');
    if(!preg_match('/^[0-9]{1,5}$/D',$n))$n='UNKNOWN';
    return 'SQL_WARNING_'.$op.'_'.$level.'_'.$n;
}
function migrationLastWriteWarning(PDO $db):array|false{
    // PDO MySQL may first send COM_STMT_PREPARE for SHOW WARNINGS. On servers
    // rejecting that command, fallback to text protocol exposes its own 1295
    // instead of the DML diagnostics (PHP bug #80827). Only this constant
    // diagnostic SQL uses text protocol; all parameterized writes stay native.
    $emulated=(bool)$db->getAttribute(PDO::ATTR_EMULATE_PREPARES);
    try{
        if(!$emulated)guard($db->setAttribute(PDO::ATTR_EMULATE_PREPARES,true),'SQL_WARNING_TEXT_PROTOCOL');
        $warnings=$db->query('SHOW WARNINGS');
        guard($warnings!==false,'SQL_WARNING_UNAVAILABLE');
        try{return $warnings->fetch(PDO::FETCH_NUM);}
        finally{guard($warnings->closeCursor(),'SQL_WARNING_UNAVAILABLE');}
    }finally{
        if(!$emulated)guard($db->setAttribute(PDO::ATTR_EMULATE_PREPARES,false),'SQL_WARNING_NATIVE_RESTORE');
    }
}
function execRow(PDO $db,string $sql,array $args):void{
    if(class_exists(DevMigrationWebScope::class,false))DevMigrationWebScope::beforeWrite($db,$sql,$args);
    $q=$db->prepare($sql);$q->execute($args);$count=$q->rowCount();
    // Read the actual statement diagnostics before any further non-diagnostic SQL.
    $warning=migrationLastWriteWarning($db);
    guard($warning===false,$warning===false?'':migrationWriteWarningCode($sql,$warning));
    guard($count===1,'WRITE_COUNT');
}
function ident(string $c):string {return '`'.str_replace('`','``',$c).'`';}
function insertRow(PDO $db,string $t,array $a):void{
    execRow($db,'INSERT INTO '.ident($t).' ('.implode(',',array_map('ident',array_keys($a))).') VALUES ('.implode(',',array_fill(0,count($a),'?')).')',array_values($a));
}
function cents($v):int{
    guard(preg_match('/^(-?)([0-9]{1,10})(?:\.([0-9]{1,2}))?$/D',(string)$v,$m),'MONEY');
    return ($m[1]==='-'?-1:1)*((int)$m[2]*100+(int)str_pad($m[3]??'',2,'0'));
}
function euros(int $c):string {guard($c>0,'NON_POSITIVE');return intdiv($c,100).'.'.str_pad((string)($c%100),2,'0',STR_PAD_LEFT);}
function matches(array $row,array $expect):bool{
    foreach($expect as $k=>$v){
        if(!array_key_exists($k,$row))return false;
        if($v===null||$row[$k]===null){if($row[$k]!==$v)return false;continue;}
        if(strtolower($k)==='import'){if(cents($v)!==cents($row[$k]))return false;}
        elseif((string)$v!==(string)$row[$k])return false;
    }return true;
}
function schema(PDO $d,string $t,?array $spec=null):void{
    static $done=null;$done??=new WeakMap();$key=$t.':'.(int)($spec!==null);
    if(isset($done[$d][$key]))return;
    $table=single($d,'SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?',[$t]);
    guard($table['ENGINE']==='InnoDB','ENGINE_'.$t);
    guard(!rows($d,'SELECT TRIGGER_NAME FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA=DATABASE() AND EVENT_OBJECT_TABLE=?',[$t]),'TRIGGER_'.$t);
    if($spec){
        $pk=array_column(rows($d,"SELECT COLUMN_NAME FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? AND INDEX_NAME='PRIMARY' ORDER BY SEQ_IN_INDEX",[$t]),'COLUMN_NAME');
        guard($pk===$spec['pk'],'PK_'.$t);
        $cols=array_column(rows($d,'SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?',[$t]),'COLUMN_NAME');
        guard(!array_diff($spec['cols'],$cols),'COLUMNS_'.$t);
    }
    $seen=$done[$d]??[];$seen[$key]=true;$done[$d]=$seen;
}
function lockedRow(PDO $d,string $t,array $spec,string $key):?array{
    $ids=json_decode($key,true,32,JSON_THROW_ON_ERROR);
    guard(count($ids)===count($spec['pk']),'KEY');
    $r=rows($d,'SELECT * FROM '.ident($t).' WHERE '.implode('=? AND ',array_map('ident',$spec['pk'])).'=? FOR UPDATE',$ids);
    guard(count($r)<=1,'MULTIPLE_PK');return $r[0]??null;
}
// DEC-MIG-DEV-LOTS-DEFINITIUS-2026-12-31-14: checksum classification
// only; no fiscal or residence inference. Shared with the reader.
function migrationDocumentType(mixed $raw):?string{
    $v=strtoupper(trim((string)$raw));$letters='TRWAGMYFPDXBNJZSQVHLCKE';
    if(preg_match('/^([0-9]{8})([A-Z])$/D',$v,$m))return $letters[(int)$m[1]%23]===$m[2]?'DNI':null;
    if(preg_match('/^([XYZ])([0-9]{7})([A-Z])$/D',$v,$m)){
        $digits=['X'=>'0','Y'=>'1','Z'=>'2'][$m[1]].$m[2];return $letters[(int)$digits%23]===$m[3]?'NIE':null;
    }
    return null;
}
function migrationDocumentFieldValues(array $row,array $before):array{
    guard(array_keys($before)===['TIPUS_DOCUMENT','PAIS_EMISSOR_DOCUMENT'],'DOC_FIELDS_BEFORE');
    $type=migrationDocumentType($row['DNI']??null);guard($type!==null,'DOC_FIELDS_CHECKSUM');
    $after=['TIPUS_DOCUMENT'=>$type,'PAIS_EMISSOR_DOCUMENT'=>'ES'];$blank=false;
    foreach($after as $f=>$v){
        guard($before[$f]===null||$before[$f]===''||$before[$f]===$v,'DOC_FIELDS_CONFLICT');
        $blank=$blank||$before[$f]===null||$before[$f]==='';
    }
    guard($blank,'DOC_FIELDS_NO_CHANGE');return $after;
}
function migrationDocumentFields(PDO $d,array $j,array $map,bool $write,bool $committed=false):void{
    require_once dirname(__DIR__,2).'/lots/initial-source.php';
    guard($d->inTransaction()&&single($d,'SELECT DATABASE() db')['db']==='web_dev'&&($j['clock']??null)==='UTC','DOC_FIELDS_SCOPE');
    $m=$map['inscripcions']??null;guard(is_array($m)&&$m['dest']==='web_dev'&&$m['pk']===['ID'],'DOC_FIELDS_SCOPE');
    $docs=$j['documents']??null;guard(is_array($docs)&&array_is_list($docs)&&count($docs)>0&&count($docs)<=200,'DOC_FIELDS_RANGE');
    schema($d,'inscripcions',$m);$seen=[];
    foreach($docs as $x){
        $key=$x['key']??null;
        guard(is_array($key)&&array_is_list($key)&&count($key)===1&&is_string($key[0])&&preg_match('/^[1-9][0-9]{0,9}$/D',$key[0])
            &&!isset($seen[$key[0]])&&MigrationInitialSource::hex($x['source_hash']??null),'DOC_FIELDS_KEY');$seen[$key[0]]=true;
        $actual=lockedRow($d,'inscripcions',$m,json_encode($key,JSON_THROW_ON_ERROR));
        // No changes to legacy fields, including the original timestamp.
        guard($actual!==null&&MigrationInitialSource::digest($actual,$m['cols'])===$x['source_hash'],'DOC_FIELDS_DRIFT');
        $before=$x['before'];$after=migrationDocumentFieldValues($actual,$before);
        guard($after===$x['after'],'DOC_FIELDS_CALCULATION');
        if(matches($actual,$after))continue;
        guard(!$committed&&matches($actual,$before),'DOC_FIELDS_DRIFT');
        if(!$write)continue;
        execRow($d,'UPDATE `inscripcions` SET `TIPUS_DOCUMENT`=?,`PAIS_EMISSOR_DOCUMENT`=?,`antibug`=`antibug` WHERE `ID`=?',
            [$after['TIPUS_DOCUMENT'],$after['PAIS_EMISSOR_DOCUMENT'],$key[0]]);
        $again=lockedRow($d,'inscripcions',$m,json_encode($key,JSON_THROW_ON_ERROR));
        guard($again!==null&&matches($again,$after)&&MigrationInitialSource::digest($again,$m['cols'])===$x['source_hash'],'DOC_FIELDS_READBACK');
    }
}
function patch(PDO $d,string $db,array $item,array $map,bool $write):void{
    $t=$item['table'];$m=$map[$t]??null;
    guard(in_array($db,['gestio_dev','web_dev'],true)&&$m&&$m['dest']===$db&&!in_array($t,['intranet','params'],true),'ROUTE');
    schema($d,$t,$m);
    $prior=$item['before'];$v=$item['values'];$ids=json_decode($item['key'],true,16,JSON_THROW_ON_ERROR);
    $extra=$prior?[]:match($t){
        'inscripcions'=>['TIPUS_DOCUMENT','PAIS_EMISSOR_DOCUMENT','USOC_PAYMENT_MODEL'],
        'respGrups'=>['TIPUS_DOCUMENT','PAIS_EMISSOR_DOCUMENT'],default=>[]};
    guard($v&&!array_diff(array_keys($v),$m['cols'],$extra),'FIELD');
    if($prior!==null)guard($t!=='factures'&&!array_intersect(array_keys($v),$m['pk'])&&!array_diff($m['cols'],array_keys($prior)),'IMMUTABLE');
    else guard(!array_diff($m['cols'],array_keys($v)),'INCOMPLETE');
    $after=array_replace($prior??[],$v);
    guard(matches($after,array_combine($m['pk'],$ids)),'KEY_CHANGE');
    if($prior===null&&count($ids)===1&&is_numeric($ids[0]))guard((int)$ids[0]>0,'NON_POSITIVE_ID');
    $actual=lockedRow($d,$t,$m,$item['key']);
    if($actual&&matches($actual,$after))return;
    guard($prior===null?$actual===null:($actual&&matches($actual,$prior)),'STALE_'.$t);
    if($t==='factures'){
        guard(!rows($d,"SELECT id FROM factures WHERE (tipus=? AND `any`=? AND ordre=?) OR (num=? AND num<>'') FOR UPDATE",[$v['tipus'],$v['any'],$v['ordre'],$v['num']]),'NUMBER_COLLISION');
    }
    if($t==='inscripcions'){
        $args=[$after['ANY'],$after['MES'],$after['CURS']];
        single($d,'SELECT ID_CURS FROM curs WHERE `ANY`=? AND MES=? AND CURS=? FOR UPDATE',$args);
        guard(!rows($d,'SELECT ID FROM inscripcions WHERE `ANY`=? AND MES=? AND CURS=? AND UPPER(TRIM(DNI))=UPPER(TRIM(?)) AND ID<>? AND DATA_BAIXA IS NULL FOR UPDATE',[...$args,$after['DNI'],$after['ID']])||!empty($after['DATA_BAIXA']),'DUPLICATE_STUDENT');
        if($prior)foreach(['IDPAG','FACTURA_RELACIONADA','DNI','CURS','ANY','MES'] as $field)
            guard(matches($prior,[$field=>$after[$field]]),'IDENTITY_CHANGE');
    }
    if(!$write)return;
    if(!$prior)insertRow($d,$t,$v);
    else {
        $set=implode('=?,',array_map('ident',array_keys($v))).'=?';
        $where=implode('=? AND ',array_map('ident',$m['pk'])).'=?';
        execRow($d,'UPDATE '.ident($t).' SET '.$set.' WHERE '.$where,[...array_values($v),...$ids]);
    }
    guard(matches(lockedRow($d,$t,$m,$item['key'])??[],$after),'READBACK_'.$t);
}
function processRows(PDO $d,array $job,array $map,bool $write,?int $sequenceFloor=null):void{
    $items=$job['items'];guard(count($items)>0,'EMPTY_BATCH');
    $first=$items[0]['table'];$limit=0;
    if($first==='inscripcions'){
        schema($d,'idpag_sequence');
        $seqRows=rows($d,'SELECT ID,LAST_IDPAG FROM idpag_sequence FOR UPDATE');
        guard(count($seqRows)<=1&&($seqRows?(string)$seqRows[0]['ID']==='1':$sequenceFloor!==null),'SEQUENCE_SINGLETON');
        $seq=$seqRows[0]??null;
        $limit=max((int)($seq['LAST_IDPAG']??0),$sequenceFloor??0);
        $ids=array_map(fn($i)=>(int)json_decode($i['key'],true)[0],$items);
        foreach($items as $item){
            $p=array_replace($item['before']??[],$item['values']);
            $id=(int)$p['IDPAG'];$limit=max($id,$limit);
            if(!$item['before']&&(int)$p['FACTURA_RELACIONADA']>0){
                foreach(rows($d,'SELECT ID FROM inscripcions WHERE FACTURA_RELACIONADA=? FOR UPDATE',[$p['FACTURA_RELACIONADA']]) as $a)
                    guard(in_array((int)$a['ID'],$ids,true),'INVOICE_FAMILY_COLLISION');
            }
            if(!$item['before']&&$id>0){
                foreach(['uc107_enrollment_receipt','course_enrollment_attempt_journal'] as $t)
                    guard(!rows($d,'SELECT ID_INSC FROM '.ident($t).' WHERE IDPAG=? OR ID_INSC=? LIMIT 1 FOR UPDATE',[$id,$p['ID']]),'PRIOR_WEB_ATTEMPT');
                foreach(rows($d,'SELECT ID FROM inscripcions WHERE IDPAG=? FOR UPDATE',[$id]) as $a)
                    guard(in_array((int)$a['ID'],$ids,true),'IDPAG_COLLISION');
            }
        }
    }
    foreach($items as $i){guard($i['table']===$first,'BATCH');patch($d,$job['dest'],$i,$map,$write);}
    if($write&&$first==='inscripcions'){
        $limit=max($limit,(int)single($d,'SELECT MAX(IDPAG) AS m FROM inscripcions')['m'],
            (int)single($d,'SELECT MAX(IDPAG) AS m FROM respGrups')['m']);
        if($seq===null)insertRow($d,'idpag_sequence',['ID'=>1,'LAST_IDPAG'=>$limit]);
        elseif($limit>(int)$seq['LAST_IDPAG'])execRow($d,'UPDATE idpag_sequence SET LAST_IDPAG=? WHERE ID=? AND LAST_IDPAG=?',[$limit,$seq['ID'],$seq['LAST_IDPAG']]);
    }
}
function pinned(PDO $d,string $table,string $field,array $data):void{
    $r=single($d,'SELECT * FROM '.ident($table).' WHERE '.ident($field).'=?',[$data[$field]]);
    guard(matches($r,$data),'SOURCE_DRIFT_'.$table);
}
function doc(PDO $d,$id):array{
    $r=single($d,"SELECT f.* FROM historical_invoice_legacy_coverage h JOIN factura f ON f.UUID_FACTURA=h.UUID_FACTURA WHERE h.SOURCE_TYPE='HISTORIC_WEB_FACTURES' AND h.SOURCE_ID=? FOR UPDATE",[$id]);
    guard($r['ESTAT_FACTURA']==='HISTORICAL'&&$r['ESTAT_AEAT']==='NO_VERIFACTU'&&$r['SOURCE_CHANNEL']==='MIGRACIO','NOT_HISTORY');
    $a=single($d,"SELECT UUID_FACTURA,FACTURA_RELACIONADA FROM fact_rels WHERE SOURCE_TYPE='HISTORIC_WEB_FACTURES' AND SOURCE_ID=? AND RELATION_TYPE='HISTORIC_LINK' FOR UPDATE",[$id]);
    guard($a['UUID_FACTURA']===$r['UUID_FACTURA'],'BINDING');
    $r['family']=$a['FACTURA_RELACIONADA'];
    $ln=single($d,'SELECT COUNT(*) n,SUM(TOTAL) total FROM factura_linia WHERE UUID_FACTURA=?',[$r['UUID_FACTURA']]);
    guard($ln['n']>0&&cents($ln['total'])===cents($r['TOTAL']),'LINE_SUM');
    return $r;
}
function bridge(PDO $d,PDO $s,array $j,bool $write):void{
    $src=$j['source'];$f=doc($s,$src['id']);$u=$f['UUID_FACTURA'];$family=(int)$src['factura_relacionada'];
    guard(($j['uuid']===null?$f['IDEMPOTENCY_KEY']==='HISTORIC_WEB_FACTURES:'.$src['id']:$u===$j['uuid'])
        &&$family>0&&(int)$f['family']===$family&&cents($f['TOTAL'])===cents($src['import']),'BRIDGE_SOURCE');
    schema($d,'fact_rels');
    $r=['FACTURA_RELACIONADA'=>$family,'SIF_UUID_FACTURA'=>$u,'TIPUS_DOCUMENT'=>$j['document'],'FORMA_PAGAMENT'=>$j['method']];
    $existing=rows($d,'SELECT * FROM fact_rels WHERE SIF_UUID_FACTURA=? FOR UPDATE',[$u]);
    if(isset($j['bridge_policy'])){
        require_once dirname(__DIR__,2).'/lots/document-plan.php';
        guard(isset($j['record_evidence'])&&MigrationDocumentPlan::optionalBridgeDecision($j,$src),'TRANSFER_BRIDGE_OPTIONAL');
        $students=rows($d,'SELECT ID FROM inscripcions WHERE FACTURA_RELACIONADA=? ORDER BY ID FOR UPDATE',[$family]);
        guard(array_map('intval',array_column($students,'ID'))===$j['member_ids'],'BRIDGE_MEMBER_IDS');
    }
    if($existing){guard(count($existing)===1&&matches($existing[0],$r),'BRIDGE_CONFLICT');return;}
    if(!isset($j['bridge_policy']))guard(rows($d,'SELECT ID FROM inscripcions WHERE FACTURA_RELACIONADA=? FOR UPDATE',[$family]),'NO_STUDENTS');
    if($write){
        insertRow($d,'fact_rels',$r+['SYNC_STATE'=>'PENDING','IDEMPOTENCY_KEY'=>'HISTORIC_WEB_FACTURES:'.$src['id'].':'.$u]);
        guard(matches(single($d,'SELECT * FROM fact_rels WHERE SIF_UUID_FACTURA=?',[$u]),$r),'BRIDGE_READBACK');
    }
}
