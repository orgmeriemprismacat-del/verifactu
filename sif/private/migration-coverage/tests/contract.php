<?php
declare(strict_types=1);
// No database: validate observation policies and the real canonical comparison.
if(PHP_SAPI!=='cli')exit(1);
define('PRISMA_MIGRATION_ANALYSIS',true);
define('PRISMA_BATCH_PRIVATE',true);
$root=dirname(__DIR__,2);
require_once $root.'/migration/lots/analysis-db.php';
require_once $root.'/migration/lots/initial-source.php';
require_once dirname(__DIR__).'/audit-support.php';
require_once dirname(__DIR__).'/coverage.php';

$n=0;
function ok(bool $v,string $why): void {
    global $n;if(!$v)throw new RuntimeException($why);$n++;
}
function rejects(callable $f,string $code):void{
    try{$f();}catch(DomainException $e){ok($e->getMessage()===$code,$code);return;}
    throw new RuntimeException('Expected failure '.$code);
}
$raw=json_decode(file_get_contents(dirname(__DIR__).'/catalog.json'),true,64,JSON_THROW_ON_ERROR);
$map=json_decode(file_get_contents($root.'/migration/incremental-dev/panell/mapa.json'),true,64,JSON_THROW_ON_ERROR);
$pol=MigrationCoverage::catalog($raw,$map);
ok(count($pol['SIF'])===200,'SIF definition coverage');
ok(count($pol['WEB'])===104,'WEB definition coverage');
ok($pol['WEB']['inscripcions']['lane']==='MIGRATE_ORIGINAL','direct WEB');
ok($pol['WEB']['packs']['lane']==='RETAIN_MAPPED_ORIGINAL','do not reimport PACK');
ok($pol['SIF']['factura_registres']['lane']==='NATIVE_ONLY','no synthetic AEAT');
ok($pol['SIF']['fiscal_sequence']['lane']==='INITIALIZE_OR_VERIFY','environment state');
ok($pol['SIF']['historical_fund_fiscal_slice']['lane']==='RECONSTRUCT_WITH_PROOF','derived graph');
ok(MigrationCoverage::policy($pol,'SIF','extra_physical')['lane']==='REVIEW_UNCLASSIFIED','unknown not assumed');
ok(MigrationCoverage::id('DATA PAG')==='`DATA PAG`','legacy column with space');
rejects(fn()=>MigrationCoverage::id('x;DROP TABLE y'),'UNSUPPORTED_IDENTIFIER');
rejects(fn()=>MigrationCoverage::id('x`'),'UNSUPPORTED_IDENTIFIER');
$bad=$raw;$bad['roles']['WEB']['packs']['lane']='MIGRATE_ORIGINAL';
rejects(fn()=>MigrationCoverage::catalog($bad,$map),'COVERAGE_MAP_POLICY');
$cfg=['run'=>'coverage-test-01','environment'=>'development','passes'=>2,'budget_seconds'=>10,'max_steps'=>24,'ca'=>[]];
MigrationCoverage::cfg($cfg);ok(true,'valid cfg');
rejects(fn()=>MigrationCoverage::cfg(array_replace($cfg,['run'=>'../outside-run'])),'COVERAGE_RUN');
rejects(fn()=>MigrationCoverage::cfg(array_replace($cfg,['passes'=>3])),'COVERAGE_PASSES');
ok(MigrationCoverageSupport::money('30.0','30.00'),'same decimal');
ok(!MigrationCoverageSupport::money('30.001','30.00'),'reject extra precision');
ok(MigrationCoverageSupport::cents('-1.2')===-120,'signed decimal');
$orig=['id'=>123,'num'=>'A2020/123','import'=>'30.00','E_FACT'=>'1','generada'=>'2020-03-01','factura_relacionada'=>'50'];
$claim=['CLAIM_UUID'=>'u','UUID_FACTURA'=>'u','CLAIM_KEY'=>'HISTORIC_WEB_FACTURES:123','IDEMPOTENCY_KEY'=>'HISTORIC_WEB_FACTURES:123',
    'ESTAT_FACTURA'=>'HISTORICAL','ESTAT_AEAT'=>'NO_VERIFACTU','SOURCE_CHANNEL'=>'MIGRACIO','NUM_VISIBLE'=>'A2020/123','TOTAL'=>'30.00','E_FACT'=>'1'];
