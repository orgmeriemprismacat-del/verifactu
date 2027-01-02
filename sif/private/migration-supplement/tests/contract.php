<?php
declare(strict_types=1);
require_once dirname(__DIR__,2).'/migration-dev-graph/bootstrap.php';
require_once dirname(__DIR__).'/supplement.php';
$n=0;
function heldAssert(bool $ok):void{global $n;if(!$ok)throw new RuntimeException('SUPPLEMENT_TEST');$n++;}
function heldReject(callable $f):void{try{$f();}catch(DomainException){heldAssert(true);return;}throw new RuntimeException('SUPPLEMENT_EXPECTED_HOLD');}
$m=['ID'=>'17','IDPAG'=>'23','ANY'=>'2009','DATA_INSC'=>'0000-00-00 00:00:00','FACTURA_RELACIONADA'=>null,'A_PAGAR'=>'90.00','PAGAMENT'=>'0.00','INSC CURS'=>'C','DATA_BAIXA'=>null,'TIPUS_INSC'=>'I'];
heldAssert(MigrationSupplement::member($m)['DATA_INSC']==='ZERO_DATE_PRESERVED');
heldAssert(MigrationSupplement::member($m)['A_PAGAR']===9000);
heldReject(fn()=>MigrationSupplement::member(array_replace($m,['ANY'=>'2026'])));
heldReject(fn()=>MigrationSupplement::member(array_replace($m,['DATA_INSC'=>'2009-01-01'])));
heldReject(fn()=>MigrationSupplement::member(array_replace($m,['FACTURA_RELACIONADA'=>'42'])));
heldReject(fn()=>MigrationSupplement::nodes(['rows'=>['x'=>['table'=>'payment_transaction','row'=>[]]],'edges'=>[]],MigrationSupplement::TABLES));
heldReject(fn()=>MigrationSupplement::nodes(['rows'=>['x'=>['table'=>'commercial_operation','row'=>[]]],'edges'=>['x'=>[['missing',[]]]]],MigrationSupplement::TABLES));
heldReject(fn()=>MigrationSupplement::input(['format'=>MigrationSupplement::INPUT],'test-run'));
heldReject(fn()=>MigrationSupplement::manifest(['format'=>MigrationSupplement::FORMAT],'test-run'));
define('HELD_TEST_MASTER',true);
$t=require dirname(__DIR__,2).'/migration-master/tasks.php';
heldAssert($t['dev-graph-supplement-export']['env']===['development']&&!$t['dev-graph-supplement-export']['write']);
heldAssert(!$t['dev-graph-supplement-preview']['write']&&$t['dev-graph-supplement-apply']['write']&&!$t['dev-graph-supplement-verify']['write']);
heldAssert($t['dev-graph-supplement-apply']['mode']===['mode','APPLY']);
echo "Held supplement contract: $n PASS\n";
