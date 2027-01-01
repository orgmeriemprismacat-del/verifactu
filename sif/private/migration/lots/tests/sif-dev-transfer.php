<?php
declare(strict_types=1);
// No database connection, no production flags, no generated business data.
define('PRISMA_MIGRATION_ANALYSIS',true);
require_once dirname(__DIR__).'/sif-dev-transfer.php';
require_once dirname(__DIR__,4).'/src/Exception/SifException.php';
require_once dirname(__DIR__,4).'/src/Service/HistoricalInvoicePayloadBuilder.php';
$n=0;
function ok(bool $v,string $why):void{global $n;if(!$v)throw new RuntimeException($why);$n++;}
function rejects(callable $f,string $reason):void{try{$f();}catch(DomainException $e){ok($e->getMessage()===$reason,'wrong reason '.$e->getMessage());return;}throw new RuntimeException('accepted '.$reason);}
$uuid='10000000-0000-4000-8000-000000000001';$root='20000000-0000-4000-8000-000000000002';$other='30000000-0000-4000-8000-000000000003';
$src=['id'=>'10','factura_relacionada'=>'55','generada'=>'2024-12-01','entitat'=>'ASSOC','any'=>'2024','ordre'=>'4','num'=>'A2024/4','tipus'=>'A',
    'data'=>'2024-12-01 00:00:00','E_FACT'=>'0','import'=>'100.00','cif'=>'FAKE-EDU','rao'=>'Fixture','adreca'=>'Test','poblacio'=>'Test','cp'=>'00000'];
$f=['ID'=>'1','UUID_FACTURA'=>$uuid,'IDEMPOTENCY_KEY'=>'HISTORIC_WEB_FACTURES:10','ESTAT_FACTURA'=>'HISTORICAL','ESTAT_AEAT'=>'NO_VERIFACTU','SOURCE_CHANNEL'=>'MIGRACIO',
    'NUM_VISIBLE'=>$src['num'],'DATA_EMISSIO'=>$src['data'],'E_FACT'=>'0','TOTAL'=>'100.00','BILLING_NOM_RAO'=>$src['rao'],'BILLING_NIF_CIF'=>$src['cif'],
    'BILLING_ADRECA'=>$src['adreca'],'BILLING_CP'=>$src['cp'],'BILLING_POBLACIO'=>$src['poblacio'],'DATA_OPERACIO'=>null,'DATA_PAGAMENT'=>null,
    'BILLING_PROVINCIA'=>null,'BILLING_EMAIL'=>null,'DESCRIPCIO_OPERACIO'=>null,'EMESA_ABANS_COBRAMENT'=>'0','EMISSOR_NIF'=>'TEST-ISSUER','EMISSOR_NOM'=>'Fixture issuer',
    'BILLING_PAIS'=>'ES','TIPUS_FACTURA'=>'F1','TIPUS_SERIE'=>'A','ANY_FACT'=>'2024','NUM_SEQ'=>'4','IMPORT_BASE'=>'100.00','DESC_IMPORT'=>'0.00',
    'BASE_IMPOSABLE'=>'100.00','IVA_REGIM'=>'EXEMPT','IVA_PCT'=>'0.00','IVA_IMPORT'=>'0.00','INVERSIO_SUBJECTE_PASSIU'=>'0','CAUSA_EXEMPCIO_NO_SUBJECTA'=>'E1',
    'RECARREC_EQUIVALENCIA_PCT'=>null,'RECARREC_EQUIVALENCIA_IMPORT'=>null];
$l=['ID'=>'9','UUID_FACTURA'=>$uuid,'ORDRE'=>'1','SOURCE_TYPE'=>'HISTORIC_WEB_FACTURES','SOURCE_ID'=>'10','CONCEPTE'=>'Fixture line','DETALL'=>null,
    'QUANTITAT'=>'1.00','PREU_UNITARI'=>'100.00','IMPORT_BASE'=>'100.00','DESC_ORIGEN'=>null,'DESC_MODE'=>null,'DESC_ID'=>null,'DESC_CODI_PROMO'=>null,
    'DESC_PCT'=>null,'DESC_IMPORT'=>'0.00','DESC_TEXT_VISIBLE'=>null,'DESC_MOTIU_INTERN'=>null,'BASE_IMPOSABLE'=>'100.00','IVA_REGIM'=>'EXEMPT',
    'IVA_PCT'=>'0.00','IVA_IMPORT'=>'0.00','INVERSIO_SUBJECTE_PASSIU'=>'0','CAUSA_EXEMPCIO_NO_SUBJECTA'=>'E1','RECARREC_EQUIVALENCIA_PCT'=>null,
    'RECARREC_EQUIVALENCIA_IMPORT'=>null,'TOTAL'=>'100.00'];
$member=['ID'=>'42','IDPAG'=>'7','FACTURA_RELACIONADA'=>'55','DNI'=>'TEST-PERSON'];$cols=array_keys($member);
$g=['claims'=>[['SOURCE_TYPE'=>'HISTORIC_WEB_FACTURES','SOURCE_ID'=>'10','UUID_FACTURA'=>$uuid,'IDEMPOTENCY_KEY'=>$f['IDEMPOTENCY_KEY']]],
    'lines'=>[$l],'links'=>[
        ['SOURCE_TYPE'=>'HISTORIC_WEB_FACTURES','SOURCE_ID'=>'10','RELATION_TYPE'=>'HISTORIC_LINK','ID_FACTURA_LINIA'=>null,'DS_ORDER'=>null,'VISIBLE_ALUMNE'=>'0','FACTURA_RELACIONADA'=>'55','IDPAG'=>null],
        ['SOURCE_TYPE'=>'INSCRIPCIO','SOURCE_ID'=>'42','RELATION_TYPE'=>'ORIGIN','ID_FACTURA_LINIA'=>null,'DS_ORDER'=>null,'VISIBLE_ALUMNE'=>'0','FACTURA_RELACIONADA'=>'55','IDPAG'=>'7']],
    'rectifies'=>[],'documents'=>[],'native_records'=>[],'queue'=>[]];
