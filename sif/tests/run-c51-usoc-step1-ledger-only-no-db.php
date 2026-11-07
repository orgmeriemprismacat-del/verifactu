<?php
declare(strict_types=1);
/** Pure negative/positive policy tests; no MySQL driver or connection. */
require dirname(__DIR__).'/src/autoload.php';
use Prisma\Sif\Database\SifUsocStep1LedgerReconciliation as Policy;
use Prisma\Sif\Database\StructureDevTransitionAuthority;
use Prisma\Sif\Database\MigrationRunner;

function check(bool $c,string $m):void {if(!$c)throw new RuntimeException($m);}
function deny(callable $cb,string $why):void {
    try{$cb();}catch(RuntimeException|InvalidArgumentException $e){
        check(str_contains($e->getMessage(),$why),'Wrong exception: '.$e->getMessage());return;
    }throw new RuntimeException('Not rejected: '.$why);
}
$baseline=[Policy::ORIGINAL=>Policy::ORIGINAL_SHA256];
for($i=1;$i<=57;$i++)$baseline[sprintf('registered-source-%02d.sql',$i)]=str_repeat('a',64);
$selected=[Policy::SOURCE=>Policy::SOURCE_SHA256];
for($i=2;$i<=90;$i++)$selected[sprintf('selected-source-%02d.sql',$i)]=str_repeat('b',64);
$files=[];
foreach($selected as $name=>$sha)$files[]=['migration_file'=>$name,'canonical_sha256'=>$sha,
    'already_registered'=>false,'prepared_sql_sha256'=>hash('sha256',$name===Policy::SOURCE?'DO 0':'ALTER TABLE unrelated ADD COLUMN X INT'),
    'recovery_action'=>$name===Policy::SOURCE?'EXACT_COMPLETE_NO_DDL':'QUALIFIED_ADDITIVE_RECOVERY'];
$checks=['chk_usoc_lifecycle_operation','chk_usoc_lifecycle_state'];
for($i=1;$i<=51;$i++)$checks[]=sprintf('chk_contract_%02d',$i);
sort($checks,SORT_STRING);
$binding=['format'=>'PRISMA_CANONICAL_SIF_STRUCTURE_PREFIX_BINDING_V1','reviewed_plan_file_sha256'=>Policy::PLAN_SHA256,
    'target'=>['schema'=>Policy::SCHEMA,'server_uuid'=>Policy::UUID],
    'limit'=>90,'selected_files'=>$selected,'baseline_applied_sha256'=>$baseline,
    'canonical_files_sha256'=>$baseline+$selected,
    'session_contract'=>['database_collation'=>'utf8mb4_0900_ai_ci','foreign_key_checks'=>1,'unique_checks'=>1]];
$review=['format'=>'PRISMA_CANONICAL_SIF_STRUCTURE_PREFIX_REVIEW_V1',
    'review_binding'=>$binding,'review_binding_sha256'=>Policy::digest($binding),
    'read_only'=>true,'sql_writes_performed'=>false,'seeds_executed'=>false,'application_allowed'=>false,
    'selected_count'=>90,'remaining_selected_count'=>90,'remaining_unselected_count'=>1,
    'files'=>$files,'baseline90_progress'=>['check_count'=>53,'expected_count'=>53,'present_names'=>$checks]];
$candidate=Policy::inspectPrefixReview($review);
check($candidate['source']===Policy::SOURCE&&$candidate['observed_source1_sql']==='DO 0'
    &&$candidate['execution_authorized']===false&&$candidate['other_selected90_migrations_to_execute']===89,'Good read-only candidate rejected');
$proposal=Policy::permitProposal($candidate);
check($proposal['status']==='PENDING_EXPLICIT_APPROVAL','Proposal accidentally executable');
// The same closed selected90 policy may be rehearsed ONLY on a different
// MySQL server using an explicit migration_lab_ schema.
$labName='migration_lab_c51_usoc_copy';
$labUuid='12345678-1234-1234-1234-123456789abc';
$labReview=$review;
$labReview['review_binding']['target']=['schema'=>$labName,'server_uuid'=>$labUuid];
$labReview['review_binding_sha256']=Policy::digest($labReview['review_binding']);
$labCandidate=Policy::inspectPrefixReview($labReview,$labName,$labUuid);
check($labCandidate['schema']===$labName && $labCandidate['server_uuid']===$labUuid,
    'Isolated clone target not bound to cloned candidate');
deny(fn()=>Policy::inspectPrefixReview($labReview,$labName,Policy::UUID),
    'TARGET_NOT_REVIEWED_SIF_DEV_OR_ISOLATED_LAB');
deny(fn()=>Policy::inspectPrefixReview($labReview,'sif_dev',$labUuid),
    'TARGET_NOT_REVIEWED_SIF_DEV_OR_ISOLATED_LAB');
deny(fn()=>Policy::inspectPrefixReview($labReview,'sif_test',$labUuid),
    'TARGET_NOT_REVIEWED_SIF_DEV_OR_ISOLATED_LAB');
