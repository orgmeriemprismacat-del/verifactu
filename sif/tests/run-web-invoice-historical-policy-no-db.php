<?php
declare(strict_types=1);
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Service\WebSifInvoiceBridgePlanner as Planner;
use Prisma\Sif\Service\WebSifInvoiceBridgeReadService as Reader;
use Prisma\Sif\Service\WebInvoiceRelationWriter as Writer;
use Prisma\Sif\Service\PayloadIdempotencyValidator;
use Prisma\Sif\Repository\HistoricalInvoiceMigrationRepository;
use Prisma\Sif\Domain\UuidGenerator;

$count=0;
function demand(bool $ok,string $label):void { global $count; if(!$ok)throw new RuntimeException($label);$count++; }
function rejects(callable $work,string $code):void { try{$work();}catch(Throwable $e){demand($e->getMessage()===$code,$code.': '.$e->getMessage());return;}throw new RuntimeException('Expected '.$code); }
$uuid='00000000-0000-4000-a000-000000000001';
$payload=[
 'num_visible'=>'A2026/12','series'=>'A','year'=>2026,'num_seq'=>12,'type'=>'F1',
 'legacy_id'=>42,'idempotency_key'=>'HISTORIC|LEGACY:SYNTHETIC:42',
 'issue_date'=>'2026-01-02 00:00:00','operation_date'=>null,'payment_date'=>null,
 'payment_status'=>'UNKNOWN','legacy_e_fact'=>0,'emesa_abans_cobrament'=>0,
 'invoice_status'=>'HISTORICAL','aeat_status'=>'NO_VERIFACTU','source_channel'=>'MIGRACIO',
 'issuer'=>['nif'=>'SYNTHETIC','name'=>'Synthetic issuer'],
 'billing'=>['name'=>'Synthetic recipient','nif'=>'SYNTHETIC','address'=>null,'cp'=>null,'city'=>null,'province'=>null,'country'=>'ES','email'=>null],
 'totals'=>['import_base'=>'90.00','discount'=>'0.00','taxable_base'=>'90.00','iva_regim'=>'EXEMPT','iva_pct'=>'0.00','iva_import'=>'0.00','total'=>'90.00'],
 'lines'=>[['concept'=>'Synthetic course','detail'=>null,'quantity'=>'1.00','unit_price'=>'90.00','import_base'=>'90.00','taxable_base'=>'90.00','iva_regim'=>'EXEMPT','iva_pct'=>'0.00','iva_import'=>'0.00','total'=>'90.00','source_type'=>'HISTORIC_WEB_FACTURES','source_id'=>42]],
 'relations'=>[['factura_relacionada'=>20,'source_type'=>'HISTORIC_WEB_FACTURES','source_id'=>42,'relation_type'=>'HISTORIC_LINK','visible_alumne'=>0]],
];
$repository=new HistoricalInvoiceMigrationRepository(new UuidGenerator());
$hash=(new PayloadIdempotencyValidator())->calculateHash($repository->historicalMaterial($payload));
$invoice=[
 'UUID_FACTURA'=>$uuid,'IDEMPOTENCY_KEY'=>$payload['idempotency_key'],'IDEMPOTENCY_PAYLOAD_HASH'=>$hash,
 'NUM_VISIBLE'=>'A2026/12','TIPUS_SERIE'=>'A','ANY_FACT'=>2026,'NUM_SEQ'=>12,'TIPUS_FACTURA'=>'F1',
 'DATA_EMISSIO'=>'2026-01-02 00:00:00','DATA_OPERACIO'=>null,'DATA_PAGAMENT'=>null,
 'ESTAT_COBRAMENT'=>'UNKNOWN','E_FACT'=>0,'EMESA_ABANS_COBRAMENT'=>0,'ESTAT_FACTURA'=>'HISTORICAL','ESTAT_AEAT'=>'NO_VERIFACTU','SOURCE_CHANNEL'=>'MIGRACIO',
 'DESCRIPCIO_OPERACIO'=>null,'EMISSOR_NIF'=>'SYNTHETIC','EMISSOR_NOM'=>'Synthetic issuer',
 'BILLING_NOM_RAO'=>'Synthetic recipient','BILLING_NIF_CIF'=>'SYNTHETIC','BILLING_ADRECA'=>null,'BILLING_CP'=>null,'BILLING_POBLACIO'=>null,'BILLING_PROVINCIA'=>null,'BILLING_PAIS'=>'ES','BILLING_EMAIL'=>null,
 'IMPORT_BASE'=>'90.00','DESC_IMPORT'=>'0.00','BASE_IMPOSABLE'=>'90.00','IVA_REGIM'=>'EXEMPT','IVA_PCT'=>'0.00','IVA_IMPORT'=>'0.00','INVERSIO_SUBJECTE_PASSIU'=>0,'CAUSA_EXEMPCIO_NO_SUBJECTA'=>null,'RECARREC_EQUIVALENCIA_PCT'=>null,'RECARREC_EQUIVALENCIA_IMPORT'=>null,'TOTAL'=>'90.00',
];
$line=[
 'ID'=>9,'UUID_FACTURA'=>$uuid,'ORDRE'=>1,'CONCEPTE'=>'Synthetic course','DETALL'=>null,'QUANTITAT'=>'1.00','PREU_UNITARI'=>'90.00',
 'IMPORT_BASE'=>'90.00','DESC_ORIGEN'=>null,'DESC_MODE'=>null,'DESC_ID'=>null,'DESC_CODI_PROMO'=>null,'DESC_PCT'=>null,'DESC_IMPORT'=>'0.00','DESC_TEXT_VISIBLE'=>null,'DESC_MOTIU_INTERN'=>null,
 'BASE_IMPOSABLE'=>'90.00','IVA_REGIM'=>'EXEMPT','IVA_PCT'=>'0.00','IVA_IMPORT'=>'0.00','INVERSIO_SUBJECTE_PASSIU'=>0,'CAUSA_EXEMPCIO_NO_SUBJECTA'=>null,'RECARREC_EQUIVALENCIA_PCT'=>null,'RECARREC_EQUIVALENCIA_IMPORT'=>null,'TOTAL'=>'90.00','SOURCE_TYPE'=>'HISTORIC_WEB_FACTURES','SOURCE_ID'=>42,
];
$relation=['ID'=>4,'UUID_FACTURA'=>$uuid,'FACTURA_RELACIONADA'=>20,'SOURCE_TYPE'=>'HISTORIC_WEB_FACTURES','SOURCE_ID'=>42,'RELATION_TYPE'=>'HISTORIC_LINK','IDPAG'=>null,'DS_ORDER'=>null,'VISIBLE_ALUMNE'=>0];
$member=['ID'=>1,'FACTURA_RELACIONADA'=>20,'ANY'=>2025,'MES'=>'10','CURS'=>'C_SYNTHETIC','IDPAG'=>21,'ENTITAT'=>null];
$member2=$member;$member2['ID']=2;$member2['ANY']=2026;
$case=['legacy_invoice_id'=>42,'cohort'=>'PERMITTED_SOURCE65','input_sha256'=>str_repeat('a',64),'normalized_material_sha256'=>$hash,
 'source_group'=>20,'uuid_factura'=>$uuid,'document_type'=>'INVOICE','normalized_payload'=>$payload,
 'expected_invoice'=>$invoice,'expected_lines'=>[$line],'expected_relations'=>[$relation],
 'expected_claim'=>['SOURCE_TYPE'=>'HISTORIC_WEB_FACTURES','SOURCE_ID'=>42,'UUID_FACTURA'=>$uuid,'IDEMPOTENCY_KEY'=>$payload['idempotency_key']],
 'expected_rectifications'=>[],'expected_parent_claims'=>[],'expected_parent_invoices'=>[],'expected_parent_relations'=>[],
 'source_members'=>[$member,$member2],'expected_web_link'=>null];
