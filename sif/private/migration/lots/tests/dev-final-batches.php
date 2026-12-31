<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/dev-final-batches-cron.php';
function finalYes(bool $v):void{if(!$v)throw new RuntimeException('final batch contract');}
function finalReject(callable $f,string $reason):void{
    try{$f();throw new LogicException('not rejected');}catch(DomainException $e){finalYes($e->getMessage()===$reason);}
}
$blank=['TIPUS_DOCUMENT'=>null,'PAIS_EMISSOR_DOCUMENT'=>'','PAIS_DOMICILI'=>null,'USOC_PAYMENT_MODEL'=>null];
$a=['DNI'=>'12345678Z'];$C=MigrationDevFinalBatches::class;
$doc=$C::document($a,$a,$blank);
finalYes($doc['prod_values']===['TIPUS_DOCUMENT'=>'DNI','PAIS_EMISSOR_DOCUMENT'=>'ES','PAIS_DOMICILI'=>null,'USOC_PAYMENT_MODEL'=>null]);
finalYes($doc['dev_fill']===['TIPUS_DOCUMENT'=>'DNI','PAIS_EMISSOR_DOCUMENT'=>'ES']&&!$doc['fiscal_identity_certified']);
$doc=$C::document(['DNI'=>'X1234567L'],null,null);finalYes($doc['prod_values']['TIPUS_DOCUMENT']==='NIE'&&$doc['prod_values']['PAIS_EMISSOR_DOCUMENT']==='ES');
foreach(['12345678A','X1234567A','',null] as $v)finalYes($C::document(['DNI'=>$v],null,null)['prod_values']['TIPUS_DOCUMENT']===null);
$doc=$C::document($a,$a,array_replace($blank,['TIPUS_DOCUMENT'=>'NIE','PAIS_DOMICILI'=>'FR','USOC_PAYMENT_MODEL'=>'DEV_ONLY']));
finalYes($doc['state']==='DEV_EXISTING_DOCUMENT_CONFLICT'&&$doc['dev_fill']===[]&&$doc['prod_values']['PAIS_DOMICILI']===null&&$doc['prod_values']['USOC_PAYMENT_MODEL']===null);
finalYes($C::document($a,['DNI'=>'98765432M'],$blank)['state']==='DEV_IDENTITY_RECONCILE_FIRST');
$src=['ID'=>'17','DNI'=>'12345678Z','A_PAGAR'=>'90.00','PAGAMENT'=>'20.00','TIPUS_DESC'=>'0','IDPAG'=>'20','FACTURA_RELACIONADA'=>'30','TIPUS_INSC'=>'I','DATA_INSC'=>'2025-01-03 12:00:00'];
$m=['pk'=>['ID'],'cols'=>array_keys($src),'dest'=>'web_dev'];
$cmp=MigrationDevCompletion::compare($src,$src,$m);
$entry=$cmp+['projection'=>['lane'=>'ACTIVE_LEGACY_TERMS_REVIEW','terms'=>'ORIGINAL_PRICE_EVIDENCE_NOT_NECESSARILY_SNAPSHOT']];
$calc=$cmp+['fresh'=>true,'approved'=>false,'calculation'=>['format_hint'=>'DNI_CHECKSUM_HINT','observed_net_cents'=>9000,'observed_paid_cents'=>2000,'observed_difference_cents'=>7000]];
$price=['ID_CURS'=>'1','ID_PREU'=>'2','IMPORT'=>'90','DATAI'=>'2025-01-01 00:00:00','DATAF'=>'2025-01-31 23:59:59'];
$item=$C::item('inscripcions',$m,$entry,$calc,$src,$src,$blank,[$price],1);
finalYes($item['dev_delta']===null&&$item['approved']===false&&$item['source_values']===$src&&$item['document']['dev_fill']['TIPUS_DOCUMENT']==='DNI');
finalYes($item['projection']['price']['base_cents_candidate']===9000&&$item['projection']['price']['snapshot_authorized']===false&&$item['projection']['price']['discount_cents_certified']===null);
foreach([[[$price,$price],1],[[$price],2],[[$price],0]] as [$matches,$n])finalYes($C::price($src,$matches,$n)['base_cents_candidate']===null);
finalYes($C::price(array_replace($src,['TIPUS_INSC'=>'P']),[$price],1)['base_cents_candidate']===null);
finalYes($C::price(array_replace($src,['DATA_INSC'=>'2026-01-01 00:00:00']),[$price],1)['base_cents_candidate']===null);
$abs=MigrationDevCompletion::compare($src,null,$m);$item=$C::item('inscripcions',$m,$abs+['projection'=>$entry['projection']],array_replace($calc,$abs),$src,null,null);
finalYes($item['dev_delta']['route']==='ROWS_INSERT_REVIEW'&&$item['dev_delta']['new_fields']['TIPUS_DOCUMENT']==='DNI');
$bad=array_replace($src,['PAGAMENT'=>'25.00']);$diff=MigrationDevCompletion::compare($src,$bad,$m);
$item=$C::item('inscripcions',$m,$diff+['projection'=>$entry['projection']],array_replace($calc,$diff),$src,$bad,$blank);
finalYes($item['dev_delta']['route']==='ECONOMIC_STATE_REVIEW'&&$item['document']['dev_fill']===[]&&$item['document']['dev_fill_after_reconciliation']['TIPUS_DOCUMENT']==='DNI');
finalReject(fn()=>$C::item('inscripcions',$m,$entry,$calc,$src,$bad,$blank),'FINAL_LIVE_DRIFT');
finalYes($C::page([],[],['direction'=>'dev'],['table'=>'inscripcions'],[])===[]);
finalReject(fn()=>$C::page([],[],['direction'=>'dev'],['table'=>'packs'],[]),'FINAL_SCOPE');
$f=['id'=>'11','factura_relacionada'=>'30','generada'=>null];$fm=['cols'=>array_keys($f),'pk'=>['id'],'dest'=>'gestio_dev'];
$cmp=MigrationDevCompletion::compare($f,$f,$fm);
$fe=$cmp+['fiscal'=>['prod_selection'=>'UNDATED_REFERENCE_REVIEW','generation_observed'=>false,'closure_observed'=>true,'candidate_uuid'=>'PRIVATE-DEV-UUID']];
$fc=$cmp+['approved'=>false,'fresh'=>true,'calculation'=>['original_field_candidates'=>['TOTAL_CENTS'=>9000]]];
$item=$C::item('factures',$fm,$fe,$fc,$f,$f,null);
finalYes($item['fiscal']['route']==='LEGACY_REFERENCE_ONLY_REVIEW'&&$item['fiscal']['prod_uuid']===null&&$item['fiscal']['payment_proposed']===null&&!$item['fiscal']['create_fiscal_document']);
finalYes(!str_contains(json_encode($item),'PRIVATE-DEV-UUID'));
$root=sys_get_temp_dir().'/dev-final-fixture-'.bin2hex(random_bytes(5));mkdir($root,0700);mkdir($root.'/evidence',0700);
try{
    $item=$C::item('inscripcions',$m,$entry,$calc,$src,$src,$blank,[$price],1);
    $batch=['file'=>'batch-0000000.json','sha256'=>str_repeat('a',64),'rows'=>1];
    $ref=$C::documentJob([$item],$batch,$root.'/evidence',$root,0);
    $sealed=$C::sealDocumentPlan([['document_job'=>$ref]],$root);
    finalYes($sealed['rows']===1&&$sealed['jobs']===1&&$sealed['approved_apply']===false);
    require_once dirname(__DIR__,2).'/incremental-dev/panell/runner.php';
    $jobs=verifiedRange($root.'/'.$sealed['file'],$sealed['sha256'],1,1);$j=$jobs[1];
    finalYes(actionDb($j)==='web_dev'&&$j['documents'][0]['after']===['TIPUS_DOCUMENT'=>'DNI','PAIS_EMISSOR_DOCUMENT'=>'ES']);
    verifyProofs($j,$root.'/evidence');
    $bad=$j;$bad['documents'][0]['after']['TIPUS_DOCUMENT']='NIE';
    finalReject(fn()=>verifyProofs($bad,$root.'/evidence'),'DOC_FIELDS_PROOF');
    finalReject(fn()=>migrationDocumentFieldValues($src,['TIPUS_DOCUMENT'=>'NIE','PAIS_EMISSOR_DOCUMENT'=>null]),'DOC_FIELDS_CONFLICT');
    // Catalog allows exactly the dedicated document operation (and keeps legacy
    // update shape); no other column, country or unrestricted update.
    $map=json_decode(file_get_contents(dirname(__DIR__,2).'/incremental-dev/panell/mapa.json'),true,64,JSON_THROW_ON_ERROR);
    $cat=DevMigrationWebScope::catalog($map);
    DevMigrationWebScope::assertWriteShape($cat,'UPDATE `inscripcions` SET `TIPUS_DOCUMENT`=?,`PAIS_EMISSOR_DOCUMENT`=?,`antibug`=? WHERE `ID`=?',['DNI','ES','2025-01-03 12:00:00','17']);
    finalReject(fn()=>DevMigrationWebScope::assertWriteShape($cat,'UPDATE `inscripcions` SET `TIPUS_DOCUMENT`=? WHERE `ID`=?',['DNI','17']),'WEB_SCOPE_SQL');
    finalReject(fn()=>DevMigrationWebScope::assertWriteShape($cat,'UPDATE `inscripcions` SET `TIPUS_DOCUMENT`=?,`PAIS_EMISSOR_DOCUMENT`=?,`antibug`=? WHERE `ID`=?',['DNI','FR','2025-01-03 12:00:00','17']),'WEB_SCOPE_SQL');
}finally{
    foreach(glob($root.'/evidence/*') as $f)unlink($f);rmdir($root.'/evidence');
    foreach(glob($root.'/*') as $f)unlink($f);rmdir($root);
}
echo "DEV FINAL BATCH CONTRACT PASS\n";