$invoice=fn($f,$g,$s= null)=>SifDevTransfer::invoice($f,$g,$s??$src,[$member],$cols,[],sys_get_temp_dir());
$e=$invoice($f,$g);
ok($e['kind']==='INVOICE'&&$e['invoice']===10&&$e['decision']['approved']===false&&$e['decision']['students']===[42],'valid historic candidate');
ok($e['decision']['lines'][0]['total']==='100.00'&&$e['member_digests'][42]===MigrationInitialSource::digest($member,$cols),'material and family digests');
rejects(fn()=>$invoice(array_replace($f,['SOURCE_CHANNEL'=>'WEB']),$g),'EXCLUDED_NATIVE_OR_TEST');
rejects(fn()=>$invoice($f,array_replace($g,['claims'=>[]])),'EXCLUDED_NO_ORIGINAL_CLAIM');
rejects(fn()=>$invoice($f,$g,array_replace($src,['import'=>'99.99'])),'TRANSFER_ORIGINAL_DIFFERS');
rejects(fn()=>$invoice($f,$g,array_replace($src,['generada'=>null])),'TRANSFER_ORIGINAL_NOT_GENERATED');
rejects(fn()=>$invoice($f,array_replace($g,['native_records'=>[['ID'=>1]]])),'EXCLUDED_NATIVE_FISCAL');
rejects(fn()=>$invoice($f,array_replace($g,['queue'=>[['ID'=>1]]])),'EXCLUDED_NATIVE_FISCAL');
rejects(fn()=>$invoice(array_replace($f,['BILLING_EMAIL'=>'fixture@test.invalid']),$g),'TRANSFER_EXTRA_FISCAL_FIELDS_REVIEW');
rejects(fn()=>$invoice($f,array_replace($g,['lines'=>[]])),'TRANSFER_NO_LINES');
$bad=$g;$bad['links'][1]['SOURCE_ID']='43';rejects(fn()=>$invoice($f,$bad),'TRANSFER_MEMBER_LINK');
$bad=$g;$bad['lines'][0]['SOURCE_ID']='11';rejects(fn()=>$invoice($f,$bad),'TRANSFER_LINE_ORIGIN');
$h=str_repeat('a',64);$d=str_repeat('b',64);$cand=['key'=>'INVOICE:10','status'=>'CANDIDATE_REVIEW','source_digest'=>$e['source_digest'],'dev_digest'=>$d,'entry'=>$e];
ok(SifDevTransfer::delta(null,$cand)==='NEW','new delta');
ok(SifDevTransfer::delta($cand,$cand)==='UNCHANGED','unchanged delta');
ok(SifDevTransfer::delta($cand,array_replace($cand,['dev_digest'=>$h]))==='CHANGED_REVIEW','changed delta');
ok(SifDevTransfer::delta($cand,null)==='REMOVED_REVIEW','removed delta');
rejects(fn()=>SifDevTransfer::approve($cand,['approved'=>true,'key'=>'INVOICE:10','source_digest'=>$h,'dev_digest'=>$d,'proof'=>$h],sys_get_temp_dir()),'TRANSFER_APPROVAL_MISMATCH');
// Records-only policy imports the canonical existing metadata even when
// the legacy generation marker and every archived PDF are absent/unusable.
$recordSource=array_replace($src,['generada'=>null]);
$recordGraph=array_replace($g,['documents'=>[['PATH_FITXER'=>'absent.pdf','ESTAT'=>'MISSING'],['PATH_FITXER'=>'other.pdf']]]);
$record=fn($f,$g,$s)=>SifDevTransfer::invoice($f,$g,$s,[$member],$cols,[],'/not-a-vault',true);
$re=$record($f,$recordGraph,$recordSource);
ok($re['record_policy']===MigrationDocumentPlan::RECORD_POLICY&&!isset($re['decision']['document']),'records independent of PDF custody');
ok(!isset(prodInvoice($recordSource,$re['decision'],[$member],true)['document']),'no archive or generation claim');
rejects(fn()=>$record(array_replace($f,['SOURCE_CHANNEL'=>'WEB']),$recordGraph,$recordSource),'EXCLUDED_NATIVE_OR_TEST');
rejects(fn()=>$record($f,$recordGraph,array_replace($recordSource,['import'=>'99.99'])),'TRANSFER_ORIGINAL_DIFFERS');
rejects(fn()=>$record($f,array_replace($recordGraph,['queue'=>[['ID'=>1]]]),$recordSource),'EXCLUDED_NATIVE_FISCAL');
$rc=['key'=>'INVOICE:10','status'=>'CANDIDATE_REVIEW','source_digest'=>$re['source_digest'],'dev_digest'=>$d,'entry'=>$re];
$approvedRecord=SifDevTransfer::recordEntry($rc);
$expected=MigrationDocumentPlan::recordEvidence($approvedRecord);
$proofRecord=['format'=>MigrationDocumentPlan::RECORD_POLICY,'apply_authorized'=>false,'records'=>['INVOICE:10'=>$expected]];
MigrationDocumentPlan::recordProof($proofRecord,$expected);ok(true,'exact sealed record proof');
$approvedRecord['decision']['proof']=$h;prodDevTransferEntry($approvedRecord);
ok(MigrationDocumentPlan::recordEvidence($approvedRecord)===$expected,'proof packaging does not alter record evidence');
require_once dirname(__DIR__,2).'/incremental-dev/panell/runner.php';
$job=['kind'=>'INVOICE','proof'=>$h,'record_evidence'=>$expected,'payload'=>['legacy_id'=>10]];
ok(migrationBodyHash($job)===migrationBodyHash(array_replace($job,['proof'=>$d])),'same record has stable replay hash');
ok(migrationBodyHash($job)!==migrationBodyHash(array_replace($job,['payload'=>['legacy_id'=>11]])),'changed record blocks replay');
$testDir=sys_get_temp_dir().'/sif-record-evidence-'.bin2hex(random_bytes(5));mkdir($testDir,0700);
$bytes=json_encode($proofRecord,JSON_THROW_ON_ERROR);$sha=hash('sha256',$bytes);
file_put_contents($testDir.'/'.$sha,$bytes);chmod($testDir.'/'.$sha,0600);
try{
    $job['proof']=$sha;verifyProofs($job,$testDir);ok(true,'production proof verification without PDF');
    $badJob=$job;$badJob['record_evidence']['key']='INVOICE:11';
    rejects(fn()=>verifyProofs($badJob,$testDir),'TRANSFER_RECORD_PROOF');
    file_put_contents($testDir.'/'.$sha,'changed');rejects(fn()=>verifyProofs($job,$testDir),'EVIDENCE_BYTES');
}finally{unlink($testDir.'/'.$sha);rmdir($testDir);}
$changed=$approvedRecord;$changed['decision']['lines'][0]['concept']='changed';
rejects(fn()=>MigrationDocumentPlan::recordProof($proofRecord,MigrationDocumentPlan::recordEvidence($changed)),'TRANSFER_RECORD_PROOF');
$changed=$approvedRecord;$changed['decision']['document']=['path'=>'false.pdf'];
rejects(fn()=>prodDevTransferEntry($changed),'TRANSFER_RECORD_POLICY');
$changed=$approvedRecord;$changed['record_policy']='OTHER';rejects(fn()=>prodDevTransferEntry($changed),'TRANSFER_RECORD_POLICY');
// Supplemental route: preserve actual original metadata without changing
// earlier candidate bodies, issuing documents, or creating money events.
require_once dirname(__DIR__).'/sif-dev-relations-transfer-cron.php';
$original=array_replace($src,['generada'=>null,'num_comanda'=>'1234','forma_pagament'=>'TPV']);
$rg=$g;$rg['links'][1]['ID_FACTURA_LINIA']='9';$rg['links'][1]['DS_ORDER']='000000001234';
rejects(fn()=>SifDevTransfer::invoice($f,$rg,$original,[$member],$cols,[],sys_get_temp_dir(),true),'TRANSFER_LINK_EXTRA');
$refEntry=SifDevTransfer::invoice($f,$rg,$original,[$member],$cols,[],sys_get_temp_dir(),true,true);
ok($refEntry['decision']['relation_references']===[['source_type'=>'INSCRIPCIO','source_id'=>42,'line_order'=>1,'ds_order'=>'000000001234']],'stable line order, exact DS_ORDER');
$payload=prodInvoice($original,$refEntry['decision'],[$member],true);
$built=(new Prisma\Sif\Service\HistoricalInvoicePayloadBuilder())->build($payload);
ok($built['relations'][1]['line_order']===1&&$built['relations'][1]['ds_order']==='000000001234'&&!isset($built['document'])&&$built['payment_status']==='UNKNOWN','reference survives canonical payload, not a payment');
$bad=$rg;$bad['links'][1]['ID_FACTURA_LINIA']='999';
rejects(fn()=>SifDevTransfer::invoice($f,$bad,$original,[$member],$cols,[],sys_get_temp_dir(),true,true),'TRANSFER_RELATION_LINE_REFERENCE');
$bad=$rg;$bad['links'][1]['DS_ORDER']='000000009999';
rejects(fn()=>SifDevTransfer::invoice($f,$bad,$original,[$member],$cols,[],sys_get_temp_dir(),true,true),'TRANSFER_RELATION_ORDER_REFERENCE');
$badDecision=$refEntry['decision'];$badDecision['relation_references'][0]['line_order']=2;
rejects(fn()=>prodInvoice($original,$badDecision,[$member],true),'TRANSFER_RELATION_REFERENCE');
ok(SifDevTransfer::bridgeMethod(['FORMA_PAGAMENT'=>null],$original,true)===['TPV',true],'bridge method from exact original invoice');
ok(SifDevTransfer::bridgeMethod(['FORMA_PAGAMENT'=>null],$original,false)===[null,false],'old route unchanged');
ok(SifDevTransfer::bridgeMethod(['FORMA_PAGAMENT'=>'TRANSFERENCIA'],$original,true)===['TRANSFERENCIA',false],'no overwrite of existing bridge choice');
ok(SifDevTransfer::bridgeMethod(['FORMA_PAGAMENT'=>null],array_replace($original,['forma_pagament'=>'']),true)===[null,false],'no invented method');
ok(!MigrationDocumentPlan::originalOrderMatches(['num_comanda'=>'0'],'000000000000'),'zero not a receipt');
$prior=['INVOICE:10'=>$refEntry['source_digest']];
$ic=['key'=>'INVOICE:10','status'=>'CANDIDATE_REVIEW','source_digest'=>$refEntry['source_digest'],'entry'=>$refEntry];
$bc=['key'=>'BRIDGE:10','status'=>'CANDIDATE_REVIEW','source_digest'=>$refEntry['source_digest'],'entry'=>['kind'=>'BRIDGE','invoice'=>10]];
$selection=SifDevRelationsSupplement::select([$ic,$bc],$prior,false);
ok($selection[0]['status']==='SUPPLEMENT_PRIOR_SELECTED'&&$selection[1]===$bc,'existing invoice excluded while its bridge is selected');
$selection=SifDevRelationsSupplement::select([$ic,$bc],[],false);
ok($selection[0]['status']==='SUPPLEMENT_SOURCE_DRIFT_OR_MISSING_INVOICE'&&$selection[1]['status']==='SUPPLEMENT_SOURCE_DRIFT_OR_MISSING_INVOICE','changed bridge cannot generate invoice');
$selection=SifDevRelationsSupplement::select([$ic,$bc],[],true);
ok($selection===[$ic,$bc],'new qualified invoice and bridge selected once');
$selection=SifDevRelationsSupplement::select([$ic,$bc],['INVOICE:10'=>$h],false);
ok($selection[1]['status']==='SUPPLEMENT_SOURCE_DRIFT_OR_MISSING_INVOICE','bridge fails changed source');
// Third plan: explicitly retain canonical descriptions and rectification
// metadata, requiring an exact parent in a previous sealed plan.
$remaining=fn($f,$g,$s,$parents=[])=>SifDevTransfer::invoice($f,$g,$s,[$member],$cols,$parents,'/not-a-vault',true,true,true);
$described=array_replace($f,['DESCRIPCIO_OPERACIO'=>'Descripció original']);
rejects(fn()=>SifDevTransfer::invoice($described,$g,$original,[$member],$cols,[],sys_get_temp_dir(),true,true),'TRANSFER_EXTRA_FISCAL_FIELDS_REVIEW');
$desc=$remaining($described,$g,$original);
ok($desc['decision']['operation_description']==='Descripció original','description retained');
ok((new Prisma\Sif\Service\HistoricalInvoicePayloadBuilder())->build(prodInvoice($original,$desc['decision'],[$member],true))['operation_description']==='Descripció original','description canonical payload');
rejects(fn()=>prodInvoice(array_replace($original,['generada'=>'2024-12-01']),$desc['decision'],[$member],false),'TRANSFER_DESCRIPTION');
rejects(fn()=>$remaining(array_replace($described,['DESCRIPCIO_OPERACIO'=>str_repeat('a',501)]),$g,$original),'TRANSFER_EXTRA_FISCAL_FIELDS_REVIEW');
rejects(fn()=>$remaining(array_replace($described,['BILLING_EMAIL'=>'other@example.invalid']),$g,$original),'TRANSFER_EXTRA_FISCAL_FIELDS_REVIEW');
ok(MigrationDocumentPlan::historicalDescription(str_repeat('à',500))&&!MigrationDocumentPlan::historicalDescription(' test '),'exact utf8 description bounds');
$rs=array_replace($original,['num'=>'R2024/4','tipus'=>'R','import'=>'-100.00']);
$rf=array_replace($f,['NUM_VISIBLE'=>$rs['num'],'TIPUS_SERIE'=>'R','TIPUS_FACTURA'=>'R1','TOTAL'=>'-100.00','IMPORT_BASE'=>'-100.00','BASE_IMPOSABLE'=>'-100.00']);
$rr=$g;$rr['lines'][0]=array_replace($l,['TOTAL'=>'-100.00','IMPORT_BASE'=>'-100.00','BASE_IMPOSABLE'=>'-100.00','PREU_UNITARI'=>'-100.00']);
$rr['rectifies']=[['UUID_FACTURA_RECTIFICATIVA'=>$uuid,'UUID_FACTURA_RECTIFICADA'=>$other,'MODE_RECTIFICACIO'=>'DIFERENCIES','MOTIU'=>'Rectificació històrica','DETAILS'=>'Nota original conservada']];
$parents=[$other=>['source_id'=>11,'historical'=>true,'eligible'=>true,'nif'=>$f['BILLING_NIF_CIF'],'issuer'=>$f['EMISSOR_NIF'],'source_digest'=>$h,'number'=>'A2024/11','total'=>'100.00']];
$rx=$remaining($rf,$rr,$rs,$parents);$link=$rx['decision']['rectifies'][0];
ok($link['mode']==='DIFERENCIES'&&$link['details']==='Nota original conservada'&&$link['invoice']===11&&$link['parent_source_digest']===$h,'canonical rectification metadata and parent digest');
$rrBad=$rr;$rrBad['rectifies'][0]['DETAILS']='{"uuid":"'.$other.'"}';
rejects(fn()=>$remaining($rf,$rrBad,$rs,$parents),'TRANSFER_RECTIFICATION_METADATA');
$rrBad=$rr;$rrBad['rectifies'][0]['MODE_RECTIFICACIO']='UNKNOWN';
rejects(fn()=>$remaining($rf,$rrBad,$rs,$parents),'TRANSFER_RECTIFICATION_METADATA');
rejects(fn()=>$remaining($rf,$rr,$rs,[]),'TRANSFER_RECTIFICATION_PARENT');
$badParent=$parents;$badParent[$other]['issuer']='different';
rejects(fn()=>$remaining($rf,$rr,$rs,$badParent),'TRANSFER_RECTIFICATION_PARENT');
$ri=['key'=>'INVOICE:10','status'=>'CANDIDATE_REVIEW','source_digest'=>$rx['source_digest'],'entry'=>$rx];
$rb=['key'=>'BRIDGE:10','status'=>'CANDIDATE_REVIEW','source_digest'=>$rx['source_digest'],'entry'=>['kind'=>'BRIDGE','invoice'=>10]];
$sel=SifDevRelationsSupplement::select([$ri,$rb],[],true);
ok($sel[0]['status']==='REMAINDER_RECTIFICATION_PARENT_NOT_IN_PRIOR_PLAN'&&$sel[1]['status']==='SUPPLEMENT_SOURCE_DRIFT_OR_MISSING_INVOICE','missing prior parent blocks rectifier and bridge');
ok(SifDevRelationsSupplement::select([$ri,$rb],['INVOICE:11'=>$h],true)===[$ri,$rb],'exact sealed parent enables rectifier');
ok(SifDevRelationsSupplement::select([$ri],['INVOICE:11'=>$d],true)[0]['status']==='REMAINDER_RECTIFICATION_PARENT_NOT_IN_PRIOR_PLAN','parent source drift blocks');
ok(SifDevRelationsSupplement::select([$ri],['INVOICE:10'=>$rx['source_digest'],'INVOICE:11'=>$h],true)[0]['status']==='SUPPLEMENT_PRIOR_SELECTED','prior invoice still excluded');
ok(MigrationDocumentPlan::historicalRectificationDetail('Nota original')&&!MigrationDocumentPlan::historicalRectificationDetail('UUID '.$other)&&!MigrationDocumentPlan::historicalRectificationDetail('{"id":7}'),'structured or environment-specific detail remains review');
// Fourth plan: well-defined legacy IDs only; no DEV UUID or arbitrary JSON.
$structured=fn($f,$g,$s,$parents)=>SifDevTransfer::invoice($f,$g,$s,[$member],$cols,$parents,'/not-a-vault',true,true,true,true);
$details=json_encode(['historical_only'=>true,'legacy_original_id'=>11,'legacy_rectification_id'=>10,'review_reference_sha256'=>$h],JSON_THROW_ON_ERROR);
$structuredGraph=$rr;$structuredGraph['rectifies'][0]['DETAILS']=$details;
rejects(fn()=>$remaining($rf,$structuredGraph,$rs,$parents),'TRANSFER_RECTIFICATION_METADATA');
$structuredEntry=$structured($rf,$structuredGraph,$rs,$parents);
$detailsLink=$structuredEntry['decision']['rectifies'][0];
ok($detailsLink['details']===$details&&$detailsLink['rectifier_invoice']===10&&MigrationDocumentPlan::historicalRectification($detailsLink),'exact historical JSON retained');
foreach([str_replace('"legacy_original_id":11','"legacy_original_id":12',$details),
    str_replace('"legacy_rectification_id":10','"legacy_rectification_id":11',$details),
    str_replace('"historical_only":true','"historical_only":false',$details),
    str_replace('"historical_only":true','"historical_only":true,"historical_only":true',$details),
    str_replace($h,'invalid',$details),str_replace('}',',"extra":1}',$details)] as $invalid){
    $bad=$structuredGraph;$bad['rectifies'][0]['DETAILS']=$invalid;
    rejects(fn()=>$structured($rf,$bad,$rs,$parents),'TRANSFER_RECTIFICATION_METADATA');
}
$emptyOriginal=array_replace($original,['forma_pagament'=>null]);$opt=MigrationDocumentPlan::optionalBridgeMethod(['FORMA_PAGAMENT'=>null],$emptyOriginal);
ok($opt===['method'=>null,'method_source'=>'ORIGINAL_AND_BRIDGE_ABSENT'],'true absence is represented by NULL');
ok(MigrationDocumentPlan::optionalBridgeMethod(['FORMA_PAGAMENT'=>null],$original)===['method'=>'TPV','method_source'=>'GESTIO_FACTURES'],'original payment method preserved without members');
ok(MigrationDocumentPlan::optionalBridgeMethod(['FORMA_PAGAMENT'=>'TPV'],$emptyOriginal)===['method'=>'TPV','method_source'=>'DEV_BRIDGE'],'existing DEV method conserved');
ok(MigrationDocumentPlan::optionalBridgeMethod(['FORMA_PAGAMENT'=>'TRANSFERENCIA'],$original)===null,'conflict remains review');
ok(MigrationDocumentPlan::optionalBridgeMethod(['FORMA_PAGAMENT'=>str_repeat('x',41)],$emptyOriginal)===null,'invalid nonempty value is not absence');
ok(MigrationDocumentPlan::optionalBridgeMethod([],$emptyOriginal)===null,'missing field is not verified absence');
$optionalDecision=$opt+['bridge_policy'=>MigrationDocumentPlan::HISTORICAL_BRIDGE_POLICY,'member_count'=>0,'member_ids'=>[]];
ok(MigrationDocumentPlan::optionalBridgeDecision($optionalDecision,$emptyOriginal),'no members and no method accepted explicitly');
ok(!MigrationDocumentPlan::optionalBridgeDecision($optionalDecision,$original),'cannot drop known original method');
ok(!MigrationDocumentPlan::optionalBridgeDecision(array_replace($optionalDecision,['member_count'=>1]),$emptyOriginal),'count not a member identity');
ok(!MigrationDocumentPlan::optionalBridgeDecision(array_replace($optionalDecision,['member_count'=>2,'member_ids'=>[42,42]]),$emptyOriginal),'duplicate members rejected');
ok(MigrationDocumentPlan::optionalBridgeDecision(array_replace($optionalDecision,['member_count'=>2,'member_ids'=>[42,43]]),$emptyOriginal),'exact sorted original member IDs');
// Fifth plan: original nullable link fields are separate from current members.
$historicalGraph=$g;$historicalGraph['links'][1]['FACTURA_RELACIONADA']=null;$historicalGraph['links'][1]['IDPAG']=null;
$fifth=fn($graph,$familyMembers=null,$gm=null,$wm=null)=>SifDevTransfer::invoice($f,$graph, $original,$familyMembers??[$member],$cols,[],'/not-a-vault',true,true,true,true,true,$gm??[42=>$member],$wm??[42=>$member]);
rejects(fn()=>SifDevTransfer::invoice($f,$historicalGraph,$original,[$member],$cols,[],'/not-a-vault',true,true,true,true),'TRANSFER_LINK_EXTRA');
$he=$fifth($historicalGraph);$hp=prodInvoice($original,$he['decision'],[$member],true);
$hBuilt=(new Prisma\Sif\Service\HistoricalInvoicePayloadBuilder())->build($hp);
ok($hBuilt['relations'][0]['factura_relacionada']===55&&$hBuilt['relations'][1]['factura_relacionada']===null
    &&$hBuilt['relations'][1]['idpag']===null&&$hBuilt['relations'][1]['source_id']===42,'keep NULL historical fields without changing fiscal root');
