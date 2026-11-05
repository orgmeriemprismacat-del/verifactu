<?php
declare(strict_types=1);
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Service\WebSifInvoiceBridgePlanner as Planner;
use Prisma\Sif\Service\WebInvoiceRelationOutbox as Outbox;

$checks = 0;
function cohortDemand(bool $ok, string $label): void {
    global $checks;
    if (!$ok) throw new RuntimeException($label);
    $checks++;
}
function cohortReject(callable $work, string $code): void {
    try { $work(); } catch (Throwable $error) {
        cohortDemand($error->getMessage() === $code, $code . ': ' . $error->getMessage()); return;
    }
    throw new RuntimeException('Expected ' . $code);
}
$old = Planner::historicalCohort(Planner::HISTORICAL_POLICY);
$ten = Planner::historicalCohort(Planner::SEPARATE10_POLICY);
$batch = Planner::historicalCohort(Planner::SOURCE243_POLICY);
$gift = Planner::historicalCohort(Planner::PREPAID_GIFT2_POLICY);
$eight = Planner::historicalCohort(Planner::SOURCE8_POLICY);
$resolved = Planner::historicalCohort(Planner::RESOLVED33_POLICY);
cohortDemand(Planner::historicalPolicies()===[Planner::HISTORICAL_POLICY,Planner::SEPARATE10_POLICY,Planner::SOURCE243_POLICY,Planner::PREPAID_GIFT2_POLICY,Planner::SOURCE8_POLICY,Planner::RESOLVED33_POLICY],'only explicitly reviewed profiles');
cohortDemand($resolved['count']===33 && $resolved['types']===['INVOICE'=>9,'RECTIFICATIVA'=>24]
    && $resolved['cohorts']===['C50_RESOLVED_SOURCE_DOCUMENTARY_CASES'=>33], 'resolved scope is a separate finite documentary cohort');
cohortDemand($resolved['full_group_preservation']===true && $resolved['shared_group_children']===true
    && $resolved['resolved_shared_family_children']===true && ($resolved['component_web_groups_required']??true)===true,
    'shared R children retain full component and raw old group proofs');
cohortDemand($eight['count']===8&&$eight['cohorts']===['SEPARATE8_SOURCE_BACKED_NORMAL_OWNER_IMPORTS'=>8]
    &&$eight['types']===['INVOICE'=>0,'RECTIFICATIVA'=>8],'residual return scope is an exact separately reviewed eight');
cohortDemand($eight['full_group_preservation']===true&&($eight['shared_group_children']??false)===false
    &&($eight['component_web_groups_required']??true)===true,'residual scope retains full group and component provenance');
cohortDemand($gift['count']===2&&$gift['types']===['INVOICE'=>2,'RECTIFICATIVA'=>0]
    &&$gift['shared_group_children']===true&&$gift['component_web_groups_required']===false,'finite prepaid gift identities share only their reviewed group');
cohortDemand($batch['count']===243&&$batch['cohorts']===['SEPARATE243_SOURCE_BACKED_NORMAL_OWNER_IMPORTS'=>243]
    &&$batch['types']===['INVOICE'=>0,'RECTIFICATIVA'=>243],'source-backed batch count and type are exact');
cohortDemand(($batch['full_group_preservation']??false)===true&&isset($batch['web_preservation_sha256'],$batch['foreign_sif_sha256'],$batch['parent_family_sha256']),'all three immutable snapshot proofs are required');
cohortDemand($old['count'] === 72 && $old['cohorts'] === ['PERMITTED_SOURCE65'=>65, 'SEPARATE7_NORMAL_OWNER_ROUTE'=>7]
    && $old['types'] === ['INVOICE'=>64, 'RECTIFICATIVA'=>8], 'original finite cohort unchanged');
