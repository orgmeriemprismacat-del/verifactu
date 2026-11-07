<?php
declare(strict_types=1);
/**
 * PrisMa SIF DEV C51 – trigger-free declarative SCHEMA subset runner.
 * This is NOT canonical MigrationRunner and never inserts a canonical ledger row.
 * It executes only immutable-source CREATE TABLE and additive ALTER TABLE
 * fragments that have been qualified against information_schema and are
 * attached to a pinned manifest. No CREATE/DROP TRIGGER, DML, or fiscal writes.
 * MySQL DDL commits implicitly: after a failure inspect the report, do not retry.
 */
if (PHP_SAPI !== 'cli') { if (function_exists('http_response_code')) http_response_code(404); exit(2); }
ini_set('display_errors', '0');
umask(0077);
const C51TL_SCHEMA='sif_dev';
const C51TL_SERVER_UUID='3d870c36-e324-11e4-9158-002590e1d9aa';
const C51TL_REVIEW_SHA='e384bb74a1a4074041dd165f0d1a94b5aa427ef8c3c2c30375bee3fe8353ad3d';
const C51TL_ORIGINAL_LEDGER_COUNT=59;
const C51TL_MANIFEST_SHA='dd207a8ebfd6b3cc779f3097be539db9a358757dad9a0d91799b94e9c2086b04';
const C51TL_CONFIRM='APPLY_C51_TRIGGERLESS_DECLARATIVE_SCHEMA_ONLY_NO_LEDGER_NO_DML';
const C51TL_FORMAT='PRISMA_C51_TRIGGERLESS_DECLARATIVE_RUN_V1';
const C51TL_FK_FIX_SOURCE='2026_10_14_000001_add_web_invoice_relation_outbox.sql';
const C51TL_FK_FIX_SOURCE_SHA='69de262736a672fb95456355d29c20b7d51aaf96246bdc71c03dc759d9ccec15';
const C51TL_FK_FIX_ACTION44_SHA='e33172460a951538016f3ae2564ff0b85bfd3ca0e553d447218786f9e0e4d6ab';
const C51TL_FK_FIX_ACTION45_SHA='0830be9042eef2eaa5aebe253bb8b6dde045efb7e05ecf081e1c2b61e130ea37';

function c51tlNeed(bool $ok,string $reason):void {if(!$ok)throw new RuntimeException('C51_TRIGGERLESS_'.$reason);}
function c51tlHash(string $path,string $hash):void {
    c51tlNeed(is_file($path)&&!is_link($path)&&hash_equals($hash,(string)hash_file('sha256',$path)), 'IMMUTABLE_FILE_HASH_MISMATCH');
}
function c51tlJson(string $path):array {
    c51tlNeed(is_file($path)&&!is_link($path)&&filesize($path)<8*1024*1024,'PRIVATE_JSON_NOT_FOUND');
    $x=json_decode((string)file_get_contents($path),true,512,JSON_THROW_ON_ERROR);
    c51tlNeed(is_array($x),'INVALID_JSON');return $x;
}
function c51tlIdentifier(string $id):string {
    c51tlNeed(preg_match('/^[A-Za-z_][A-Za-z0-9_]{0,63}$/D',$id)===1,'INVALID_IDENTIFIER');return $id;
}
function c51tlDb(PDO $db,string $sql,array $p=[]):array {
    $s=$db->prepare($sql);c51tlNeed($s instanceof PDOStatement&&$s->execute($p),'MYSQL_READ_FAILED');
    $r=$s->fetchAll(PDO::FETCH_ASSOC);c51tlNeed(is_array($r),'MYSQL_READ_INVALID');return $r;
}
function c51tlCount(PDO $db,string $sql,array $p=[]):int {
    $r=c51tlDb($db,$sql,$p);c51tlNeed(count($r)===1&&count($r[0])===1,'MYSQL_COUNT_INVALID');
    $v=array_values($r[0])[0];c51tlNeed(is_numeric($v)&&preg_match('/^[0-9]+$/D',(string)$v)===1,'MYSQL_COUNT_NONNUMERIC');return (int)$v;
}
function c51tlTable(PDO $db,string $table):?array {
    $rows=c51tlDb($db,"SELECT TABLE_TYPE,ENGINE,TABLE_COLLATION,CREATE_OPTIONS,TABLE_COMMENT FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?",[$table]);
    c51tlNeed(count($rows)<=1,'AMBIGUOUS_TABLE');return $rows[0]??null;
}
function c51tlColumns(PDO $db,string $table):array {
    $rows=c51tlDb($db,'SELECT COLUMN_NAME,COLUMN_TYPE,IS_NULLABLE,COLUMN_DEFAULT,EXTRA,GENERATION_EXPRESSION,COLLATION_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? ORDER BY ORDINAL_POSITION',[$table]);
    $out=[];foreach($rows as $r){$n=$r['COLUMN_NAME'];c51tlNeed(is_string($n)&&!isset($out[$n]),'COLUMN_METADATA_COLLISION');$out[$n]=$r;}return $out;
}
function c51tlIndexes(PDO $db,string $table):array {
    $rows=c51tlDb($db,'SELECT INDEX_NAME,NON_UNIQUE,SEQ_IN_INDEX,COLUMN_NAME,SUB_PART,INDEX_TYPE,IS_VISIBLE FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? ORDER BY INDEX_NAME,SEQ_IN_INDEX',[$table]);
    $out=[];foreach($rows as $r){$out[$r['INDEX_NAME']][]=$r;}return $out;
}
function c51tlConstraints(PDO $db,string $table):array {
    $rows=c51tlDb($db,"SELECT CONSTRAINT_NAME,CONSTRAINT_TYPE,ENFORCED FROM information_schema.TABLE_CONSTRAINTS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?",[$table]);
    $out=[];foreach($rows as $r){$out[$r['CONSTRAINT_NAME']]=$r;}return $out;
}
function c51tlFks(PDO $db,string $table):array {
    $rows=c51tlDb($db,'SELECT CONSTRAINT_NAME,COLUMN_NAME,ORDINAL_POSITION,REFERENCED_TABLE_NAME,REFERENCED_COLUMN_NAME FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? AND REFERENCED_TABLE_NAME IS NOT NULL ORDER BY CONSTRAINT_NAME,ORDINAL_POSITION',[$table]);
    $out=[];foreach($rows as $r){$out[$r['CONSTRAINT_NAME']][]=$r;}return $out;
}