$planner=new Planner();$planned=$planner->planHistoricalDocumentary($case,[$member2,$member]);
demand(count($planned['candidates'])===1,'one group document despite two editions');
demand($planned['ready_for_write']===false && $planned['payment_authorized']===false && $planned['invoice_download_authorized']===false,'candidate grants no rights');
demand($planned['sif_origins_to_create']===[],'no inferred SIF origins');
demand($planned['candidates'][0]['sync_state']==='VERIFIED','new documentary state canonical');
$contextDigest=Planner::historicalContextDigest([$case]);
$orderedCase=$case;$orderedCase['source_members']=[$member2,$member];
demand(Planner::historicalContextDigest([$orderedCase])===$contextDigest,'context digest ignores source row order');
$typedCase=$case;foreach($typedCase['source_members']as&$m){foreach($m as&$v)if(is_int($v))$v=(string)$v;unset($v);}unset($m);
demand(Planner::historicalContextDigest([$typedCase])===$contextDigest,'context digest accepts SQL integer strings');
$nullCase=$case;$nullCase['source_members'][0]['ENTITAT']=0;
demand(Planner::historicalContextDigest([$nullCase])!==$contextDigest,'context digest preserves NULL versus zero');
$changed=$member;$changed['ENTITAT']=0;
rejects(fn()=>$planner->planHistoricalDocumentary($case,[$changed,$member2]),'HISTORICAL_WEB_MEMBERSHIP_CHANGED');
foreach(['ANY','MES','CURS','IDPAG','FACTURA_RELACIONADA','ID'] as $column){$changed=$member;$changed[$column]=$column==='CURS'?'OTHER':999;rejects(fn()=>$planner->planHistoricalDocumentary($case,[$changed,$member2]),$column==='FACTURA_RELACIONADA'?'HISTORICAL_FULL_WEB_CONTEXT_REQUIRED':'HISTORICAL_WEB_MEMBERSHIP_CHANGED');}
$incomplete=$member;unset($incomplete['ENTITAT']);rejects(fn()=>$planner->planHistoricalDocumentary($case,[$incomplete,$member2]),'HISTORICAL_FULL_WEB_CONTEXT_REQUIRED');
rejects(fn()=>$planner->planHistoricalDocumentary($case,[$member,$member]),'HISTORICAL_DUPLICATE_WEB_MEMBER');
rejects(fn()=>$planner->planHistoricalDocumentary($case,[]),'HISTORICAL_WEB_MEMBERSHIP_CHANGED');
$ordinary=$planner->plan(['uuid_factura'=>$uuid,'document_type'=>'INVOICE','confirmed_in_sif'=>true],
 [['source_type'=>'INSCRIPCIO','source_id'=>1,'factura_relacionada'=>20]],
 [['id'=>1,'factura_relacionada'=>20,'academic_year'=>2025,'entity'=>null],['id'=>2,'factura_relacionada'=>20,'academic_year'=>2026,'entity'=>null]]);