foreach (['authority_sha256'=>Planner::HISTORICAL_AUTHORITY_SHA256, 'handoff_sha256'=>Planner::HISTORICAL_HANDOFF_SHA256,
    'case_set_sha256'=>Planner::HISTORICAL_CASE_SET_SHA256, 'context_sha256'=>Planner::HISTORICAL_CONTEXT_SHA256] as $field=>$pin) {
    cohortDemand($old[$field] === $pin, 'original literal pin retained');
}
cohortDemand($ten['count'] === 10 && $ten['cohorts'] === ['SEPARATE10_SOURCE_BACKED_ORDINARY_OWNER_IMPORTS'=>10]
    && $ten['types'] === ['INVOICE'=>0, 'RECTIFICATIVA'=>10], 'separate ten is exact named scope');
cohortDemand($old['payload_inputs'] === true && $ten['payload_inputs'] === false
    && $old['preserve_parent_web_links'] === false && $ten['preserve_parent_web_links'] === true, 'separate archive contracts');
foreach ([$old, $ten, $batch, $gift, $eight, $resolved] as $profile) {
    cohortDemand(Planner::historicalCohortForSource($profile['source_cases_sha256']) === $profile, 'source selects only its reviewed descriptor');
}
foreach (['', 'C46-HISTORICAL-DOCUMENTARY-11-V1', Planner::SEPARATE10_POLICY . '-extended'] as $unknown) {
    cohortReject(fn()=>Planner::historicalCohort($unknown), 'HISTORICAL_COHORT_NOT_REVIEWED');
}
cohortReject(fn()=>Planner::historicalCohortForSource(str_repeat('0',64)), 'HISTORICAL_SOURCE_CASES_NOT_REVIEWED');
$targets = ['sif'=>['database'=>'migration_lab_c46_native_r1_sif','server_uuid'=>'00000000-0000-4000-a000-000000000001'],
    'web'=>['database'=>'migration_lab_c46_native_r1_web','server_uuid'=>'00000000-0000-4000-a000-000000000001']];
Planner::assertHistoricalTargetPair($targets); cohortDemand(true, 'C46 owned lab namespace accepted without a connection');
foreach (['migration_lab_c47_native_r1_sif','sif_pre','factures'] as $database) {
    $bad=$targets;$bad['sif']['database']=$database;
    cohortReject(fn()=>Planner::assertHistoricalTargetPair($bad), 'HISTORICAL_DEV_OR_ISOLATED_LAB_PAIR_REQUIRED');
}
$case = ['legacy_invoice_id'=>1,'source_group'=>20,'cohort'=>array_key_first($ten['cohorts']),
    'input_sha256'=>str_repeat('a',64),'normalized_material_sha256'=>str_repeat('b',64),
    'uuid_factura'=>'00000000-0000-4000-a000-000000000002','document_type'=>'RECTIFICATIVA',
    'normalized_payload'=>['synthetic'=>true],'expected_invoice'=>['synthetic'=>true],'expected_claim'=>['synthetic'=>true],
    'expected_lines'=>[['synthetic'=>true]],'expected_relations'=>[['synthetic'=>true]],'expected_rectifications'=>[],
    'expected_parent_claims'=>[['UUID_FACTURA'=>'00000000-0000-4000-a000-000000000003']],
    'expected_parent_invoices'=>[],'expected_parent_relations'=>[],
    'source_members'=>[['ID'=>1,'FACTURA_RELACIONADA'=>20,'ANY'=>2026,'MES'=>1,'CURS'=>'SYNTHETIC','IDPAG'=>2,'ENTITAT'=>null]],
    'expected_web_link'=>null,'expected_parent_web_links'=>[['ID'=>1,'FACTURA_RELACIONADA'=>20,
        'SIF_UUID_FACTURA'=>'00000000-0000-4000-a000-000000000003','TIPUS_DOCUMENT'=>'INVOICE',
        'SYNC_STATE'=>'PENDING','IDEMPOTENCY_KEY'=>'existing-synthetic-key','FORMA_PAGAMENT'=>'TRANSFER']]];
