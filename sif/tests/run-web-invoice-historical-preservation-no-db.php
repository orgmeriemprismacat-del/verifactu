<?php
declare(strict_types=1);
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Service\WebSifInvoiceBridgePlanner as Planner;
use Prisma\Sif\Service\WebSifInvoiceBridgeReadService as Reader;

$checks=0;
function preservationDemand(bool $ok,string $label):void {global$checks;if(!$ok)throw new RuntimeException($label);$checks++;}
function preservationReject(callable $work,string $code):void {
    try{$work();}catch(Throwable$error){preservationDemand($error->getMessage()===$code,$code.': '.$error->getMessage());return;}
    throw new RuntimeException('Expected '.$code);
}
final class PreservationStatement extends PDOStatement {
    private array $parameters=[];
    public function __construct(private PreservationPdo $db,private string $sql){}
    public function execute(?array $params=null):bool {$this->parameters=$params??[];return true;}
    public function errorCode():?string{return'00000';}
    public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args):array{return$this->db->result($this->sql,$this->parameters);}
}
final class PreservationPdo extends PDO {
    public array $queries=[];
    public array $scopeClaims=[];
    public array $scopeEdges=[];
    public function __construct(public array $tables,public array $groups=[]){}
    public function prepare(string $query,array $options=[]):PDOStatement|false {
        preservationDemand(str_starts_with($query,'SELECT * FROM '),'only bounded SELECT is permitted');
        preservationDemand(str_contains($query,'LIMIT '),'every proof read is bounded');
        $this->queries[]=$query;return new PreservationStatement($this,$query);
    }
    public function result(string $sql,array $parameters):array {
        if(str_contains($sql,'AND SOURCE_ID IN ('))return array_values(array_filter($this->scopeClaims,static fn(array$r):bool=>in_array((int)$r['SOURCE_ID'],$parameters,true)));
        if(str_contains($sql,'WHERE UUID_FACTURA_RECTIFICATIVA IN ('))return$this->scopeEdges;
        if(str_contains($sql,'WHERE FACTURA_RELACIONADA='))return$this->groups[$parameters[0]]??[];
        if(preg_match('/FROM `?(factura_rectificacio|factura_linia|historical_invoice_legacy_coverage|fact_rels|factura)`?\b/',$sql,$m)!==1)throw new RuntimeException('UNREVIEWED_TABLE');
        $rows=$this->tables[$m[1]];
        if(str_contains($sql,'WHERE UUID_FACTURA IN ('))$rows=array_values(array_filter($rows,static fn(array$r):bool=>in_array($r['UUID_FACTURA'],$parameters,true)));
        return$rows;
    }
}
$a='00000000-0000-4000-a000-000000000001';$b='00000000-0000-4000-a000-000000000002';
$old='00000000-0000-4000-a000-000000000003';$future='00000000-0000-4000-a000-000000000004';
$component=array_fill_keys(Planner::HISTORICAL_PRESERVED_SIF_TABLES,[]);
foreach([$a,$b,$old]as$i=>$uuid){
    $component['factura'][]=['ID'=>$i+1,'UUID_FACTURA'=>$uuid,'TOTAL'=>$i===0?'70.00':'20.00','DATA_PAGAMENT'=>null,
        'NUM_VISIBLE'=>($i===2?'R':'A').'2026/'.($i+1),'TIPUS_SERIE'=>$i===2?'R':'A','EMISSOR_NIF'=>'SYNTHETIC',
        'ESTAT_FACTURA'=>'HISTORICAL','ESTAT_AEAT'=>'NO_VERIFACTU','SOURCE_CHANNEL'=>'MIGRACIO'];
    $component['factura_linia'][]=['ID'=>$i+1,'UUID_FACTURA'=>$uuid,'ORDRE'=>1,'CONCEPTE'=>'SYNTHETIC'];
    $component['historical_invoice_legacy_coverage'][]=['SOURCE_TYPE'=>'HISTORIC_WEB_FACTURES','SOURCE_ID'=>$i+1,'UUID_FACTURA'=>$uuid];
    $component['fact_rels'][]=['ID'=>$i+1,'UUID_FACTURA'=>$uuid,'FACTURA_RELACIONADA'=>50,'SOURCE_TYPE'=>'HISTORIC_WEB_FACTURES','SOURCE_ID'=>$i+1,'RELATION_TYPE'=>'HISTORIC_LINK'];
}
foreach([$a,$b]as$uuid)$component['factura_rectificacio'][]=['UUID_FACTURA_RECTIFICATIVA'=>$old,'UUID_FACTURA_RECTIFICADA'=>$uuid,'DETAILS'=>'{"historical_only":true}'];
$links=[];foreach([$a,$b,$old]as$i=>$uuid)$links[]=['ID'=>$i+1,'FACTURA_RELACIONADA'=>50,'SIF_UUID_FACTURA'=>$uuid,
    'TIPUS_DOCUMENT'=>$uuid===$old?'RECTIFICATIVA':'INVOICE','FORMA_PAGAMENT'=>null,'SYNC_STATE'=>'PENDING',
    'IDEMPOTENCY_KEY'=>'synthetic-existing-'.$i,'CREATED_AT'=>'2026-01-01 00:00:00.000000','UPDATED_AT'=>'2026-01-01 00:00:00.000000'];
