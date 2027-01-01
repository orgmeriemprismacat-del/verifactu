<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/dev-check.php';
require_once dirname(__DIR__,3).'/src/autoload.php';
require_once dirname(__DIR__,2).'/checkout-release/inc/PackNormalizedCommercialSnapshot.php';
$checks=0;
function ck(bool $b,string $label):void{global $checks;if(!$b)throw new RuntimeException($label);++$checks;}
function deny(callable $fn):void{try{$fn();}catch(DomainException|RuntimeException $e){ck(true,'denied');return;}throw new RuntimeException('Expected denial');}
$c=['idpag'=>12,'pack_id'=>7,'lines'=>[
 ['id'=>10,'base_cents'=>9000,'fee_cents'=>0,'before_a_pagar_cents'=>9000,'before_pagament_cents'=>0,'proposed_pagament_cents'=>0,'after_a_pagar_cents'=>6750],
 ['id'=>11,'base_cents'=>7000,'fee_cents'=>0,'before_a_pagar_cents'=>3000,'before_pagament_cents'=>0,'proposed_pagament_cents'=>0,'after_a_pagar_cents'=>5250],
 ],'totals'=>['before_a_pagar_cents'=>12000]];
$g=['inv'=>[],'moves'=>[],'payments'=>[],'alloc'=>[],'intents'=>[],'rect'=>[],'edges'=>[],'immutable'=>'f'];
ck(PackFinalReconciliation::transfers($c,$g)===[],'unpaid empty graph');
$c['transfers']=[];$c['fiscal_sha256']='f';$c['original_movements_sha256']=PackFinalPlan::hash([]);
PackFinalReconciliation::verify($c,$g,[]);ck(true,'unpaid receipt proof');
$bad=$g;$bad['immutable']='other';deny(fn()=>PackFinalReconciliation::verify($c,$bad,[]));
$bad=$g;$bad['intents']=[['STATUS'=>'PENDING']];deny(fn()=>PackFinalReconciliation::transfers($c,$bad));
$rows=[['ID'=>'10','IDPAG'=>'12','A_PAGAR'=>'67.50','OBSERVACIONS'=>'original'],
       ['ID'=>'11','IDPAG'=>'12','A_PAGAR'=>'52.50','OBSERVACIONS'=>'PACK|7']];
$c['web_proof']=array_map(fn($r)=>['observations_sha256'=>hash('sha256',$r['OBSERVACIONS'])],$rows);
$p=PackFinalExecutor::payload($c,[]);
ck(PackNormalizedCommercialSnapshot::needsOverlay($rows),'historical snapshot missing');
$out=PackNormalizedCommercialSnapshot::overlay($rows,12,$p);
ck(!PackNormalizedCommercialSnapshot::needsOverlay($out),'new metadata consistent');
ck(str_contains($out[0]['OBSERVACIONS'],'PACK_TOTAL|67.50'),'normalized price');
ck(str_contains($out[0]['OBSERVACIONS'],'original'),'original non-price tokens retained');
ck($rows[0]['OBSERVACIONS']==='original','source unchanged');
$bad=$rows;$bad[1]['A_PAGAR']='52.51';deny(fn()=>PackNormalizedCommercialSnapshot::overlay($bad,12,$p));
$bad=$rows;$bad[0]['OBSERVACIONS']='changed';deny(fn()=>PackNormalizedCommercialSnapshot::overlay($bad,12,$p));
deny(fn()=>PackNormalizedCommercialSnapshot::overlay([$rows[0]],12,$p));
ck(PackFinalExecutor::samePayload(['z'=>1,'a'=>[2]],['a'=>[2],'z'=>1]),'JSON key order');
$paidCase=$c;
$paidCase['lines'][0]['before_pagament_cents']=9000;$paidCase['lines'][0]['proposed_pagament_cents']=6750;
$paidCase['lines'][1]['before_pagament_cents']=3000;$paidCase['lines'][1]['proposed_pagament_cents']=5250;
$invoice='invoice';$receipt='receipt';$root1='1a111111-1111-4111-8111-111111111111';$root2='2a222222-2222-4222-8222-222222222222';
$paidGraph=$g;$paidGraph['inv']=[$invoice];$paidGraph['headers']=[['UUID_FACTURA'=>$invoice,'TOTAL'=>'120.00']];
$paidGraph['relations']=[];$paidGraph['lines']=[
    ['ID'=>'1','SOURCE_TYPE'=>'INSCRIPCIO','SOURCE_ID'=>'10','TOTAL'=>'90.00'],['ID'=>'2','SOURCE_TYPE'=>'INSCRIPCIO','SOURCE_ID'=>'11','TOTAL'=>'30.00']];
$paidGraph['payments']=[['UUID_PAYMENT'=>$receipt,'TIPUS_MOVIMENT'=>'CHARGE','ESTAT'=>'CONFIRMED','METODE'=>'MANUAL','IMPORT'=>'120.00','IDPAG'=>'12']];
$paidGraph['alloc']=[['UUID_PAYMENT'=>$receipt,'UUID_FACTURA'=>$invoice,'IMPORT_ASSIGNAT'=>'120.00']];
$root=static fn($u,$id,$line,$amount)=>['UUID_MOVEMENT'=>$u,'MOVEMENT_TYPE'=>'EXTERNAL_ALLOCATION','UUID_PAYMENT'=>$receipt,'UUID_FACTURA'=>$invoice,
    'ID_FACTURA_LINIA'=>(string)$line,'ID_INSC_DESTI'=>(string)$id,'ID_INSC_ORIGEN'=>null,'REVERSES_UUID_MOVEMENT'=>null,'IMPORT'=>$amount,'CURRENCY'=>'EUR'];
