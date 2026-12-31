<?php
declare(strict_types=1);
// CLI contract, requires the inert class definition, never runs the cron.
require_once dirname(__DIR__).'/dev-completion-review-cron.php';
function reviewYes(bool $v):void{if(!$v)throw new RuntimeException('review contract');}
function reviewRefuses(callable $f,string $reason):void{
    try{$f();throw new LogicException('not rejected');}catch(DomainException $e){reviewYes($e->getMessage()===$reason);}
}
$r=['run'=>'inventari-fixture-01','manifest'=>str_repeat('a',64),'pages'=>3,
    'tables'=>[
        'inscripcions'=>['source'=>3,'match'=>1,'absent'=>1,'different'=>1,'dev_only'=>1,'finished'=>true,'count_consistent'=>true],
        'factures'=>['source'=>1,'match'=>1,'absent'=>0,'different'=>0,'dev_only'=>0,'finished'=>true,'count_consistent'=>true]
    ],
    'projections'=>['ACTIVE_LEGACY_TERMS_REVIEW'=>1,'RECONCILE_ENROLLMENT_FIRST'=>2],
    'fiscal'=>['DEV_ORIGINAL_FIELDS_MATCH_UNVERIFIED'=>1,'COVERAGE_AND_BRIDGE_PRESENT_UNVERIFIED'=>1,'UNDATED_REFERENCE_REVIEW'=>1]];
$map=['inscripcions'=>['dest'=>'web_dev','cols'=>['ID','antibug','DNI']],
    'factures'=>['dest'=>'gestio_dev','cols'=>['id','generada']]];
$p=static fn(string $lane):array=>['lane'=>$lane,'terms'=>'ORIGINAL_PRICE_EVIDENCE_NOT_NECESSARILY_SNAPSHOT','state'=>'DEV_ROW_REVIEW','group'=>'PRIVATE-GROUP'];
$pages=[
    ['table'=>'inscripcions','target'=>'web_dev','direction'=>'source','entries'=>[
        ['key'=>['PRIVATE-MATCH'],'status'=>'MATCH','projection'=>$p('ACTIVE_LEGACY_TERMS_REVIEW')],
        ['key'=>['PRIVATE-ABSENT'],'status'=>'ABSENT','projection'=>$p('RECONCILE_ENROLLMENT_FIRST')],
        ['key'=>['PRIVATE-DIFF'],'status'=>'DIFFERENT','fields'=>['antibug','DNI'],'projection'=>$p('RECONCILE_ENROLLMENT_FIRST')]]],
    ['table'=>'inscripcions','target'=>'web_dev','direction'=>'dev','entries'=>[['key'=>['PRIVATE-ONLY'],'status'=>'DEV_ONLY_EXCLUDED']]],
    ['table'=>'factures','target'=>'gestio_dev','direction'=>'source','entries'=>[['key'=>['PRIVATE-INVOICE'],'status'=>'MATCH','fiscal'=>[
        'fields'=>'DEV_ORIGINAL_FIELDS_MATCH_UNVERIFIED','bridge'=>'COVERAGE_AND_BRIDGE_PRESENT_UNVERIFIED',
        'prod_selection'=>'UNDATED_REFERENCE_REVIEW','generation_observed'=>false,'closure_observed'=>true]]]]];
$s=MigrationDevReviewSummary::init($r);
foreach($pages as $page)MigrationDevReviewSummary::page($s,$page+['format'=>'DEV_COMPLETION_V1','approved'=>false],['table'=>$page['table'],'n'=>count($page['entries'])],$map);
MigrationDevReviewSummary::finish($s,$r,$map);
reviewYes($s['status']==='FINISHED'&&$s['tables']['inscripcions']['changed_columns']['antibug']===1
    &&$s['tables']['inscripcions']['changed_columns']['DNI']===1&&$s['tables']['inscripcions']['observed']['DEV_ONLY_EXCLUDED']===1
    &&$s['fiscal_by_row_status']['MATCH']['UNDATED_REFERENCE_REVIEW|NO_VALID_DATE|CLOSURE_OBSERVED']===1&&$s['approved_jobs']===0);
reviewYes(!str_contains(json_encode($s),'PRIVATE-'));
$r['tables']['inscripcions']['absent']=2;
reviewRefuses(fn()=>MigrationDevReviewSummary::finish($s,$r,$map),'SUMMARY_COUNT');
echo "DEV REVIEW SUMMARY CONTRACT PASS\n";
