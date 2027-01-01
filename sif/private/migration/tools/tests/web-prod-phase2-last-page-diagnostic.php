<?php
declare(strict_types=1);
define('PRISMA_WEB2_LAST_PAGE_DIAGNOSTIC_TEST',true);
require_once dirname(__DIR__).'/web-prod-phase2-last-page-diagnostic.php';
function lastOk(bool $ok):void{if(!$ok)throw new RuntimeException('diagnostic assertion');}
$spec=['pk'=>['ID'],'cols'=>['ID','DNI','antibug','FACTURA_RELACIONADA']];
$source=['ID'=>'15','DNI'=>'12345678Z','antibug'=>'2026-01-01 00:00:00','FACTURA_RELACIONADA'=>'109'];
$target=$source+['TIPUS_DOCUMENT'=>null,'PAIS_EMISSOR_DOCUMENT'=>null,'PAIS_DOMICILI'=>null,'USOC_PAYMENT_MODEL'=>null];
$hash=MigrationInitialSource::digest($source,$spec['cols']);
$item=['key'=>['15'],'status'=>'DOCUMENT_FIELDS_CANDIDATE','source_hash'=>$hash,'before'=>['TIPUS_DOCUMENT'=>null,'PAIS_EMISSOR_DOCUMENT'=>null],
    'after'=>['TIPUS_DOCUMENT'=>'DNI','PAIS_EMISSOR_DOCUMENT'=>'ES'],'proof'=>'ORIGINAL_CHECKSUM'];
$x=Web2LastPageDiagnostic::classify($item,$source,$target,$hash,$spec);lastOk($x['outcome']==='CANDIDATE_BEFORE_MATCH'&&!$x['issues']);
$x=Web2LastPageDiagnostic::classify($item,$source,array_replace($target,$item['after']),$hash,$spec);lastOk($x['outcome']==='CANDIDATE_ALREADY_PRESENT');
$bad=$target;$bad['FACTURA_RELACIONADA']='110';
$x=Web2LastPageDiagnostic::classify($item,$source,$bad,$hash,$spec);
lastOk($x['outcome']==='CANDIDATE_HOLD'&&$x['issues']===['TARGET_SEALED_HASH_DRIFT']&&$x['different_original_columns']===['FACTURA_RELACIONADA']);
lastOk(!str_contains(json_encode($x),'12345678Z')&&!str_contains(json_encode($x),'110'));
$x=Web2LastPageDiagnostic::classify($item,$source,$target,str_repeat('0',64),$spec);lastOk($x['issues']===['OWNER_SEALED_HASH_DRIFT']&&$x['outcome']==='CANDIDATE_HOLD');
$bad=$item;$bad['status']='DEV_MISSING';$x=Web2LastPageDiagnostic::classify($bad,$source,null,null,$spec);lastOk($x['outcome']==='EXCLUDED_DRIFT'&&$x['issues']===['TARGET_MISSING','OWNER_MISSING']);
$bad=$target;$bad['TIPUS_DOCUMENT']='PASSPORT';$x=Web2LastPageDiagnostic::classify($item,$source,$bad,$hash,$spec);lastOk($x['issues']===['WEB2_TARGET_DOCUMENT_DRIFT']&&$x['document_state']==='OTHER');
echo "WEB2 LAST PAGE DIAGNOSTIC CONTRACT PASS\n";