$case=['legacy_invoice_id'=>40,'uuid_factura'=>$future,'source_group'=>50,
    'full_WEB_preservation_groups'=>[['source_group'=>50,'rows'=>$links],['source_group'=>51,'rows'=>[]]],
    'preserved_foreign_sif_component'=>$component,'expected_parent_invoices'=>array_slice($component['factura'],0,2),
    'expected_parent_family_edges'=>$component['factura_rectificacio']];
$webDigest=Planner::historicalWebPreservationDigest([$case]);$sifDigest=Planner::historicalForeignSifDigest([$case]);
$reordered=$case;$reordered['full_WEB_preservation_groups']=array_reverse($reordered['full_WEB_preservation_groups']);
$reordered['full_WEB_preservation_groups'][1]['rows']=array_reverse($links);
preservationDemand(Planner::historicalWebPreservationDigest([$reordered])===$webDigest,'group and row order is immaterial');
$reordered=$case;foreach($reordered['preserved_foreign_sif_component']as&$rows)$rows=array_reverse($rows);unset($rows);
preservationDemand(Planner::historicalForeignSifDigest([$reordered])===$sifDigest,'SIF row order is immaterial');
$typed=$case;$typed['preserved_foreign_sif_component']['factura'][0]['ID']='1';
preservationDemand(Planner::historicalForeignSifDigest([$typed])===$sifDigest,'SQL integer strings normalize');
$empty=$case;$empty['preserved_foreign_sif_component']=array_fill_keys(Planner::HISTORICAL_PRESERVED_SIF_TABLES,[]);
Planner::assertHistoricalForeignSifComponent($empty);preservationDemand(true,'empty reviewed components are explicit');
foreach(['ID'=>99,'IDEMPOTENCY_KEY'=>'adopted','FORMA_PAGAMENT'=>'TRANSFER','SYNC_STATE'=>'VERIFIED','CREATED_AT'=>'changed']as$field=>$value){
    $bad=$case;$bad['full_WEB_preservation_groups'][0]['rows'][0][$field]=$value;
    preservationDemand(Planner::historicalWebPreservationDigest([$bad])!==$webDigest,'all original WEB metadata is bound');
}
$bad=$case;$bad['full_WEB_preservation_groups'][1]['source_group']=52;
preservationDemand(Planner::historicalWebPreservationDigest([$bad])!==$webDigest,'empty group identity is bound');
$bad=$case;$bad['full_WEB_preservation_groups'][0]['rows'][0]['FACTURA_RELACIONADA']=51;
preservationReject(fn()=>Planner::historicalWebPreservationDigest([$bad]),'HISTORICAL_WEB_GROUP_PROOF_REQUIRED');
$bad=$case;$bad['full_WEB_preservation_groups'][]=$bad['full_WEB_preservation_groups'][0];
preservationReject(fn()=>Planner::historicalWebPreservationDigest([$bad]),'HISTORICAL_WEB_GROUP_PROOF_REQUIRED');
foreach(Planner::HISTORICAL_PRESERVED_SIF_TABLES as$table){
    $bad=$case;$bad['preserved_foreign_sif_component'][$table][0]['SYNTHETIC_ADOPTION']='changed';
    preservationDemand(Planner::historicalForeignSifDigest([$bad])!==$sifDigest,'every complete SIF table row is bound');
}
$bad=$case;$bad['preserved_foreign_sif_component']['factura'][0]['DATA_PAGAMENT']='0';
preservationDemand(Planner::historicalForeignSifDigest([$bad])!==$sifDigest,'NULL is distinct from zero');
$bad=$case;$bad['preserved_foreign_sif_component']['ledger']=[];
preservationReject(fn()=>Planner::historicalForeignSifDigest([$bad]),'HISTORICAL_FOREIGN_COMPONENT_PROOF_REQUIRED');
$bad=$case;$bad['preserved_foreign_sif_component']['factura'][0]['UUID_FACTURA']=$future;
preservationReject(fn()=>Planner::historicalForeignSifDigest([$bad]),'HISTORICAL_FOREIGN_COMPONENT_IDENTITY_INVALID');
$bad=$case;$bad['preserved_foreign_sif_component']['factura_linia'][0]['UUID_FACTURA']=$future;
preservationReject(fn()=>Planner::historicalForeignSifDigest([$bad]),'HISTORICAL_FOREIGN_COMPONENT_IDENTITY_INVALID');
$readSif=new ReflectionMethod(Reader::class,'assertHistoricalPreservedForeignComponent');
$db=new PreservationPdo($component);$readSif->invoke(null,$db,$case);preservationDemand(count($db->queries)===5,'only five allowlisted tables read');
preservationDemand(str_contains($db->queries[4],'UUID_FACTURA_RECTIFICATIVA<>?'),'new child edges excluded from old component comparison');
foreach(Planner::HISTORICAL_PRESERVED_SIF_TABLES as$table){
    $changed=$component;$changed[$table][0]['SYNTHETIC_ADOPTION']='changed';$db=new PreservationPdo($changed);
    preservationReject(fn()=>$readSif->invoke(null,$db,$case),'HISTORICAL_FOREIGN_COMPONENT_CHANGED_'.strtoupper($table));
}
$readWeb=new ReflectionMethod(Reader::class,'assertHistoricalPreservedWebGroups');
$db=new PreservationPdo([],[50=>$links,51=>[]]);$readWeb->invoke(null,$db,$case,true);
preservationDemand(count($db->queries)===2&&str_ends_with($db->queries[0],' FOR UPDATE'),'all reviewed groups locked');
$changed=$links;$changed[0]['SYNC_STATE']='VERIFIED';$db=new PreservationPdo([],[50=>$changed,51=>[]]);
preservationReject(fn()=>$readWeb->invoke(null,$db,$case,true),'HISTORICAL_PRESERVED_WEB_GROUP_CHANGED');
$db=new PreservationPdo([],[50=>$links,51=>[$links[0]]]);
preservationReject(fn()=>$readWeb->invoke(null,$db,$case,true),'HISTORICAL_PRESERVED_WEB_GROUP_CHANGED');
$familyDigest=Planner::historicalParentFamilyDigest([$case]);
$bad=$case;$bad['expected_parent_family_edges'][0]['DETAILS']='changed';
preservationDemand(Planner::historicalParentFamilyDigest([$bad])!==$familyDigest,'complete old family edge metadata is bound');
$bad=$case;$bad['expected_parent_family_edges']=[];
preservationDemand(Planner::historicalParentFamilyDigest([$bad])!==$familyDigest,'empty and nonempty reviewed families differ');
$readFamily=new ReflectionMethod(Reader::class,'assertHistoricalParentFamily');
$childClaim=['SOURCE_TYPE'=>'HISTORIC_WEB_FACTURES','SOURCE_ID'=>40,'UUID_FACTURA'=>$future];
$payload=['num_visible'=>'R2026/40','series'=>'R','year'=>2026,'num_seq'=>40,'type'=>'R1','issue_date'=>'2026-01-02 00:00:00',
    'idempotency_key'=>'HISTORIC|LEGACY:SYNTHETIC:40',
    'payment_status'=>'UNKNOWN','invoice_status'=>'HISTORICAL','aeat_status'=>'NO_VERIFACTU',
    'issuer'=>['nif'=>'SYNTHETIC','name'=>'Synthetic'],'billing'=>['name'=>'Synthetic','nif'=>'SYNTHETIC'],
    'totals'=>['import_base'=>'20.00','taxable_base'=>'20.00','total'=>'20.00'],
    'lines'=>[['concept'=>'Synthetic','quantity'=>'1.00','unit_price'=>'20.00','base'=>'20.00','taxable_base'=>'20.00','total'=>'20.00','source_type'=>'HISTORIC_WEB_FACTURES','source_id'=>40]],
    'relations'=>[['factura_relacionada'=>50,'source_type'=>'HISTORIC_WEB_FACTURES','source_id'=>40]],
    'rectification'=>['original_legacy_id'=>1,'original_uuid_factura'=>$a,'original_num_visible'=>'A2026/1',
        'mode'=>'DIFERENCIES','reason'=>'SYNTHETIC_REVIEW','review_reference_sha256'=>str_repeat('b',64),'original_archive_decision'=>null]];