ok($he['decision']['historical_members'][0]['current_idpag']===7&&$he['decision']['family_members']===[42]
    &&$hp['payment_status']==='UNKNOWN','current membership and history separated, no payment');
$bad=$historicalGraph;$bad['links'][1]['IDPAG']='0';
rejects(fn()=>$fifth($bad),'TRANSFER_HISTORICAL_LINK_ID');
$bad=$historicalGraph;$bad['links'][1]['IDPAG']='999';
rejects(fn()=>$fifth($bad),'TRANSFER_HISTORICAL_IDPAG_REVIEW');
$bad['links'][1]['DS_ORDER']='000000001234';
$oldId=$fifth($bad);$oldPayload=prodInvoice($original,$oldId['decision'],[$member],true);
ok($oldPayload['relations'][1]['idpag']===999&&$oldPayload['relations'][1]['ds_order']==='000000001234','positive old IDPAG retained only with exact original order');
$bad['links'][1]['DS_ORDER']='9999';rejects(fn()=>$fifth($bad),'TRANSFER_RELATION_ORDER_REFERENCE');
$bad=$historicalGraph;$bad['links'][1]['SOURCE_TYPE']='OTHER';
rejects(fn()=>$fifth($bad),'TRANSFER_HISTORICAL_OTHER_LINK_REVIEW');
$bad=$historicalGraph;$bad['links'][0]['FACTURA_RELACIONADA']='56';
rejects(fn()=>$fifth($bad),'TRANSFER_HISTORIC_LINK');
rejects(fn()=>$fifth($historicalGraph,[$member],[42=>$member],[42=>array_replace($member,['IDPAG'=>'8'])]),'TRANSFER_HISTORICAL_MEMBER_SOURCE_DIFFERS');
rejects(fn()=>$fifth($historicalGraph,[$member],[42=>$member],[42=>array_replace($member,['DNI'=>'DIFFERENT'])]),'TRANSFER_HISTORICAL_MEMBER_SOURCE_DIFFERS');
ok($fifth($historicalGraph,[$member],[42=>$member],[42=>$member+['OBSERVACIONS'=>'unrelated WEB DEV observation']])===$he,'mutable DEV metadata does not change original relation');

