<?php
declare(strict_types=1);
require_once __DIR__.'/initial-source.php';
/** Read-only comparison shared by PAY-DEV and the future, frozen PROD executor.
 * No adoption writes here. Only the gated engine may register a verified owner. */
final class MigrationInitialReconciliation
{
    const FORMAT='INITIAL_WEB_RECONCILIATION_V1';
    const PROJECTION_POLICY=[
        'academic_identity_projection_history'=>'NEW_AUDIT_HISTORY_NO_SYNTHETIC_EVENTS',
        'course_enrollment_attempt_journal'=>'NEW_RUNTIME_JOURNAL_NO_SYNTHETIC_ATTEMPTS',
        'course_enrollment_pricing_snapshot'=>'ORIGINAL_PROMOTION_TERMS_EXPLICIT_PROOF',
        'historical_course_change_evidence'=>'ORIGINAL_CHANGE_LINK_AND_ECONOMIC_PROOF',
        'intra_course_cancellation_2008'=>'NEW_OPERATION_NO_SYNTHETIC_CANCELLATION',
        'intra_course_change_2007'=>'NEW_OPERATION_NO_SYNTHETIC_CHANGE',
        'intra_course_change_request_2007'=>'NEW_REQUEST_NO_SYNTHETIC_REQUEST',
        'intra_cur010_edition_admission'=>'NEW_EDITION_ADMISSION_FENCE_NO_SYNTHETIC_LOCK',
        'intra_cur010_specialist_academic'=>'NEW_SPECIALIST_OPERATION_JOURNAL_NO_SYNTHETIC_EVENTS',
        'intra_student_edit_audit'=>'NEW_AUDIT_HISTORY_NO_SYNTHETIC_EVENTS',
        'uc020b_document_ready_notification'=>'NEW_NOTIFICATION_NO_SYNTHETIC_SEND',
        'uc020b_pending_enrollment_request'=>'ORIGINAL_PENDING_DOCUMENT_CASE_PROOF',
        'uc020b_web_projection_receipt'=>'NEW_RECEIPT_NO_SYNTHETIC_ACK',
        'uc091_group_quote_snapshot'=>'ORIGINAL_GROUP_QUOTE_AND_PAYER_PROOF',
        'uc107_enrollment_receipt'=>'NEW_RECEIPT_NO_SYNTHETIC_ACK',
        'usoc_affiliate_enrollment_price_snapshot'=>'ORIGINAL_USOC_AFFILIATION_AND_TERMS_PROOF',
        'web_sif_integration_outbox'=>'NEW_OUTBOX_NO_SYNTHETIC_SEND',
        'web_sif_resource_link'=>'REAL_PROD_SIF_RESOURCE_LINK_ONLY',
        'fact_rels'=>'ORIGINAL_FISCAL_FAMILY_AND_REAL_PROD_UUID_PROOF',
    ];
    const COUNTS=['TRACKED','ADOPTABLE','DIFFERENT','EXTRA_TARGET','OWNER_DRIFT','EXTRA_FIELDS_REVIEW','ENROLLMENT_REVIEW'];
    public static function check(bool $ok,string $why):void{MigrationInitialSource::check($ok,$why);}
    public static function id(string $s):string{self::check($s!==''&&!str_contains($s,"\0"),'RECONCILE_IDENTIFIER');return '`'.str_replace('`','``',$s).'`';}
    public static function read(PDO $d,string $sql,array $args=[]):array{
        self::check(preg_match('/^SELECT\s/i',$sql)===1,'RECONCILE_READ_ONLY');
        $q=$d->prepare($sql);$q->execute($args);$rows=$q->fetchAll(PDO::FETCH_ASSOC);$q->closeCursor();return $rows;
    }
    public static function columns(array $cols):string{return implode(',',array_map([self::class,'id'],$cols));}
    public static function key(array $r,array $spec):string{return MigrationInitialSource::hash(MigrationInitialSource::key($r,$spec['pk']));}
    /** Non-legacy real columns do not have a GESTIO value. Only a constant
     * schema default is safe on an unowned row; dynamic/non-default values
     * are a review, and generated columns cannot be provided by the import. */
    public static function extras(PDO $web,string $t,array $spec):array{
        static $cache=null;$cache??=new WeakMap();
        if(isset($cache[$web][$t]))return $cache[$web][$t];
        $out=[];foreach(self::read($web,'SELECT COLUMN_NAME,COLUMN_DEFAULT,IS_NULLABLE,EXTRA FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? ORDER BY ORDINAL_POSITION',[$t]) as $r){
            if(in_array($r['COLUMN_NAME'],$spec['cols'],true)||preg_match('/(?:VIRTUAL|STORED) GENERATED/i',(string)$r['EXTRA']))continue;
            $out[$r['COLUMN_NAME']]=['default'=>$r['COLUMN_DEFAULT'],'constant'=>!preg_match('/DEFAULT_GENERATED|auto_increment/i',(string)$r['EXTRA'])&&($r['COLUMN_DEFAULT']!==null||$r['IS_NULLABLE']==='YES')];
        }$seen=$cache[$web]??[];$seen[$t]=$out;$cache[$web]=$seen;return $out;
    }
    public static function defaultOnly(array $row,array $extras):bool{
        foreach($extras as $k=>$e){if(!array_key_exists($k,$row)||!$e['constant'])return false;
            $v=$row[$k];$expected=$e['default'];if($v===null||$expected===null){if($v!==$expected)return false;}
            elseif((string)$v!==(string)$expected)return false;
        }return true;
    }
    public static function classify(?string $src,string $target,?string $claim,bool $safeExtras,bool $allowAdopt):string{
        if($claim!==null&&$claim!==$target)return 'OWNER_DRIFT';
        if($src===null)return 'EXTRA_TARGET';
        if(!hash_equals($src,$target))return 'DIFFERENT';
        if($claim===null&&!$allowAdopt)return 'ENROLLMENT_REVIEW';
        // A preexisting tracker is not a license to import new DEV-only fields.
        if(!$safeExtras)return 'EXTRA_FIELDS_REVIEW';
        return $claim!==null?'TRACKED':'ADOPTABLE';
    }
    public static function counts():array{return array_fill_keys(self::COUNTS,0);}
    public static function filter(array $cols,array $keys):array{
        self::check($cols&&$keys&&count($keys)<=500,'RECONCILE_KEYS');
        $n=count($cols);$args=[];foreach($keys as $k){self::check(count($k)===$n,'RECONCILE_KEYS');array_push($args,...$k);}
        $left=self::columns($cols);$atom=implode(',',array_fill(0,$n,'?'));
        if($n>1){$left='('.$left.')';$atom='('.$atom.')';}
        return [$left.' IN ('.implode(',',array_fill(0,count($keys),$atom)).')',$args];
    }
    /** Diagnostic only: SQL TIMESTAMP epochs, never DATETIME or DATE.
     * Aliases are private and no row values are persisted in the report. */
    public static function epochAliases(array $timestampCols,array $cols):array{
        $out=[];foreach(array_values($timestampCols) as $i=>$col){
            $alias='__prisma_epoch_'.$i;
            self::check(in_array($col,$cols,true)&&!in_array($alias,$cols,true),'RECONCILE_EPOCH_COLUMN');
            $out[$col]=$alias;
        }return $out;
    }
    public static function selectColumns(array $cols,array $epochs):string{
        $sql=self::columns($cols);
        foreach($epochs as $c=>$a)$sql.=',CAST(UNIX_TIMESTAMP('.self::id($c).') AS CHAR) AS '.self::id($a);
        return $sql;
    }
    private static function epoch(mixed $v):?string{
        if($v===null||!preg_match('/^[0-9]{1,12}(?:\.[0-9]{1,6})?$/D',(string)$v))return null;
        $parts=explode('.',(string)$v,2);$whole=ltrim($parts[0],'0');$frac=rtrim($parts[1]??'','0');
        if($whole===''&&$frac==='')return null; // zero/invalid legacy time is not proof
        return ($whole===''?'0':$whole).($frac===''?'':'.'.$frac);
    }
    /** Return aggregate-safe reasons only, no PK, name, date or field value. */
    public static function rowDiagnostic(array $source,array $target,array $cols,array $epochs):array{
        $diff=[];$epochState=[];$nonTime=false;$timeChanged=false;$allEpochEqual=true;$hiddenMismatch=false;$offsets=[];
        foreach($cols as $c){
            $a=$source[$c];$b=$target[$c];
            $same=$a===null||$b===null?$a===$b:(strtolower($c)==='import'
                ?MigrationInitialSource::digest($source,[$c])===MigrationInitialSource::digest($target,[$c]):(string)$a===(string)$b);
            if(!$same)$diff[$c]=1;
            if(!isset($epochs[$c])){if(!$same)$nonTime=true;continue;}
            if($a===null&&$b===null)continue;
            $ae=self::epoch($source[$epochs[$c]]??null);$be=self::epoch($target[$epochs[$c]]??null);
            if($ae===null||$be===null){if(!$same){$timeChanged=true;$allEpochEqual=false;$epochState[$c]='UNKNOWN';}continue;}
            if($ae===$be){if(!$same){$timeChanged=true;$epochState[$c]='SAME_EPOCH';}continue;}
            $timeChanged=true;$allEpochEqual=false;
            $epochState[$c]=$same?'SAME_TEXT_DIFFERENT_EPOCH':'DIFFERENT_EPOCH';
            if($same)$hiddenMismatch=true;
            // Small exact, whole-second offsets only (no source timestamps).
            if(!str_contains($ae,'.')&&!str_contains($be,'.')){
                $delta=(int)$be-(int)$ae;
                if($delta!==0&&abs($delta)<=86400&&$delta%900===0)$offsets[$c]=(string)$delta;
            }
        }
        $kind=$nonTime?'NON_TIMESTAMP_DIFFERENCE':($timeChanged?($allEpochEqual?'SAME_INSTANT_TIMESTAMP_DISPLAY_ONLY':($hiddenMismatch?'HIDDEN_EPOCH_DIFFERENCE':'TIMESTAMP_STORAGE_OR_UNVERIFIED_DIFFERENCE')):'SAME');
        $auditOnly=(bool)$diff&&!array_filter(array_keys($diff),fn($c)=>strtolower($c)!=='antibug');
        return ['columns'=>$diff,'timestamp_evidence'=>$epochState,'offsets'=>$offsets,'kind'=>$kind,'antibug_only'=>$auditOnly,'hidden_epoch_mismatch'=>$hiddenMismatch];
    }
    public static function emptyDiagnostic():array{return ['rows'=>[],'difference_columns'=>[],'timestamp_evidence'=>[],'timestamp_offset_seconds'=>[],'antibug_only_rows'=>0,'hidden_epoch_mismatch_rows'=>0];}
    public static function mergeDiagnostic(array $a,array $b):array{
        foreach(['rows','difference_columns'] as $k)foreach($b[$k] as $c=>$n)$a[$k][$c]=($a[$k][$c]??0)+$n;
        foreach(['timestamp_evidence','timestamp_offset_seconds'] as $k)foreach($b[$k] as $c=>$values)foreach($values as $v=>$n)$a[$k][$c][$v]=($a[$k][$c][$v]??0)+$n;
        foreach(['antibug_only_rows','hidden_epoch_mismatch_rows'] as $k)$a[$k]+=$b[$k];
        return $a;
    }
    public static function sourceRows(PDO $src,string $t,array $spec,array $keys,bool $observe=false,array $epochs=[]):array{
        if(!$keys)return [];
        [$where,$args]=self::filter($spec['pk'],$keys);$out=[];
        foreach(self::read($src,'SELECT '.self::selectColumns($spec['cols'],$epochs).' FROM '.self::id($t).' WHERE '.$where,$args) as $r){
            $h=self::key($r,$spec);self::check(!isset($out[$h]),'RECONCILE_DUPLICATE_KEY');$out[$h]=$observe?$r:MigrationInitialSource::digest($r,$spec['cols']);
        }return $out;
    }
    public static function page(PDO $src,PDO $web,string $t,array $spec,array $extras,array $after,bool $lock=false,bool $observe=false,array $timestampCols=[]):array{
        self::check($web->inTransaction()&&($lock||$src->inTransaction())&&(!$observe||!$lock),'RECONCILE_TRANSACTION');
        $epochs=$observe?self::epochAliases($timestampCols,[...$spec['cols'],...array_keys($extras)]):[];
        $diagnostic=self::emptyDiagnostic();
        $order=self::columns($spec['pk']);$where=$after?' WHERE ('.$order.') > ('.implode(',',array_fill(0,count($after),'?')).')':'';
        $target=self::read($web,'SELECT '.self::selectColumns([...$spec['cols'],...array_keys($extras)],$epochs).' FROM '.self::id($t).$where.' ORDER BY '.$order.' LIMIT 500'.($lock?' FOR UPDATE':''),$after);
        $counts=self::counts();$seenClaims=0;$seenSource=0;
        if(!$target)return ['counts'=>$counts,'n'=>0,'after'=>$after,'claims_seen'=>0,'source_keys_seen'=>0,'end'=>true,'diagnostic'=>$diagnostic];
        $keys=array_map(fn($r)=>MigrationInitialSource::key($r,$spec['pk']),$target);$source=self::sourceRows($src,$t,$spec,$keys,$observe,$epochs);
        $hashes=array_map(fn($r)=>self::key($r,$spec),$target);self::check(count(array_unique($hashes))===count($hashes),'RECONCILE_DUPLICATE_KEY');
        [$filter,$args]=self::filter(['key_hash'],array_map(fn($h)=>[$h],$hashes));$claims=[];
        foreach(self::read($web,'SELECT key_hash,row_hash FROM prisma_web_origin WHERE table_name=? AND '.$filter.($lock?' FOR UPDATE':''),[$t,...$args]) as $r){
            self::check(in_array($r['key_hash'],$hashes,true)&&!isset($claims[$r['key_hash']]),'RECONCILE_CLAIM_KEY');$claims[$r['key_hash']]=$r['row_hash'];
        }
        foreach($target as $i=>$r){
            $k=$hashes[$i];$tracked=$claims[$k]??null;$original=$source[$k]??null;
            if($tracked!==null)$seenClaims++;if($original!==null)$seenSource++;
            $sourceHash=$observe&&$original!==null?MigrationInitialSource::digest($original,$spec['cols']):$original;
            $status=self::classify($sourceHash,MigrationInitialSource::digest($r,$spec['cols']),$tracked,self::defaultOnly($r,$extras),$t!=='inscripcions');
            if($observe&&$original!==null){
                $d=self::rowDiagnostic($original,$r,$spec['cols'],$epochs);
                $knd=$d['kind'];$diagnostic['rows'][$knd]=($diagnostic['rows'][$knd]??0)+1;
                foreach($d['columns'] as $c=>$n)$diagnostic['difference_columns'][$c]=($diagnostic['difference_columns'][$c]??0)+$n;
                foreach($d['timestamp_evidence'] as $c=>$v)$diagnostic['timestamp_evidence'][$c][$v]=($diagnostic['timestamp_evidence'][$c][$v]??0)+1;
                foreach($d['offsets'] as $c=>$v)$diagnostic['timestamp_offset_seconds'][$c][$v]=($diagnostic['timestamp_offset_seconds'][$c][$v]??0)+1;
                if($d['antibug_only'])$diagnostic['antibug_only_rows']++;
                if($d['hidden_epoch_mismatch']){
                    $diagnostic['hidden_epoch_mismatch_rows']++;
                    // Diagnostic can downgrade but never upgrade an exact proof.
                    if(in_array($status,['TRACKED','ADOPTABLE'],true))$status='DIFFERENT';
                }
            }
            $counts[$status]++;
        }
        return ['counts'=>$counts,'n'=>count($target),'after'=>end($keys),'claims_seen'=>$seenClaims,'source_keys_seen'=>$seenSource,'end'=>count($target)<500,'diagnostic'=>$diagnostic];
    }
    public static function summarize(int $source,int $target,int $owned,array $counts,int $claimsSeen,int $sourceSeen,bool $stable):array{
        $review=$target-$counts['TRACKED']-$counts['ADOPTABLE'];$orphan=$owned-$claimsSeen;
        self::check($review>=0&&$orphan>=0&&$sourceSeen<=$source&&array_sum($counts)===$target,'RECONCILE_COUNTS');
        $missing=$source-$sourceSeen;
        $status=!$stable?'OBSERVATION_STALE':(($review||$orphan)?'REVIEW_REQUIRED':($missing?($target?'PARTIAL_EXACT':'EMPTY'):'COMPLETE_EXACT'));
        return ['status'=>$status,'source_rows'=>$source,'target_rows'=>$target,'owner_rows'=>$owned,'matched_owned'=>$counts['TRACKED'],
            'eligible_no_copy'=>$counts['ADOPTABLE'],'missing_source_rows'=>$missing,'review_rows'=>$review,'orphan_claims'=>$orphan,'details'=>$counts];
    }
}