check(Policy::digest($labCandidate)!==Policy::digest($candidate),
    'Clone permit could be replayed on the real schema');

deny(fn()=>Policy::assertApproved($proposal,$candidate),'EXPLICIT_APPROVAL_MISSING');
$bad=$review;$bad['files'][0]['already_registered']=true;
deny(fn()=>Policy::inspectPrefixReview($bad),'OTHER_SELECTED_MIGRATION_CHANGED');
$bad=$review;$bad['files'][0]['prepared_sql_sha256']=str_repeat('0',64);
deny(fn()=>Policy::inspectPrefixReview($bad),'USOC_STEP1_NOT_EXACT_NO_DDL');
$bad=$review;$bad['files'][10]['already_registered']=true;
deny(fn()=>Policy::inspectPrefixReview($bad),'OTHER_SELECTED_MIGRATION_CHANGED');
$bad=$review;$bad['baseline90_progress']['check_count']=52;
deny(fn()=>Policy::inspectPrefixReview($bad),'FINAL_BASELINE_CHECK_NOT_QUALIFIED');
$bad=$review;$bad['review_binding']['target']['schema']='factures';
$bad['review_binding_sha256']=Policy::digest($bad['review_binding']);
deny(fn()=>Policy::inspectPrefixReview($bad),'CANONICAL_BINDING_NOT_QUALIFIED');
$bad=$review;$bad['review_binding']['baseline_applied_sha256'][Policy::ORIGINAL]=str_repeat('c',64);
$bad['review_binding_sha256']=Policy::digest($bad['review_binding']);
deny(fn()=>Policy::inspectPrefixReview($bad),'SOURCE58_OR_SELECTED90_NOT_QUALIFIED');
$bad=$review;$bad['sql_writes_performed']=true;
deny(fn()=>Policy::inspectPrefixReview($bad),'SELECTED90_STATE_NOT_QUALIFIED');
$approved=$proposal;$approved['status']='APPROVED';
$approved['approval']=['approved_by'=>'synthetic-operator','approved_at'=>'2026-11-06T18:00:00+01:00',
    'source_reference'=>'synthetic-clone-only','scope_statement'=>Policy::SCOPE];
$approved['evidence']=['current_backup_operator_attestation'=>Policy::BACKUP_OPERATOR_ATTESTATION,
    'no_clone_operator_directive'=>Policy::CLONE_OPERATOR_DECLINED,
    'physical_change_origin_note'=>'Source of preexisting DDL uncertain, disclosed to operator'];
Policy::assertApproved($approved,$candidate);
$wrong=$approved;$wrong['approval']['scope_statement']='EXECUTE_ALL_90';
deny(fn()=>Policy::assertApproved($wrong,$candidate),'LEDGER_ONLY_SCOPE_REQUIRED');
$wrong=$approved;$wrong['evidence']['no_clone_operator_directive']='ANOTHER_VALUE';
deny(fn()=>Policy::assertApproved($wrong,$candidate),'EXPLICIT_BACKUP_AND_NO_CLONE_DECISION_REQUIRED');
$wrong=$approved;$wrong['evidence']['current_backup_operator_attestation']='';
deny(fn()=>Policy::assertApproved($wrong,$candidate),'BACKUP_ATTESTATION_AND_PROVENANCE_REQUIRED');
$wrong=$approved;$wrong['candidate_sha256']=str_repeat('0',64);
deny(fn()=>Policy::assertApproved($wrong,$candidate),'PERMIT_BINDING_CHANGED');
final class PureNoDbPDO extends PDO {
 public int $queryCount=0;
 public function __construct(){}
 public function query(string $sql,?int $fetchMode=null,mixed ...$fetchModeArgs):PDOStatement|false{$this->queryCount++;throw new RuntimeException('DATABASE_MUST_NOT_BE_ACCESSED');}
 public function inTransaction():bool{return false;}
}
$db=new PureNoDbPDO();
$context=StructureDevTransitionAuthority::preview(Policy::SCHEMA,Policy::UUID,90,Policy::PLAN_SHA256);
$runner=new MigrationRunner(dirname(__DIR__).'/database',$context);
deny(fn()=>$runner->reconcileUsocStep1LedgerOnly($db,'any',Policy::PLAN_SHA256,Policy::SCHEMA,Policy::UUID,
    $candidate,$proposal,'',false),'EXPLICIT_APPROVAL_MISSING');
check($db->queryCount===0,'Rejected permit touched MySQL');
deny(fn()=>$runner->reconcileUsocStep1LedgerOnly($db,'any',Policy::PLAN_SHA256,Policy::SCHEMA,Policy::UUID,
    $candidate,$approved,'incorrect',true),'SPECIFIC_CONFIRMATION');
check($db->queryCount===0,'Rejected confirmation touched MySQL');
echo "PASS USOC ledger-only candidate, negative policy guards and no-DB write denial\n";
