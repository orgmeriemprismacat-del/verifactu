<?php
declare(strict_types=1);
define('PRISMA_MIGRATION_ANALYSIS',true);
require_once dirname(__DIR__).'/initial-execution-check.php';
function execCheck(bool $ok):void{if(!$ok)throw new RuntimeException('contract');}
$g=['group'=>'P:9'];
$r=['ID'=>'1','IDPAG'=>'9','ANY'=>'2024','MES'=>'04','CURS'=>'C','TIPUS_INSC'=>'I','TIPUS_DESC'=>'0','DATA_INSC'=>'2024-01-01 01:00:00',
    'A_PAGAR'=>'40.00','DATA_BAIXA'=>null,'FRACCIONAT'=>'0','INSC CURS'=>'1'];
$key=MigrationLiveAnalysis::key($r,['ANY','MES','CURS']);
$courses=[$key=>['n'=>'1','price_id'=>'3']];
$prices=['3'=>['amount'=>4000,'from'=>'2023-01-01 00:00:00','to'=>null]];
$route=fn($r,$group=null,$p=null)=>MigrationInitialExecutionCheck::route($group??$g,[$r],$courses,$p??$prices);
execCheck($route($r)==='ORDINARY_DATED_TARIFF_NO_PROMO_SNAPSHOT_CANDIDATE');
execCheck($route(['TIPUS_DESC'=>'11']+$r)==='PROMOTION_TEMPORAL_OR_STACKED_PROOF_REQUIRED');
execCheck($route(['TIPUS_DESC'=>'4']+$r)==='USOC_MODEL_AND_TERMS_REQUIRED');
execCheck($route(['TIPUS_DESC'=>'1']+$r)==='LEGACY_DISCOUNT_TARIFF_REVIEW');
execCheck($route(['TIPUS_INSC'=>'G']+$r)==='GROUP_QUOTE_AND_PAYER_REQUIRED');
execCheck($route(['TIPUS_INSC'=>'P']+$r)==='PACK_MEMBERS_AND_TERMS_REQUIRED');
execCheck($route(['TIPUS_INSC'=>'R']+$r)==='GIFT_ORIGIN_REVIEW');
execCheck($route($r,['group'=>'I:1'])==='PAYMENT_SCOPE_REVIEW');
execCheck($route(['A_PAGAR'=>'41.00']+$r)==='ORDINARY_ORIGINAL_TERMS_REVIEW');
execCheck($route($r,$g,['3'=>['to'=>'2023-12-31 23:59:59']+$prices['3']])==='ORDINARY_ORIGINAL_TERMS_REVIEW');
$meta=['engine'=>'InnoDB','triggers'=>0,'pk'=>['ID'],'cols'=>['ID'=>['IS_NULLABLE'=>'NO','COLUMN_DEFAULT'=>null,'EXTRA'=>''],'extra'=>['IS_NULLABLE'=>'NO','COLUMN_DEFAULT'=>null,'EXTRA'=>'']]];
execCheck(MigrationInitialExecutionCheck::structure($meta,['pk'=>['ID'],'cols'=>['ID']])===['REQUIRED_NEW_COLUMN:extra']);
execCheck(MigrationInitialExecutionCheck::structure($meta,['pk'=>['ID'],'cols'=>['ID']],false)===['SOURCE_COLUMN_DRIFT']);
execCheck(MigrationInitialExecutionCheck::structure(null)===['MISSING_OR_INVISIBLE']);
$cron=file_get_contents(dirname(__DIR__).'/initial-execution-check-cron.php');
$helper=file_get_contents(dirname(__DIR__).'/initial-execution-check.php');
execCheck(!str_contains($cron,'lotEngine(')&&!str_contains($cron,'MigrationAnalysisDb::open(')&&!str_contains($cron,'prodConnections(')
    &&str_contains($cron,"'approved_invoices'=>0")&&str_contains($cron,"'write_seconds'=>null")
    &&!preg_match('/\b(?:FROM|JOIN)\s+`?(?:web_dev|sif_dev|gestio_dev|facts_rels)\b/i',$helper));