demand($ordinary['reason_codes']===['GROUP_REUSED_ACROSS_SCOPES'],'ordinary scope policy preserved');
demand(Writer::inspectHistoricalLink($case,[],[])==='CREATE','missing classified create');
$link=['ID'=>7,'FACTURA_RELACIONADA'=>20,'SIF_UUID_FACTURA'=>$uuid,'TIPUS_DOCUMENT'=>'INVOICE','FORMA_PAGAMENT'=>null,'SYNC_STATE'=>'VERIFIED','IDEMPOTENCY_KEY'=>$planned['candidates'][0]['idempotency_key']];
demand(Writer::inspectHistoricalLink($case,[$link],[$link])==='REPLAY','canonical committed result replays');
foreach(['PENDING','REVIEW_REQUIRED']as$state){$pending=$link;$pending['SYNC_STATE']=$state;rejects(fn()=>Writer::inspectHistoricalLink($case,[$pending],[$pending]),'EXISTING_LINK_REQUIRES_REVIEW');demand($pending['SYNC_STATE']===$state,'no state mutation');}
$legacy=$link;$legacy['IDEMPOTENCY_KEY']='existing-retained-key';$legacy['FORMA_PAGAMENT']='TRANSFER';$expected=$case;$expected['expected_web_link']=$legacy;
demand(Writer::inspectHistoricalLink($expected,[$legacy],[])==='REPLAY','explicit existing metadata retained');
$changed=$legacy;$changed['FORMA_PAGAMENT']=null;rejects(fn()=>Writer::inspectHistoricalLink($expected,[$changed],[]),'HISTORICAL_EXISTING_LINK_CHANGED');
rejects(fn()=>Writer::inspectHistoricalLink($expected,[],[]),'HISTORICAL_EXPECTED_LINK_DISAPPEARED');
$wrong=$link;$wrong['FACTURA_RELACIONADA']=21;rejects(fn()=>Writer::inspectHistoricalLink($case,[],[$wrong]),'IDEMPOTENCY_KEY_REUSED_FOR_OTHER_DOCUMENT');
rejects(fn()=>Writer::inspectHistoricalLink($case,[$link,$link],[]),'EXISTING_WEB_DOCUMENT_CONFLICT');
$material=new ReflectionMethod(Reader::class,'assertPersistedHistoricalMaterial');
$material->invoke(null,$case,$invoice,[$line],[$relation]);demand(true,'persisted full material matches owner source hash');
$changed=$invoice;$changed['TOTAL']='89.99';rejects(fn()=>$material->invoke(null,$case,$changed,[$line],[$relation]),'HISTORICAL_PERSISTED_MATERIAL_CHANGED');
$changed=$line;$changed['DETALL']='different material';rejects(fn()=>$material->invoke(null,$case,$invoice,[$changed],[$relation]),'HISTORICAL_PERSISTED_MATERIAL_CHANGED');
$changed=$relation;$changed['VISIBLE_ALUMNE']=1;rejects(fn()=>$material->invoke(null,$case,$invoice,[$line],[$changed]),'HISTORICAL_PERSISTED_MATERIAL_CHANGED');
$changed=$case;$changed['normalized_payload']['totals']['total']='89.99';rejects(fn()=>$material->invoke(null,$changed,$invoice,[$line],[$relation]),'HISTORICAL_SOURCE_MATERIAL_HASH_CHANGED');
$changed=$invoice;$changed['IDEMPOTENCY_PAYLOAD_HASH']=str_repeat('f',64);rejects(fn()=>$material->invoke(null,$case,$changed,[$line],[$relation]),'HISTORICAL_SOURCE_MATERIAL_HASH_CHANGED');
// A target parent can legitimately have another UUID. Source material remains
// pinned; only the resolved parent identity changes the target owner's hash.
$rPayload=$payload;$rPayload['series']='R';$rPayload['type']='R1';$rPayload['num_visible']='R2026/12';
$rPayload['rectification']=['original_archive_decision'=>null,'original_legacy_id'=>43,
 'original_uuid_factura'=>'00000000-0000-4000-a000-000000000002','original_num_visible'=>'A2026/11',
 'mode'=>'DIFERENCIES','reason'=>'SYNTHETIC_REVIEW','review_reference_sha256'=>str_repeat('b',64)];
