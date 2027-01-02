<?php
declare(strict_types=1);
require_once dirname(__DIR__,2).'/migration/lots/initial-source.php';
require_once dirname(__DIR__,2).'/migration-coverage/coverage.php';
require_once dirname(__DIR__,2).'/migration-economics/economic.php';
require_once dirname(__DIR__).'/batch.php';
$n=0;
function legacyAssert(bool $ok):void{global $n;if(!$ok)throw new RuntimeException('contract #'.$n);$n++;}
function legacyReject(callable $fn):void{try{$fn();}catch(DomainException){legacyAssert(true);return;}throw new RuntimeException('expected rejection');}
$h=str_repeat('a',64);
$a=['kind'=>'CHARGE','method'=>'MANUAL','ref'=>'LEGACY-INVOICE-99','date'=>'2020-01-01 00:00:00','idpag'=>12,'amount'=>'100.00','parts'=>[['invoice'=>99,'line'=>1,'student'=>42,'amount'=>'100.00']],
    'legacy_policy'=>EconomicLegacySource::POLICY,'legacy_invoice'=>99,'legacy_source_digest'=>$h,'legacy_basis'=>'LEGACY_INVOICE_SIGN'];
$p=['format'=>EconomicLegacySource::PROOF,'policy'=>EconomicLegacySource::POLICY,'original_artifact'=>$h,'artifact_kind'=>'LEGACY_INVOICE_SIGN','decision'=>$a];
legacyAssert(EconomicFinalBatch::proof($p,$h)===$p);
legacyAssert(EconomicLegacySource::receipt($p,$h)['proof']===$h);
legacyAssert(MigrationEconomic::ref('MANUAL',$a['ref'])==='MANUAL:LEGACY-INVOICE-99');
legacyReject(fn()=>MigrationEconomic::ref('MANUAL','invented-bank-ref'));
legacyReject(fn()=>MigrationEconomic::receipt($p,$h));
foreach(['ref'=>'LEGACY-INVOICE-100','method'=>'REDSYS','legacy_basis'=>'DEV_HISTORICAL_LEDGER','legacy_source_digest'=>'bad','idpag'=>19680,'amount'=>'99.99'] as $k=>$v){$q=$p;$q['decision'][$k]=$v;legacyReject(fn()=>EconomicLegacySource::receipt($q,$h));}
$art=['policy'=>EconomicLegacySource::POLICY,'source_digest'=>$h,'invoice'=>99,'dev_graph'=>null,'bank_verified'=>false];
EconomicLegacySource::artifact($p,json_encode($art));legacyAssert(true);
$art['bank_verified']=true;legacyReject(fn()=>EconomicLegacySource::artifact($p,json_encode($art)));
legacyAssert(EconomicLegacySource::date('2020-01-01')==='2020-01-01 00:00:00');
legacyReject(fn()=>EconomicLegacySource::date('0000-00-00'));
$r=$p;$r['decision']['kind']='REFUND';$r['decision']+=['origin'=>42,'original'=>98,'rectifier'=>99,'beneficiary'=>'X','funds'=>['aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee'=>10000]];
legacyAssert(EconomicLegacySource::receipt($r,$h)['kind']==='REFUND');
$r['decision']['funds']=['aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee'=>9999];legacyReject(fn()=>EconomicLegacySource::receipt($r,$h));
$src=['id'=>'99','import'=>'100.00'];$a['legacy_source_digest']=MigrationInitialSource::invoice($src);
EconomicLegacySource::sourceCheck($src,$a);legacyAssert(true);
$src['import']='99.00';legacyReject(fn()=>EconomicLegacySource::sourceCheck($src,$a));
echo "DEV first accounting contract: $n assertions PASS\n";
