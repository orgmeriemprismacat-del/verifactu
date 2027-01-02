<?php
declare(strict_types=1);
/** Independent supplement. Only the exact difference between the two sealed
 * manifests is eligible. No source reconstruction by monetary sign here. */
final class MigrationRemainingSupplement
{
    const FORMAT='PRISMA_HELD_RESIDUAL_SUPPLEMENT_V1';
    const EXPECTED=['GRAPH_ENROLLMENT_NOT_HISTORIC'=>283,'GRAPH_PARENT_MISSING'=>29,'GRAPH_UNANCHORED'=>5,'GRAPH_NONHISTORIC_PAYMENT'=>3,'GRAPH_NATIVE_EVENT'=>1];
    static function need(bool $ok,string $why):void{DevHistoricalGraph::need($ok,$why);}
    static function cohort(array $main,array $previous,string $exportRun,string $supplementRun):array{
        self::need(($main['format']??null)===DevHistoricalGraph::FORMAT&&($main['run']??null)===$exportRun&&($main['environment']??null)==='development'
            &&($main['cutoff']??null)===DevHistoricalGraph::CUT&&($main['stable_two_passes']??null)===true
            &&($main['database_writes']??null)===0&&($main['flags_changed']??null)===0,'REMAINING_MAIN_MANIFEST');
        MigrationSupplement::manifest($previous,$supplementRun);
        self::need(($previous['export_run']??null)===$exportRun&&count($previous['components'])===4450&&$previous['holds']===[],'REMAINING_FIRST_SUPPLEMENT');
        $held=[];$seen=[];
        foreach($main['components']??[] as $it){
            $h=$it['sha']??null;self::need(MigrationEconomic::hex($h)&&!isset($seen[$h])&&array_key_exists('hold',$it),'REMAINING_SOURCE_COMPONENT');
            $seen[$h]=true;
            if($it['hold']!==null){self::need(is_string($it['hold']),'REMAINING_SOURCE_HOLD');$held[$h]=$it;}
        }
        foreach($previous['components'] as $x){
            $h=$x['held_sha256'];$code=$x['kind']==='ENROLLMENT'?'GRAPH_ENROLLMENT_NOT_HISTORIC':'GRAPH_UNANCHORED';
            self::need(($held[$h]['hold']??null)===$code,'REMAINING_PRIOR_OVERLAP');unset($held[$h]);
        }
        $map=array_column($held,'hold','sha');$counts=array_count_values($map);$exp=self::EXPECTED;ksort($counts);ksort($exp);
        self::need($counts===$exp,'REMAINING_COHORT_COUNT');
        uasort($held,static fn($a,$b)=>[MigrationResidualReview::rank($a['hold']),$a['sha']]<=>[MigrationResidualReview::rank($b['hold']),$b['sha']]);
        return $held;
    }
    static function sourceManifests(string $private,array $cfg,bool $dev):array {
        foreach(['export_run','supplement_run'] as $k)self::need(MigrationLiveAnalysis::validRun($cfg[$k]??null),'REMAINING_CONFIG');
        foreach(['export_manifest_sha256','supplement_manifest_sha256'] as $k)self::need(MigrationEconomic::hex($cfg[$k]??null),'REMAINING_CONFIG');
        $a=$private.'/'.($dev?'migration-dev-graph-export-data':'migration-dev-graph-import').'/'.$cfg['export_run'];
        $b=$private.'/'.($dev?'migration-supplement-dev-data':'migration-supplement-import').'/'.$cfg['supplement_run'];
        EconomicFinalFiles::dir($a);EconomicFinalFiles::dir($b);
        $main=EconomicFinalFiles::json($a.'/'.$cfg['export_manifest_sha256'],67108864,$cfg['export_manifest_sha256']);
        $prior=EconomicFinalFiles::json($b.'/'.$cfg['supplement_manifest_sha256'],67108864,$cfg['supplement_manifest_sha256']);
        return [$main,$prior,$a];
    }
    static function entry(array $g,string $sha,string $root):array {
        $by=MigrationSupplement::nodes($g,MigrationSupplement::TABLES);
        $op=DevHistoricalGraph::one($by['commercial_operation']??[],'REMAINING_OPERATION');
        $item=DevHistoricalGraph::one($by['enrollment_import_item']??[],'REMAINING_ITEM');
        $snap=json_decode($item['INPUT_SNAPSHOT_JSON'],true,128,JSON_THROW_ON_ERROR);
        self::need(is_array($snap)&&str_starts_with($root,'commercial_operation:'),'REMAINING_ROOT');
        $m=MigrationSupplement::member($snap);
        self::need(in_array($op['OPERATION_TYPE']??null,['HISTORICAL_ENROLLMENT','HISTORICAL_ENROLLMENT_GROUP'],true)&&MigrationSupplement::uuid($op['UUID_OPERATION']??null)&&MigrationSupplement::uuid($item['UUID_IMPORT_RUN']??null)&&MigrationSupplement::hash($item['ROW_HASH']??null),'REMAINING_OPERATION_SCOPE');
        $x=['held_sha256'=>$sha,'root_sha256'=>substr($root,strlen('commercial_operation:')),'operation_uuid'=>$op['UUID_OPERATION'],
            'enrollment_id'=>$m['ID'],'idpag'=>$m['IDPAG'],'snapshot_year'=>$m['ANY'],'source_date'=>$snap['DATA_INSC'],'source_course_state'=>$m['INSC CURS'],
            'import_item_id'=>(int)$item['ID'],'import_run_uuid'=>$item['UUID_IMPORT_RUN'],'source_row_hash'=>$item['ROW_HASH'],'snapshot_exact_hash'=>$item['ROW_HASH'],
            'source_import_result'=>$item['STATUS'],'operation_type'=>$op['OPERATION_TYPE'],'source_identity_verified'=>false,'human_review_required'=>true,
            'source_had_no_document_or_payment_or_intent'=>true,'route'=>'PRESERVE_HISTORICAL_SNAPSHOT_NO_FINANCIAL_INFERENCE','target_revalidation_required'=>true];
        // The existing strict validator proves every claimed field independently.
        MigrationSupplement::enrollment($g,$x);return $x;
    }
    static function manifest(array $a,string $run,string $private):bool{
        self::need(($a['format']??null)===self::FORMAT&&($a['environment']??null)==='development'&&($a['run']??null)===$run&&($a['stable_two_passes']??null)===true
            &&($a['database_writes']??null)===0&&($a['flags_changed']??null)===0&&($a['apply_authorized']??null)===false
            &&($a['scope_complete']??null)===false&&($a['source_cases']??null)===321&&is_array($a['components']??null)&&array_is_list($a['components'])
            &&is_array($a['holds']??null)&&is_array($a['cases']??null),'REMAINING_MANIFEST');
        [$main,$prior]=self::sourceManifests($private,$a,false);
        $cohort=self::cohort($main,$prior,$a['export_run'],$a['supplement_run']);
        self::need($a['schema']===$main['schema'],'REMAINING_MANIFEST_SCHEMA');$seen=[];
        foreach($a['components'] as $x){
            $h=$x['held_sha256']??null;
            self::need(is_string($h)&&($cohort[$h]['hold']??null)==='GRAPH_ENROLLMENT_NOT_HISTORIC'&&($x['kind']??null)==='ENROLLMENT'
                &&MigrationEconomic::hex($x['sha']??null)&&!isset($seen[$h])&&array_key_exists('hold',$x)&&$x['hold']===null,'REMAINING_MANIFEST_COMPONENT');$seen[$h]=true;
        }
        foreach($a['holds'] as $h=>$code){
            self::need(isset($cohort[$h])&&!isset($seen[$h])&&is_string($code)&&preg_match('/^[A-Z0-9_]{2,100}$/D',$code)===1,'REMAINING_MANIFEST_HOLD');$seen[$h]=true;
        }
        self::need(count($seen)===321&&count($a['cases'])===321,'REMAINING_MANIFEST_COVERAGE');
        foreach($a['cases'] as $h=>$hash)self::need(isset($seen[$h])&&MigrationEconomic::hex($hash),'REMAINING_MANIFEST_CASE');
        return true;
    }
}
