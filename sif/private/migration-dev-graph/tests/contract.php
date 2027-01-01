<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/graph.php';
require_once dirname(__DIR__).'/target.php';
require_once dirname(__DIR__,2).'/migration-coverage/coverage.php';
require_once dirname(__DIR__,2).'/migration-economics/economic.php';
$n=0;
function gassert(bool $ok):void{global $n;if(!$ok)throw new RuntimeException('graph assertion '.$n);$n++;}
function greject(callable $fn):void{try{$fn();}catch(DomainException){gassert(true);return;}throw new RuntimeException('expected graph rejection');}
$schema=['keys'=>['PRIMARY'=>['ID'],'uq_payment'=>['UUID_PAYMENT'],'uq_idempotency'=>['IDEMPOTENCY_KEY']],'auto'=>'ID'];
$r=['ID'=>'17','UUID_PAYMENT'=>'dev-payment','IDEMPOTENCY_KEY'=>'historical-A','IMPORT'=>'100.00','CREATED_AT'=>'2026-12-01'];
$ids=DevHistoricalGraph::identities('payment_transaction',$r,$schema);
gassert(count($ids)===2&&!in_array(['ID'=>'17'],$ids,true));
$existing=$r;$existing['ID']='829';$existing['UUID_PAYMENT']='prod-payment';$existing['CREATED_AT']='2027-01-01';
gassert(DevHistoricalGraphTarget::normalized('payment_transaction',$r,$schema)===DevHistoricalGraphTarget::normalized('payment_transaction',$existing,$schema));
$existing['IMPORT']='200.00';
gassert(DevHistoricalGraphTarget::normalized('payment_transaction',$r,$schema)!==DevHistoricalGraphTarget::normalized('payment_transaction',$existing,$schema));
$a=['UUID_PAYMENT'=>'dev-payment','UUID_FACTURA'=>'dev-invoice','TIPUS_ASSIGNACIO'=>'INVOICE_PAYMENT','IMPORT_ASSIGNAT'=>'60.00','ID'=>'1'];
$b=$a;$b['ID']='2';$b['UUID_FACTURA']='dev-invoice-2';$b['IMPORT_ASSIGNAT']='30.00';
$as=['keys'=>['PRIMARY'=>['ID']],'auto'=>'ID'];gassert(count(DevHistoricalGraph::identities('payment_allocation',$a,$as))===1);
gassert(DevHistoricalGraph::identities('payment_allocation',$a,$as)!==DevHistoricalGraph::identities('payment_allocation',$b,$as));
$payment=['table'=>'payment_transaction','row'=>$r+['TIPUS_MOVIMENT'=>'CHARGE']];
$nodes=[$payment,['table'=>'payment_allocation','row'=>$a],['table'=>'payment_allocation','row'=>$b]];
DevHistoricalGraph::validateEconomic($nodes);gassert(true);
$nodes[2]['row']['IMPORT_ASSIGNAT']='41.00';greject(fn()=>DevHistoricalGraph::validateEconomic($nodes));
$nodes[2]['row']['IMPORT_ASSIGNAT']='40.00';DevHistoricalGraph::validateEconomic($nodes);gassert(true);
$pay2=$payment;$pay2['row']['UUID_PAYMENT']='duplicate';$pay2['row']['DS_ORDER']='00123';$payment['row']['DS_ORDER']='123';
greject(fn()=>DevHistoricalGraph::validateEconomic([$payment,$pay2]));
gassert(DevHistoricalGraph::refKey(['UUID_PAYMENT'=>'P','ID_FACTURA_LINIA'=>'3'],['UUID_PAYMENT'=>'UUID_PAYMENT','ID_FACTURA_LINIA'=>'ID'])===['UUID_PAYMENT'=>'P','ID'=>'3']);
gassert(DevHistoricalGraph::refKey(['UUID_PAYMENT'=>null],['UUID_PAYMENT'=>'UUID_PAYMENT'])===null);
greject(fn()=>DevHistoricalGraphTarget::jsonReferences(['SNAPSHOT_JSON'=>'{"ID_FACTURA_LINIA":3}'],[['3','18']]));
DevHistoricalGraphTarget::jsonReferences(['SNAPSHOT_JSON'=>'{"amount":3}'],[['3','18']]);gassert(true);
$one=['x'=>['table'=>'payment_allocation','action'=>'INSERT','body'=>'hash']];
$two=$one;$two['x']['action']='EXISTS';
gassert(DevHistoricalGraphTarget::bodies($one)===DevHistoricalGraphTarget::bodies($two));
gassert(DevHistoricalGraphTarget::inserts($one)===1&&DevHistoricalGraphTarget::inserts($two)===0);
// Mapping of a shared allocation and a physical invoice-line reference.
class GraphDummyPDO extends PDO{public function __construct(){}}
$node=['table'=>'payment_allocation','row'=>$a];$m=['payment_allocation'=>$as];
$k=DevHistoricalGraph::key('payment_allocation',$a,$m);
$g=['edges'=>[$k=>[['P',['UUID_PAYMENT'=>'UUID_PAYMENT']],['F',['UUID_FACTURA'=>'UUID_FACTURA']]]]];
[$ok,$mapped]=DevHistoricalGraphTarget::joined(new GraphDummyPDO(),$node,$m,$g,['P'=>['UUID_PAYMENT'=>'prod-P'],'F'=>['UUID_FACTURA'=>'prod-F']],false);
gassert($ok&&$mapped['UUID_PAYMENT']==='prod-P'&&$mapped['UUID_FACTURA']==='prod-F'&&$mapped['IMPORT_ASSIGNAT']==='60.00');
[$ok,$mapped]=DevHistoricalGraphTarget::joined(new GraphDummyPDO(),$node,$m,$g,['P'=>['UUID_PAYMENT'=>'prod-P']],false);
gassert(!$ok);
define('PRISMA_BATCH_PRIVATE',true);$tasks=require dirname(__DIR__,2).'/migration-master/tasks.php';
foreach(['export','preview','apply','verify'] as $m)gassert($tasks['dev-graph-'.$m]['write']===($m==='apply'));
gassert($tasks['dev-graph-export']['env']===['development']&&$tasks['dev-graph-apply']['env']===['production']);
gassert(!in_array('factura',array_diff(DevHistoricalGraph::TABLES,DevHistoricalGraph::DOC),true));
echo "DEV graph contract: $n assertions PASS";