$linked=array_replace($member,['FACTURA_RELACIONADA'=>'56']);
$cross=$g;$cross['links'][1]['FACTURA_RELACIONADA']='56';
rejects(fn()=>$fifth($cross,[],[42=>$linked],[42=>$linked]),'TRANSFER_HISTORICAL_CROSS_FAMILY_REVIEW');
$cross['links'][1]['ID_FACTURA_LINIA']='9';
$crossEntry=$fifth($cross,[],[42=>$linked],[42=>$linked]);$crossPayload=prodInvoice($original,$crossEntry['decision'],[$linked],true);
ok($crossEntry['decision']['family_members']===[]&&$crossPayload['relations'][0]['factura_relacionada']===55
    &&$crossPayload['relations'][1]['factura_relacionada']===56&&$crossPayload['relations'][1]['line_order']===1,'cross-family requires exact current and original relation reference');
rejects(fn()=>prodInvoice($original,array_replace($crossEntry['decision'],['before'=>1]),[$linked],true),'TRANSFER_HISTORICAL_BEFORE_PAYMENT_MEMBER');

$bad=$cross;$bad['links'][1]['FACTURA_RELACIONADA']='57';
rejects(fn()=>$fifth($bad,[],[42=>$linked],[42=>$linked]),'TRANSFER_HISTORICAL_FAMILY_REVIEW');
rejects(fn()=>prodInvoice(array_replace($original,['generada'=>'2024-12-01']),$he['decision'],[$member],false),'TRANSFER_HISTORICAL_LINK_SCOPE');
rejects(fn()=>prodInvoice($original,$he['decision'],[array_replace($member,['IDPAG'=>'8'])],true),'TRANSFER_HISTORICAL_MEMBER_SOURCE_DIFFERS');
if(class_exists(PDO::class)){
    require_once dirname(__DIR__,4).'/src/Repository/HistoricalInvoiceMigrationRepository.php';
    class SupplementFakeStatement extends PDOStatement{
        public function __construct(private SupplementFakePdo $owner,private string $sql){}
        public function execute(?array $params=null):bool{$this->owner->calls[]=[$this->sql,$params];return true;}
        public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args):array{return [['ID'=>'777','ORDRE'=>'1']];}
    }
    class SupplementFakePdo extends PDO{
        public array $calls=[];
        public function __construct(){}
        public function prepare(string $query,array $options=[]):PDOStatement|false{return new SupplementFakeStatement($this,$query);}
    }
    require_once dirname(__DIR__,2).'/produccio/core.php';
    // Exercise the real job compiler for a rectifier without enrollment
    // membership. No DB reads are possible via this fixture.
    $soloSrc=array_replace($rs,['factura_relacionada'=>'0']);
    $soloGraph=$rr;$soloGraph['links']=[$g['links'][0]];$soloGraph['links'][0]['FACTURA_RELACIONADA']=null;
    $psrc=array_replace($original,['id'=>'11','num'=>'A2024/11','ordre'=>'11']);
    $soloParents=$parents;$soloParents[$other]['source_digest']=MigrationInitialSource::invoice($psrc);
    $solo=SifDevTransfer::invoice($rf,$soloGraph,$soloSrc,[],$cols,$soloParents,'/not-a-vault',true,true,true);
    $soloEntry=SifDevTransfer::recordEntry(['key'=>'INVOICE:10','status'=>'CANDIDATE_REVIEW','source_digest'=>$solo['source_digest'],'dev_digest'=>$d,'entry'=>$solo]);
    $soloEntry['decision']['proof']=$h;$fakeRead=new SupplementFakePdo();
    $cache=['factures'=>[10=>$soloSrc,11=>$psrc],'inscripcions'=>[]];
    $rectJob=prodJob(['gestio'=>$fakeRead,'web'=>$fakeRead],$soloEntry,$cache,true);
    ok($rectJob['sources']=== [MigrationDocumentPlan::canonical($psrc)]
        &&$rectJob['rectifies'][0]['details']==='Nota original conservada'&&!$fakeRead->calls,'PROD compiler pins exact parent source and details');
    $soloGraph['rectifies'][0]['DETAILS']=$details;
    $soloStructured=SifDevTransfer::invoice($rf,$soloGraph,$soloSrc,[],$cols,$soloParents,'/not-a-vault',true,true,true,true);
    $structuredProof=SifDevTransfer::recordEntry(['key'=>'INVOICE:10','status'=>'CANDIDATE_REVIEW','source_digest'=>$soloStructured['source_digest'],'dev_digest'=>$d,'entry'=>$soloStructured]);
    $structuredProof['decision']['proof']=$h;
    $structuredJob=prodJob(['gestio'=>$fakeRead,'web'=>$fakeRead],$structuredProof,$cache,true);
    ok($structuredJob['rectifies'][0]['details']===$details&&$structuredJob['rectifies'][0]['rectifier_invoice']===10,'PROD compiler retains exact structured metadata');
    $cache['factures'][11]['import']='99.99';
    rejects(fn()=>prodJob(['gestio'=>$fakeRead,'web'=>$fakeRead],$soloEntry,$cache,true),'TRANSFER_RECTIFICATION_SOURCE_CHANGED');
    verifyHistoricalExtraMetadata($fakeRead,['payload'=>['operation_description'=>'Nota']],[ 'DESCRIPCIO_OPERACIO'=>'Nota']);ok(true,'description verified on readback');
    rejects(fn()=>verifyHistoricalExtraMetadata($fakeRead,['payload'=>['operation_description'=>'Nota']],[ 'DESCRIPCIO_OPERACIO'=>'Different']),'HISTORICAL_DESCRIPTION_POST');
    class HistoricalMemberFakeStatement extends PDOStatement{
        public function __construct(private HistoricalMemberFakePdo $owner,private string $sql){}
        public function execute(?array $params=null):bool{$this->owner->calls[]=[$this->sql,$params];return true;}
        public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args):array{return $this->owner->result;}
    }
    class HistoricalMemberFakePdo extends PDO{
        public array $calls=[];
        public function __construct(public array $result){}
        public function prepare(string $query,array $options=[]):PDOStatement|false{return new HistoricalMemberFakeStatement($this,$query);}
    }
    $fullCols=prodMap()['inscripcions']['cols'];$full=array_replace(array_fill_keys($fullCols,null),$linked);
    $fullCross=SifDevTransfer::invoice($f,$cross,$original,[],$fullCols,[],'/not-a-vault',true,true,true,true,true,[42=>$full],[42=>$full]);
    $fullEntry=SifDevTransfer::recordEntry(['key'=>'INVOICE:10','status'=>'CANDIDATE_REVIEW','source_digest'=>$fullCross['source_digest'],'dev_digest'=>$d,'entry'=>$fullCross]);
    $fullEntry['decision']['proof']=$h;$gestRead=new HistoricalMemberFakePdo([]);$webRead=new HistoricalMemberFakePdo([$full]);
    $job=prodJob(['gestio'=>$gestRead,'web'=>$webRead],$fullEntry,['factures'=>[10=>$original],'inscripcions'=>[42=>$full]],true);
    ok($job['member_policy']===MigrationDocumentPlan::HISTORICAL_MEMBER_POLICY&&$job['payload']['relations'][1]['factura_relacionada']===56
        &&count($webRead->calls)===1,'PROD pins outside member without changing original family');
    $fullDrift=$full;$fullDrift['DNI']='CHANGED';
    rejects(fn()=>prodJob(['gestio'=>$gestRead,'web'=>new HistoricalMemberFakePdo([$fullDrift])],$fullEntry,['factures'=>[10=>$original],'inscripcions'=>[42=>$fullDrift]],true),'INITIAL_MEMBER_SOURCE_CHANGED');
    $postRows=[
        ['SOURCE_TYPE'=>'HISTORIC_WEB_FACTURES','SOURCE_ID'=>'10','RELATION_TYPE'=>'HISTORIC_LINK','FACTURA_RELACIONADA'=>'55','IDPAG'=>null,'VISIBLE_ALUMNE'=>'0','DS_ORDER'=>null,'ID_FACTURA_LINIA'=>null],
        ['SOURCE_TYPE'=>'INSCRIPCIO','SOURCE_ID'=>'42','RELATION_TYPE'=>'ORIGIN','FACTURA_RELACIONADA'=>'56','IDPAG'=>'7','VISIBLE_ALUMNE'=>'0','DS_ORDER'=>null,'ID_FACTURA_LINIA'=>'777']
    ];
    verifyHistoricalExtraMetadata(new HistoricalMemberFakePdo($postRows),$job,['UUID_FACTURA'=>$uuid]);ok(true,'full member graph readback');
    $postRows[1]['FACTURA_RELACIONADA']='55';
    rejects(fn()=>verifyHistoricalExtraMetadata(new HistoricalMemberFakePdo($postRows),$job,['UUID_FACTURA'=>$uuid]),'HISTORICAL_MEMBER_POST');
    $repo=(new ReflectionClass(Prisma\Sif\Repository\HistoricalInvoiceMigrationRepository::class))->newInstanceWithoutConstructor();
    $insert=new ReflectionMethod($repo,'insertRelations');
    $fake=new SupplementFakePdo();$insert->invoke($repo,$fake,$built,$uuid);
    ok(count($fake->calls)===3&&str_contains($fake->calls[2][0],'ID_FACTURA_LINIA')
        &&$fake->calls[2][1][6]==='000000001234'&&$fake->calls[2][1][8]==='777','actual repository maps line reference to target ID');
    $idempotency=new ReflectionMethod($repo,'idempotencyPayload');
    $hashPayload=$idempotency->invoke($repo,$built);
    ok(in_array(1,array_column($hashPayload['relations'],'line_order'),true),'line reference bound in idempotency payload');
}
$p=['UUID_PAYMENT'=>$other,'SOURCE_CHANNEL'=>'MIGRATION','TIPUS_MOVIMENT'=>'CHARGE','ESTAT'=>'CONFIRMED','IDEMPOTENCY_KEY'=>'MIG3|CHARGE|001',
    'NOTES'=>'Historical evidence '.$h,'IDPAG'=>'7','METODE'=>'REDSYS','DS_ORDER'=>'001','REFERENCIA_BANCARIA'=>null,'IMPORT'=>'100.00','DATA_MOVIMENT'=>'2024-12-01 12:00:00'];