$materialRepository=new Prisma\Sif\Repository\HistoricalInvoiceMigrationRepository(new Prisma\Sif\Domain\UuidGenerator());
$sourceHash=(new Prisma\Sif\Service\PayloadIdempotencyValidator())->calculateHash($materialRepository->historicalMaterial($payload));
$childEdge=['UUID_FACTURA_RECTIFICATIVA'=>$future,'UUID_FACTURA_RECTIFICADA'=>$a,'MODE_RECTIFICACIO'=>'DIFERENCIES','MOTIU'=>'SYNTHETIC_REVIEW',
    'DETAILS'=>json_encode(['historical_only'=>true,'legacy_rectification_id'=>40,'legacy_original_id'=>1,'review_reference_sha256'=>str_repeat('b',64)],JSON_THROW_ON_ERROR)];
$childHeader=['ID'=>40,'UUID_FACTURA'=>$future,'IDEMPOTENCY_KEY'=>$payload['idempotency_key'],'IDEMPOTENCY_PAYLOAD_HASH'=>$sourceHash,
    'NUM_VISIBLE'=>'R2026/40','TIPUS_SERIE'=>'R','ANY_FACT'=>2026,'NUM_SEQ'=>40,'TIPUS_FACTURA'=>'R1',
    'DATA_EMISSIO'=>'2026-01-02 00:00:00','DATA_OPERACIO'=>null,'DATA_PAGAMENT'=>null,'ESTAT_COBRAMENT'=>'UNKNOWN',
    'E_FACT'=>0,'EMESA_ABANS_COBRAMENT'=>0,'ESTAT_FACTURA'=>'HISTORICAL','ESTAT_AEAT'=>'NO_VERIFACTU','SOURCE_CHANNEL'=>'MIGRACIO',
    'DESCRIPCIO_OPERACIO'=>null,'EMISSOR_NIF'=>'SYNTHETIC','EMISSOR_NOM'=>'Synthetic','BILLING_NOM_RAO'=>'Synthetic','BILLING_NIF_CIF'=>'SYNTHETIC',
    'BILLING_ADRECA'=>null,'BILLING_CP'=>null,'BILLING_POBLACIO'=>null,'BILLING_PROVINCIA'=>null,'BILLING_PAIS'=>'ES','BILLING_EMAIL'=>null,
    'IMPORT_BASE'=>'20.00','DESC_IMPORT'=>'0.00','BASE_IMPOSABLE'=>'20.00','IVA_REGIM'=>'EXEMPT','IVA_PCT'=>'0.00','IVA_IMPORT'=>'0.00',
    'INVERSIO_SUBJECTE_PASSIU'=>0,'CAUSA_EXEMPCIO_NO_SUBJECTA'=>null,'RECARREC_EQUIVALENCIA_PCT'=>null,'RECARREC_EQUIVALENCIA_IMPORT'=>null,'TOTAL'=>'20.00'];
