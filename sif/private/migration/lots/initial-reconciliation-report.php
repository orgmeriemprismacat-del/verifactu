<?php
declare(strict_types=1);
// Only used by the PAY-DEV observation cron; no engine or business writes.
require_once __DIR__.'/initial-reconciliation.php';
final class MigrationInitialReconciliationReport
{
    public static function inventory(PDO $d,array $meta):array{
        $out=[];foreach($meta as $t=>$m){
            try{$out[$t]=MigrationInitialExecutionCheck::count($d,$t);}catch(PDOException){$out[$t]=null;}
        }ksort($out);return $out;
    }
    public static function owners(PDO $web,string $t):int{
        return (int)MigrationInitialExecutionCheck::read($web,'SELECT COUNT(*) n FROM prisma_web_origin WHERE table_name=?',[$t])[0]['n'];
    }
    public static function projections(array $meta,array $counts,array $sourceMeta):array{
        $out=[];foreach(MigrationInitialReconciliation::PROJECTION_POLICY as $t=>$route){
            $out[$t]=['rows'=>$counts[$t]??null,'exists'=>isset($meta[$t]),'original_table_exists'=>isset($sourceMeta[$t]),'policy'=>$route,
                'status'=>!isset($meta[$t])?'STRUCTURE_REVIEW':(($counts[$t]??null)===null?'COUNT_REVIEW':($counts[$t]>0?'PREEXISTING_REVIEW':'EMPTY_NOT_AUTOMATIC_BACKFILL')),
                'new_table_columns'=>array_keys($meta[$t]['cols']??[]),'approved'=>false];
        }return $out;
    }
    public static function timestampTypes(PDO $d):array{
        $out=[];foreach(MigrationInitialExecutionCheck::read($d,'SELECT TABLE_NAME,COLUMN_NAME,DATA_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() ORDER BY TABLE_NAME,ORDINAL_POSITION') as $r)
            $out[$r['TABLE_NAME']][$r['COLUMN_NAME']]=strtolower((string)$r['DATA_TYPE']);
        return $out;
    }
    public static function clock(PDO $d):array{
        return MigrationInitialExecutionCheck::read($d,'SELECT @@session.time_zone session_zone,@@system_time_zone system_zone,TIMESTAMPDIFF(SECOND,UTC_TIMESTAMP(),NOW()) utc_offset_seconds')[0];
    }
    /** Preimported evidence is NOT an original change operation. Compare
     * only its snapshots with real GESTIO, never accept DEV approvals/UUIDs. */
    public static function changeComparison(array $r,?array $x,?array $y):array{
        if(!$x||!$y)return ['missing_original_enrollment'];
        $out=[];$code=fn($v)=>strtoupper(trim((string)$v['ANY']).trim((string)$v['CURS']).str_pad(trim((string)$v['MES']),2,'0',STR_PAD_LEFT).trim((string)$v['Grup']));
        $dni=fn($v)=>preg_replace('/\s+/','',strtoupper((string)$v['DNI']));
        if($x['ID']===$y['ID']||$dni($x)===''||$dni($x)!==$dni($y)||$code($x)===$code($y)||!MigrationInitialEvidence::validTime($x['DATA_BAIXA']))$out[]='original_pair_review';
        $expected=['SOURCE_COURSE_KEY'=>$code($x),'TARGET_COURSE_KEY'=>$code($y),'SOURCE_ENROLLED_AT'=>$x['DATA_INSC'],'TARGET_ENROLLED_AT'=>$y['DATA_INSC'],
            'SOURCE_CANCELLED_AT'=>$x['DATA_BAIXA'],'SOURCE_IDPAG_SNAPSHOT'=>$x['IDPAG']?:null,'TARGET_IDPAG_SNAPSHOT'=>$y['IDPAG']?:null,
            'SOURCE_INVOICE_REF_SNAPSHOT'=>$x['FACTURA_RELACIONADA']?:null,'TARGET_INVOICE_REF_SNAPSHOT'=>$y['FACTURA_RELACIONADA']?:null];
        foreach($expected as $k=>$v){$actual=$r[$k];if($v===null||$actual===null?$v!==$actual:(string)$v!==(string)$actual)$out[]='snapshot_'.$k;}
        foreach(['SOURCE_AMOUNT_SNAPSHOT'=>$x['A_PAGAR'],'TARGET_AMOUNT_SNAPSHOT'=>$y['A_PAGAR'],'TARGET_PAID_SNAPSHOT'=>$y['PAGAMENT']] as $k=>$v){
            $a=MigrationPreparation::cents($r[$k]);$b=MigrationPreparation::cents($v);
            if($a===null||$b===null||$a!==$b)$out[]='snapshot_'.$k;
        }
        if($r['SIF_SYNC_STATUS']!=='NOT_WRITTEN'||$r['FINANCIAL_REVIEW_STATUS']!=='NOT_RECONCILED')$out[]='existing_economic_or_sync_state_review';
        return $out;
    }
    public static function historicalChanges(PDO $src,PDO $web,array $meta,?int $expected):array{
        $t='historical_course_change_evidence';$columns=['ID','SOURCE_ENROLLMENT_ID','TARGET_ENROLLMENT_ID','SOURCE_COURSE_KEY','TARGET_COURSE_KEY','SOURCE_ENROLLED_AT','TARGET_ENROLLED_AT','SOURCE_CANCELLED_AT','SOURCE_IDPAG_SNAPSHOT','TARGET_IDPAG_SNAPSHOT','SOURCE_INVOICE_REF_SNAPSHOT','TARGET_INVOICE_REF_SNAPSHOT','SOURCE_AMOUNT_SNAPSHOT','TARGET_AMOUNT_SNAPSHOT','TARGET_PAID_SNAPSHOT','SIF_SYNC_STATUS','FINANCIAL_REVIEW_STATUS'];
        if($expected===null||!isset($meta[$t])||array_diff($columns,array_keys($meta[$t]['cols']))||$meta[$t]['pk']!==['ID'])
            return ['status'=>'STRUCTURE_REVIEW','rows'=>$expected,'approved'=>false];
        // 1,165 currently observed; bounded even if further manual imports occur.
        if($expected>10000)return ['status'=>'BOUNDED_REVIEW_REQUIRED','rows'=>$expected,'approved'=>false];
        $cursor='0';$n=0;$matches=0;$reasons=[];$sourceSeen=[];$targetSeen=[];$duplicateSources=0;$duplicateTargets=0;
        do{
            $list=MigrationInitialExecutionCheck::read($web,'SELECT '.MigrationInitialReconciliation::columns($columns).' FROM historical_course_change_evidence WHERE ID>? ORDER BY ID LIMIT 250',[$cursor]);
            if(!$list)break;
            $ids=[];foreach($list as $r)foreach(['SOURCE_ENROLLMENT_ID','TARGET_ENROLLMENT_ID'] as $k){
                $id=(string)$r[$k];if(preg_match('/^[1-9][0-9]{0,9}$/D',$id))$ids[$id]=[$id];
            }
            $original=[];
            if($ids){
                [$where,$args]=MigrationInitialReconciliation::filter(['ID'],array_values($ids));
                foreach(MigrationInitialExecutionCheck::read($src,'SELECT ID,DNI,`ANY`,MES,CURS,Grup,DATA_INSC,DATA_BAIXA,IDPAG,FACTURA_RELACIONADA,A_PAGAR,PAGAMENT FROM inscripcions WHERE '.$where,$args) as $r)$original[(string)$r['ID']]=$r;
            }
            foreach($list as $r){
                $a=(string)$r['SOURCE_ENROLLMENT_ID'];$b=(string)$r['TARGET_ENROLLMENT_ID'];
                if(isset($sourceSeen[$a]))$duplicateSources++;if(isset($targetSeen[$b]))$duplicateTargets++;
                $sourceSeen[$a]=true;$targetSeen[$b]=true;
                $issues=self::changeComparison($r,$original[$a]??null,$original[$b]??null);
                if(!$issues)$matches++;else foreach($issues as $issue)$reasons[$issue]=($reasons[$issue]??0)+1;
                $cursor=(string)$r['ID'];$n++;
            }
        }while(count($list)===250&&$n<=10000);
        return ['status'=>$n===$expected?'OBSERVED_NOT_APPROVED':'COUNT_REVIEW','rows'=>$expected,'scanned'=>$n,
            'snapshot_match_candidates'=>$matches,'snapshot_or_state_review'=>$n-$matches,'duplicate_source_occurrences'=>$duplicateSources,
            'duplicate_target_occurrences'=>$duplicateTargets,'reasons'=>$reasons,'approved'=>false,'economic_proof_still_required'=>true];
    }
    public static function observe(array $db,array $map,array $manifest,array $ids,string $manifestHash,string $base,string $dir,string $run,int|float $budget):string{
        $stage='INVENTORY';$work=$dir.'/reconciliation-v2';MigrationPreparation::privateDir($work);$file=$work.'/state.json';
        $report=$base.'/reconciliation-report.json';$started=microtime(true);
        // Reopening with FINISHED creates a fresh observation, without touching
        // the prior sealed source or the V2 priority projection shards.
        $meta=[];foreach($db as $role=>$d){$meta[$role]=MigrationInitialExecutionCheck::metadata($d);ksort($meta[$role]);}
        $types=[];$clocks=[];foreach(['gestio','web'] as $role){$types[$role]=self::timestampTypes($db[$role]);$clocks[$role]=self::clock($db[$role]);}
        // Current offset can change with DST between ticks: keep the evidence
        // generation separately bound to both session profiles and types.
        $binding=MigrationInitialSource::hash([$manifestHash,$ids,$meta,$types,$clocks]);
        $s=is_file($file)?MigrationPreparation::read($file,8388608):null;
        if(!$s||$s['binding']!==$binding||$s['finished']){
            $s=['binding'=>$binding,'started'=>gmdate('c'),'index'=>0,'tables'=>[],'current'=>null,'finished'=>false,'read_seconds'=>0.0,
                'web_inventory'=>self::inventory($db['web'],$meta['web']),'sif_inventory'=>self::inventory($db['factures'],$meta['factures'])];
        }
        $tables=MigrationInitialSource::tables($map);
        // Count all WEB/SIF visible tables: counts only, never raw values.
        $webInventory=$s['web_inventory'];$sifInventory=$s['sif_inventory'];$observed=[];
        // Refresh the active table once per snapshot, not all counts on every
        // small page. Refresh the full inventory when the comparison finishes.
        $journal=isset($meta['web']['prisma_web_origin'])&&!MigrationInitialExecutionCheck::structure($meta['web']['prisma_web_origin'])
            &&$meta['web']['prisma_web_origin']['pk']===['table_name','key_hash'];
        if($journal)$journal=!array_diff(['key_hash','row_hash','table_name'],array_keys($meta['web']['prisma_web_origin']['cols']));
        $stage='COMPARE';
        while($s['index']<count($tables)){
            $t=$tables[$s['index']];$spec=$map[$t];$total=$manifest['tables'][$t]['count'];
            if(!isset($observed[$t])){
                $issues=array_merge(MigrationInitialExecutionCheck::structure($meta['gestio'][$t]??null,$spec,false),MigrationInitialExecutionCheck::structure($meta['web'][$t]??null,$spec));
                $newCols=array_values(array_diff(array_keys($meta['web'][$t]['cols']??[]),$spec['cols']));
                if(!$journal)$issues[]='OWNERSHIP_JOURNAL_REVIEW';
                $source=null;$owned=null;$dest=null;
                try{if(isset($meta['gestio'][$t]))$source=MigrationInitialExecutionCheck::count($db['gestio'],$t);
                    if(isset($meta['web'][$t]))$dest=MigrationInitialExecutionCheck::count($db['web'],$t);
                    if($journal)$owned=self::owners($db['web'],$t);
                }catch(PDOException){$issues[]='COUNT_REVIEW';}
                if($dest===null)$issues[]='TARGET_COUNT_REVIEW';
                if($source!==$total)$issues[]='SOURCE_COUNT_CHANGED';
                $extras=$issues?[]:MigrationInitialReconciliation::extras($db['web'],$t,$spec);
                $timestampCols=[];$timeTypeDrift=[];foreach($spec['cols'] as $c){
                    $a=$types['gestio'][$t][$c]??null;$b=$types['web'][$t][$c]??null;
                    if($a==='timestamp'&&$b==='timestamp')$timestampCols[]=$c;
                    elseif(($a==='timestamp'||$b==='timestamp')&&$a!==$b)$timeTypeDrift[$c]=['gestio'=>$a,'web'=>$b];
                }
                $observed[$t]=[$issues,$newCols,$source,$dest,$owned,$extras,$timestampCols,$timeTypeDrift];
                $webInventory[$t]=$dest;
            }
            [$issues,$newCols,$source,$dest,$owned,$extras,$timestampCols,$timeTypeDrift]=$observed[$t];
            if($issues){
                $s['tables'][$t]=['status'=>'REVIEW_REQUIRED','source_rows'=>$source,'target_rows'=>$dest,'owner_rows'=>$owned,
                    'new_columns'=>$newCols,'issues'=>array_values(array_unique($issues))];
                $s['current']=null;$s['index']++;
            }else{
                $cur=$s['current'];
                if(!$cur||$cur['table']!==$t||$cur['target']!==$dest||$cur['owned']!==$owned){
                    $cur=['table'=>$t,'target'=>$dest,'owned'=>$owned,'after'=>[],'counts'=>MigrationInitialReconciliation::counts(),'scanned'=>0,'claims_seen'=>0,'source_seen'=>0,'diagnostic'=>MigrationInitialReconciliation::emptyDiagnostic()];
                }
                if($dest===0)$part=['counts'=>MigrationInitialReconciliation::counts(),'after'=>[],'n'=>0,'claims_seen'=>0,'source_keys_seen'=>0,'end'=>true,'diagnostic'=>MigrationInitialReconciliation::emptyDiagnostic()];
                else $part=MigrationInitialReconciliation::page($db['gestio'],$db['web'],$t,$spec,$extras,$cur['after'],false,true,$timestampCols);
                foreach($part['counts'] as $k=>$v)$cur['counts'][$k]+=$v;
                $cur['diagnostic']=MigrationInitialReconciliation::mergeDiagnostic($cur['diagnostic'],$part['diagnostic']);
                $cur['scanned']+=$part['n'];$cur['claims_seen']+=$part['claims_seen'];$cur['source_seen']+=$part['source_keys_seen'];$cur['after']=$part['after'];
                $s['current']=$cur;
                if($part['end']){
                    // Within this observation snapshot, compare exact counts.
                    // Counts also catch most concurrent manual imports across ticks.
                    if($cur['scanned']!==$dest||$cur['claims_seen']>$owned||$cur['source_seen']>$total){
                        $s['tables'][$t]=['status'=>'OBSERVATION_STALE','source_rows'=>$source,'target_rows'=>$dest,'owner_rows'=>$owned,'new_columns'=>$newCols,'issues'=>['OBSERVATION_CHANGED']];
                    }else{
                        $r=MigrationInitialReconciliation::summarize($total,$dest,$owned,$cur['counts'],$cur['claims_seen'],$cur['source_seen'],true);
                        if($timeTypeDrift){$r['status']='REVIEW_REQUIRED';$r['issues'][]='TIMESTAMP_TYPE_DRIFT';}
                        $s['tables'][$t]=$r+['new_columns'=>$newCols,'timestamp_type_drift'=>$timeTypeDrift,'diagnostic'=>$cur['diagnostic']];
                    }
                    $s['index']++;$s['current']=null;
                }
            }
            $s['web_inventory']=$webInventory;
            MigrationLiveAnalysis::atomic($file,$s);
            if(microtime(true)-$started>=max(1,$budget))break;
        }
        // Completed tables whose observed counts move during later ticks are
        // stale. No observation ever authorizes the frozen executor.
        $s['finished']=$s['index']===count($tables);
        if($s['finished']){
            $webInventory=self::inventory($db['web'],$meta['web']);$sifInventory=self::inventory($db['factures'],$meta['factures']);
            foreach($s['tables'] as $t=>&$r){
                $currentSource=null;$currentOwners=null;
                try{if(isset($meta['gestio'][$t]))$currentSource=MigrationInitialExecutionCheck::count($db['gestio'],$t);
                    if($journal)$currentOwners=self::owners($db['web'],$t);
                }catch(PDOException){}
                if($r['target_rows']!==($webInventory[$t]??null)||($journal&&$r['owner_rows']!==$currentOwners)
                    ||$r['source_rows']!==$currentSource){
                    $r['status']='OBSERVATION_STALE';$r['issues'][]='SOURCE_OR_TARGET_COUNT_CHANGED_AFTER_COMPARE';
                }
            }unset($r);
        }
        $s['read_seconds']+=microtime(true)-$started;
        $s['web_inventory']=$webInventory;$s['sif_inventory']=$sifInventory;
        MigrationLiveAnalysis::atomic($file,$s);
        $agg=['observed_tables'=>count($s['tables']),'complete_exact'=>0,'partial_exact'=>0,'empty'=>0,'review'=>0,'do_not_reinsert_rows'=>0,'new_owner_rows_candidate'=>0,'missing_rows_candidate'=>0,'source_rows_total'=>array_sum(array_column($manifest['tables'],'count'))];
        foreach($s['tables'] as $r){
            $k=match($r['status']){'COMPLETE_EXACT'=>'complete_exact','PARTIAL_EXACT'=>'partial_exact','EMPTY'=>'empty',default=>'review'};$agg[$k]++;
            if($k==='review')continue;
            $agg['do_not_reinsert_rows']+=$r['matched_owned']+$r['eligible_no_copy'];
            $agg['new_owner_rows_candidate']+=$r['eligible_no_copy'];$agg['missing_rows_candidate']+=$r['missing_source_rows'];
        }
        $status=$s['finished']?'FINISHED':'IN_PROGRESS';
        $diagnosticTotal=MigrationInitialReconciliation::emptyDiagnostic();
        // Across tables count only row-level classes; column names remain scoped.
        foreach($s['tables'] as $r)if(isset($r['diagnostic'])){
            foreach($r['diagnostic']['rows'] as $k=>$v)$diagnosticTotal['rows'][$k]=($diagnosticTotal['rows'][$k]??0)+$v;
            $diagnosticTotal['antibug_only_rows']+=$r['diagnostic']['antibug_only_rows'];
            $diagnosticTotal['hidden_epoch_mismatch_rows']+=$r['diagnostic']['hidden_epoch_mismatch_rows'];
        }
        $change=null;if($s['finished'])try{$change=self::historicalChanges($db['gestio'],$db['web'],$meta['web'],$webInventory['historical_course_change_evidence']??null);}
        catch(PDOException){$change=['status'=>'QUERY_REVIEW','rows'=>$webInventory['historical_course_change_evidence']??null,'approved'=>false];}
        $outside=[];foreach(array_diff_key($webInventory,$map) as $t=>$n)
            $outside[$t]=['rows'=>$n,'policy'=>MigrationInitialReconciliation::PROJECTION_POLICY[$t]??(in_array($t,['prisma_web_origin','prisma_migration_v3','idpag_sequence'],true)?'MIGRATION_CONTROL':'OUTSIDE_LEGACY_MAP_REVIEW')];
        $hints=[];
        foreach([
            'legacy_cancelled_enrollments'=>"SELECT COUNT(*) n FROM inscripcions WHERE DATA_BAIXA IS NOT NULL",
            'legacy_pending_sensitive_discount'=>"SELECT COUNT(*) n FROM inscripcions WHERE DATA_BAIXA IS NULL AND TIPUS_DESC IN (5,6,7,8) AND VALID_DESC=0",
            'legacy_usoc_discount'=>"SELECT COUNT(*) n FROM inscripcions WHERE TIPUS_DESC=4",
            'legacy_promo_discount'=>"SELECT COUNT(*) n FROM inscripcions WHERE TIPUS_DESC BETWEEN 11 AND 99",
            'legacy_group_enrollments'=>"SELECT COUNT(*) n FROM inscripcions WHERE TIPUS_INSC='G'",
            'legacy_cancelled_editions'=>"SELECT COUNT(*) n FROM curs WHERE ESTAT='0'"
        ] as $k=>$sql){
            // Candidates only; historical operational requests/locks are not
            // derivable from those states and are never created by this report.
            if(!$s['finished'])break;
            try{$hints[$k]=(int)MigrationInitialExecutionCheck::read($db['gestio'],$sql)[0]['n'];}catch(PDOException){$hints[$k]=null;}
        }
        MigrationLiveAnalysis::atomic($report,['format'=>MigrationInitialReconciliation::FORMAT,'status'=>$status,'go'=>'NO_GO','run'=>$run,
            'updated'=>gmdate('c'),'started'=>$s['started'],'web_manifest'=>$manifestHash,'table_count'=>count($tables),'summary'=>$agg,
            'tables'=>$s['tables'],'web_inventory_rows'=>$webInventory,'sif_inventory_rows'=>$sifInventory,'outside_legacy_map'=>$outside,
            'projection_source_hints_not_approvals'=>$hints,
            'projection_policy'=>self::projections($meta['web'],$webInventory,$meta['gestio']),'read_seconds'=>round($s['read_seconds'],3),
            'diagnostic_version'=>2,'session_clocks'=>$clocks,'difference_diagnostic_total'=>$diagnosticTotal,'preexisting_historical_course_changes'=>$change,
            'approved'=>false,'write_seconds'=>null,'same_count_concurrent_changes_not_excluded'=>true,'no_automatic_adoption'=>true]);
        return $status;
    }
}