Planner::assertHistoricalParentWebLinks($case);cohortDemand(true,'original PENDING metadata is accepted without promotion');
$digest=Planner::historicalParentWebDigest([$case]);
$reordered=$case;$reordered['expected_parent_web_links'][0]=array_reverse($reordered['expected_parent_web_links'][0],true);
cohortDemand(Planner::historicalParentWebDigest([$reordered])===$digest,'full parent digest independent of SQL column order');
$typed=$case;$typed['expected_parent_web_links'][0]['ID']='1';
cohortDemand(Planner::historicalParentWebDigest([$typed])===$digest,'parent SQL scalar representations normalize');
foreach (['ID'=>2,'IDEMPOTENCY_KEY'=>'adopted-key','FORMA_PAGAMENT'=>null,'CREATED_AT'=>'2026-01-01 00:00:00'] as $field=>$value) {
    $bad=$case;$bad['expected_parent_web_links'][0][$field]=$value;
    cohortDemand(Planner::historicalParentWebDigest([$bad])!==$digest,'full parent provenance detects changed '.$field);
}
foreach (['SYNC_STATE'=>'VERIFIED','TIPUS_DOCUMENT'=>'RECTIFICATIVA','SIF_UUID_FACTURA'=>$case['uuid_factura'],'FACTURA_RELACIONADA'=>21] as $field=>$value) {
    $bad=$case;$bad['expected_parent_web_links'][0][$field]=$value;
    cohortReject(fn()=>Planner::assertHistoricalParentWebLinks($bad),'HISTORICAL_PARENT_WEB_PROOF_REQUIRED');
}
$bad=$case;unset($bad['expected_parent_web_links']);
cohortReject(fn()=>Planner::assertHistoricalParentWebLinks($bad),'HISTORICAL_PARENT_WEB_PROOF_REQUIRED');
$plan=['format'=>'PRISMA_WEB_HISTORICAL_DOCUMENTARY_PLAN_V1','policy'=>$ten['policy'],
    'authority_sha256'=>$ten['authority_sha256'],'source'=>array_intersect_key($ten,array_flip(['handoff_sha256','case_set_sha256','context_sha256','source_cases_sha256'])),
    'targets'=>$targets,'cases'=>[]];
for($i=1;$i<=10;$i++) {$item=$case;$item['legacy_invoice_id']=$i;$item['uuid_factura']=sprintf('00000000-0000-4000-a000-%012d',$i+10);$plan['cases'][]=$item;}
// Ten structural cases still cannot stand in for the reviewed identity/material/context.
cohortReject(fn()=>Planner::assertHistoricalPlan($plan),'HISTORICAL_CASE_SET_CHANGED');
foreach (['authority_sha256','handoff_sha256','case_set_sha256','context_sha256','source_cases_sha256'] as $field) {
    $bad=$plan;if($field==='authority_sha256')$bad[$field]=str_repeat('0',64);else$bad['source'][$field]=str_repeat('0',64);
    cohortReject(fn()=>Planner::assertHistoricalPlan($bad),'HISTORICAL_PLAN_NOT_REVIEWED_SEPARATE10');
}
foreach ([9,11,72] as $size) {$bad=$plan;$bad['cases']=array_fill(0,$size,$case);cohortReject(fn()=>Planner::assertHistoricalPlan($bad),'HISTORICAL_PLAN_NOT_REVIEWED_SEPARATE10');}
$bad=$plan;$bad['cases'][0]['cohort']='PERMITTED_SOURCE65';
cohortReject(fn()=>Planner::assertHistoricalPlan($bad),'HISTORICAL_CASE_DUPLICATE_OR_OUTSIDE_COHORT');
$bad=$plan;$bad['policy']=Planner::HISTORICAL_POLICY;
cohortReject(fn()=>Planner::assertHistoricalPlan($bad),'HISTORICAL_PLAN_NOT_REVIEWED_72');
final class CohortNoConnectionPdo extends PDO { public function __construct() {} public function beginTransaction():bool {throw new RuntimeException('MUST_NOT_CONNECT');} }
$outbox=new Outbox();$db=new CohortNoConnectionPdo();
foreach ([$plan,array_column($plan['cases'],'uuid_factura'),array_fill(0,72,$case['uuid_factura'])] as $unreviewed) {
    cohortReject(fn()=>$outbox->claimForHistorical($db,$unreviewed),'HISTORICAL_OUTBOX_SCOPE_REQUIRED');
}
$synthetic=$case;$synthetic['cohort']=array_key_first($batch['cohorts']);
$synthetic['full_WEB_preservation_groups']=[['source_group'=>20,'rows'=>[]]];
$synthetic['preserved_foreign_sif_component']=array_fill_keys(Planner::HISTORICAL_PRESERVED_SIF_TABLES,[]);
$synthetic['expected_parent_family_edges']=[];
$batchPlan=['format'=>'PRISMA_WEB_HISTORICAL_DOCUMENTARY_PLAN_V1','policy'=>$batch['policy'],'authority_sha256'=>$batch['authority_sha256'],
    'source'=>array_intersect_key($batch,array_flip(['handoff_sha256','case_set_sha256','context_sha256','source_cases_sha256'])),'targets'=>$targets,'cases'=>[]];