echo "PASS readiness contracts: source-based projection routes, nullable price end, structure, no approvals or execution\n";
$deadline=MigrationInitialExecutionCheck::deadline(329801,700,['reserve_minutes'=>239,'fixed_minutes'=>null,'margin_percent'=>25],new DateTimeImmutable('2026-12-31 06:00:00',new DateTimeZone('Europe/Madrid')));
execCheck($deadline['required_effective_rows_per_second']>8&&$deadline['required_effective_rows_per_second']<9&&$deadline['measured_write_rate']===null&&$deadline['excludes_unresolved_sif']);

execCheck($route($r,$g,['3'=>['from'=>'2024-01-01 00:01:00']+$prices['3']])==='ORDINARY_ORIGINAL_TERMS_REVIEW');
execCheck(MigrationInitialExecutionCheck::explainResult(1792)==='EXPLAIN_NOT_VERIFIED_READ_ONLY');
execCheck(MigrationInitialExecutionCheck::explainResult(1142)==='EXPLAIN_REVIEW_1142');
execCheck(MigrationInitialExecutionCheck::explainResult(null)==='EXPLAIN_OK');
execCheck(MigrationInitialSource::sessionProfile(['cs'=>'utf8mb4','fk'=>'1','uq'=>'1','modes'=>'NO_ENGINE_SUBSTITUTION'])===['utf8mb4'=>true,'foreign_keys'=>true,'unique_checks'=>true,'strict'=>false]);
execCheck(!in_array(false,MigrationInitialSource::sessionProfile(['cs'=>'utf8mb4','fk'=>1,'uq'=>1,'modes'=>'NO_ENGINE_SUBSTITUTION,STRICT_TRANS_TABLES']),true));
execCheck(str_contains($helper,'EXPLAIN INSERT INTO')&&str_contains($helper,'EXPLAIN UPDATE')&&!str_contains($helper,'SET TRANSACTION READ WRITE'));
echo "PASS isolated EXPLAIN classification, strict session contract, original WEB day tariff\n";

require_once dirname(__DIR__).'/initial-reconciliation-report.php';
$projection=MigrationInitialReconciliationReport::projections(
    ['intra_cur010_specialist_academic'=>['cols'=>['actor'=>[]]],'uc091_group_quote_snapshot'=>['cols'=>['IDPAG'=>[]]]],
    ['intra_cur010_specialist_academic'=>0,'uc091_group_quote_snapshot'=>1],[]);
execCheck($projection['intra_cur010_specialist_academic']['status']==='EMPTY_NOT_AUTOMATIC_BACKFILL'&&!$projection['intra_cur010_specialist_academic']['approved']);
execCheck($projection['uc091_group_quote_snapshot']['status']==='PREEXISTING_REVIEW'&&!$projection['uc091_group_quote_snapshot']['approved']);
execCheck($projection['fact_rels']['status']==='STRUCTURE_REVIEW');
execCheck(str_contains($cron,'MigrationInitialReconciliationReport::observe')&&!str_contains(file_get_contents(dirname(__DIR__).'/initial-reconciliation-report.php'),'prodBulkInsert('));
echo "PASS projection inventory does not synthesize operations or apply\n";