$childLine=['ID'=>40,'UUID_FACTURA'=>$future,'ORDRE'=>1,'CONCEPTE'=>'Synthetic','DETALL'=>null,'QUANTITAT'=>'1.00','PREU_UNITARI'=>'20.00',
    'IMPORT_BASE'=>'20.00','DESC_ORIGEN'=>null,'DESC_MODE'=>null,'DESC_ID'=>null,'DESC_CODI_PROMO'=>null,'DESC_PCT'=>null,'DESC_IMPORT'=>'0.00','DESC_TEXT_VISIBLE'=>null,'DESC_MOTIU_INTERN'=>null,
    'BASE_IMPOSABLE'=>'20.00','IVA_REGIM'=>'EXEMPT','IVA_PCT'=>'0.00','IVA_IMPORT'=>'0.00','INVERSIO_SUBJECTE_PASSIU'=>0,'CAUSA_EXEMPCIO_NO_SUBJECTA'=>null,
    'RECARREC_EQUIVALENCIA_PCT'=>null,'RECARREC_EQUIVALENCIA_IMPORT'=>null,'TOTAL'=>'20.00','SOURCE_TYPE'=>'HISTORIC_WEB_FACTURES','SOURCE_ID'=>40];
$childRelation=['ID'=>40,'UUID_FACTURA'=>$future,'FACTURA_RELACIONADA'=>50,'SOURCE_TYPE'=>'HISTORIC_WEB_FACTURES','SOURCE_ID'=>40,
    'RELATION_TYPE'=>'HISTORIC_LINK','IDPAG'=>null,'DS_ORDER'=>null,'VISIBLE_ALUMNE'=>0];
