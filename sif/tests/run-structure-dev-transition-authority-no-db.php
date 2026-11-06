<?php
declare(strict_types=1);
require dirname(__DIR__).'/src/autoload.php';
use Prisma\Sif\Database\StructureDevTransitionAuthority as Authority;

$passed=0; $failures=[];
function caseCheck(string $name, callable $run, bool $reject = false): void {
    global $passed, $failures;
    $caught = null;
    try { $run(); } catch (Throwable $e) { $caught = $e; }
    if (($caught !== null) === $reject) { ++$passed; return; }
    $failures[] = $name.': '.($caught?->getMessage() ?? 'Expected rejection');
}
$schema='migration_lab_c51_authority';$uuid='12345678-1234-1234-1234-123456789abc';$plan=str_repeat('a',64);
$context=Authority::preview($schema,$uuid,90,$plan);
$binding=['dev_transition_review'=>$context->descriptor(), 'canonical_files_sha256'=>['immutable.sql'=>str_repeat('b',64)],
    'implementation_sha256'=>['runner.php'=>str_repeat('c',64)], 'baseline_applied_sha256'=>['baseline.sql'=>str_repeat('d',64)],
    'selected_files'=>['selected.sql'=>str_repeat('e',64),
        '2026_10_08_000006_harden_uc010_authoritative_inserts.sql'=>str_repeat('1',64),
        '2026_10_28_000105_uc090_notification_recovery_grant.sql'=>str_repeat('2',64),
        '2026_10_08_000001_guard_uc011_legacy_invoice_identity.sql'=>str_repeat('3',64)], 'session_contract'=>['time_zone'=>'+00:00']];
$review=['review_binding'=>$binding,'review_binding_sha256'=>hash('sha256',json_encode($binding,JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR)),
    'files'=>[['migration_file'=>'selected.sql','already_registered'=>false,'prepared_sql_sha256'=>str_repeat('f',64)]]];
$proposal=$context->proposal($review);$permit=$proposal;$permit['status']='APPROVED';
$permit['approval']=['approved_by'=>'Synthetic isolated laboratory operator','approved_at'=>'2026-11-06T00:00:00+01:00',
    'source_reference'=>'Synthetic native laboratory scope only; no real DEV approval',
    'scope_statement'=>'ALLOW_ONLY_LISTED_TRIGGER_AND_CHECK_REPLACEMENTS_WITHOUT_DATA_DELETION_OR_HISTORICAL_INVOICE_OR_FISCAL_EFFECTS'];
$authority=Authority::approved($permit,$review,$schema,$uuid,90,$plan);
caseCheck('preview never grants execution',fn()=>$context->assertExecution($review),true);
caseCheck('preview is explicitly pending',function()use($proposal){if($proposal['status']!=='PENDING_EXPLICIT_APPROVAL')throw new LogicException('Autoapproval');});
caseCheck('approved original fixed review executes',fn()=>$authority->assertExecution($review));
caseCheck('approved original fixed review replays',fn()=>$authority->assertExecution($review));
foreach(['production','sif_prod','web_dev','gestio_dev','intra_dev','migration_lab_bad-name']as$bad)
    caseCheck('reject target '.$bad,fn()=>Authority::preview($bad,$uuid,90,$plan),true);
foreach([0,14,91,149]as$bad)caseCheck('reject prefix '.$bad,fn()=>Authority::preview($schema,$uuid,$bad,$plan),true);
foreach(['status','decision','format','authority','review_binding_sha256','initial_selected_file_states_sha256','canonical_files_sha256','implementation_sha256','baseline_applied_sha256','selected_files','session_contract','approval']as$key)
    caseCheck('permit mutation '.$key,function()use($permit,$review,$schema,$uuid,$plan,$key){$p=$permit;$p[$key]=$key==='status'?'PENDING_EXPLICIT_APPROVAL':'different';Authority::approved($p,$review,$schema,$uuid,90,$plan);},true);