$rCase=$case;$rCase['normalized_payload']=$rPayload;
$rCase['normalized_material_sha256']=(new PayloadIdempotencyValidator())->calculateHash($repository->historicalMaterial($rPayload));
$targetR=$rPayload;$targetR['rectification']['original_uuid_factura']='00000000-0000-4000-a000-000000000003';
$targetHash=(new PayloadIdempotencyValidator())->calculateHash($repository->historicalMaterial($targetR));
demand($targetHash!==$rCase['normalized_material_sha256'],'source and actual target R hashes remain distinct');
$rInvoice=$invoice;$rInvoice['TIPUS_SERIE']='R';$rInvoice['TIPUS_FACTURA']='R1';$rInvoice['NUM_VISIBLE']='R2026/12';$rInvoice['IDEMPOTENCY_PAYLOAD_HASH']=$targetHash;
$material->invoke(null,$rCase,$rInvoice,[$line],[$relation],$targetR);
demand(true,'resolved target R material readback accepted without rewriting source pin');
rejects(fn()=>$material->invoke(null,$rCase,$rInvoice,[$line],[$relation]),'HISTORICAL_SOURCE_MATERIAL_HASH_CHANGED');
foreach(['original_legacy_id','original_num_visible','mode','reason','review_reference_sha256']as$field){
 $badTarget=$targetR;$badTarget['rectification'][$field]=$field==='original_legacy_id'?99:'CHANGED';
 rejects(fn()=>$material->invoke(null,$rCase,$rInvoice,[$line],[$relation],$badTarget),'HISTORICAL_TARGET_MATERIAL_NOT_SOURCE_BOUND');
}
rejects(fn()=>Planner::assertHistoricalPlan(['format'=>'PRISMA_WEB_HISTORICAL_DOCUMENTARY_PLAN_V1','policy'=>Planner::HISTORICAL_POLICY,'cases'=>array_fill(0,72,$case)]),'HISTORICAL_PLAN_NOT_REVIEWED_72');
echo "PASS $count historical documentary policy/material assertions (synthetic, no DB)\n";
