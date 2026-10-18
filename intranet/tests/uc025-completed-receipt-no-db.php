<?php
declare(strict_types=1);
// Validates only the exact receipt method of the production class. No parser, upload, SQL or HTTP.
require dirname(__DIR__) . '/TpvReconciliationUpload.php';
$instance = (new ReflectionClass(TpvReconciliationUpload::class))->newInstanceWithoutConstructor();
$method = (new ReflectionClass(TpvReconciliationUpload::class))->getMethod('assertDiagnosticCompletion');
$rows = [['source_line'=>2,'ds_order'=>'000123AB','movement_type'=>'CHARGE','amount'=>'23.40','movement_date'=>'2026-10-16']];
$valid = ['_http_status'=>200,'ok'=>true,'status'=>'COMPLETED','creates_payments'=>false,'creates_invoices'=>false,
 'uuid_run'=>'00000000-0000-0000-0000-000000000010','idempotency_reused'=>false,
 'summary'=>['rows'=>1,'matched'=>0,'pending'=>0,'conflicts'=>0,'missing_source'=>1],
 'items'=>[['SOURCE_REFERENCE'=>'000123AB','RESULT'=>'MISSING_SOURCE','difference'=>['source_line'=>2,'movement_type'=>'CHARGE','amount'=>'23.40','movement_date'=>'2026-10-16']]]];
$passed=0;$failed=0;
try {$method->invoke($instance,$valid,$rows); echo "[PASS] coherent diagnostic\n";$passed++;}catch(Throwable $e){echo "[FAIL] coherent diagnostic ".$e->getMessage()."\n";$failed++;}
$cases=[];
$b=$valid;unset($b['uuid_run']);$cases['missing_uuid']=$b;
$b=$valid;$b['uuid_run']='invalid';$cases['invalid_uuid']=$b;
$b=$valid;$b['items']=[];$cases['missing_items']=$b;
$b=$valid;$b['summary']['rows']=2;$cases['wrong_row_count']=$b;
$b=$valid;$b['summary']['missing_source']=0;$cases['wrong_category_count']=$b;
$b=$valid;$b['items'][0]['RESULT']='MATCHED';$cases['item_result_mismatch']=$b;
$b=$valid;$b['items'][0]['SOURCE_REFERENCE']='DIFFERENT';$cases['wrong_source_order']=$b;
$b=$valid;$b['items'][0]['difference']['source_line']=3;$cases['wrong_source_line']=$b;
$b=$valid;$b['items'][0]['difference']['amount']='23.41';$cases['wrong_cents']=$b;
$b=$valid;unset($b['items'][0]['difference']);$cases['missing_difference']=$b;
$b=$valid;$b['idempotency_reused']='false';$cases['nonbool_reuse']=$b;
$b=$valid;unset($b['summary']);$cases['missing_summary']=$b;
foreach($cases as $name=>$case){try{$method->invoke($instance,$case,$rows);echo "[FAIL] $name accepted\n";$failed++;}catch(RuntimeException $e){if($e->getCode()===502){echo "[PASS] $name rejected 502\n";$passed++;}else {echo "[FAIL] $name code ".$e->getCode()."\n";$failed++;}}catch(Throwable $e){echo "[FAIL] $name wrong exception ".get_class($e)."\n";$failed++;}}
echo "UC025 completed receipt no DB: $passed PASS / $failed FAIL\n";
exit($failed===0?0:1);