$plan=['cases'=>[['legacy_invoice_id'=>40,'uuid_factura'=>$future,'expected_claim'=>$childClaim,'expected_rectifications'=>[$childEdge],
    'normalized_payload'=>$payload,'normalized_material_sha256'=>$sourceHash,'expected_invoice'=>$childHeader,'expected_lines'=>[$childLine],'expected_relations'=>[$childRelation]]]];
$familyDb=static function(array$tables)use($childClaim,$childEdge,$component,$childHeader,$childLine,$childRelation):PreservationPdo{
    foreach(['factura'=>$childHeader,'factura_linia'=>$childLine,'fact_rels'=>$childRelation]as$t=>$row)$tables[$t][]=$row;
    $db=new PreservationPdo($tables);$db->scopeClaims=[$childClaim,...$component['historical_invoice_legacy_coverage']];$db->scopeEdges=[$childEdge];return$db;};
$db=$familyDb($component);$readFamily->invoke(null,$db,$plan,$case);
preservationDemand(count($db->queries)===9&&str_contains($db->queries[8],'UUID_FACTURA_RECTIFICATIVA NOT IN ('),'family reads exclude only material-and-lineage-resolved children');
$emptyFamily=$case;$emptyFamily['preserved_foreign_sif_component']=array_fill_keys(Planner::HISTORICAL_PRESERVED_SIF_TABLES,[]);$emptyFamily['expected_parent_family_edges']=[];
$emptyTables=$component;$emptyTables['factura_rectificacio']=[];$db=$familyDb($emptyTables);$readFamily->invoke(null,$db,$plan,$emptyFamily);
preservationDemand(count($db->queries)===9,'empty extra component still revalidates parent-family absence');
$newForeign=$component;$newForeign['factura_rectificacio']=[$component['factura_rectificacio'][0]];$db=$familyDb($newForeign);
preservationReject(fn()=>$readFamily->invoke(null,$db,$plan,$emptyFamily),'HISTORICAL_PARENT_FAMILY_CHANGED');
$changed=$component;$changed['factura_rectificacio']=[];$db=$familyDb($changed);
preservationReject(fn()=>$readFamily->invoke(null,$db,$plan,$case),'HISTORICAL_PARENT_FAMILY_CHANGED');
$forged=$plan;$forged['cases'][]=['legacy_invoice_id'=>41,'uuid_factura'=>$old,'expected_claim'=>['SOURCE_TYPE'=>'HISTORIC_WEB_FACTURES','SOURCE_ID'=>41,'UUID_FACTURA'=>$old]];
$db=$familyDb($component);$db->scopeClaims[]=['SOURCE_TYPE'=>'HISTORIC_WEB_FACTURES','SOURCE_ID'=>41,'UUID_FACTURA'=>'00000000-0000-4000-a000-000000000005'];
preservationReject(fn()=>$readFamily->invoke(null,$db,$forged,$emptyFamily),'HISTORICAL_CHILD_SCOPE_CLAIM_CHANGED');
preservationDemand(count($db->queries)===1,'cross-case UUID substitution rejects before family exclusion query');
$badEdge=$childEdge;$badEdge['UUID_FACTURA_RECTIFICADA']=$b;
$db=$familyDb($component);$db->scopeEdges=[$childEdge,$badEdge];
preservationReject(fn()=>$readFamily->invoke(null,$db,$plan,$emptyFamily),'HISTORICAL_CHILD_SCOPE_EDGE_CHANGED');
preservationDemand(count($db->queries)===2,'a later edge on a valid cohort child rejects before family exclusion query');
$adopted=$plan;$adopted['cases'][0]['expected_rectifications'][]=$badEdge;$db=$familyDb($component);$db->scopeEdges=[$childEdge,$badEdge];
preservationReject(fn()=>$readFamily->invoke(null,$db,$adopted,$emptyFamily),'HISTORICAL_CHILD_SCOPE_LINEAGE_CHANGED');
$adopted=$plan;$adopted['cases'][0]['normalized_payload']['rectification']['original_legacy_id']=2;$db=$familyDb($component);
preservationReject(fn()=>$readFamily->invoke(null,$db,$adopted,$emptyFamily),'HISTORICAL_SOURCE_MATERIAL_HASH_CHANGED');
// An excluded child's claim/edges alone cannot conceal changed material, even
// if an attacker also rewrites the mutable target snapshot in the private plan.
foreach(['factura'=>['expected_invoice','TOTAL','21.00'],
         'factura_linia'=>['expected_lines','CONCEPTE','Changed source concept'],
         'fact_rels'=>['expected_relations','FACTURA_RELACIONADA',51]]as$table=>[$snapshot,$column,$value]){
    $db=$familyDb($component);$index=array_key_last($db->tables[$table]);$db->tables[$table][$index][$column]=$value;
    preservationReject(fn()=>$readFamily->invoke(null,$db,$plan,$emptyFamily),'HISTORICAL_CHILD_SCOPE_MATERIAL_CHANGED');
    $adopted=$plan;
    if($snapshot==='expected_invoice')$adopted['cases'][0][$snapshot][$column]=$value;
    else$adopted['cases'][0][$snapshot][0][$column]=$value;
    preservationReject(fn()=>$readFamily->invoke(null,$db,$adopted,$emptyFamily),'HISTORICAL_PERSISTED_MATERIAL_CHANGED');
}
$sourceOnly=$case;unset($sourceOnly['uuid_factura']);$db=new PreservationPdo($component,[50=>$links]);
preservationReject(fn()=>$readSif->invoke(null,$db,$sourceOnly),'HISTORICAL_FOREIGN_COMPONENT_IDENTITY_INVALID');
preservationReject(fn()=>$readWeb->invoke(null,$db,$sourceOnly,true),'HISTORICAL_DOCUMENT_ID_INVALID');
$shared=new ReflectionMethod(Reader::class,'assertHistoricalSharedWebGroups');
$sibling='00000000-0000-4000-a000-000000000005';
$pair1=['source_group'=>50,'uuid_factura'=>$future,'document_type'=>'INVOICE','expected_web_link'=>null];
$pair2=['source_group'=>50,'uuid_factura'=>$sibling,'document_type'=>'INVOICE','expected_web_link'=>null];
$sharedPlan=['cases'=>[$pair1,$pair2]];$sharedCase=$case;$sharedCase['full_WEB_preservation_groups']=[['source_group'=>50,'rows'=>$links]];
$siblingRow=['ID'=>99,'FACTURA_RELACIONADA'=>50,'SIF_UUID_FACTURA'=>$sibling,'TIPUS_DOCUMENT'=>'INVOICE','FORMA_PAGAMENT'=>null,
    'SYNC_STATE'=>'VERIFIED','IDEMPOTENCY_KEY'=>'web-sif-group-v1:'.hash('sha256','50|'.$sibling.'|INVOICE')];