$j=[['job_key'=>hash('sha256','CHARGE|001'),'job_type'=>'CHARGE','evidence'=>$h]];
$alloc=[['UUID_FACTURA'=>$uuid,'IMPORT_ASSIGNAT'=>'100.00','TIPUS_ASSIGNACIO'=>'INVOICE_PAYMENT']];
$roots=[['UUID_MOVEMENT'=>$root,'ID'=>'2','MOVEMENT_TYPE'=>'EXTERNAL_ALLOCATION','UUID_PAYMENT'=>$other,'UUID_FACTURA'=>$uuid,'ID_FACTURA_LINIA'=>'9',
    'ID_INSC_DESTI'=>'42','CURRENCY'=>'EUR','IDEMPOTENCY_KEY'=>'MIG3|CHARGE|001|ROOT|0','IMPORT'=>'100.00']];
$docs=[$uuid=>['source_id'=>10,'family'=>55,'historical'=>true,'source_digest'=>$e['source_digest'],'nif'=>$src['cif']]];
$charge=fn($p,$j,$a,$r)=>SifDevTransfer::charge($p,$j,$a,$r,$docs,[9=>$l],[42=>$member],$cols);
$ce=$charge($p,$j,$alloc,$roots);ok($ce['decision']['ref']==='001'&&$ce['original_evidence']===$h&&$ce['decision']['approved']===false,'charge candidate preserves receipt');
rejects(fn()=>$charge(array_replace($p,['SOURCE_CHANNEL'=>'WEB']),$j,$alloc,$roots),'EXCLUDED_NON_HISTORICAL_PAYMENT');
rejects(fn()=>$charge($p,[],$alloc,$roots),'TRANSFER_PAYMENT_EVIDENCE');
rejects(fn()=>$charge($p,$j,[],$roots),'TRANSFER_PAYMENT_TOTAL');
rejects(fn()=>$charge($p,$j,$alloc,[array_replace($roots[0],['ID_INSC_DESTI'=>'99'])]),'TRANSFER_PAYMENT_ROOT');
$ce['decision']['approved']=true;$ce['decision']['proof']=$h;$ce['dev_transfer']=['key'=>'EVENT:CHARGE:001','dev_digest'=>$d,
    'source_digest'=>MigrationInitialSource::hash([$ce['member_digests'],$ce['invoice_digests']])];
