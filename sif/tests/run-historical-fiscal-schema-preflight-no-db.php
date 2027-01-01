<?php
declare(strict_types=1);
require __DIR__.'/../src/Database/HistoricalFiscalSchemaPreflight.php';

use Prisma\Sif\Database\HistoricalFiscalSchemaPreflight as H;
$n=0;
function check(bool $ok,string $label):void{
    global $n;
    if(!$ok)throw new RuntimeException($label);
    ++$n;
}
$types=[];$cols=[];$keys=[];$defs=[];
$put=static function(string $t,string $kind,array $c,array $k=[])use(&$types,&$cols,&$keys):void{
    $types[$t]=$kind;$cols[$t]=$c;$keys[$t]=$k;
};
$inspect=static function()use(&$types,&$cols,&$keys,&$defs):array{return H::evaluate($types,$cols,$keys,$defs);};
$ready=static fn(array $c):bool=>!in_array(false,$c,true);
check($ready($inspect()),'DEV no installed historical family is compatible');
$put('enrollment_fund_movement','BASE TABLE',H::MOVEMENT,['UUID_MOVEMENT']);
$put('historical_fund_fiscal_link','BASE TABLE',H::LINK,['UUID_MOVEMENT']);
check(!$inspect()['historical_link_schema'],'PROD table-only reproduces missing view');
$put('enrollment_fund_movement_fiscal','VIEW',H::VIEWS['enrollment_fund_movement_fiscal']);
check($ready($inspect()),'root-only complete, later features absent');
$types['enrollment_fund_movement_fiscal']='BASE TABLE';
check(!$inspect()['historical_link_schema'],'wrong object type rejected');
$types['enrollment_fund_movement_fiscal']='VIEW';
$cols['historical_fund_fiscal_link']=array_diff(H::LINK,['UUID_FACTURA']);
check(!$inspect()['historical_link_schema'],'missing link column rejected');
$cols['historical_fund_fiscal_link']=H::LINK;
$keys['historical_fund_fiscal_link']=[];
check(!$inspect()['historical_link_schema'],'missing unique join key rejected');
$keys['historical_fund_fiscal_link']=['UUID_MOVEMENT'];
$put('historical_fund_fiscal_slice','BASE TABLE',H::SLICE,['UUID_MOVEMENT,ID_FACTURA_LINIA']);
check(!$inspect()['historical_slice_schema'],'base slices without views blocked');
foreach(['historical_fund_fiscal_binding','enrollment_fund_movement_fiscal_attribution'] as $v)$put($v,'VIEW',H::VIEWS[$v]);
check($ready($inspect()),'complete slice without logical migration allowed');
$cols['historical_fund_fiscal_slice'][]='UUID_LOT';
$keys['historical_fund_fiscal_slice'][]='UUID_LOT';
check(!$inspect()['historical_logical_lot_schema'],'logical columns without views detected');
$put('enrollment_fund_movement_provenance','BASE TABLE',[...H::PROVENANCE,'SOURCE_FISCAL_LINE_ID','SOURCE_FISCAL_SCOPE'],
    ['UUID_MOVEMENT,UUID_SOURCE_MOVEMENT,RELATION_TYPE,SOURCE_FISCAL_SCOPE']);
foreach(['enrollment_fund_movement_logical_lot','enrollment_fund_provenance_logical_lot'] as $v)$put($v,'VIEW',H::VIEWS[$v]);
check($ready($inspect()),'logical group complete');
$put('historical_compensation_fiscal_binding','BASE TABLE',H::COMPENSATION,['UUID_MOVEMENT']);
$defs['enrollment_fund_movement_fiscal']='select from historical_fund_fiscal_link';
check(!$inspect()['historical_compensation_schema'],'stale December 28 root would hide compensation');
$defs['enrollment_fund_movement_fiscal'].=' join historical_compensation_fiscal_binding';
check($ready($inspect()),'compensation extension visible');
$put('historical_fund_consumption_scope','BASE TABLE',H::SCOPE,['PROVENANCE_ID']);
$defs['enrollment_fund_provenance_logical_lot']='select from enrollment_fund_movement_provenance join historical_fund_fiscal_slice';
check(!$inspect()['historical_consumption_scope_schema'],'stale provenance would hide scoped consumption');
$defs['enrollment_fund_provenance_logical_lot'].=' join historical_fund_consumption_scope';
check($ready($inspect()),'both historic extensions coexist');
unset($types['enrollment_fund_movement_logical_lot']);
check(!$inspect()['historical_logical_lot_schema'],'one logical view missing');
$types['enrollment_fund_movement_logical_lot']='VIEW';
$cols['enrollment_fund_movement_fiscal_attribution']=array_diff(H::VIEWS['enrollment_fund_movement_fiscal_attribution'],['ORIGINAL_AMOUNT']);
check(!$inspect()['historical_slice_schema'],'old attribution shape rejected');
$cols['enrollment_fund_movement_fiscal_attribution']=H::VIEWS['enrollment_fund_movement_fiscal_attribution'];
check($ready($inspect()),'complete contract restored');
check(count(H::diagnosticKeys())===7,'bounded diagnostic whitelist');
$sql=file_get_contents(__DIR__.'/../database/repairs/2027_01_01_pay_prod_historical_fiscal_views.sql');
check(is_string($sql)&&substr_count($sql,'PREPARE hf_stmt FROM')===5,'five view-only repair steps');
check(!preg_match('/^\s*(?:INSERT|UPDATE|DELETE|ALTER|DROP|TRUNCATE|CREATE TABLE|CREATE TRIGGER|USE)\s/im',$sql),'no business or schema table mutations');
check(str_contains($sql,"IF(DATABASE()='factures',GET_LOCK")&&substr_count($sql,'IF(@hf_ready AND')===5,'schema/lock/shape gate for every DDL');
check(str_contains($sql,'CONVERT(c.UUID_FACTURA USING utf8mb4)')&&str_contains($sql,'COALESCE(p.SOURCE_FISCAL_LINE_ID,h.ID_FACTURA_LINIA)'),'both optional extensions preserved');
$worker=file_get_contents(__DIR__.'/../scripts/process-redsys-callback-queue.php');
check(strpos($worker,'HistoricalFiscalSchemaPreflight::inspect($db)')<strpos($worker,'$worker->runOneForDsOrder'),'gate before the job claim');
require __DIR__.'/../src/Service/RedsysQueueCronRunRecorder.php';
$r=new ReflectionMethod(Prisma\Sif\Service\RedsysQueueCronRunRecorder::class,'classify');
$out=$r->invoke(null,json_encode(['ok'=>false,'stage'=>'WORKER_SETUP_HISTORICAL_SCHEMA',
    'setup_historical_failed_checks'=>['historical_link_schema','sensitive-invalid-value']]),'2027-01-01T00:00:00Z','production');
check($out['stage']==='WORKER_SETUP_HISTORICAL_SCHEMA'&&$out['setup_historical_failed_checks']===['historical_link_schema'],'sanitized private cron report');
echo "PASS $n historical fiscal schema checks\n";