$db=new PreservationPdo([],[50=>[...$links,$siblingRow]]);$shared->invoke(null,$db,$sharedPlan,$sharedCase,[$future,$sibling],true);
preservationDemand(count($db->queries)===1&&str_ends_with($db->queries[0],' FOR UPDATE'),'shared group permits only validated canonical sibling and locks once');
foreach(['SYNC_STATE'=>'PENDING','FORMA_PAGAMENT'=>'TRANSFER','IDEMPOTENCY_KEY'=>'adopted']as$field=>$value){
    $bad=$siblingRow;$bad[$field]=$value;$db=new PreservationPdo([],[50=>[...$links,$bad]]);
    preservationReject(fn()=>$shared->invoke(null,$db,$sharedPlan,$sharedCase,[$future,$sibling],true),$field==='SYNC_STATE'?'EXISTING_LINK_REQUIRES_REVIEW':'HISTORICAL_UNEXPECTED_EXISTING_LINK');
}
$unknown=$siblingRow;$unknown['SIF_UUID_FACTURA']='00000000-0000-4000-a000-000000000006';$db=new PreservationPdo([],[50=>[...$links,$unknown]]);
preservationReject(fn()=>$shared->invoke(null,$db,$sharedPlan,$sharedCase,[$future,$sibling],true),'HISTORICAL_PRESERVED_WEB_GROUP_CHANGED');
$db=new PreservationPdo([],[50=>$links]);
preservationReject(fn()=>$shared->invoke(null,$db,$sharedPlan,$sharedCase,[$future],true),'HISTORICAL_CHILD_SCOPE_CLAIM_CHANGED');
// A reviewed source profile cannot authorize an invented future cohort.
preservationReject(fn()=>Planner::historicalCohort('C46-UNSEALED-243'),'HISTORICAL_COHORT_NOT_REVIEWED');
echo "PASS $checks immutable component/group proof assertions (synthetic, no DB)\n";
