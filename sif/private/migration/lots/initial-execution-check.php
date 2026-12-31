<?php
declare(strict_types=1);
// Preparation only. No motor/apply bootstrap, no business DML or DDL.
// PAY-DEV reads GESTIO, WEB and FACTURES through the existing private accounts.
require_once __DIR__.'/production-check.php';
require_once __DIR__.'/initial-evidence.php';
final class MigrationInitialExecutionCheck
{
    const FORMAT='INITIAL_EXECUTION_READINESS_V2';
    const WEB_CONTROL=['prisma_web_origin','prisma_migration_v3','idpag_sequence','uc107_enrollment_receipt','course_enrollment_attempt_journal'];
    const WEB_DOCUMENT=['fact_rels','course_enrollment_pricing_snapshot','usoc_affiliate_enrollment_price_snapshot','historical_course_change_evidence'];
    const SIF_DOCUMENT=['prisma_migration_v3','factura','factura_linia','fact_rels','historical_invoice_legacy_coverage','sif_audit_event','operational_event','factura_documents','factura_rectificacio','invoice_before_payment_coverage'];
    const SIF_ECONOMIC=['payment_transaction','payment_allocation','enrollment_fund_movement','enrollment_fund_movement_provenance','credit_balance','payment_external_receipt_claim'];
    const SIF_SAFETY=['fiscal_sequence','fiscal_chain_state','factura_registres','fiscal_queue','notification_outbox','redsys_payment_intent','payment_transaction'];
    public static function check(bool $ok,string $code):void{MigrationInitialSource::check($ok,$code);}
    public static function read(PDO $d,string $query,array $args=[]):array{
        self::check($d->inTransaction(),'READ_ONLY_FAILED');
        return MigrationAnalysisDb::query($d,$query,$args);
    }
    public static function count(PDO $d,string $table):int{
        return (int)self::read($d,'SELECT COUNT(*) n FROM '.MigrationLiveAnalysis::id($table))[0]['n'];
    }
    public static function identity(PDO $d,string $schema):array{
        self::check($d->inTransaction(),'READ_ONLY_FAILED');
        $profile=MigrationInitialSource::prepareSession($d);
        $v=self::read($d,'SELECT DATABASE() db,@@server_uuid AS server,CURRENT_USER() AS account,@@character_set_connection cs,@@foreign_key_checks fk,@@unique_checks uq,@@session.sql_mode modes')[0];
        self::check($v['db']===$schema&&preg_match('/^[a-f0-9-]{36}$/D',$v['server'])===1&&$v['account']!=='','EXECUTION_IDENTITY');
        return ['pin'=>['schema'=>$schema,'server'=>$v['server'],'account'=>$v['account']],
            'session_compatible'=>!in_array(false,MigrationInitialSource::sessionProfile($v),true),'session_profile'=>$profile];
    }
    public static function metadata(PDO $d):array{
        $t=[];
        foreach(self::read($d,"SELECT TABLE_NAME,ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_TYPE='BASE TABLE'") as $r)
            $t[$r['TABLE_NAME']]=['engine'=>$r['ENGINE'],'pk'=>[],'cols'=>[],'triggers'=>0];
        foreach(self::read($d,'SELECT TABLE_NAME,COLUMN_NAME,IS_NULLABLE,COLUMN_DEFAULT,EXTRA FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() ORDER BY ORDINAL_POSITION') as $r)
            if(isset($t[$r['TABLE_NAME']]))$t[$r['TABLE_NAME']]['cols'][$r['COLUMN_NAME']]=$r;
        foreach(self::read($d,"SELECT TABLE_NAME,COLUMN_NAME FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND INDEX_NAME='PRIMARY' ORDER BY SEQ_IN_INDEX") as $r)
            if(isset($t[$r['TABLE_NAME']]))$t[$r['TABLE_NAME']]['pk'][]=$r['COLUMN_NAME'];
        foreach(self::read($d,'SELECT EVENT_OBJECT_TABLE FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA=DATABASE()') as $r)
            if(isset($t[$r['EVENT_OBJECT_TABLE']]))$t[$r['EVENT_OBJECT_TABLE']]['triggers']++;
        return $t;
    }
    public static function structure(?array $t,?array $spec=null,bool $write=true):array{
        if($t===null)return ['MISSING_OR_INVISIBLE'];
        $issues=[];
        if($write&&$t['engine']!=='InnoDB')$issues[]='ENGINE';
        if($write&&$t['triggers'])$issues[]='TRIGGER_REVIEW';
        if($spec!==null){
            if($t['pk']!==$spec['pk'])$issues[]='PRIMARY_KEY';
            if(array_diff($spec['cols'],array_keys($t['cols'])))$issues[]='MAPPED_COLUMN_MISSING';
            if(!$write&&array_diff(array_keys($t['cols']),$spec['cols']))$issues[]='SOURCE_COLUMN_DRIFT';
            if($write)foreach(array_diff_key($t['cols'],array_flip($spec['cols'])) as $col=>$r)
                if($r['IS_NULLABLE']==='NO'&&$r['COLUMN_DEFAULT']===null&&!preg_match('/auto_increment|generated/i',$r['EXTRA']))$issues[]='REQUIRED_NEW_COLUMN:'.$col;
        }
        return $issues;
    }
    /** A separate disposable native PDO is used ONLY for constant EXPLAIN
     * statements. MySQL 1792 rejects EXPLAIN INSERT inside READ ONLY, even
     * though EXPLAIN itself does not execute DML. The data reader stays RO. */
    public static function probe(array $bundle,string $schema,string $ca,array $pin):PDO{
        $d=MigrationAnalysisDb::connect($bundle,$schema,$ca,true);
        self::check(!$d->inTransaction(),'EXPLAIN_SESSION');
        $v=$d->query('SELECT DATABASE() db,@@server_uuid AS server,CURRENT_USER() AS account')->fetch(PDO::FETCH_ASSOC);
        self::check(is_array($v)&&$v['db']===$pin['schema']&&$v['server']===$pin['server']&&$v['account']===$pin['account'],'EXPLAIN_IDENTITY');
        MigrationInitialSource::prepareSession($d);
        return $d;
    }
    public static function explainResult(?int $errno):string{
        return $errno===null?'EXPLAIN_OK':($errno===1792?'EXPLAIN_NOT_VERIFIED_READ_ONLY':'EXPLAIN_REVIEW_'.$errno);
    }
    public static function explainInsert(PDO $d,string $table,array $columns):string{
        self::check(!$d->inTransaction()&&$columns,'EXPLAIN_SESSION');
        $t=MigrationLiveAnalysis::id($table);$cols=implode(',',array_map([MigrationLiveAnalysis::class,'id'],$columns));
        try{$q=$d->prepare('EXPLAIN INSERT INTO '.$t.' ('.$cols.') SELECT '.$cols.' FROM '.$t.' WHERE 1=0');$q->execute();$q->closeCursor();return self::explainResult(null);}
        catch(PDOException $e){return self::explainResult((int)($e->errorInfo[1]??0));}
    }
    public static function explainSequence(PDO $d):string{
        self::check(!$d->inTransaction(),'EXPLAIN_SESSION');
        try{$q=$d->prepare('EXPLAIN UPDATE idpag_sequence SET LAST_IDPAG=LAST_IDPAG WHERE 1=0');$q->execute();$q->closeCursor();return self::explainResult(null);}
        catch(PDOException $e){return self::explainResult((int)($e->errorInfo[1]??0));}
    }
    public static function maximum(PDO $db):int{
        $n=0;foreach(['inscripcions','respGrups'] as $t)$n=max($n,(int)self::read($db,'SELECT COALESCE(MAX(IDPAG),0) n FROM '.MigrationLiveAnalysis::id($t))[0]['n']);return $n;
    }
    public static function inspect(array $db,array $manifest,array $map,array $probes):array{
        $start=microtime(true);$source=self::metadata($db['gestio']);$web=self::metadata($db['web']);$sif=self::metadata($db['factures']);
        $out=['web_tables'=>count($map),'web_rows'=>0,'web_pages'=>0,'web_blockers'=>[],'sif_document_blockers'=>[],'sif_economic_blockers'=>[],
            'sampled_pages'=>0,'sampled_rows'=>0,'sample_seconds'=>0.0,'explain_insert'=>[],'destination_rows'=>0,'owned_rows'=>0];
        foreach($manifest['tables'] as $t=>$m){
            $out['web_rows']+=$m['count'];$out['web_pages']+=count($m['pages']);$issues=[];
            $issues=array_merge(self::structure($source[$t]??null,$map[$t],false),self::structure($web[$t]??null,$map[$t]));
            if(!$issues){
                $src=self::count($db['gestio'],$t);$target=self::count($db['web'],$t);
                $out['destination_rows']+=$target;
                if($src!==$m['count'])$issues[]='SOURCE_COUNT_CHANGED';
                if(isset($web['prisma_web_origin'])){
                    $owners=(int)self::read($db['web'],'SELECT COUNT(*) n FROM prisma_web_origin WHERE table_name=?',[$t])[0]['n'];
                    $out['owned_rows']+=$owners;if($target>0)$out['prepopulated_web'][$t]=['source_rows'=>$src,'target_rows'=>$target,'owned_rows'=>$owners];
                    if($owners!==$target||$target>$src)$issues[]='UNOWNED_OR_EXTRA_ROWS';
                }
                $ex=self::explainInsert($probes['web'],$t,$map[$t]['cols']);$out['explain_insert'][$ex]=($out['explain_insert'][$ex]??0)+1;if($ex!=='EXPLAIN_OK')$issues[]=$ex;
                // Recheck sealed first/last page, not another full census.
                // All pages will still be independently hashed at the future cutover.
                $pages=$m['pages'];$sample=$pages?array_unique([0,count($pages)-1,intdiv(count($pages),2)]):[];
                foreach($sample as $i){
                    $st=microtime(true);
                    try{$rows=MigrationInitialEvidence::page($db['gestio'],$t,$map[$t],$pages[$i]);$out['sampled_pages']++;$out['sampled_rows']+=count($rows);}
                    catch(DomainException $e){$issues[]='SEALED_SAMPLE_CHANGED';}
                    $out['sample_seconds']+=microtime(true)-$st;
                }
            }
            if($issues)$out['web_blockers'][$t]=array_values(array_unique($issues));
        }
        foreach(self::WEB_CONTROL as $t){$v=self::structure($web[$t]??null);if($v)$out['web_blockers'][$t]=$v;}
        foreach(['prisma_web_origin'=>['table_name','key_hash','row_hash','batch_hash'],'idpag_sequence'=>['ID','LAST_IDPAG']] as $t=>$cols){
            if(isset($out['web_blockers'][$t]))continue;
            $ex=self::explainInsert($probes['web'],$t,$cols);$out['explain_insert'][$ex]=($out['explain_insert'][$ex]??0)+1;
            if($ex!=='EXPLAIN_OK')$out['web_blockers'][$t][]=$ex;
        }
        if(!isset($out['web_blockers']['idpag_sequence'])){
            $ex=self::explainSequence($probes['web']);$out['explain_sequence_update']=$ex;if($ex!=='EXPLAIN_OK')$out['web_blockers']['idpag_sequence'][]=$ex;
        }
        foreach(['prisma_web_origin'=>['table_name','key_hash'],'prisma_migration_v3'=>['job_key'],'idpag_sequence'=>['ID']] as $t=>$pk)
            if(isset($web[$t])&&$web[$t]['pk']!==$pk)$out['web_blockers'][$t][]='PRIMARY_KEY';
        foreach(self::SIF_SAFETY as $t){$v=self::structure($sif[$t]??null,null,false);if($v)$out['web_blockers']['factures.'.$t]=$v;}
        foreach(self::WEB_DOCUMENT as $t){$v=self::structure($web[$t]??null);if($v)$out['sif_document_blockers']['web.'.$t]=$v;}
        foreach(self::SIF_DOCUMENT as $t){$v=self::structure($sif[$t]??null);if($v)$out['sif_document_blockers']['factures.'.$t]=$v;}
        if(isset($sif['prisma_migration_v3'])&&$sif['prisma_migration_v3']['pk']!==['job_key'])$out['sif_document_blockers']['factures.prisma_migration_v3'][]='PRIMARY_KEY';
        foreach(self::SIF_ECONOMIC as $t){$v=self::structure($sif[$t]??null);if($v)$out['sif_economic_blockers']['factures.'.$t]=$v;}
        if(!isset($out['web_blockers']['idpag_sequence'])){
            $seq=self::read($db['web'],'SELECT ID,LAST_IDPAG FROM idpag_sequence');
            $highest=max(self::maximum($db['gestio']),self::maximum($db['web']));
            foreach(['payment_transaction','redsys_payment_intent'] as $t)if(isset($sif[$t]))$highest=max($highest,(int)self::read($db['factures'],'SELECT COALESCE(MAX(IDPAG),0) n FROM '.MigrationLiveAnalysis::id($t))[0]['n']);
            $out['idpag']=['source_and_destination_max'=>$highest,'sequence_rows'=>count($seq),'last'=>isset($seq[0])?(int)$seq[0]['LAST_IDPAG']:null,
                'future_action'=>!$seq?'SEED_IN_AUTHORIZED_ENROLLMENT_TRANSACTION':((int)$seq[0]['LAST_IDPAG']<$highest?'RAISE_IN_AUTHORIZED_ENROLLMENT_TRANSACTION':'KEEP_MONOTONIC')];
            if(count($seq)>1||($seq&&(int)$seq[0]['ID']!==1))$out['web_blockers']['idpag_sequence'][]='SEQUENCE_SINGLETON';
        }
        // Original WEB payment and price code reads curs, not cursos.
        // Anomalies inherited from GESTIO remain historical/runtime review,
        // not an instruction to delete, merge or invent enrollment relations.
        $queries=[
            'duplicate_active_legacy_groups'=>"SELECT COUNT(*) n FROM (SELECT i.`ANY`,i.MES,i.CURS,UPPER(TRIM(i.DNI)) FROM inscripcions i WHERE i.DATA_BAIXA IS NULL GROUP BY i.`ANY`,i.MES,i.CURS,UPPER(TRIM(i.DNI)) HAVING COUNT(*)>1) q",
            'missing_or_ambiguous_editions'=>"SELECT COUNT(*) n FROM inscripcions i LEFT JOIN (SELECT `ANY`,MES,CURS,COUNT(*) n FROM cursos GROUP BY `ANY`,MES,CURS) c ON i.`ANY`=c.`ANY` AND i.MES=c.MES AND i.CURS=c.CURS WHERE c.n IS NULL OR c.n<>1",
            'web_editions_missing'=>"SELECT COUNT(*) n FROM inscripcions i LEFT JOIN (SELECT `ANY`,MES,CURS,COUNT(*) n FROM curs GROUP BY `ANY`,MES,CURS) c ON i.`ANY`=c.`ANY` AND i.MES=c.MES AND i.CURS=c.CURS WHERE c.n IS NULL",
            'web_editions_ambiguous'=>"SELECT COUNT(*) n FROM inscripcions i JOIN (SELECT `ANY`,MES,CURS,COUNT(*) n FROM curs GROUP BY `ANY`,MES,CURS HAVING COUNT(*)>1) c ON i.`ANY`=c.`ANY` AND i.MES=c.MES AND i.CURS=c.CURS",
            'web_current_or_future_with_ambiguous_edition'=>"SELECT COUNT(*) n FROM inscripcions i JOIN (SELECT `ANY`,MES,CURS,COUNT(*) n FROM curs GROUP BY `ANY`,MES,CURS HAVING COUNT(*)>1 AND MAX(DATAF)>=CURRENT_DATE) c ON i.`ANY`=c.`ANY` AND i.MES=c.MES AND i.CURS=c.CURS WHERE i.DATA_BAIXA IS NULL"
        ];
        foreach($queries as $k=>$query){
            try{$out['source_integrity'][$k]=(int)self::read($db['gestio'],$query)[0]['n'];}
            catch(Throwable){$out['source_integrity'][$k]=null;}
            if($out['source_integrity'][$k]!==0)$out['legacy_runtime_review'][$k]=$out['source_integrity'][$k];
        }
        $out['legacy_copy_policy']='PRESERVE_EXACT_SEALED_SOURCE_NO_OPERATIONAL_APPROVAL';
        foreach(['web'=>$out['sif_document_blockers'],'factures'=>$out['sif_document_blockers']+$out['sif_economic_blockers']] as $role=>$known){
            $tables=$role==='web'?self::WEB_DOCUMENT:array_unique([...self::SIF_DOCUMENT,...self::SIF_ECONOMIC]);
            $meta=$role==='web'?$web:$sif;
            foreach($tables as $t){
                if(!isset($meta[$t])||isset($known[$role.'.'.$t]))continue;
                $cols=array_keys(array_filter($meta[$t]['cols'],fn($c)=>!str_contains(strtoupper($c['EXTRA']),'GENERATED')));
                if(!$cols)continue;
                $ex=self::explainInsert($probes[$role],$t,$cols);
                $out['sif_explain_insert'][$role][$ex]=($out['sif_explain_insert'][$role][$ex]??0)+1;
                if($ex!=='EXPLAIN_OK'){
                    $lane=$role==='factures'&&in_array($t,self::SIF_ECONOMIC,true)?'sif_economic_blockers':'sif_document_blockers';
                    $out[$lane][$role.'.'.$t][]=$ex;
                }
            }
        }
        // Existing target data may have been imported manually. Identify it
        // without granting ownership, treating DEV as the source, or deleting any rows.
        foreach(['web'=>self::WEB_DOCUMENT,'factures'=>array_unique([...self::SIF_DOCUMENT,...self::SIF_ECONOMIC])] as $role=>$tables){
            $meta=$role==='web'?$web:$sif;
            foreach($tables as $t)if(isset($meta[$t])){
                $n=self::count($db[$role],$t);
                if($n){$out['prepopulated_projections'][$role.'.'.$t]=$n;
                    $lane=$role==='factures'&&in_array($t,self::SIF_ECONOMIC,true)?'sif_economic_blockers':'sif_document_blockers';
                    $out[$lane][$role.'.'.$t][]='PREEXISTING_ROWS_REVIEW';}
            }
        }
        foreach(['payment_transaction','redsys_payment_intent'] as $t)
            if(isset($sif[$t]))$out['sif_existing'][$t]=self::count($db['factures'],$t);
        // Old visible A/R numbers are preserved in GESTIO regardless of document
        // generation or settlement. Compare this cutover-year reserve separately;
        // never initialize/modify fiscal_sequence in a preparatory cron.
        $year=(int)(new DateTimeImmutable('now',new DateTimeZone('Europe/Madrid')))->format('Y');
        $out['fiscal_number_review']=['legacy'=>self::read($db['gestio'],'SELECT tipus,`any`,entitat,MAX(ordre) last_num FROM factures WHERE `any` IN (?,?) GROUP BY tipus,`any`,entitat',[$year,$year+1]),
            'sif'=>isset($sif['fiscal_sequence'])?self::read($db['factures'],'SELECT TIPUS_SERIE,ANY_FACT,LAST_NUM FROM fiscal_sequence WHERE ANY_FACT IN (?,?) ORDER BY ANY_FACT,TIPUS_SERIE',[$year,$year+1]):[],
            'review_required'=>true];
        $out['sample_seconds']=round($out['sample_seconds'],3);$out['inspection_seconds']=round(microtime(true)-$start,3);
        return $out;
    }