foreach(['approved_by','approved_at','source_reference','scope_statement']as$key)
    caseCheck('approval field '.$key,function()use($permit,$review,$schema,$uuid,$plan,$key){$p=$permit;$p['approval'][$key]='';Authority::approved($p,$review,$schema,$uuid,90,$plan);},true);
caseCheck('extra permission prohibited',function()use($permit,$review,$schema,$uuid,$plan){$p=$permit;$p['allow_drop_table']=true;Authority::approved($p,$review,$schema,$uuid,90,$plan);},true);
caseCheck('changed review state prohibited',function()use($authority,$review){$r=$review;$r['files'][0]['already_registered']=true;$authority->assertExecution($r);},true);
foreach([['sif_dev',$uuid,90,$plan],[$schema,'aaaaaaaa-aaaa-aaaa-aaaa-aaaaaaaaaaaa',90,$plan],[$schema,$uuid,89,$plan],[$schema,$uuid,90,str_repeat('0',64)]]as$args)
    caseCheck('request target/plan/prefix substitution',fn()=>$authority->assertRequest(...$args),true);
$source='2026_10_08_000006_harden_uc010_authoritative_inserts.sql';
$lines=file(dirname(__DIR__).'/database/migrations/'.$source, FILE_IGNORE_NEW_LINES);
$realPair=implode("\n",array_slice($lines,6,23));
caseCheck('real canonical first replacement chunk',fn()=>$authority->assertStatement($source,$realPair));
caseCheck('wrong source cannot replace trigger',fn()=>$authority->assertStatement('other.sql',$realPair),true);
caseCheck('unselected source cannot create table',fn()=>$authority->assertStatement('other.sql','CREATE TABLE unwanted (ID INT);'),true);
caseCheck('technical identity name does not authorize arbitrary INSERT',fn()=>$authority->assertStatement('2026_10_08_000001_guard_uc011_legacy_invoice_identity.sql','INSERT INTO historical_invoice_legacy_coverage (SOURCE_ID) VALUES (1);'),true);
foreach(['UPDATE factura SET TOTAL=0;','INSERT INTO factura (ID) VALUES (1);','DELETE FROM factura;', 'DROP TABLE factura;','TRUNCATE TABLE factura;','GRANT SELECT ON sif_dev.* TO user;',
    'DROP TRIGGER IF EXISTS unknown; CREATE TRIGGER unknown BEFORE INSERT ON factura FOR EACH ROW SET @x=1;',
    'DROP TRIGGER IF EXISTS trg_sif_version_validate_insert;',
    'DROP CHECK unknown;','ALTER TABLE factura DROP COLUMN TOTAL;']as$sql)
    caseCheck('out-of-scope DDL '.substr($sql,0,35),fn()=>$authority->assertStatement($source,$sql),true);
caseCheck('approved finite CHECK pair',fn()=>$authority->assertStatement('2026_10_28_000105_uc090_notification_recovery_grant.sql',
    "ALTER TABLE uc090_postpayment_reviewer_grant\n  DROP CHECK chk_uc090_review_action,\n  ADD CONSTRAINT chk_uc090_review_action CHECK (ACTION_CODE IN ('UC090_APPROVE_POSTPAY'));"));
caseCheck('wrong table CHECK rejected',fn()=>$authority->assertStatement('2026_10_28_000105_uc090_notification_recovery_grant.sql',
    "ALTER TABLE factura\n  DROP CHECK chk_uc090_review_action,\n  ADD CONSTRAINT chk_uc090_review_action CHECK (1=1);"),true);
foreach($failures as$failure)fwrite(STDERR,'FAIL '.$failure."\n");
echo json_encode(['format'=>'PRISMA_C51_DEV_AUTHORITY_PURE_POLICY_TESTS_V1','passed'=>$passed,'failed'=>count($failures),
    'PDO_constructed'=>false,'SQL_executed'=>false,'real_approval_generated'=>false],JSON_THROW_ON_ERROR)."\n";
exit($failures===[]?0:1);