/** SQL comma splitter. Respect strings, backticks, and nested parentheses. */
function c51tlComma(string $s):array {
    $r=[];$buf='';$depth=0;$state='N';$len=strlen($s);
    for($i=0;$i<$len;$i++){
        $c=$s[$i];$next=$i+1<$len?$s[$i+1]:'';
        if($state!=='N'){
            $buf.=$c;
            if($c==='\\'&&$state!=='B'&&$next!==''){$buf.=$next;$i++;continue;}
            if(($state==='S'&&$c==="'")||($state==='D'&&$c==='"')||($state==='B'&&$c==='`')){
                if($next===$c){$buf.=$next;$i++;}else{$state='N';}
            }
            continue;
        }
        if($c==="'"){$state='S';$buf.=$c;continue;}
        if($c==='"'){$state='D';$buf.=$c;continue;}
        if($c==='`'){$state='B';$buf.=$c;continue;}
        if($c==='('){$depth++;$buf.=$c;continue;}
        if($c===')'){$depth--;c51tlNeed($depth>=0,'UNBALANCED_PARENTHESES');$buf.=$c;continue;}
        if($c===','&&$depth===0){$r[]=trim($buf);$buf='';continue;}
        $buf.=$c;
    }
    c51tlNeed($depth===0&&$state==='N','UNTERMINATED_SQL_LIST');
    if(trim($buf)!=='')$r[]=trim($buf);
    return $r;
}
function c51tlUnquoted(string $sql):string {
    $out='';$state='N';$len=strlen($sql);
    for($i=0;$i<$len;$i++){
        $c=$sql[$i];$n=$i+1<$len?$sql[$i+1]:'';
        if($state!=='N'){
            if($c==='\\'&&$state!=='B'&&$n!==''){$out.='  ';$i++;continue;}
            if(($state==='S'&&$c==="'")||($state==='D'&&$c==='"')||($state==='B'&&$c==='`')){
                if($c===$n){$out.='  ';$i++;continue;}$state='N';
            }
            $out.=' ';continue;
        }
        if($c==="'"){$state='S';$out.=' ';continue;}
        if($c==='"'){$state='D';$out.=' ';continue;}
        if($c==='`'){$state='B';$out.=' ';continue;}
        $out.=$c;
    }
    c51tlNeed($state==='N','UNTERMINATED_SQL_QUOTE');return $out;
}
function c51tlSingleStatement(string $sql):void {
    $masked=c51tlUnquoted($sql);
    c51tlNeed(!str_contains($masked, chr(92)), 'UNQUOTED_BACKSLASH_FORBIDDEN');
    c51tlNeed(substr_count($masked,';')===1&&str_ends_with(trim($masked),';'),'NOT_EXACT_SINGLE_STATEMENT');
    c51tlNeed(preg_match('/\b(?:CREATE|DROP|ALTER)\s+TRIGGER\b/i',$masked)!==1,'TRIGGER_DDL_FORBIDDEN');
    c51tlNeed(preg_match('/^\s*(?:CREATE\s+TABLE|ALTER\s+TABLE)\b/i',$masked)===1,'ONLY_DECLARATIVE_DDL_ALLOWED');
    c51tlNeed(preg_match('/\b(?:TRUNCATE|GRANT|REVOKE|DROP\s+(?:TABLE|DATABASE|SCHEMA|COLUMN|FOREIGN\s+KEY))\b/i',$masked)!==1,'DESTRUCTIVE_DDL_FORBIDDEN');
}
function c51tlAddSpec(string $clause):array {
    $c=trim($clause);
    if(preg_match('/^ADD\s+(?:UNIQUE\s+)?(?:KEY|INDEX)\s+`?([A-Za-z_][A-Za-z0-9_]*)`?\s*\(/i',$c,$m)===1)
        return ['type'=>'INDEX','name'=>$m[1]];
    if(preg_match('/^ADD\s+CONSTRAINT\s+`?([A-Za-z_][A-Za-z0-9_]*)`?\s+CHECK\s*\(/i',$c,$m)===1)
        return ['type'=>'CHECK','name'=>$m[1]];
    if(preg_match('/^ADD\s+CONSTRAINT\s+`?([A-Za-z_][A-Za-z0-9_]*)`?\s+FOREIGN\s+KEY\s*\(/i',$c,$m)===1)
        return ['type'=>'FOREIGN','name'=>$m[1]];
    if(preg_match('/^ADD\s+PRIMARY\s+KEY\s*\(/i',$c)===1)
        return ['type'=>'INDEX','name'=>'PRIMARY'];
    if(preg_match('/^ADD\s+(?:COLUMN\s+)?`?([A-Za-z_][A-Za-z0-9_]*)`?\s+(?:TINYINT|SMALLINT|MEDIUMINT|INT|INTEGER|BIGINT|VARCHAR|CHAR|TEXT|LONGTEXT|MEDIUMTEXT|DECIMAL|NUMERIC|DATE|DATETIME|TIMESTAMP|JSON|VARBINARY|BINARY|BLOB|ENUM|BOOLEAN|BOOL|DOUBLE|FLOAT|TIME|YEAR)\b/i',$c,$m)===1)
        return ['type'=>'COLUMN','name'=>$m[1]];
    return ['type'=>'UNSUPPORTED','name'=>''];
}
function c51tlAlterPlan(PDO $db,array $action):array {
    $sql=$action['sql'];$table=c51tlIdentifier($action['table']);
    c51tlSingleStatement($sql);
    c51tlNeed(preg_match('/^ALTER\s+TABLE\s+`?'.preg_quote($table,'/').'`?\s+([\s\S]*);$/iD',$sql,$m)===1,'ALTER_TARGET_MISMATCH');
    $clauses=c51tlComma($m[1]);c51tlNeed(count($clauses)>=1&&count($clauses)<=16,'ALTER_CLAUSE_COUNT');
    $columns=c51tlColumns($db,$table);$indexes=c51tlIndexes($db,$table);$constraints=c51tlConstraints($db,$table);$fks=c51tlFks($db,$table);
    $needed=[];$present=[];$seen=[];
    foreach($clauses as $clause){
        $spec=c51tlAddSpec($clause);
        if($spec['type']==='UNSUPPORTED')return ['status'=>'DEFERRED_UNSUPPORTED_ALTER','reason'=>substr($clause,0,90)];
        $k=$spec['type'].':'.$spec['name'];c51tlNeed(!isset($seen[$k]),'DUPLICATE_ALTER_TARGET');$seen[$k]=true;
        $exists=match($spec['type']) {
            'COLUMN'=>isset($columns[$spec['name']]),
            'INDEX'=>isset($indexes[$spec['name']]),
            'CHECK'=>isset($constraints[$spec['name']]),
            'FOREIGN'=>isset($fks[$spec['name']]),
        };
        if($exists){
            c51tlVerifyClause($db,$table,$clause,$spec,$columns,$indexes,$constraints,$fks);
            $present[]=$k;
        } else $needed[]=$clause;
    }
    return ['status'=>$needed===[]?'EXISTS_VERIFIED':'ADD_PENDING',
        'sql'=>$needed===[]?null:"ALTER TABLE `{$table}`\n    ".implode(",\n    ",$needed).';',
        'existing'=>$present,'adding'=>array_values(array_diff(array_keys($seen),$present))];
}
function c51tlVerifyClause(PDO $db,string $table,string $clause,array $spec,array $columns,array $indexes,array $constraints,array $fks):void {
    $name=$spec['name'];$type=$spec['type'];
    if($type==='COLUMN'){
        c51tlNeed(isset($columns[$name]),'MISSING_COLUMN');
        // Compare native MySQL column types and nullability, not merely its name.
        $body=preg_replace('/^ADD\s+(?:COLUMN\s+)?`?'.preg_quote($name,'/').'`?\s+/i','',$clause);
        c51tlNeed(is_string($body)&&preg_match('/^([A-Za-z]+(?:\s*\([^)]*\))?(?:\s+UNSIGNED)?)/i',$body,$m)===1,'COLUMN_TYPE_UNKNOWN');
        $wanted=strtolower(preg_replace('/\s+/',' ',trim($m[1])));
        $actual=strtolower((string)$columns[$name]['COLUMN_TYPE']);
        c51tlNeed($wanted===$actual,'COLUMN_TYPE_DIFFERS_'.$table.'_'.$name);
        $nullable=preg_match('/\bNOT\s+NULL\b/i',$body)===1?'NO':'YES';
        c51tlNeed($columns[$name]['IS_NULLABLE']===$nullable,'COLUMN_NULLABILITY_DIFFERS_'.$table.'_'.$name);
        return;
    }
    if($type==='INDEX'){
        c51tlNeed(isset($indexes[$name]),'INDEX_MISSING');
        $unique=preg_match('/\bUNIQUE\b/i',$clause)===1 || $name==='PRIMARY';
        foreach($indexes[$name] as $part)c51tlNeed((int)$part['NON_UNIQUE']===($unique?0:1),'INDEX_UNIQUENESS_DIFFERS_'.$table.'_'.$name);
        if(preg_match('/\(([^)]*)\)/',$clause,$m)===1){
            $want=array_map(static fn($s)=>trim($s," `\t\r\n"),c51tlComma($m[1]));
            $have=array_column($indexes[$name],'COLUMN_NAME');
            c51tlNeed($want===$have,'INDEX_FIELDS_DIFFER_'.$table.'_'.$name);
        }
        return;
    }
    if($type==='CHECK'){
        c51tlNeed(($constraints[$name]['CONSTRAINT_TYPE']??null)==='CHECK'
            &&($constraints[$name]['ENFORCED']??null)==='YES','CHECK_DIFFER_OR_UNENFORCED_'.$table.'_'.$name);
        return;
    }
    if($type==='FOREIGN'){
        c51tlNeed(isset($fks[$name])&&($constraints[$name]['CONSTRAINT_TYPE']??null)==='FOREIGN KEY',
            'FOREIGN_KEY_DIFFER_'.$table.'_'.$name);
    }
}
function c51tlCreatePlan(PDO $db,array $action):array {
    $table=c51tlIdentifier($action['table']);$sql=$action['sql'];c51tlSingleStatement($sql);
    c51tlNeed(preg_match('/^CREATE\s+TABLE\s+(?:IF\s+NOT\s+EXISTS\s+)?`?'.preg_quote($table,'/').'`?\s*\(/i',$sql)===1,'CREATE_TABLE_TARGET_CHANGED');
    $physical=c51tlTable($db,$table);
    if($physical===null)return ['status'=>'CREATE_PENDING','sql'=>$sql];
    c51tlNeed(($physical['TABLE_TYPE']??null)==='BASE TABLE' &&($physical['ENGINE']??null)==='InnoDB',
        'CREATE_EXISTING_TABLE_NOT_INNODB_'.$table);
    if(preg_match('/\bCOLLATE\s*=?\s*`?([A-Za-z0-9_]+)`?\s*;?$/i',$sql,$cm)===1)
        c51tlNeed($physical['TABLE_COLLATION']===$cm[1],'CREATE_TABLE_DEFAULT_COLLATION_DIFFERS_'.$table);
    // For an existing table, require the presence and type of ALL columns,
    // keys and FK/CHECK names from the original immutable CREATE statement.
    // Additional later columns/keys are allowed; postflight is a subset only.
    $parts=c51tlCreateColumns($sql,$table);
    $cols=c51tlColumns($db,$table);$idx=c51tlIndexes($db,$table);
    $checks=c51tlConstraints($db,$table);$fks=c51tlFks($db,$table);
    foreach($parts as $clause){
        if(preg_match('/^`?([A-Za-z_][A-Za-z0-9_]*)`?\s+([A-Za-z]+(?:\s*\([^)]*\))?(?:\s+UNSIGNED)?)/i',$clause,$m)===1
            &&!in_array(strtoupper($m[1]),['PRIMARY','UNIQUE','KEY','INDEX','CONSTRAINT','FOREIGN','CHECK'],true)){
            $name=$m[1];c51tlNeed(isset($cols[$name]),'CREATE_EXISTING_COLUMN_ABSENT_'.$table.'_'.$name);
            $wanted=strtolower(preg_replace('/\s+/',' ',trim($m[2])));
            $actual=strtolower((string)$cols[$name]['COLUMN_TYPE']);
            c51tlNeed($wanted===$actual,'CREATE_COLUMN_TYPE_DIFFERS_'.$table.'_'.$name);
            if(preg_match('/\bNOT\s+NULL\b/i',$clause)===1)c51tlNeed($cols[$name]['IS_NULLABLE']==='NO','CREATE_COLUMN_NULLABILITY_DIFFERS_'.$table.'_'.$name);
            if(preg_match('/\bCOLLATE\s+`?([A-Za-z0-9_]+)`?/i',$clause,$cm)===1)
                c51tlNeed($cols[$name]['COLLATION_NAME']===$cm[1],'CREATE_COLUMN_COLLATION_DIFFERS_'.$table.'_'.$name);
            if(preg_match('/\bPRIMARY\s+KEY\b/i',$clause)===1)
                c51tlNeed(isset($idx['PRIMARY'])&&count($idx['PRIMARY'])===1
                    &&$idx['PRIMARY'][0]['COLUMN_NAME']===$name
                    &&(int)$idx['PRIMARY'][0]['NON_UNIQUE']===0,
                    'CREATE_INLINE_PK_DIFFERS_'.$table.'_'.$name);
            continue;
        }
        if(preg_match('/^(?:CONSTRAINT\s+`?([A-Za-z_][A-Za-z0-9_]*)`?\s+)?FOREIGN\s+KEY\s*\(/i',$clause,$m)===1){
            $name=$m[1]??'';c51tlNeed($name!==''&&isset($fks[$name]),'CREATE_FK_ABSENT_'.$table.'_'.$name);
            if(preg_match('/\bREFERENCES\s+`?([A-Za-z_][A-Za-z0-9_]*)`?\s*\(/i',$clause,$ref)===1){
                foreach($fks[$name] as $fk)
                    c51tlNeed($fk['REFERENCED_TABLE_NAME']===$ref[1],
                        'CREATE_FK_PARENT_DIFFERS_'.$table.'_'.$name);
            }
            continue;
        }
        if(preg_match('/^CONSTRAINT\s+`?([A-Za-z_][A-Za-z0-9_]*)`?\s+CHECK\s*\(/i',$clause,$m)===1){
            c51tlNeed(($checks[$m[1]]['CONSTRAINT_TYPE']??null)==='CHECK'
                &&($checks[$m[1]]['ENFORCED']??null)==='YES','CREATE_CHECK_ABSENT_'.$table.'_'.$m[1]);continue;
        }
        if(preg_match('/^PRIMARY\s+KEY\s*\(/i',$clause)===1){
            c51tlNeed(isset($idx['PRIMARY']),'CREATE_PK_ABSENT_'.$table);
            c51tlVerifyClause($db,$table,'ADD PRIMARY KEY ('.substr($clause,strpos($clause,'(')+1),
                ['type'=>'INDEX','name'=>'PRIMARY'],$cols,$idx,$checks,$fks);
            continue;
        }
        if(preg_match('/^(UNIQUE\s+)?(?:KEY|INDEX)\s+`?([A-Za-z_][A-Za-z0-9_]*)`?\s*\(/i',$clause,$m)===1){
            c51tlNeed(isset($idx[$m[2]]),'CREATE_INDEX_ABSENT_'.$table.'_'.$m[2]);
            c51tlVerifyClause($db,$table,'ADD '.$clause,
                ['type'=>'INDEX','name'=>$m[2]],$cols,$idx,$checks,$fks);
            continue;
        }
        // Inline constraints are already checked through their parent columns.
    }
    return ['status'=>'EXISTS_SUBSET_VERIFIED','sql'=>null];
}
function c51tlCreateColumns(string $sql,string $table):array {
    $start=strpos($sql,'(',stripos($sql,'TABLE'));
    c51tlNeed(is_int($start),'CREATE_OPEN_PAREN_ABSENT');
    $len=strlen($sql);$depth=0;$end=null;$quote='N';
    for($i=$start;$i<$len;$i++){
        $c=$sql[$i];$n=$i+1<$len?$sql[$i+1]:'';
        if($quote!=='N'){
            if($c==='\\'&&$quote!=='B'&&$n!==''){$i++;continue;}
            if(($quote==='S'&&$c==="'")||($quote==='D'&&$c==='"')||($quote==='B'&&$c==='`')){
                if($n===$c){$i++;continue;}$quote='N';}
            continue;
        }
        if($c==="'"){$quote='S';continue;}if($c==='"'){$quote='D';continue;}if($c==='`'){$quote='B';continue;}
        if($c==='(')$depth++;
        if($c===')'&&--$depth===0){$end=$i;break;}
    }
    c51tlNeed(is_int($end)&&$end>$start,'CREATE_BODY_UNBALANCED');
    return c51tlComma(substr($sql,$start+1,$end-$start-1));
}
function c51tlCheckAction(PDO $db,array $row):array {
    c51tlNeed(in_array($row['operation'],['CREATE_TABLE','ALTER_TABLE'],true),'UNSUPPORTED_ACTION_KIND');
    c51tlNeed(hash_equals($row['sql_sha256'],hash('sha256',$row['sql'])),'MANIFEST_SQL_SHA_CHANGED');
    if(($row['effect']??null)!=='PREPARED_SAFE_SCHEMA_ACTION')
        return ['status'=>'DEFERRED_COMPLEX_OR_UNSAFE_DDL','effect'=>$row['effect']];
    if($row['operation']==='CREATE_TABLE')return c51tlCreatePlan($db,$row);
    if(c51tlTable($db,$row['table'])===null)
        return ['status'=>'DEFERRED_MISSING_ALTER_TABLE'];
    return c51tlAlterPlan($db,$row);
}
/** Closed two-source exception to correct incompatible canonical FK collations.
 * The referenced invoice UUID is never changed; child UUID becomes exactly
 * the charset+collation of the physical, uniquely indexed parent.
 * This is a *noncanonical* triggerless-schema adaptation, not a ledger migration.
 */