    /** Required throughput, not a measured rate: includes margin and reserves.
     * Date/time of the host is expressed in Europe/Madrid. The estimate applies
     * only to the initial WEB phase, and explicitly excludes unresolved SIF. */
    public static function deadline(int $rows,int $pages,array $c,?DateTimeImmutable $now=null):array{
        $now=$now??new DateTimeImmutable('now',new DateTimeZone('Europe/Madrid'));
        $end=$now->setTime(23,59,59);
        $remaining=max(0,$end->getTimestamp()-$now->getTimestamp());
        $reserved=($c['reserve_minutes']??null);$fixed=$c['fixed_minutes']??null;
        $usable=is_int($reserved)?max(0,($remaining-60*($reserved+($fixed??0)))/(1+$c['margin_percent']/100)):null;
        return ['deadline'=>$end->format(DATE_ATOM),'remaining_minutes'=>(int)floor($remaining/60),
            'reserve_minutes'=>$reserved,'fixed_minutes'=>$fixed,'margin_percent'=>$c['margin_percent'],
            'required_effective_rows_per_second'=>$usable>0?round($rows/$usable,3):null,
            'maximum_average_seconds_per_page'=>$usable>0&&$pages>0?round($usable/$pages,3):null,
            'measured_write_rate'=>null,'web_only'=>true,'excludes_unresolved_sif'=>true];
    }
    public static function catalogs(PDO $db,array $manifest,array $map):array{
        $courses=[];$prices=[];
        foreach(['curs','preu'] as $t){
            self::check(self::count($db,$t)===$manifest['tables'][$t]['count'],'EVIDENCE_SOURCE_COUNT');
            foreach($manifest['tables'][$t]['pages'] as $p)foreach(MigrationInitialEvidence::page($db,$t,$map[$t],$p) as $r){
                if($t==='preu'){$prices[$r['ID']]=['amount'=>(int)$r['IMPORT']*100,'from'=>$r['DATAI'],'to'=>$r['DATAF']];continue;}
                $key=MigrationLiveAnalysis::key($r,['ANY','MES','CURS']);
                if(isset($courses[$key])){$courses[$key]['n']=(string)((int)$courses[$key]['n']+1);continue;}
                $courses[$key]=['n'=>'1','end'=>$r['DATAF'],'price_id'=>$r['ID_PREU']];
            }
        }
        return [$courses,$prices];
    }
    /** Source-observed routes only: the promotional snapshot schema accepts
     * UNIQUE/MEETING and does NOT represent an ordinary price. Never invent
     * a coupon, frozen quote or payment; no automatic PRICE decision. */
    public static function route(array $group,array $rows,array $courses,array $prices):string{
        if(!str_starts_with($group['group'],'P:'))return 'PAYMENT_SCOPE_REVIEW';
        $products=array_values(array_unique(array_column($rows,'TIPUS_INSC')));
        $discounts=array_values(array_unique(array_map('strval',array_column($rows,'TIPUS_DESC'))));
        if(count($products)!==1||count($discounts)!==1)return 'MIXED_GROUP_TERMS_REVIEW';
        $type=$products[0];$discount=$discounts[0];
        if($type==='G')return 'GROUP_QUOTE_AND_PAYER_REQUIRED';
        if($type==='P')return 'PACK_MEMBERS_AND_TERMS_REQUIRED';
        if($type==='R')return 'GIFT_ORIGIN_REVIEW';
        if(!in_array($type,['I',''],true)||count($rows)!==1)return 'PRODUCT_OR_GROUP_REVIEW';
        if($discount==='4')return 'USOC_MODEL_AND_TERMS_REQUIRED';
        if(!preg_match('/^[0-9]{1,2}$/D',$discount))return 'DISCOUNT_CODE_REVIEW';
        if((int)$discount>=11)return 'PROMOTION_TEMPORAL_OR_STACKED_PROOF_REQUIRED';
        if((int)$discount!==0)return 'LEGACY_DISCOUNT_TARIFF_REVIEW';
        $r=$rows[0];$course=$courses[MigrationLiveAnalysis::key($r,['ANY','MES','CURS'])]??null;
        $price=$course?$prices[$course['price_id']]??null:null;$date=$r['DATA_INSC'];
        $day=MigrationInitialEvidence::validTime($date)?substr($date,0,10).' 00:00:00':null;
        $net=MigrationPreparation::cents($r['A_PAGAR']);
        // DATAF=NULL means open-ended in original preu schema, not missing tariff.
        $dated=$course&&$course['n']==='1'&&$price&&$net!==null&&$net>0&&$net===$price['amount']
            &&$day!==null&&MigrationInitialEvidence::validTime($price['from'])&&$day>=$price['from']
            &&($price['to']===null||(MigrationInitialEvidence::validTime($price['to'])&&$day<=$price['to']));
        if($dated&&$r['DATA_BAIXA']===null&&in_array((string)$r['FRACCIONAT'],['0','1'],true)
            &&in_array((string)$r['INSC CURS'],['0','1','M'],true))
            return 'ORDINARY_DATED_TARIFF_NO_PROMO_SNAPSHOT_CANDIDATE';
        return 'ORDINARY_ORIGINAL_TERMS_REVIEW';
    }
    public static function groupShard(PDO $src,array $groups,array $map,array $courses,array $prices):array{
        $wanted=[];$out=[];$counts=[];
        foreach($groups as $g)if($g['lane']===MigrationProductionCheck::LANES[0])
            foreach($g['members'] as $m){$id=(int)$m['id'];self::check($id>0&&!isset($wanted[$id]),'PROJECTION_GROUP');$wanted[$id]=$m['source_digest'];}
        $rows=[];
        foreach(array_chunk(array_keys($wanted),500) as $chunk){
            [$where,$args]=MigrationLiveAnalysis::filter(['ID'],array_map(fn($id)=>[(string)$id],$chunk));
            foreach(self::read($src,'SELECT '.MigrationInitialEvidence::cols($map).' FROM inscripcions WHERE '.$where,$args) as $r){
                $id=(int)$r['ID'];self::check(isset($wanted[$id])&&!isset($rows[$id])&&hash_equals($wanted[$id],MigrationInitialSource::digest($r,$map['cols'])),'PROJECTION_SOURCE_CHANGED');$rows[$id]=$r;
            }
        }
        self::check(count($rows)===count($wanted),'PROJECTION_SOURCE_CHANGED');
        $pay=[];
        foreach($groups as $g)if($g['lane']===MigrationProductionCheck::LANES[0]&&str_starts_with($g['group'],'P:'))$pay[(int)substr($g['group'],2)]=$g['member_count'];
        $actual=[];
        foreach(array_chunk(array_keys($pay),500) as $chunk){
            [$where,$args]=MigrationLiveAnalysis::filter(['IDPAG'],array_map(fn($id)=>[(string)$id],$chunk));
            foreach(self::read($src,'SELECT IDPAG,COUNT(*) n FROM inscripcions WHERE '.$where.' GROUP BY IDPAG',$args) as $r)$actual[(int)$r['IDPAG']]=(int)$r['n'];
        }
        ksort($actual);ksort($pay);self::check($actual===$pay,'PROJECTION_GROUP_CHANGED');
        foreach($groups as $g){
            if($g['lane']!==MigrationProductionCheck::LANES[0])continue;
            $members=array_map(fn($m)=>$rows[$m['id']],$g['members']);
            $route=self::route($g,$members,$courses,$prices);
            $counts[$route]??=['groups'=>0,'members'=>0];$counts[$route]['groups']++;$counts[$route]['members']+=count($members);
            $out[]=['group'=>$g['group'],'route'=>$route,'members'=>array_map(fn($m)=>['id'=>$m['id'],'source_digest'=>$m['source_digest']],$g['members']),
                'approved'=>false,'settlement'=>null];
        }
        return ['counts'=>$counts,'groups'=>$out];
    }
}