$pending=['source_id'=>'123','original_reference'=>'A2020/123','family_id'=>'50','original_amount'=>'30.00','status'=>'PENDING_ISSUE'];
ok(MigrationCoverage::fiscalClass($orig,[$claim],[],true)==='ORIGIN_CLAIM_MATCH','canonical origin');
ok(MigrationCoverage::fiscalClass($orig,[$claim,$claim],[],true)==='CONFLICT','duplicate claim');
ok(MigrationCoverage::fiscalClass($orig,[array_replace($claim,['TOTAL'=>'31.00'])],[],true)==='CONFLICT','amount mismatch');
ok(MigrationCoverage::fiscalClass($orig,[$claim],[$pending],true)==='CONFLICT','both pending and invoice');
ok(MigrationCoverage::fiscalClass($orig,[],[$pending],true)==='PENDING_ISSUE_MATCH','pending is not invoice');
ok(MigrationCoverage::fiscalClass($orig,[],[array_replace($pending,['status'=>'WRONG'])],true)==='CONFLICT','bad pending');
ok(MigrationCoverage::fiscalClass($orig,[],[],true)==='UNCOVERED_ISSUED_OR_UNKNOWN','uncovered');
ok(MigrationCoverage::fiscalClass(array_replace($orig,['E_FACT'=>'0','generada'=>null]),[],[],true)==='UNCOVERED_NOT_GENERATED','uncovered no generation');
ok(MigrationCoverage::fiscalClass($orig,[],[],false)==='NO_FISCAL_CLAIM_PENDING_UNOBSERVABLE','absent pending table is unknown');
$meta=['GESTIO'=>[],'WEB'=>[],'SIF'=>['extra_physical'=>['type'=>'BASE TABLE','columns'=>[],'pk'=>[],'engine'=>'InnoDB']]];
$s=MigrationCoverage::fresh(1,$meta,$pol);
ok(in_array(['SIF','extra_physical'],$s['items'],true),'physical extra enumerated');
ok(in_array(['WEB','inscripcions'],$s['items'],true),'absent known table enumerated');
MigrationCoverage::next($s);ok($s['phase']==='WEB_SOURCE','first migration coverage phase');
MigrationCoverage::skip($s,'MISSING');ok($s['phase']==='WEB_TARGET'&&$s['skipped']['WEB_SOURCE']==='MISSING','skip not empty');
$state=['run'=>'coverage-test-01','environment'=>'development','passes'=>1,'work'=>$s,'first'=>null];
$r=MigrationCoverage::status($state,'FINISHED');
ok($r['assessment']==='PRELIMINARY_OBSERVATION'&&$r['go']==='NO_GO'&&$r['apply_authorized']===false,'report is not permit');
ok($r['observations']['scan_count_consistency']['WEB_SOURCE']==='REVIEW','skipped scan not certified');
$state['passes']=2;$state['first']=MigrationCoverage::summary($s);
$r=MigrationCoverage::status($state,'FINISHED');ok($r['stable_two_passes']===true&&$r['go']==='NO_GO','two passes still not authorization');
$state['first']['chain']=str_repeat('f',64);$r=MigrationCoverage::status($state,'FINISHED');
ok($r['assessment']==='DRIFT_REVIEW','drift preserved');
$a=['role'=>'GESTIO','name'=>'inscripcions','policy'=>'SOURCE_ORIGINAL','sources'=>[],'count'=>10,'count_status'=>'EXACT_COUNT'];
$b=['role'=>'WEB','name'=>'inscripcions','policy'=>'MIGRATE_ORIGINAL','sources'=>['GESTIO.inscripcions'],'count'=>9,'count_status'=>'EXACT_COUNT'];
$c=['role'=>'SIF','name'=>'commercial_operation','policy'=>'REVIEW_ACTIVE_OR_NATIVE','sources'=>['GESTIO.inscripcions'],'count'=>3,'count_status'=>'EXACT_COUNT'];
$out=MigrationCoverage::backlog(['tables'=>[$a,$b,$c]]);
ok(count($out['migration'])===1&&count($out['reconstruction'])===1,'separate stages');
ok($out['migration'][0]['source_minus_target_count_only']===1,'count difference not PK missing count');
ok($out['reconstruction'][0]['source_observations'][0]['count']===10,'source count linked');
echo "PASS $n coverage contracts\n";