function c51tlInvoiceFkCompatibilitySql(array $row):?string {
    if (($row['source']??null)!==C51TL_FK_FIX_SOURCE) return null;
    $table=$row['table']??null;
    $sha=$table==='web_invoice_relation_outbox'?C51TL_FK_FIX_ACTION44_SHA:
        ($table==='web_invoice_relation_projection_event'?C51TL_FK_FIX_ACTION45_SHA:null);
    c51tlNeed($sha!==null&&($row['operation']??null)==='CREATE_TABLE'
        &&($row['effect']??null)==='PREPARED_SAFE_SCHEMA_ACTION'
        &&($row['source_sha256']??null)===C51TL_FK_FIX_SOURCE_SHA
        &&($row['sql_sha256']??null)===$sha
        &&hash('sha256',(string)($row['sql']??''))===$sha,
        'FK_FIX_SOURCE_OUTSIDE_CLOSED_TWO_TABLE_SCOPE');
    $original="UUID_FACTURA CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,";
    $replace="UUID_FACTURA CHAR(36) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,";
    $sql=$row['sql'];
    c51tlNeed(substr_count($sql,$original)===1 && substr_count($sql,'REFERENCES factura(UUID_FACTURA)')===1,
        'FK_FIX_IMMUTABLE_UUID_OR_PARENT_CHANGED');
    $result=str_replace($original,$replace,$sql);
    c51tlSingleStatement($result);
    c51tlNeed($result!==$sql,'FK_FIX_SQL_DIFFERS');
    return $result;
}
function c51tlEffectiveAction(PDO $db,array $row):array {
    $derived=c51tlInvoiceFkCompatibilitySql($row);
    if($derived===null)return $row;
    $table=(string)$row['table'];
    $parent=c51tlTable($db,'factura');
    c51tlNeed(($parent['ENGINE']??null)==='InnoDB'
        &&($parent['TABLE_TYPE']??null)==='BASE TABLE',
        'FK_FIX_FACTURA_PARENT_NOT_INNODB');
    $cols=c51tlDb($db,'SELECT COLUMN_TYPE,CHARACTER_SET_NAME,COLLATION_NAME,IS_NULLABLE
        FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE()
          AND TABLE_NAME=? AND COLUMN_NAME=?',['factura','UUID_FACTURA']);
    c51tlNeed($cols===[['COLUMN_TYPE'=>'char(36)',
        'CHARACTER_SET_NAME'=>'utf8mb4','COLLATION_NAME'=>'utf8mb4_unicode_ci',
        'IS_NULLABLE'=>'NO']], 'FK_FIX_FACTURA_UUID_PARENT_DEFINITION_CHANGED');
    $indexes=c51tlIndexes($db,'factura');$unique=false;
    foreach($indexes as $parts) {
        if(count($parts)===1 && ($parts[0]['COLUMN_NAME']??null)==='UUID_FACTURA'
           &&(int)($parts[0]['NON_UNIQUE']??1)===0
           &&($parts[0]['SUB_PART']??null)===null) $unique=true;
    }
    c51tlNeed($unique,'FK_FIX_FACTURA_UUID_UNIQUE_KEY_ABSENT');
    c51tlNeed($table==='web_invoice_relation_outbox'
        ||$table==='web_invoice_relation_projection_event',
        'FK_FIX_TARGET_OUTSIDE_TWO_TABLES');
    $row['sql']=$derived;
    $row['sql_sha256']=hash('sha256',$derived);
    $row['_fk_compatibility_deviation']='ASCII_BIN_CHILD_TO_UTF8MB4_UNICODE_CI_TO_MATCH_FACTURA_PARENT';
    return $row;
}

/** Previous failed run is an exact, independently matched 0-DDL failure.
 * It is NOT general retry permission. Both original immutable reports and the
 * one-shot marker remain in place; a second separate marker closes the retry.
 */
function c51tlPreviousProtectedReport(string $file):array {
    c51tlNeed(is_file($file)&&!is_link($file)&&filesize($file)>50&&filesize($file)<200*1024,
        'RESUME_PRIOR_REPORT_MISSING');
    $raw=file_get_contents($file);
    $prefix='<?php http_response_code(404); exit; ?>';
    c51tlNeed(is_string($raw)&&str_starts_with($raw,$prefix),'RESUME_PRIOR_REPORT_NOT_PROTECTED');
    $value=json_decode(substr($raw,strlen($prefix)),true,512,JSON_THROW_ON_ERROR);
    c51tlNeed(is_array($value),'RESUME_PRIOR_REPORT_INVALID');
    return $value;
}
function c51tlQualifyResume004(string $marker,string $checkpoint,string $reportFile,string $resumeMarker,string $resumeReportFile):void {
    c51tlNeed(is_file($marker)&&!is_link($marker),'RESUME_INITIAL_MARKER_REQUIRED');
    c51tlNeed(!file_exists($resumeMarker)&&!is_link($resumeMarker)
        &&!file_exists($resumeReportFile),'RESUME_ALREADY_ATTEMPTED');
    $markerRaw=file_get_contents($marker);
    c51tlNeed(is_string($markerRaw)
        &&preg_match('/^C51_TRIGGERLESS_ATTEMPT_STARTED 2026-11-07T[0-9:]+\\+00:00\\n$/D',$markerRaw)===1,
        'RESUME_INITIAL_MARKER_DIFFERENT');
    $prior=c51tlPreviousProtectedReport($reportFile);
    $check=c51tlPreviousProtectedReport($checkpoint);
    c51tlNeed($prior===$check,'RESUME_REPORT_AND_CHECKPOINT_DIFFER');
    c51tlNeed(($prior['format']??null)===C51TL_FORMAT
        &&($prior['mode']??null)==='APPLY'
        &&($prior['status']??null)==='BLOCKED_REVIEW_REQUIRED'
        &&($prior['target_schema']??null)===C51TL_SCHEMA
        &&($prior['server_uuid']??null)===C51TL_SERVER_UUID
        &&($prior['canonical_ledger_before']??null)===59
        &&($prior['canonical_ledger_after']??null)===59
        &&($prior['schema_actions_executed']??null)===0
        &&($prior['schema_actions_existing_verified']??null)===3
        &&($prior['schema_actions_deferred']??null)===0
        &&($prior['trigger_ddl_executed']??null)===0
        &&($prior['business_dml_executed']??null)===0
        &&($prior['declared_149_canonical_complete']??null)===false
        &&count($prior['items']??[])===3
        &&count($prior['action_errors']??[])===1
        &&count($prior['errors']??[])===1,
        'RESUME_ONLY_ZERO_DDL_ON_FIRST_ATTEMPT');
    foreach($prior['items'] as $i=>$item) {
        c51tlNeed(($item['status']??null)==='EXISTS_VERIFIED'
            &&str_starts_with((string)($item['action']??''),sprintf('%03d ',$i+1)),
            'RESUME_FIRST_THREE_EXISTING_ONLY');
    }
    $e=$prior['action_errors'][0];
    c51tlNeed(($e['action']??null)===
        '004 2026_10_04_000033_serialize_usoc_validation_by_inscription.sql / usoc_validation_decision'
        &&($e['mysql_errno']??null)===1064
        &&($e['sqlstate']??null)==='42000'
        &&($e['message_hash']??null)==='ea6b1fd7861c05dd9104'
        &&($e['exception']??null)==='PDOException'
        &&($prior['errors'][0]['fingerprint']??null)==='ea6b1fd7861c05dd9104',
        'RESUME_REQUIRES_EXACT_ACTION004_1064_FINGERPRINT');
}

/** A transcript-preserving digest: only CRLF versus LF may vary.
 * The expected SHA is computed on exact LF-normalized previously supplied bytes.
 * Reject a lone CR, whitespace mutation, property mutation or missing file.
 */
function c51tlStrictLfReportSha(string $file):string {
    c51tlNeed(is_file($file) && !is_link($file)
        && filesize($file)>50 && filesize($file)<200*1024,
        'RESUME044_PROTECTED_REPORT_UNAVAILABLE');
    $raw=file_get_contents($file);
    c51tlNeed(is_string($raw), 'RESUME044_PROTECTED_REPORT_UNREADABLE');
    $normalized=str_replace("\r\n", "\n", $raw);
    c51tlNeed(!str_contains($normalized,"\r"), 'RESUME044_UNEXPECTED_REPORT_LINE_ENDINGS');
    return hash('sha256',$normalized);
}

/** Resume 044 exclusively after the exact 004 rescue and FK failure.
 * The failed first 044 attempt is an exact pre-database hash guard abort.
 * No previous result, checkpoint or one-shot marker may be removed/replaced.
 */
function c51tlQualifyResume044(string $resume004Marker,string $oldCheckpoint,
    string $oldResumeReport,string $first044FailedReport,string $first044Marker,
    string $newMarker,string $newReport,string $newCheckpoint,
    array $actions):void {
    c51tlNeed(is_file($resume004Marker)&&!is_link($resume004Marker)
        &&(string)file_get_contents($resume004Marker)===
            "C51_TRIGGERLESS_EXACT_004_RESUME_STARTED 2026-11-07T04:45:01+00:00\n",
        'RESUME044_PREVIOUS_MARKER_CHANGED');
    c51tlNeed(!file_exists($newMarker)&&!is_link($newMarker)
        &&!file_exists($newReport)&&!is_link($newReport)
        &&!file_exists($newCheckpoint)&&!is_link($newCheckpoint),
        'RESUME044_V2_ALREADY_ATTEMPTED');
    // The earlier 044 preflight rejection did not create a marker or issue SQL.
    // Preserve its protected report and reject any evidence of a real first attempt.
    c51tlNeed(!file_exists($first044Marker)&&!is_link($first044Marker),
        'RESUME044_FIRST_ATTEMPT_MARKER_MUST_BE_ABSENT');
    c51tlNeed(c51tlStrictLfReportSha($first044FailedReport)===
        'f6b404527506940e161cedf3e6a7dc87124c7f308f8a382f973dd9a53642b4db',
        'RESUME044_FIRST_PREDB_REPORT_CHANGED');
    $rejected=c51tlPreviousProtectedReport($first044FailedReport);
    c51tlNeed(($rejected['format']??null)===C51TL_FORMAT
        &&($rejected['mode']??null)==='APPLY'
        &&($rejected['status']??null)==='BLOCKED_REVIEW_REQUIRED'
        &&($rejected['target_schema']??null)===C51TL_SCHEMA
        &&($rejected['server_uuid']??null)===C51TL_SERVER_UUID
        &&array_key_exists('canonical_ledger_before',$rejected)
        &&$rejected['canonical_ledger_before']===null
        &&array_key_exists('canonical_ledger_after',$rejected)
        &&$rejected['canonical_ledger_after']===null
        &&($rejected['schema_actions_executed']??null)===0
        &&($rejected['schema_actions_existing_verified']??null)===0
        &&($rejected['schema_actions_deferred']??null)===0
        &&($rejected['trigger_ddl_executed']??null)===0
        &&($rejected['business_dml_executed']??null)===0
        &&($rejected['previous_successful_schema_actions']??null)===29
        &&($rejected['items']??null)===[]
        &&($rejected['action_errors']??null)===[]
        &&count($rejected['errors']??[])===1
        &&($rejected['errors'][0]['code']??null)==='C51_TRIGGERLESS_RESUME044_PREVIOUS_REPORT_AND_CHECKPOINT_SHA_MISMATCH'
        &&($rejected['errors'][0]['fingerprint']??null)==='ac9e77dcfb3f8125e47f'
        &&($rejected['errors'][0]['exception']??null)==='RuntimeException',
        'RESUME044_FIRST_REJECTION_NOT_PROVEN_PREDATABASE');
    // The reports uploaded from Windows are CRLF; the server writes LF.
    // Exact normalized SHA retains every significant byte of evidence.
    c51tlNeed(c51tlStrictLfReportSha($oldCheckpoint)===
           'cdbba6507949ccd3955263a42db952c64316ac82a88244c712887fe3cee82385'
        &&c51tlStrictLfReportSha($oldResumeReport)===
           'cdbba6507949ccd3955263a42db952c64316ac82a88244c712887fe3cee82385',
        'RESUME044_PREVIOUS_REPORT_AND_CHECKPOINT_CONTENT_MISMATCH');
    $p=c51tlPreviousProtectedReport($oldResumeReport);
    $checkpoint=c51tlPreviousProtectedReport($oldCheckpoint);
    c51tlNeed($p===$checkpoint,'RESUME044_REPORT_AND_CHECKPOINT_CONTENT_DIFFER');
    c51tlNeed(($p['format']??null)===C51TL_FORMAT
        &&($p['mode']??null)==='APPLY'
        &&($p['status']??null)==='BLOCKED_REVIEW_REQUIRED'
        &&($p['target_schema']??null)===C51TL_SCHEMA
        &&($p['server_uuid']??null)===C51TL_SERVER_UUID
        &&($p['canonical_ledger_before']??null)===59
        &&($p['canonical_ledger_after']??null)===59
        &&($p['schema_actions_executed']??null)===29
        &&($p['schema_actions_existing_verified']??null)===9
        &&($p['schema_actions_deferred']??null)===5
        &&($p['trigger_ddl_executed']??null)===0
        &&($p['business_dml_executed']??null)===0
        &&($p['resumed_from_exact_action004_errno1064']??null)===true
        &&($p['declared_149_canonical_complete']??null)===false
        &&count($p['items']??[])===43
        &&count($p['action_errors']??[])===1
        &&count($p['errors']??[])===1,
        'RESUME044_PREVIOUS_RUN_NOT_EXACT_29_DDL_STATE');
    $error=$p['action_errors'][0];
    c51tlNeed(($error['action']??null)===
        '044 2026_10_14_000001_add_web_invoice_relation_outbox.sql / web_invoice_relation_outbox'
        &&($error['mysql_errno']??null)===3780
        &&($error['sqlstate']??null)==='HY000'
        &&($error['exception']??null)==='PDOException'
        &&($error['message_hash']??null)==='2d3185721a237472343d'
        &&($p['errors'][0]['fingerprint']??null)==='2d3185721a237472343d',
        'RESUME044_REQUIRES_EXACT_FK_INCOMPATIBILITY');
    foreach($p['items'] as $i=>$item){
        $expected=sprintf('%03d',$i+1).' '.$actions[$i]['source'].' / '.$actions[$i]['table'];
        c51tlNeed(($item['action']??null)===$expected
            &&in_array($item['status']??null,[
                'APPLIED_AND_STRUCTURE_CHECKED','EXISTS_VERIFIED',
                'EXISTS_SUBSET_VERIFIED','DEFERRED_COMPLEX_OR_UNSAFE_DDL'],true),
            'RESUME044_PREVIOUS_ACTION_SEQUENCE_DIFFERS');
    }
}

function c51tlReport(string $file,array $data):void {
    $payload="<?php http_response_code(404); exit; ?>\n".
        json_encode($data,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR)."\n";
    $h=@fopen($file,'x');if(!$h)return;try{fwrite($h,$payload);fflush($h);}finally{fclose($h);}
}
/** Crash recovery evidence. Atomic rename in the same private script folder. */
function c51tlCheckpoint(string $path,array $report):void {
    $body="<?php http_response_code(404); exit; ?>\n".
        json_encode($report,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR)."\n";
    $tmp=$path.'.tmp';
    $handle=@fopen($tmp,'x');
    c51tlNeed($handle!==false,'CHECKPOINT_CANNOT_BE_CREATED');
    try{c51tlNeed(fwrite($handle,$body)===strlen($body)&&fflush($handle),'CHECKPOINT_WRITE_FAILED');}
    finally{fclose($handle);}
    c51tlNeed(rename($tmp,$path),'CHECKPOINT_RENAME_FAILED');
}

// -- Running self-tests cannot open MySQL or write application files. --
if(in_array('--self-test',$argv,true)) {
    foreach(["ADD COLUMN A VARCHAR(20) NULL","ADD UNIQUE KEY uq_x (A)","ADD CONSTRAINT chk_x CHECK (A IS NOT NULL)","ADD CONSTRAINT fk_x FOREIGN KEY (A) REFERENCES t(A)"] as $clause)
        c51tlNeed(c51tlAddSpec($clause)['type']!=='UNSUPPORTED','SELF_TEST_ALTER_PARSER');
    c51tlNeed(count(c51tlComma("ADD COLUMN x DECIMAL(12,2), ADD UNIQUE KEY uq_x (x)"))===2,'SELF_TEST_COMMA');
    c51tlSingleStatement("CREATE TABLE t (id INT PRIMARY KEY);");
    foreach(["CREATE TRIGGER t BEFORE INSERT ON x FOR EACH ROW SET @a=1;","DROP TRIGGER IF EXISTS t;"] as $bad){
        try {c51tlSingleStatement($bad);throw new RuntimeException('UNSAFE_ALLOWED');}
        catch(RuntimeException $e){c51tlNeed($e->getMessage()==='C51_TRIGGERLESS_TRIGGER_DDL_FORBIDDEN','SELF_TEST_TRIGGER_GUARD');}
    }
    $manifestPath=__DIR__.'/c51-triggerless-actions-manifest.json';
    c51tlHash($manifestPath,C51TL_MANIFEST_SHA);
    $manifest=c51tlJson($manifestPath);
    $counts=['CREATE_TABLE'=>0,'ALTER_TABLE'=>0];
    foreach($manifest['actions'] as $row){
        c51tlNeed(isset($counts[$row['operation']]),'SELF_TEST_UNKNOWN_DDL_TYPE');
        c51tlNeed(hash('sha256',$row['sql'])===$row['sql_sha256'],'SELF_TEST_DDL_HASH_CHANGED');
        c51tlSingleStatement($row['sql']);
        if($row['operation']==='CREATE_TABLE'){
            $body=c51tlCreateColumns($row['sql'],$row['table']);
            c51tlNeed($body!==[],'SELF_TEST_EMPTY_CREATE_BODY');
        }elseif($row['effect']==='PREPARED_SAFE_SCHEMA_ACTION'){
            $pattern='/^ALTER\s+TABLE\s+`?'.preg_quote($row['table'],'/').'`?\s+([\s\S]*);$/iD';
            c51tlNeed(preg_match($pattern,$row['sql'],$am)===1,'SELF_TEST_ALTER_MATCH');
            foreach(c51tlComma($am[1]) as $clause)
                c51tlNeed(c51tlAddSpec($clause)['type']!=='UNSUPPORTED','SELF_TEST_SAFE_ALTER_UNSUPPORTED_'.$row['source']);
        }
        $counts[$row['operation']]++;
    }
    c51tlNeed($counts===['CREATE_TABLE'=>81,'ALTER_TABLE'=>29],'SELF_TEST_MANIFEST_ACTION_COUNT');
    // The original 1064 bug came from a literal backslash-n outside SQL quotes.
    // This guard must run even on SQL constructed at runtime.
    c51tlSingleStatement("ALTER TABLE `usoc_validation_decision`\n    ADD COLUMN `ACTIVE_ID_INSC` BIGINT;");
    try {c51tlSingleStatement("ALTER TABLE `usoc_validation_decision`".chr(92)."n    ADD COLUMN `ACTIVE_ID_INSC` BIGINT;");throw new RuntimeException("LITERAL_BACKSLASH_N_ALLOWED");}
    catch(RuntimeException $e){c51tlNeed($e->getMessage()==='C51_TRIGGERLESS_UNQUOTED_BACKSLASH_FORBIDDEN','SELF_TEST_RUNTIME_NEWLINE_GUARD');}
    foreach ([43,44] as $idx) {
        $adapted=c51tlInvoiceFkCompatibilitySql($manifest['actions'][$idx]);
        c51tlNeed(is_string($adapted)&&
           str_contains($adapted,'UUID_FACTURA CHAR(36) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,')
           &&!str_contains($adapted,'UUID_FACTURA CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,'),
           'SELF_TEST_FK_UUID_COMPATIBILITY');
    }
    c51tlNeed(c51tlInvoiceFkCompatibilitySql($manifest['actions'][45])===null,
        'SELF_TEST_ONLY_TWO_FK_ADAPTATIONS');
    echo "PASS triggerless SQL scan: 81 CREATE and 29 ALTER, FK44/45 compatibility, no MySQL\n";exit(0);
}

$scriptDir=__DIR__;
$private=dirname($scriptDir); // installed at htdocs/scripts/c51-triggerless
$siteRoot=dirname($private); // htdocs
$stage=$siteRoot.'/c51-review-sif-exact-v10';
$manifestFile=$scriptDir.'/c51-triggerless-actions-manifest.json';
$reviewFile=$private.'/c51-unified-reviewed-prefix90.json';
$controlFile=$scriptDir.'/c51-triggerless-APPLY.json';
$marker=$scriptDir.'/c51-triggerless-apply.executed';
$resumeMarker=$scriptDir.'/c51-triggerless-resume-004.executed';
$checkpoint=$scriptDir.'/c51-triggerless-checkpoint.php';
$firstReportFile=$scriptDir.'/c51-triggerless-apply-result.php';
$resumeReportFile=$scriptDir.'/c51-triggerless-resume-result.php';
$first044FailedReport=$scriptDir.'/c51-triggerless-resume-044-result.php';
$first044Marker=$scriptDir.'/c51-triggerless-resume-044.executed';
// This is a new, one-shot retry after PRE-DATABASE report-hash rejection.
// Do not remove the failed 044 report or any older execution marker.
$resumeMarker044=$scriptDir.'/c51-triggerless-resume-044-v2.executed';
$resumeReport044=$scriptDir.'/c51-triggerless-resume-044-v2-result.php';
$resumeCheckpoint044=$scriptDir.'/c51-triggerless-resume-044-v2-checkpoint.php';
$mode=is_file($controlFile)?'APPLY':'PLAN';
$resumeApproved=$mode==='APPLY'&&is_file($marker);
$resume044Approved=$mode==='APPLY'&&is_file($resumeMarker);
$currentCheckpoint=$resume044Approved?$resumeCheckpoint044:$checkpoint;
$reportFile=$mode==='PLAN'?$scriptDir.'/c51-triggerless-plan-result.php'
    :($resume044Approved?$resumeReport044:($resumeApproved?$resumeReportFile:$firstReportFile));
$report=['format'=>C51TL_FORMAT,'utc'=>gmdate('c'),'mode'=>$mode,'status'=>'START',
 'target_schema'=>C51TL_SCHEMA,'server_uuid'=>C51TL_SERVER_UUID,
 'canonical_ledger_before'=>null,'canonical_ledger_after'=>null,
 'declared_149_canonical_complete'=>false,'trigger_ddl_executed'=>0,'business_dml_executed'=>0,
 'schema_actions_executed'=>0,'schema_actions_existing_verified'=>0,
 'schema_actions_deferred'=>0,'plan_only'=>($mode==='PLAN'),
 'action_errors'=>[],'items'=>[],'errors'=>[],
 'fk_compatibility_deviations'=>[],
 'previous_successful_schema_actions'=>$resume044Approved?29:0];
$db=null;$lock=null;$startedThisAttempt=false;
try {
    if($mode==='APPLY'&&!$resume044Approved)
        throw new RuntimeException('C51_V3_ONLY_EXACT_RESUME044_ALLOWED');
    if($resume044Approved) {
        c51tlNeed(is_file($marker)&&!is_link($marker),'RESUME044_FIRST_ATTEMPT_MARKER_ABSENT');
        // Manifest hashes are independently checked below; this handler
        // deliberately verifies action sequence after its immutable load.
    } elseif($resumeApproved) c51tlQualifyResume004($marker,$checkpoint,$firstReportFile,
        $resumeMarker,$resumeReportFile);
    c51tlHash($manifestFile,C51TL_MANIFEST_SHA);
    c51tlHash($reviewFile,C51TL_REVIEW_SHA);
    $manifest=c51tlJson($manifestFile);$review=c51tlJson($reviewFile);
    c51tlNeed(($manifest['format']??null)==='PRISMA_C51_TRIGGERLESS_DECLARATIVE_DDL_V1'
        &&($manifest['canonical_ledger_rows_observed']??null)===59
        &&($manifest['source_audit']['non_trigger_sources']??null)===77
        &&($manifest['source_audit']['trigger_sources_blocked']??null)===12
        &&count($manifest['actions']??[])===110,'MANIFEST_SCOPE_CHANGED');
    if($resume044Approved)c51tlQualifyResume044($resumeMarker,$checkpoint,$resumeReportFile,
        $first044FailedReport,$first044Marker,
        $resumeMarker044,$resumeReport044,$resumeCheckpoint044,$manifest['actions']);
    c51tlNeed(($review['format']??null)==='PRISMA_CANONICAL_SIF_STRUCTURE_PREFIX_REVIEW_V1'
        &&($review['review_binding']['target']??null)===[
            'schema'=>C51TL_SCHEMA,'server_uuid'=>C51TL_SERVER_UUID]
        &&($review['remaining_selected_count']??null)===89
        &&($review['remaining_unselected_count']??null)===1,
        'HISTORICAL_SOURCE_REVIEW_CHANGED');
    $canonical=$review['review_binding']['canonical_files_sha256'];
    foreach($manifest['actions'] as $row){
        c51tlNeed(($canonical[$row['source']]??null)===$row['source_sha256']
            &&hash_equals((string)$row['sql_sha256'],hash('sha256',$row['sql'])),
            'ACTION_NOT_AUTHORIZED_BY_CANONICAL_SOURCE_SHA');
        c51tlNeed(preg_match('/\b(?:CREATE|DROP|ALTER)\s+TRIGGER\b/i',c51tlUnquoted($row['sql']))!==1,
            'MANIFEST_INCLUDES_TRIGGER');
    }
    c51tlNeed(is_dir($stage)&&!is_link($stage),'C51_STAGING_V10_MISSING');
    foreach($manifest['actions'] as $row){
        $source=$stage.'/sif/database/migrations/'.$row['source'];
        c51tlHash($source,$row['source_sha256']);
    }
    if($mode==='APPLY') {
        c51tlNeed($resumeApproved || (!file_exists($marker)&&!is_link($marker)),
            'ALREADY_ATTEMPTED_NEVER_BLIND_RETRY');
        $approval=c51tlJson($controlFile);
        c51tlNeed($approval===[
            'format'=>'PRISMA_C51_TRIGGERLESS_SCHEMA_OPERATOR_APPROVAL_V1',
            'scope'=>'SIF_DEV_DECLARATIVE_DDL_ONLY_NO_TRIGGERS_NO_CANONICAL_LEDGER',
            'manifest_sha256'=>C51TL_MANIFEST_SHA,
            'review_sha256'=>C51TL_REVIEW_SHA,
            'status'=>'APPROVED',
            'confirmation'=>C51TL_CONFIRM,
            'backup_current_operator_attested'=>true,
            'writers_stopped_operator_attested'=>true,
            'accept_partial_ddl_if_interrupted'=>true
        ],'EXACT_TRIGGERLESS_APPROVAL_REQUIRED');
    }
    $configPath=$siteRoot.'/config/sif.php';
    c51tlNeed(is_file($configPath)&&!is_link($configPath),'DEV_PRIVATE_CONFIG_MISSING');
    require $stage.'/sif/src/autoload.php';
    $config=require $configPath;
    c51tlNeed(is_array($config)&&($config['env']??null)==='development'
        &&preg_match('/(?:^|;)\s*dbname\s*=\s*sif_dev(?:;|$)/iD',(string)($config['db']['dsn']??''))===1,
        'NONPRODUCTION_TARGET_REQUIRED');
    $db=\Prisma\Sif\Database\ConnectionFactory::make($config);
    $identity=c51tlDb($db,'SELECT DATABASE() AS DB,@@server_uuid AS UUID,VERSION() AS VERSION,@@foreign_key_checks AS FK,@@unique_checks AS UQ');
    c51tlNeed(count($identity)===1 &&($identity[0]['DB']??null)===C51TL_SCHEMA
        &&strtolower((string)($identity[0]['UUID']??''))===C51TL_SERVER_UUID
        &&($identity[0]['VERSION']??null)==='8.0.40' &&(int)$identity[0]['FK']===1
        &&(int)$identity[0]['UQ']===1,'MYSQL_TARGET_OR_CONSTRAINT_SWITCHES_INVALID');
    $applied=c51tlDb($db,'SELECT MIGRATION_FILE,SHA256 FROM sif_schema_migration ORDER BY MIGRATION_FILE');
    c51tlNeed(count($applied)===59,'CANONICAL_LEDGER_NOT_59');
    foreach($applied as $row){
        c51tlNeed(($canonical[$row['MIGRATION_FILE']]??null)===$row['SHA256'],'CANONICAL_LEDGER_SHA_CHANGED');
    }
    $report['canonical_ledger_before']=59;
    // Native UC010 governance remains trigger-dependent. Never make even its
    // declarative structural changes over live version/activation histories.
    if($mode==='APPLY') {
        foreach(['sif_version','sif_version_activation','sif_declaration','usoc_lifecycle_execution'] as $table){
            c51tlNeed(c51tlCount($db,'SELECT COUNT(*) FROM `'.c51tlIdentifier($table).'`')===0,
                'NONEMPTY_GOVERNANCE_HISTORY_BLOCKS_DECLARATIVE_PROFILE');
        }
        $singleton=c51tlDb($db,'SELECT ID,ACTIVE_UUID_VERSION,LOCK_VERSION FROM sif_version_state');
        c51tlNeed(count($singleton)===1 &&(int)$singleton[0]['ID']===1
            &&$singleton[0]['ACTIVE_UUID_VERSION']===null &&(int)$singleton[0]['LOCK_VERSION']===0,
            'UC010_SINGLETON_STATE_NOT_INITIAL');
    }
    $db->exec("SET SESSION sql_mode='STRICT_ALL_TABLES,NO_ENGINE_SUBSTITUTION'");
    $db->exec("SET SESSION time_zone='+00:00'");
    if($mode==='APPLY'){
        // Preflight all existing physical objects before any irreversible DDL.
        // Missing tables/ADDs may be satisfied by earlier ordered statements;
        // incompatible existing definitions must abort BEFORE the run marker.
        foreach($manifest['actions'] as $j=>$originalAction) {
            $action=c51tlEffectiveAction($db,$originalAction);
            $priorState=c51tlCheckAction($db,$action);
            if(in_array($priorState['status']??null,['CREATE_PENDING','ADD_PENDING'],true)) {
                c51tlSingleStatement((string)$priorState['sql']);
            }
            if($resumeApproved && !$resume044Approved && $j===3) {
                // A syntax error at the first pending ALTER cannot have
                // installed the column or index. Reject any unexplained drift.
                c51tlNeed(($action['source']??null)==='2026_10_04_000033_serialize_usoc_validation_by_inscription.sql'
                    &&($action['table']??null)==='usoc_validation_decision'
                    &&($priorState['status']??null)==='ADD_PENDING'
                    &&count($priorState['adding']??[])===2,
                    'RESUME_004_PHYSICAL_STATE_CHANGED');
            }
        }
        if($resume044Approved){
            c51tlNeed(c51tlTable($db,'web_invoice_relation_outbox')===null
                &&c51tlTable($db,'web_invoice_relation_projection_event')===null,
                'RESUME044_FK_FAILURE_CANNOT_HAVE_CREATED_THE_TWO_TABLES');
            foreach(array_slice($manifest['actions'],0,43) as $done){
                $known=c51tlCheckAction($db,$done);
                c51tlNeed(in_array($known['status']??null,
                    ['EXISTS_VERIFIED','EXISTS_SUBSET_VERIFIED','DEFERRED_COMPLEX_OR_UNSAFE_DDL'],true),
                    'RESUME044_PREVIOUS_STRUCTURE_NO_LONGER_QUALIFIED');
            }
            c51tlNeed(($manifest['actions'][43]['source']??null)===C51TL_FK_FIX_SOURCE
                &&($manifest['actions'][43]['table']??null)==='web_invoice_relation_outbox'
                &&($manifest['actions'][44]['table']??null)==='web_invoice_relation_projection_event',
                'RESUME044_ACTION44_AND_45_POSITION_CHANGED');
        }
        if($resumeApproved && !$resume044Approved) {
            $duplicates=c51tlCount($db,"SELECT COUNT(*) FROM (
                SELECT ID_INSC FROM usoc_validation_decision
                WHERE STATE='REQUESTED' GROUP BY ID_INSC HAVING COUNT(*)>1
            ) AS duplicated_active_inscriptions");
            c51tlNeed($duplicates===0,'RESUME_004_DUPLICATE_INSCRIPTION_KEYS');
        }
        $lock='sif:schema-migrate:'.substr(hash('sha256',C51TL_SCHEMA),0,32);
        c51tlNeed(c51tlCount($db,'SELECT GET_LOCK(?,0) AS locked',[$lock])===1,'EXISTING_MIGRATION_LOCK_HELD');
        // A failed run still leaves the original marker and report. Resume is
        // one precisely whitelisted attempt with a distinct one-shot marker.
        $newMarker=$resume044Approved?$resumeMarker044:($resumeApproved?$resumeMarker:$marker);
        $h=@fopen($newMarker,'x');c51tlNeed($h!==false,'CANNOT_WRITE_ONE_SHOT_MARKER');
        $startedThisAttempt=true;
        try {fwrite($h,($resume044Approved?'C51_TRIGGERLESS_EXACT_044_V2_RESUME_STARTED ':($resumeApproved?'C51_TRIGGERLESS_EXACT_004_RESUME_STARTED ':'C51_TRIGGERLESS_ATTEMPT_STARTED ')).gmdate('c')."\n");fflush($h);}finally{fclose($h);}
        if(!$resumeApproved)c51tlNeed(!file_exists($checkpoint)&&!is_link($checkpoint),'CHECKPOINT_FILE_ALREADY_EXISTS');
        $report['resumed_from_exact_action004_errno1064']=$resumeApproved;
        $report['resumed_from_exact_action044_errno3780']=$resume044Approved;
        $report['prior_044_attempt_blocked_pre_db_on_crlf_lf_sha']=$resume044Approved;
        c51tlCheckpoint($currentCheckpoint,$report);
    }
    $report['status']='INSPECTING_ACTIONS';
    foreach($manifest['actions'] as $i=>$originalAction){
        $key=sprintf('%03d',$i+1).' '.$originalAction['source'].' / '.$originalAction['table'];
        $action=$originalAction;
        try {
            $action=c51tlEffectiveAction($db,$originalAction);
            if(isset($action['_fk_compatibility_deviation'])){
                $report['fk_compatibility_deviations'][]=[
                    'action'=>$key,'reason'=>$action['_fk_compatibility_deviation'],
                    'original_sql_sha256'=>$originalAction['sql_sha256'],
                    'derived_sql_sha256'=>$action['sql_sha256'],
                    'note'=>'CHILD_UUID_MATCHES_EXISTING_FACTURA_FK_NOT_ORIGINAL_CANONICAL_SOURCE'
                ];
            }
            $state=c51tlCheckAction($db,$action);
            $code=$state['status'];
            if(in_array($code,['DEFERRED_COMPLEX_OR_UNSAFE_DDL','DEFERRED_UNSUPPORTED_ALTER','DEFERRED_MISSING_ALTER_TABLE'],true)){
                $report['schema_actions_deferred']++;
                $report['items'][]=['action'=>$key,'status'=>$code,'reason'=>$state['effect']??$state['reason']??null];
                if($mode==='APPLY') c51tlCheckpoint($currentCheckpoint,$report);
                continue;
            }
            if(in_array($code,['EXISTS_VERIFIED','EXISTS_SUBSET_VERIFIED'],true)){
                $report['schema_actions_existing_verified']++;
                $report['items'][]=['action'=>$key,'status'=>$code];
                if($mode==='APPLY') c51tlCheckpoint($currentCheckpoint,$report);
                continue;
            }
            c51tlNeed(in_array($code,['CREATE_PENDING','ADD_PENDING'],true),'UNSUPPORTED_ACTION_STATE');
            if($mode==='PLAN'){
                $report['items'][]=['action'=>$key,'status'=>'WOULD_'.$code];
                continue;
            }
            $sql=$state['sql'];c51tlSingleStatement($sql);
            c51tlNeed($db->exec($sql)!==false,'SCHEMA_DDL_FAILED');
            $after=c51tlCheckAction($db,$action);
            c51tlNeed(in_array($after['status'],['EXISTS_VERIFIED','EXISTS_SUBSET_VERIFIED'],true),
                'AFTER_DDL_PHYSICAL_CONTRACT_UNVERIFIED');
            $report['schema_actions_executed']++;
            $report['items'][]=['action'=>$key,'status'=>'APPLIED_AND_STRUCTURE_CHECKED'];
            c51tlCheckpoint($currentCheckpoint,$report);
        } catch(Throwable $e){
            $evidence=['action'=>$key,
                'code'=>preg_match('/^[A-Z0-9_]{8,120}$/D',$e->getMessage())===1
                    ?$e->getMessage():'MYSQL_OR_PHYSICAL_REVIEW_REQUIRED',
                'message_hash'=>substr(hash('sha256',$e->getMessage()),0,20),
                'exception'=>get_class($e)];
            if($e instanceof PDOException) {
                $details=$e->errorInfo??[];
                $evidence['mysql_errno']=isset($details[1])?(int)$details[1]:null;
                $evidence['sqlstate']=isset($details[0])?(string)$details[0]:null;
            }
            $report['action_errors'][]=$evidence;
            throw $e;
        }
    }
    $report['canonical_ledger_after']=c51tlCount($db,'SELECT COUNT(*) FROM sif_schema_migration');
    c51tlNeed($report['canonical_ledger_after']===59,'CANONICAL_LEDGER_UNEXPECTEDLY_CHANGED');
    $report['status']=$mode==='APPLY'?'TRIGGERLESS_DECLARATIVE_SUBSET_APPLIED_WITH_DEFERRED_ACTIONS':'TRIGGERLESS_DECLARATIVE_SUBSET_PREVIEW_READY';
    $report['full_149_verified']=false;
    $report['schema_only_full_contract_verified']=false;
} catch(Throwable $e){
    $report['status']='BLOCKED_REVIEW_REQUIRED';
    $report['errors'][]=['code'=>preg_match('/^[A-Z0-9_]{8,120}$/D',$e->getMessage())===1?$e->getMessage():'C51_TRIGGERLESS_REVIEW_REQUIRED',
        'fingerprint'=>substr(hash('sha256',$e->getMessage()),0,20),'exception'=>get_class($e)];
    if($db instanceof PDO){
        try{$report['canonical_ledger_after']=c51tlCount($db,'SELECT COUNT(*) FROM sif_schema_migration');}
        catch(Throwable){}
    }
} finally {
    if($db instanceof PDO &&$lock!==null){
        try{c51tlDb($db,'SELECT RELEASE_LOCK(?) AS released',[$lock]);}catch(Throwable){}
    }
    // No raw SQL errors or personal fiscal data in the report.
    if($mode==='APPLY'&&$startedThisAttempt) {
        try {c51tlCheckpoint($currentCheckpoint,$report);} catch(Throwable){}
    }
    c51tlReport($reportFile,$report);
}
if(($report['status']??'')==='BLOCKED_REVIEW_REQUIRED') exit(2);
exit($mode==='APPLY'?0:1);
