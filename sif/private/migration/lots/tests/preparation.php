<?php
declare(strict_types=1);
define('PRISMA_MIGRATION_ANALYSIS',true);
require dirname(__DIR__).'/preparation.php';
function ok(bool $v):void{if(!$v)throw new RuntimeException('check failed');}
function refused(callable $f,string $reason):void{try{$f();throw new LogicException('not refused');}catch(DomainException $e){ok($e->getMessage()===$reason);}}
$base=['A_PAGAR'=>'90.00','PAGAMENT'=>'90.00','IDPAG'=>'22','FACTURA_RELACIONADA'=>'33','TIPUS_INSC'=>'I','INSC CURS'=>'1','TIPUS_DESC'=>'0','FRACCIONAT'=>'0','DATA_BAIXA'=>null];
$old=['n'=>'1','end'=>'2025-08-31'];$future=['n'=>'1','end'=>'2027-01-31'];
$asof='2026-12-30';
$p=fn($r,$c=['n'=>'1','end'=>'2025-08-31'])=>MigrationPreparation::priority(array_replace($base,$r),$c,$asof);
ok($p([])['priority']==='P2_CLOSED_SETTLED_CANDIDATE');
ok($p(['PAGAMENT'=>'3.00'])['priority']==='P0_REVIEW_OR_OPEN');
ok(in_array('PENDING_LEGACY_BALANCE',$p(['PAGAMENT'=>'3.00'])['reasons'],true));
ok($p([], $future)['priority']==='P0_REVIEW_OR_OPEN');
ok($p([],['n'=>'2','end'=>'2025-08-31'])['priority']==='P0_REVIEW_OR_OPEN');
ok($p([],null)['priority']==='P0_REVIEW_OR_OPEN');
foreach([['PAGAMENT'=>null],['PAGAMENT'=>'90.01'],['PAGAMENT'=>'-1.00'],['A_PAGAR'=>'bad'],['IDPAG'=>'0'],['FACTURA_RELACIONADA'=>'0'],['INSC CURS'=>'X'],['DATA_BAIXA'=>'2024-01-01 00:00:00'],['FRACCIONAT'=>null]] as $v)ok($p($v)['priority']==='P0_REVIEW_OR_OPEN');
ok($p(['TIPUS_DESC'=>'4'])['evidence']==='USOC_CLASSIFICATION_AND_TERMS');
ok($p(['TIPUS_DESC'=>'11'])['evidence']==='PROMOTION_OR_TEMPORAL_EVIDENCE');
ok($p(['TIPUS_INSC'=>'P'])['evidence']==='PACK_COMPLETE_COMMERCIAL_EVIDENCE');
ok($p(['TIPUS_INSC'=>'G'])['evidence']==='GROUP_FROZEN_QUOTE_AND_PAYER');
ok(MigrationPreparation::cents('0.01')===1&&MigrationPreparation::cents('-1.00')===-100&&MigrationPreparation::cents('1e2')===null);
$a=str_repeat('a',64);$b=str_repeat('b',64);
$src=[['ID'=>'1','__digest'=>$a],['ID'=>'2','__digest'=>$b],['ID'=>'3','__digest'=>$a]];
$dev=[['ID'=>'1','__digest'=>$a],['ID'=>'2','__digest'=>$a],['ID'=>'999','__digest'=>$b]];
[$refs,$c]=MigrationPreparation::candidateRows($src,$dev,['pk'=>['ID']]);
ok(count($refs)===3&&count($c)===2&&$c[0]['key']===['2']&&$c[0]['dev_status']==='DIFFERENT_DEV_REVIEW'&&$c[1]['key']===['3']&&$c[1]['dev_status']==='ABSENT_DEV_REVIEW');
ok(!str_contains(json_encode($refs),'999'));
refused(fn()=>MigrationPreparation::candidateRows([$src[0],$src[0]],$dev,['pk'=>['ID']]),'DUPLICATE_KEY');
$member=fn($id,$group,$priority,$type='P',$status='ABSENT')=>['id'=>$id,'group'=>$group,'priority'=>$priority,'reasons'=>[],'type'=>$type,'dev_snapshot'=>$status,'dev_specialized_evidence'=>[],'evidence'=>'ORIGINAL_PRICE_EVIDENCE'];
$members=[$member('1','P:25','P2_CLOSED_SETTLED_CANDIDATE'),$member('9','P:35','P2_CLOSED_SETTLED_CANDIDATE','I'),$member('500','P:25','P0_REVIEW_OR_OPEN','P','DEV_ROW_REVIEW')];
$groups=MigrationPreparation::groups($members);
ok(count($groups)===2&&$groups[0]['group']==='P:25'&&count($groups[0]['members'])===2&&$groups[0]['priority']==='P0_REVIEW_OR_OPEN'&&$groups[0]['dev_review']);
ok($groups[1]['priority']==='P2_CLOSED_SETTLED_CANDIDATE');
ok(MigrationPreparation::groups([$member('1','P:25','P2_CLOSED_SETTLED_CANDIDATE')])[0]['priority']==='P0_REVIEW_OR_OPEN');
refused(fn()=>MigrationPreparation::groups([$members[0],$members[0]]),'DUPLICATE_KEY');
ok(MigrationPreparation::shard('P:25')===MigrationPreparation::shard('P:25'));
$m=MigrationLiveAnalysis::map();$ordered=MigrationPreparation::ordered($m);ok(count($ordered)===75&&$ordered[0]==='curs'&&end($ordered)==='factures'&&$ordered[count($ordered)-2]==='inscripcions');
$cfg=['run'=>'test-20261230','source_mode'=>'direct-existing-account','batch_rows'=>500,'margin_percent'=>25,'reserve_minutes'=>239,'fixed_minutes'=>null];
$s=MigrationPreparation::init($cfg,$m,['gestio'=>$a],array_fill_keys(MigrationPreparation::STRUCTURES,false));
$dir=sys_get_temp_dir().'/prep-test-'.bin2hex(random_bytes(6));MigrationPreparation::privateDir($dir);
try{
    $s['phase']='groups';
    $meta=MigrationPreparation::write($dir,'page-000000.json',['price_members'=>$members,'format'=>MigrationPreparation::FORMAT]);
    $s['pages'][]=$meta+['table'=>'inscripcions','rows'=>3];
    for($i=0;$i<MigrationPreparation::SHARDS;$i++)MigrationPreparation::advance($s,[],$m,$dir);
    ok($s['phase']==='seal'&&$s['price']['P0_REVIEW_OR_OPEN']['members']===2&&$s['price']['P2_CLOSED_SETTLED_CANDIDATE']['members']===1);
    $s['tables']=['inscripcions'=>['source'=>3,'complete'=>true,'missing_dev'=>1,'different_dev'=>1,'prod_web_rows'=>3],'factures'=>['source'=>0,'complete'=>true,'missing_dev'=>0,'different_dev'=>0,'prod_web_rows'=>0]];
    MigrationPreparation::advance($s,[],$m,$dir);
    $r=MigrationPreparation::report($s,$cfg);
    ok($r['phase']==='finished'&&$r['go']==='NO_GO'&&$r['approval']===null&&$r['source_frozen']===false&&strlen($r['manifest_sha256'])===64);
    ok($r['dev_candidate_rows']===2&&$r['prod_web_source_rows']===3&&count($r['scenarios_partial'])===3&&!isset($r['pages'],$r['pins'],$r['group_files']));
    $s['phase']='seal';file_put_contents($dir.'/'.$meta['file'],'tamper');
    refused(fn()=>MigrationPreparation::advance($s,[],$m,$dir),'PREPARATION_HASH');
}finally{foreach(glob($dir.'/*') as $f)unlink($f);rmdir($dir);}
$cron=file_get_contents(dirname(__DIR__).'/preparation-cron.php');$lib=file_get_contents(dirname(__DIR__).'/preparation.php');
ok(str_contains($cron,"PHP_SAPI!=='cli'||\$argc!==1")&&!str_contains($cron,'lotEngine(')&&!str_contains($cron,'lotControl('));
ok(!preg_match('/\b(?:INSERT INTO|UPDATE [a-z_`]+ SET|DELETE FROM|TRUNCATE TABLE|ALTER TABLE|CREATE TABLE|DROP TABLE)\b/i',$lib));
echo "MIG PREPARATION CONTRACT PASS\n";