$paidGraph['moves']=[$root($root1,10,1,'90.00'),$root($root2,11,2,'30.00')];
$paidCase['transfers']=PackFinalReconciliation::transfers($paidCase,$paidGraph);
ck($paidCase['transfers']===[['from'=>10,'to'=>11,'cents'=>2250,'root'=>$root1,'invoice'=>$invoice]],'same-invoice direct transfer');
$paidCase['original_movements_sha256']=PackFinalPlan::hash($paidGraph['moves']);$paidCase['fiscal_sha256']='f';
[$afterGraph,$created]=PackFinalDevCheck::projected($paidCase,$paidGraph);
PackFinalReconciliation::verify($paidCase,$afterGraph,$created);ck(true,'original graph plus exact neutral transfer');
ck(count($paidGraph['moves'])===2&&count($afterGraph['moves'])===3,'DEV projection does not mutate observed graph');
$bad=$afterGraph;$bad['edges'][0]['UUID_SOURCE_MOVEMENT']=$root2;deny(fn()=>PackFinalReconciliation::verify($paidCase,$bad,$created));
$bad=$afterGraph;$bad['moves'][2]['IDEMPOTENCY_KEY']='foreign';deny(fn()=>PackFinalReconciliation::verify($paidCase,$bad,$created));
$bad=$afterGraph;$bad['edges'][0]['RELATION_TYPE']='OTHER';deny(fn()=>PackFinalReconciliation::verify($paidCase,$bad,$created));
$bad=$afterGraph;$bad['moves'][2]['UUID_CREDIT']='foreign';deny(fn()=>PackFinalReconciliation::verify($paidCase,$bad,$created));
$bad=$paidGraph;$bad['moves'][0]['UUID_MOVEMENT']='not-uuid';deny(fn()=>PackFinalReconciliation::transfers($paidCase,$bad));
$bad=$paidGraph;$bad['lines'][1]['SOURCE_ID']='99';deny(fn()=>PackFinalReconciliation::transfers($paidCase,$bad));
$bad=$paidGraph;$bad['payments'][0]['IMPORT']='119.99';deny(fn()=>PackFinalReconciliation::transfers($paidCase,$bad));
// Dedicated read-only runtime admission: existing test transport / QR states
// do not need to be disabled for a DB observer. No env flags are changed.
require_once dirname(__DIR__,3).'/config/SifDatabaseCredentialBoundary.php';
if(!defined('PRISMA_BATCH_PRIVATE'))define('PRISMA_BATCH_PRIVATE',true);
require_once dirname(__DIR__,2).'/migration/incremental-dev/panell/web-scope.php';
$bundle=static fn(string $schema)=>['dsn'=>'mysql:host=localhost;dbname='.$schema.';charset=utf8mb4','user'=>$schema.'_fixture','password'=>$schema.'_fixture_pw'];
$cfg=['env'=>'development','db'=>$bundle('sif_dev'),'legacy_db'=>$bundle('web_dev'),'legacy_intranet_db'=>$bundle('intra_dev'),'aeat'=>['production_enabled'=>false,'send_enabled'=>false],'documents'=>['fiscal_qr_enabled'=>false]];
foreach([false,true] as $aeat)foreach([false,true] as $qr){
    $runtime=$cfg;$runtime['aeat']['send_enabled']=$aeat;$runtime['documents']['fiscal_qr_enabled']=$qr;
    ck(PackFinalDevCheck::runtimePolicy('development',$runtime,'0')===['aeat_enabled'=>$aeat,'fiscal_qr_enabled'=>$qr,'production_aeat_enabled'=>false],'DEV read only permits existing test flags');
}
foreach(['production','preproduction','local','test',false] as $env)deny(fn()=>PackFinalDevCheck::runtimePolicy($env,$cfg,'0'));
$bad=$cfg;$bad['env']='production';deny(fn()=>PackFinalDevCheck::runtimePolicy('development',$bad,'0'));
deny(fn()=>PackFinalDevCheck::runtimePolicy('development',$cfg,'1'));
deny(fn()=>PackFinalDevCheck::runtimePolicy('development',$cfg,'invalid'));
$bad=$cfg;$bad['aeat']['production_enabled']=true;deny(fn()=>PackFinalDevCheck::runtimePolicy('development',$bad,'0'));
$bad=$cfg;$bad['legacy_db_profile']='writer';deny(fn()=>PackFinalDevCheck::runtimePolicy('development',$bad,'0'));
$bad=$cfg;$bad['shared_dev_owner']='FAC044';deny(fn()=>PackFinalDevCheck::runtimePolicy('development',$bad,'0'));
ck(array_keys(PackFinalDevCheck::connectionBundles($cfg,$bundle('gestio_dev')))===['gestio_dev','web_dev','sif_dev'],'read-only scope exact DEV');
foreach(['gestio','factures','web_pre','web','sif_pre'] as $schema){
    deny(fn()=>PackFinalDevCheck::connectionBundles($cfg,$bundle($schema)));
}
$bad=$cfg;$bad['legacy_db']=$bundle('gestio');deny(fn()=>PackFinalDevCheck::connectionBundles($bad,$bundle('gestio_dev')));
$bad=$cfg;$bad['db']=$bundle('factures');deny(fn()=>PackFinalDevCheck::connectionBundles($bad,$bundle('gestio_dev')));
echo "PACK final executor pure: $checks PASS / 0 FAIL\n";
