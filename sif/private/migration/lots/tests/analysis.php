<?php
declare(strict_types=1);
define('PRISMA_MIGRATION_ANALYSIS',true);
require dirname(__DIR__).'/analysis-core.php';
function ok(bool $pass):void{if(!$pass)throw new RuntimeException('check failed');}
function refused(callable $f,string $reason):void{try{$f();throw new LogicException('not refused');}catch(DomainException $e){ok($e->getMessage()===$reason);}}
$m=MigrationLiveAnalysis::map();ok(!isset($m['intranet'],$m['params'],$m['facts_rels'])&&count($m)>60);
ok($m['factures']['dest']==='gestio_dev'&&$m['inscripcions']['dest']==='web_dev');
$usage='GRANT USAGE ON *.* TO `reader`@`localhost`';$select='GRANT SELECT ON `gestio`.* TO `reader`@`localhost`';
MigrationLiveAnalysis::sourceGrants([$usage,$select]);
foreach(['GRANT ALL PRIVILEGES ON `gestio`.* TO `reader`@`localhost`','GRANT SELECT ON *.* TO `reader`@`localhost`','GRANT SELECT ON `web_dev`.* TO `reader`@`localhost`','GRANT `role` TO `reader`@`localhost`',$select.' WITH GRANT OPTION','GRANT SELECT, INSERT ON `gestio`.* TO `reader`@`localhost`'] as $bad)refused(fn()=>MigrationLiveAnalysis::sourceGrants([$usage,$select,$bad]),'SOURCE_GRANTS');
refused(fn()=>MigrationLiveAnalysis::sourceGrants([$usage]),'SOURCE_GRANTS');
ok(MigrationLiveAnalysis::after(['A'],['3'])===[' WHERE (`A`>?)',['3']]);
ok(MigrationLiveAnalysis::after(['A','B'],['3','x'])===[' WHERE (`A`>?) OR (`A`=? AND `B`>?)',['3','3','x']]);
ok(MigrationLiveAnalysis::filter(['A','B'],[['1','3'],['2','4']])===['(`A`,`B`) IN ((?,?),(?,?))',['1','3','2','4']]);
ok(MigrationLiveAnalysis::filter(['id'],[['1'],['2']])===['`id` IN (?,?)',['1','2']]);
$a=[['ID'=>'1','__digest'=>str_repeat('a',64)],['ID'=>'2','__digest'=>str_repeat('b',64)],['ID'=>'3','__digest'=>str_repeat('c',64)]];
$b=[['ID'=>1,'__digest'=>str_repeat('a',64)],['ID'=>2,'__digest'=>str_repeat('d',64)],['ID'=>9,'__digest'=>str_repeat('e',64)]];
ok(MigrationLiveAnalysis::tally($a,$b,['ID'],false)===['seen'=>3,'same'=>1,'missing'=>1,'different'=>1,'dev_only'=>0]);
ok(MigrationLiveAnalysis::tally($b,$a,['ID'],true)===['seen'=>3,'same'=>0,'missing'=>0,'different'=>0,'dev_only'=>1]);
refused(fn()=>MigrationLiveAnalysis::index([$a[0],$a[0]],['ID']),'DUPLICATE_KEY');
$proj=MigrationLiveAnalysis::projection(['pk'=>['ID'],'cols'=>['ID','OBS CERT']]);
ok(str_contains($proj,'IF(`OBS CERT` IS NULL,\'N\',CONCAT(\'V\',SHA2(')&&str_contains($proj,'AS `__digest`'));
$c=['run'=>'test-20261230','batch_rows'=>500,'budget_seconds'=>15,'reserve_minutes'=>239,'margin_percent'=>25,'fixed_minutes'=>null,'measured_rates'=>[]];MigrationLiveAnalysis::validate($c);
refused(fn()=>MigrationLiveAnalysis::validate(['batch_rows'=>501]+$c),'CONFIG');
refused(fn()=>MigrationLiveAnalysis::validate(['measured_rates'=>['rows'=>0]]+$c),'CONFIG');
ok(MigrationLiveAnalysis::deadline(['rows'=>600],['rows'=>10],$c)===241);
ok(MigrationLiveAnalysis::deadline(['rows'=>600,'invoices'=>1],['rows'=>10],$c)===null);
$row=MigrationLiveAnalysis::blank('web_dev');MigrationLiveAnalysis::add($row,MigrationLiveAnalysis::tally($a,$b,['ID'],false),false,1.0);MigrationLiveAnalysis::add($row,MigrationLiveAnalysis::tally($b,$a,['ID'],true),true,1.0);$row['status']='COMPLET';
$state=['started'=>'2026-12-30T00:00:00Z','phase'=>'finished','tables'=>['inscripcions'=>$row],'inventory'=>['gestio'=>['inscripcions'=>['estimate'=>3]],'web_dev'=>['inscripcions'=>['estimate'=>3]]],
'fiscal'=>['uncovered'=>2,'no_bridge'=>1,'error'=>0],'projections'=>['no_price'=>1,'unresolved'=>2,'error'=>0]];
$r=MigrationLiveAnalysis::report($state,$c);ok($r['complete']&&$r['go']==='NO_GO'&&$r['prod_web_source_rows']===3&&$r['units']===['rows'=>2,'invoices'=>2,'bridges'=>3,'projections'=>3]);ok($r['measured_minutes']===null&&$r['scenarios']['rapid']['dev_minutes']!==null);
$state['projections']['error']='TIMEOUT';$r=MigrationLiveAnalysis::report($state,$c);ok(!$r['complete']&&$r['scenarios']['rapid']['dev_minutes']===null);
$state['projections']['error']=0;$state['phase']='scan';$r=MigrationLiveAnalysis::report($state,$c);ok(!$r['complete']&&$r['measured_minutes']===null);
// No execution engine or public route is imported by the private analysis cron.
$cron=file_get_contents(dirname(__DIR__).'/analysis-cron.php');$db=file_get_contents(dirname(__DIR__).'/analysis-db.php');
ok(str_contains($cron,"PHP_SAPI!=='cli'||\$argc!==1")&&!str_contains($cron,'lotEngine(')&&!str_contains($cron,'lotControl('));
ok(!preg_match('/\b(?:INSERT INTO|UPDATE [a-z_`]+ SET|DELETE FROM|TRUNCATE TABLE|ALTER TABLE|CREATE TABLE|DROP TABLE)\b/i',$db));
echo "LIVE ANALYSIS CONTRACT PASS\n";
