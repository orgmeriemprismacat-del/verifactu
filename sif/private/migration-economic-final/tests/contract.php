<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(1);
define('PRISMA_MIGRATION_ANALYSIS',true);
define('PRISMA_BATCH_PRIVATE',true);
$private=dirname(__DIR__,2);
require_once $private.'/migration/lots/analysis-core.php';
require_once $private.'/migration/lots/document-plan.php';
require_once $private.'/migration-coverage/audit-support.php';
require_once $private.'/migration-coverage/coverage.php';
foreach(['economic','projection','runtime'] as $f)require_once $private.'/migration-economics/'.$f.'.php';
foreach(['batch','settlement','reconstruction','owners','schema','private-files','executor'] as $f)require_once dirname(__DIR__).'/'.$f.'.php';
$n=0;
function ok(bool $v,string $why):void{global $n;if(!$v)throw new RuntimeException($why);$n++;}
function reject(callable $fn,string $code):void{try{$fn();}catch(DomainException $e){ok($e->getMessage()===$code,$code);return;}throw new RuntimeException('Expected '.$code);}
$h=str_repeat('a',64);$b=str_repeat('b',64);$plans=[];for($i=1;$i<=7;$i++)$plans[]=str_repeat((string)$i,64);
$batch=['format'=>EconomicFinalBatch::FORMAT,'environment'=>'production','snapshot'=>$h,'prior_plans'=>$plans,'audit_report'=>$b,'reviewed_proofs'=>[$h]];
ok(EconomicFinalBatch::layout($batch)===$batch,'batch');
reject(fn()=>EconomicFinalBatch::layout(array_replace($batch,['reviewed_proofs'=>[$h,$h]])),'FINAL_DUPLICATE_PROOF');
reject(fn()=>EconomicFinalBatch::layout(array_replace($batch,['prior_plans'=>array_slice($plans,0,6)])),'FINAL_BATCH_CHAIN');
reject(fn()=>EconomicFinalBatch::layout(array_replace($batch,['environment'=>'development'])),'FINAL_BATCH_CHAIN');
$proof=['format'=>MigrationEconomic::PROOF_FORMAT,'reviewed'=>true,'reviewer'=>'contract test','reviewed_at'=>'2027-01-01 01:00:00','original_artifact'=>$b,
'artifact_kind'=>'REDSYS_SETTLEMENT','decision'=>['kind'=>'CHARGE','method'=>'REDSYS','ref'=>'000012345678','date'=>'2025-01-01 10:00:00','idpag'=>11,'amount'=>'60.00','parts'=>[['invoice'=>1,'line'=>1,'student'=>3,'amount'=>'60.00']]]];
ok(EconomicFinalBatch::proof($proof,$h)===$proof,'proof');reject(fn()=>EconomicFinalBatch::proof(array_replace($proof,['reviewed'=>false]),$h),'FINAL_ORIGINAL_REVIEW');
ok(EconomicFinalOwners::type($proof)==='factures','receipt role');
reject(fn()=>EconomicFinalOwners::type(['decision'=>['kind'=>'CREDIT']]),'FINAL_OWNER_NOT_SUPPORTED');
$a=MigrationEconomic::receipt($proof,$h);
$e=['kind'=>'EVENT','decision'=>$a];$s=['keys'=>[],'seen'=>[],'taken'=>[],'date_parts'=>[]];
EconomicFinalBatch::reserve($e,$s);ok($s['taken']['line'][1][1]===6000,'line caps');
reject(function()use($e,$s){EconomicFinalBatch::reserve($e,$s);},'FINAL_BATCH_DUPLICATE');
$e2=$e;$e2['decision']['ref']='12345678';$e2['decision']['proof']=$b;
reject(function()use($e2,$s){EconomicFinalBatch::reserve($e2,$s);},'ECON_RECEIPT_REUSED');
$e2['decision']['ref']='12345679';
reject(function()use($e2,$s){EconomicFinalBatch::reserve($e2,$s);},'FINAL_BATCH_SAME_DATE_AMOUNT');
$pay='00000000-0000-4000-8000-000000000001';$root='00000000-0000-4000-8000-000000000002';$doc='00000000-0000-4000-8000-000000000003';
$allocation=['UUID_PAYMENT'=>$pay,'UUID_FACTURA'=>$doc,'IMPORT_ASSIGNAT'=>'60.00','TIPUS_ASSIGNACIO'=>'INVOICE_PAYMENT','ESTAT'=>'CONFIRMED','TIPUS_MOVIMENT'=>'CHARGE','SOURCE_CHANNEL'=>'MIGRATION','IDEMPOTENCY_KEY'=>'MIG3|CHARGE|12345678','DATA_MOVIMENT'=>'2025-01-01 10:00:00','journal_type'=>'CHARGE','journal_evidence'=>$h,'journal_body'=>$b];
$movement=['UUID_MOVEMENT'=>$root,'UUID_PAYMENT'=>$pay,'UUID_FACTURA'=>$doc,'ID_FACTURA_LINIA'=>12,'MOVEMENT_TYPE'=>'EXTERNAL_ALLOCATION','CURRENCY'=>'EUR','UUID_CREDIT'=>null,'ID_INSC_DESTI'=>3,'IMPORT'=>'60.00','IDEMPOTENCY_KEY'=>'MIG3|CHARGE|12345678|ROOT|0'];
$r=EconomicFinalBatch::prior([$allocation],[$movement],[12=>1],$doc);ok($r['invoice']===6000&&$r['line'][1]===6000,'prior exact');
reject(fn()=>EconomicFinalBatch::prior([$allocation],[],[12=>1],$doc),'FINAL_PRIOR_ROOT_SUM');
reject(fn()=>EconomicFinalBatch::prior([$allocation],[array_replace($movement,['ID_FACTURA_LINIA'=>13])],[12=>1],$doc),'FINAL_PRIOR_ROOT_OWNER');
reject(fn()=>EconomicFinalBatch::prior([$allocation],[array_replace($movement,['IDEMPOTENCY_KEY'=>'OTHER'])],[12=>1],$doc),'FINAL_PRIOR_ROOT_OWNER');
reject(fn()=>EconomicFinalBatch::prior([array_replace($allocation,['journal_evidence'=>null])],[$movement],[12=>1],$doc),'FINAL_PRIOR_ALLOCATION_OWNER');
$hint=['id'=>1,'class'=>'REDSYS_SETTLEMENT_EVIDENCE_REQUIRED','method'=>'TPV','order_hint'=>'12345678','amount'=>'60.00','payment_date_hint'=>'2025-01-01 10:00:00'];
$counts=['source_rows'=>3,'REDSYS_SETTLEMENT_EVIDENCE_REQUIRED'=>2,'NO_SETTLEMENT_HINT'=>1];
$q=EconomicFinalBatch::queue([$hint,array_replace($hint,['id'=>2])],$counts);
ok(count($q['groups'])===1&&$q['groups'][0]['route']==='REVIEW_EXPLICIT_PARTS'&&$q['groups'][0]['apply_authorized']===false,'shared order');
reject(fn()=>EconomicFinalBatch::queue([$hint,$hint],$counts),'FINAL_CENSUS_DUPLICATE');
reject(fn()=>EconomicFinalBatch::queue([$hint],$counts),'FINAL_CENSUS_COUNT');
$observed=[];foreach(MigrationEconomicProjection::targets() as $t)$observed[]=$t+['count'=>0,'status'=>'EMPTY','apply_authorized'=>false];
$m=EconomicFinalSchema::matrix($observed);ok(count($m)===33,'matrix');
$campus=array_values(array_filter($m,fn($t)=>$t['name']==='uc106_campus_enrollment_binding'))[0];
ok($campus['schema_references'][0]['policy']==='OBSOLETE_DO_NOT_APPLY'&&$campus['ddl_authorized']===false,'campus obsolete');
$credit=array_values(array_filter($m,fn($t)=>$t['name']==='historical_compensation_fiscal_binding'))[0];ok($credit['execution_route']==='EXCLUDED_BY_USER','credit deferred');
$before=['kind'=>'BEFORE_PAYMENT','invoice'=>123,'decision'=>['proof'=>$h]];
ok(EconomicFinalBatch::role($before)==='factures'&&EconomicFinalBatch::eventKey($before)==='BEFORE_PAYMENT:123','before role');
$bridge=['kind'=>'BRIDGE','invoice'=>123,'decision'=>['proof'=>$h]];
EconomicFinalBatch::reserve($bridge,$s);ok(isset($s['keys']['BRIDGE:123']),'bridge cannot be payment');
echo "OK $n assertions\n";

