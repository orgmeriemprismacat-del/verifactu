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
$s=MigrationDevReviewSummary::init($r,3);
foreach($pages as $page)MigrationDevReviewSummary::page($s,$page+['format'=>'DEV_COMPLETION_V1','approved'=>false],['table'=>$page['table'],'n'=>count($page['entries'])],$map);
MigrationDevReviewSummary::finish($s,$r,$map);
reviewYes($s['status']==='FINISHED'&&$s['tables']['inscripcions']['changed_columns']['antibug']===1
    &&$s['tables']['inscripcions']['changed_columns']['DNI']===1&&$s['tables']['inscripcions']['observed']['DEV_ONLY_EXCLUDED']===1
    &&$s['fiscal_by_row_status']['MATCH']['UNDATED_REFERENCE_REVIEW|NO_VALID_DATE|CLOSURE_OBSERVED']===1&&$s['approved_jobs']===0);
reviewYes(!str_contains(json_encode($s),'PRIVATE-'));
$r['tables']['inscripcions']['absent']=2;
reviewRefuses(fn()=>MigrationDevReviewSummary::finish($s,$r,$map),'SUMMARY_COUNT');
echo "DEV REVIEW SUMMARY CONTRACT PASS\n";

$refs=MigrationDevReviewSummary::refs(['pages'=>[['table'=>'packs'],['table'=>'inscripcions'],['table'=>'calendaris'],['table'=>'factures']]]);
reviewYes(array_keys($refs)===[1,3]);
$agg=['new_fields'=>[],'document_format_hints'=>[],'economics'=>[],'usoc_evidence'=>[],'invoice'=>[]];
$en=MigrationDevReviewSummary::enrollment(['DNI'=>'12345678Z','A_PAGAR'=>'100.00','PAGAMENT'=>'32.25','TIPUS_DESC'=>'4','IDPAG'=>'15','FACTURA_RELACIONADA'=>'16'],['TIPUS_DOCUMENT'=>'NIE'],['projection'=>['lane'=>'SPECIAL_TERMS_REQUIRED']],$agg,MigrationDevReviewSummary::NEW_FIELDS,['affiliate'=>1]);
reviewYes($en['observed_difference_cents']===6775&&$en['format_hint']==='DNI_CHECKSUM_HINT'&&$en['new_fields']['TIPUS_DOCUMENT']['proposed_value']===null&&$en['usoc_evidence']==='USOC_AFFILIATE_EVIDENCE_UNVERIFIED'&&!$en['payment_or_debt_certified']);
$f=MigrationDevReviewSummary::invoice(['tipus'=>'A','any'=>'2025','ordre'=>'123','num'=>'A2025/123','generada'=>null,'factura_relacionada'=>'16','E_FACT'=>'1','import'=>'75.25'],[], $agg);
reviewYes($f['original_field_candidates']['NUM_SEQ']===123&&$f['original_field_candidates']['TOTAL_CENTS']===7525&&!$f['generation_date_observed']&&!$f['invoice_issued_certified']&&$f['sif_uuid_proposed']===null);
// DEV-only pages are not queried even when no connection is available.
reviewYes(MigrationDevReviewSummary::calculate($s,['direction'=>'dev'],['table'=>'inscripcions'],[],[],[],[])===[]);
reviewRefuses(fn()=>MigrationDevReviewSummary::calculate($s,['direction'=>'source'],['table'=>'packs'],[],[],[],[]),'SUMMARY_SCOPE');
echo "FOCUSED FIELD CALCULATION CONTRACT PASS\n";
final class FocusReviewStatement extends PDOStatement{
    function __construct(private array $data){}
    public function execute(?array $params=null):bool{return true;}
    public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args):array{return $this->data;}
    public function closeCursor():bool{return true;}
}
final class FocusReviewPDO extends PDO{
    public array $queries=[];
    public function __construct(private array $data){}
    public function inTransaction():bool{return true;}
    public function prepare(string $query,array $options=[]):PDOStatement|false{
        $this->queries[]=$query;return new FocusReviewStatement(array_shift($this->data));
    }
}
$m=['pk'=>['ID'],'cols'=>['ID','DNI','A_PAGAR','PAGAMENT','TIPUS_DESC','IDPAG','FACTURA_RELACIONADA'],'dest'=>'web_dev'];
$a=['ID'=>'17','DNI'=>'12345678Z','A_PAGAR'=>'90.01','PAGAMENT'=>'20.00','TIPUS_DESC'=>'0','IDPAG'=>'20','FACTURA_RELACIONADA'=>'30'];
$hash=MigrationDevCompletion::digest($a,$m);
$entry=['key'=>['17'],'source_hash'=>$hash,'dev_hash'=>$hash,'status'=>'MATCH','projection'=>['lane'=>'ACTIVE_LEGACY_TERMS_REVIEW']];
$source=new FocusReviewPDO([[$a]]);
$target=new FocusReviewPDO([[$a],[['ID'=>'17','TIPUS_DOCUMENT'=>null,'PAIS_EMISSOR_DOCUMENT'=>null,'PAIS_DOMICILI'=>null,'USOC_PAYMENT_MODEL'=>null]]]);
$summary=MigrationDevReviewSummary::init(['run'=>'fixture','manifest'=>'hash'],1);
$calc=MigrationDevReviewSummary::calculate($summary,['direction'=>'source','entries'=>[$entry]],['table'=>'inscripcions'],['inscripcions'=>$m],['gestio'=>$source,'web_dev'=>$target],MigrationDevReviewSummary::NEW_FIELDS,[]);
reviewYes($calc[0]['fresh']&&$calc[0]['calculation']['observed_difference_cents']===7001&&$calc[0]['approved']===false);
reviewYes(count($source->queries)===1&&count($target->queries)===2);
foreach([...$source->queries,...$target->queries] as $q)reviewYes(str_starts_with($q,'SELECT ')&&str_contains($q,'FROM inscripcions')||str_starts_with($q,'SELECT ')&&str_contains($q,'FROM '.chr(96).'inscripcions'.chr(96)));
$stale=$a;$stale['PAGAMENT']='30.00';
$source=new FocusReviewPDO([[$stale]]);$target=new FocusReviewPDO([[$a]]);
$calc=MigrationDevReviewSummary::calculate($summary,['direction'=>'source','entries'=>[$entry]],['table'=>'inscripcions'],['inscripcions'=>$m],['gestio'=>$source,'web_dev'=>$target],[],[]);
reviewYes(!$calc[0]['fresh']&&!isset($calc[0]['calculation'])&&$summary['calculation']['rows']['inscripcions']['LIVE_DRIFT_REVIEW']===1);
echo "FOCUSED PAGE READ AND DRIFT CONTRACT PASS\n";