prodDevTransferEntry($ce);ok(true,'prod receives stable evidence');
$bad=$ce;$bad['invoice_digests'][10]=$h;rejects(fn()=>prodDevTransferEntry($bad),'DEV_TRANSFER_EVENT_ENTRY');
prodDevTransferDocuments($ce,[$src]);ok(true,'original document recheck');
rejects(fn()=>prodDevTransferDocuments($ce,[array_replace($src,['import'=>'101.00'])]),'DEV_TRANSFER_DOCUMENT_DRIFT');
$fund=['ID'=>'3','IDEMPOTENCY_KEY'=>'MIG3|TRANSFER|T1|FUND','MOVEMENT_TYPE'=>'INTERNAL_TRANSFER','CURRENCY'=>'EUR','CORRELATION_ID'=>'MIG3-'.substr(hash('sha256','MIG3|TRANSFER|T1'),0,40),
    'ID_INSC_ORIGEN'=>'42','ID_INSC_DESTI'=>'43','IMPORT'=>'100.00'];
$target=array_replace($member,['ID'=>'43']);$fj=[['job_key'=>hash('sha256','TRANSFER|T1'),'job_type'=>'TRANSFER','evidence'=>$h]];
$prov=[['UUID_SOURCE_MOVEMENT'=>$root,'RELATION_TYPE'=>'CONSUMES','IMPORT'=>'100.00']];
$roots[0]['parent_evidence']=$h;
$fe=SifDevTransfer::fund($fund,$fj,$prov,[$root=>$roots[0]],[42=>$member,43=>$target],$cols,[],[],[],[],[],[]);
ok($fe['fund_keys'][$root]['key']==='MIG3|CHARGE|001|ROOT|0'&&$fe['decision']['funds'][$root]===10000,'stable fund provenance');
rejects(fn()=>SifDevTransfer::fund($fund,$fj,$prov,[$root=>array_replace($roots[0],['IDEMPOTENCY_KEY'=>'QA:ROOT'])],[42=>$member,43=>$target],$cols,[],[],[],[],[],[]),'TRANSFER_FUND_PROVENANCE');
ok(SifDevTransfer::stage($e)===0&&SifDevTransfer::stage($ce)===3&&SifDevTransfer::stage($fe)===4,'dependency order');
// Evidence bytes are never generated by the planner. Here the fixture is
// an isolated unit-test file; there is no business material or DB connection.
$dir=sys_get_temp_dir().'/sif-transfer-test-'.bin2hex(random_bytes(5));mkdir($dir,0700);
try{
    $bytes='synthetic unit test proof only';$proof=hash('sha256',$bytes);file_put_contents($dir.'/'.$proof,$bytes);chmod($dir.'/'.$proof,0600);
    $approval=['approved'=>true,'key'=>$cand['key'],'source_digest'=>$cand['source_digest'],'dev_digest'=>$cand['dev_digest'],'proof'=>$proof];
    $approved=SifDevTransfer::approve($cand,$approval,$dir);
    ok($approved['decision']['approved']===true&&$approved['decision']['proof']===$proof,'reviewed bytes');
    prodDevTransferEntry($approved);ok(true,'invoice transfer contract');
    file_put_contents($dir.'/'.$proof,'changed');
    rejects(fn()=>SifDevTransfer::approve($cand,$approval,$dir),'TRANSFER_PROOF_BYTES');
}finally{unlink($dir.'/'.$proof);rmdir($dir);}
if(class_exists(PDO::class)){
    class TransferFakeStatement extends PDOStatement{
        public function __construct(private array $row,private array $expect){}
        public function execute(?array $params=null):bool{ok($params===$this->expect,'lookup by stable key or journal');return true;}
        public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args):array{return [$this->row];}
    }
    class TransferFakePdo extends PDO{
        public function __construct(private array $row){}
        public function prepare(string $query,array $options=[]):PDOStatement|false{
            if(str_starts_with($query,'SELECT job_type,evidence'))return new TransferFakeStatement(['job_type'=>'CHARGE','evidence'=>str_repeat('a',64)],[hash('sha256','CHARGE|001')]);
            ok(str_starts_with($query,'SELECT UUID_MOVEMENT')&&str_contains($query,'WHERE IDEMPOTENCY_KEY=?'),'read-only target identity');
            return new TransferFakeStatement($this->row,['MIG3|CHARGE|001|ROOT|0']);
        }
    }
    $targetUuid='40000000-0000-4000-8000-000000000004';$trow=['UUID_MOVEMENT'=>$targetUuid,'MOVEMENT_TYPE'=>'EXTERNAL_ALLOCATION','ID_INSC_DESTI'=>'42','IMPORT'=>'100.00','CURRENCY'=>'EUR'];
    $resolved=prodDevTransferEvent($fe,new TransferFakePdo($trow));
    ok($resolved['funds']===[$targetUuid=>10000]&&!isset($resolved['funds'][$root]),'PROD funds never use DEV UUID');
    rejects(fn()=>prodDevTransferEvent($fe,new TransferFakePdo(array_replace($trow,['IMPORT'=>'99.99']))),'DEV_TRANSFER_FUND_TARGET');
}
// The shared analysis reader includes the authenticated private connection
// guard, even in CLI. A missing marker previously caused a silent exit(1).
$entry=file_get_contents(dirname(__DIR__).'/sif-dev-transfer-cron.php');
$marker=strpos($entry,"define('PRISMA_BATCH_PRIVATE',true);");
$open=strpos($entry,'MigrationAnalysisDb::open($c)');
ok($marker!==false&&$open!==false&&$marker<$open,'private CLI include before shared opener');
ok(str_contains($entry,'UNEXPECTED_EARLY_EXIT')&&str_contains($entry,'if(!$active||$done)return;'),'unexpected exit reports ERROR; completed paths do not');
echo "SIF_DEV_TRANSFER {$n} checks PASS\n";