for($i=1;$i<=243;$i++){$item=$synthetic;$item['legacy_invoice_id']=$i;$item['uuid_factura']=sprintf('00000000-0000-4000-a000-%012d',$i+1000);$batchPlan['cases'][]=$item;}
cohortReject(fn()=>Planner::assertHistoricalPlan($batchPlan),'HISTORICAL_CASE_SET_CHANGED');
foreach([242,244,72]as$size){$bad=$batchPlan;$bad['cases']=array_fill(0,$size,$synthetic);cohortReject(fn()=>Planner::assertHistoricalPlan($bad),'HISTORICAL_PLAN_NOT_REVIEWED_SEPARATE243');}
$bad=$batchPlan;$bad['cases'][0]['full_WEB_preservation_groups']=[['source_group'=>21,'rows'=>[]]];
cohortReject(fn()=>Planner::assertHistoricalPlan($bad),'HISTORICAL_WEB_GROUP_PROOF_REQUIRED');
$resolvedSynthetic=$synthetic;$resolvedSynthetic['cohort']=array_key_first($resolved['cohorts']);
$resolvedPlan=['format'=>'PRISMA_WEB_HISTORICAL_DOCUMENTARY_PLAN_V1','policy'=>$resolved['policy'],
    'authority_sha256'=>$resolved['authority_sha256'],
    'source'=>array_intersect_key($resolved,array_flip(['handoff_sha256','case_set_sha256','context_sha256','source_cases_sha256'])),
    'targets'=>$targets,'cases'=>[]];
for($i=1;$i<=33;$i++){$item=$resolvedSynthetic;$item['legacy_invoice_id']=$i;
    $item['uuid_factura']=sprintf('00000000-0000-4000-a000-%012d',$i+3000);
    $item['document_type']=$i<=9?'INVOICE':'RECTIFICATIVA';$resolvedPlan['cases'][]=$item;}
cohortReject(fn()=>Planner::assertHistoricalPlan($resolvedPlan),'HISTORICAL_CASE_SET_CHANGED');
foreach([32,34,39,335]as$size){$bad=$resolvedPlan;$bad['cases']=array_fill(0,$size,$resolvedSynthetic);
    cohortReject(fn()=>Planner::assertHistoricalPlan($bad),'HISTORICAL_PLAN_NOT_REVIEWED_RESOLVED33');}
$bad=$resolvedPlan;$bad['cases'][0]['cohort']='PERMITTED_SOURCE65';
cohortReject(fn()=>Planner::assertHistoricalPlan($bad),'HISTORICAL_CASE_DUPLICATE_OR_OUTSIDE_COHORT');
cohortReject(fn()=>Planner::historicalCohort(Planner::RESOLVED33_POLICY.'-extended'),'HISTORICAL_COHORT_NOT_REVIEWED');
echo "PASS $checks finite historical cohort assertions (synthetic, no DB)\n";