$r=MigrationInitialReconciliation::class;
$cols=['ID','ANTIBUG','TITLE'];$epochs=['ANTIBUG'=>'__prisma_epoch_0'];
$x=['ID'=>'1','ANTIBUG'=>'2026-01-01 09:00:00','TITLE'=>'catalog','__prisma_epoch_0'=>'1767254400.000000'];
$y=$x;$y['ANTIBUG']='2026-01-01 08:00:00';$y['__prisma_epoch_0']='1767254400';
$d=$r::rowDiagnostic($x,$y,$cols,$epochs);
execCheck($d['kind']==='SAME_INSTANT_TIMESTAMP_DISPLAY_ONLY'&&$d['antibug_only']&&$d['timestamp_evidence']['ANTIBUG']==='SAME_EPOCH');
$z=$x;$z['__prisma_epoch_0']='1767250800';
$d=$r::rowDiagnostic($x,$z,$cols,$epochs);
execCheck($d['kind']==='HIDDEN_EPOCH_DIFFERENCE'&&$d['hidden_epoch_mismatch']&&$d['offsets']['ANTIBUG']==='-3600');
$y['TITLE']='different';
execCheck($r::rowDiagnostic($x,$y,$cols,$epochs)['kind']==='NON_TIMESTAMP_DIFFERENCE');
$y=$x;$y['ANTIBUG']='2026-01-01 08:00:00';$y['__prisma_epoch_0']='0';
execCheck($r::rowDiagnostic($x,$y,$cols,$epochs)['kind']==='TIMESTAMP_STORAGE_OR_UNVERIFIED_DIFFERENCE');
execCheck(str_contains($r::selectColumns($cols,$epochs),'CAST(UNIX_TIMESTAMP(`ANTIBUG`) AS CHAR)')&&!str_contains($r::selectColumns($cols,$epochs),'FOR UPDATE'));
$sum=$r::emptyDiagnostic();$one=$sum;$one['rows']['SAME']=1;$one['difference_columns']['ANTIBUG']=2;
execCheck($r::mergeDiagnostic($one,$one)['difference_columns']['ANTIBUG']===4);
execCheck($r::mergeDiagnostic($one,$one)['rows']['SAME']===2);
$old=['ID'=>'11','DNI'=>'TEST-PROOF','ANY'=>'2026','CURS'=>'1','MES'=>'1','Grup'=>'A','DATA_INSC'=>'2026-01-01 00:00:00','DATA_BAIXA'=>'2026-02-01 00:00:00','IDPAG'=>'7','FACTURA_RELACIONADA'=>'0','A_PAGAR'=>'100.00','PAGAMENT'=>'0.00'];
$new=array_replace($old,['ID'=>'12','CURS'=>'2','DATA_INSC'=>'2026-02-02 00:00:00','DATA_BAIXA'=>null,'IDPAG'=>'8']);
$change=['SOURCE_COURSE_KEY'=>'2026101A','TARGET_COURSE_KEY'=>'2026201A','SOURCE_ENROLLED_AT'=>$old['DATA_INSC'],'TARGET_ENROLLED_AT'=>$new['DATA_INSC'],'SOURCE_CANCELLED_AT'=>$old['DATA_BAIXA'],'SOURCE_IDPAG_SNAPSHOT'=>'7','TARGET_IDPAG_SNAPSHOT'=>'8','SOURCE_INVOICE_REF_SNAPSHOT'=>null,'TARGET_INVOICE_REF_SNAPSHOT'=>null,'SOURCE_AMOUNT_SNAPSHOT'=>'100.00','TARGET_AMOUNT_SNAPSHOT'=>'100.00','TARGET_PAID_SNAPSHOT'=>'0.00','SIF_SYNC_STATUS'=>'NOT_WRITTEN','FINANCIAL_REVIEW_STATUS'=>'NOT_RECONCILED'];
execCheck(MigrationInitialReconciliationReport::changeComparison($change,$old,$new)===[]);
$change['TARGET_PAID_SNAPSHOT']='10.00';
execCheck(MigrationInitialReconciliationReport::changeComparison($change,$old,$new)===['snapshot_TARGET_PAID_SNAPSHOT']);
execCheck(MigrationInitialReconciliationReport::changeComparison($change,null,$new)===['missing_original_enrollment']);
echo "PASS timestamp representation vs stored epoch and historical source snapshots (no approvals)\n";
