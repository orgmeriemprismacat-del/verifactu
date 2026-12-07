<?php
declare(strict_types=1);

/**
 * Real canonical adapter with a SQL-only PDO double and SQLite memory for
 * approved registration creation. No network, MySQL or operational activation.
 * These tests prove adapter guards/recovery and source-check ordering, not a
 * complete integration with the underlying canonical issuers.
 */
require dirname(__DIR__) . '/src/autoload.php';
require __DIR__ . '/Support/Fixtures.php';
require __DIR__ . '/Support/AeatFixtures.php';

use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Domain\HashCalculator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\FiscalRecordRepository;
use Prisma\Sif\Repository\ManualPaymentInvoiceRepository;
use Prisma\Sif\Service\FiscalCorrectionCaseExecutor;
use Prisma\Sif\Service\FiscalCorrectionCaseSource;
use Prisma\Sif\Service\FiscalCorrectionSourceFingerprint;
use Prisma\Sif\Service\FiscalNoEffectApprovalPolicy;
use Prisma\Sif\Service\FiscalRecordPayloadBuilder;
use Prisma\Sif\Service\FiscalRecordService;
use Prisma\Sif\Service\FiscalRecordLegacyTestAuthorization;

require_once __DIR__ . '/Support/CommonRecordCaseFixture.php';
if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) {
    fwrite(STDERR, "NO EXECUTAT: PDO SQLite is required for the approved record creation fixture.\n");
    exit(2);
}
use Prisma\Sif\Service\InvoicePayloadValidator;
use Prisma\Sif\Service\InternalFiscalCorrectionScopeResolver;
use Prisma\Sif\Service\InternalRectificationScopeResolver;
use Prisma\Sif\Service\PayloadIdempotencyValidator;
use Prisma\Sif\Tests\Support\Fixtures;
use Prisma\Sif\Tests\Support\AeatFixtures;

final class CaseExecutorSelectPdo extends PDO
{
    public array $queries = [];
    public array $writes = [];
    public int $begins = 0;
    public int $commits = 0;
    public int $rollbacks = 0;
    public bool $transaction = false;
    public mixed $onSelect = null;

    public function __construct(public array $responses = [], public bool $allowWrites = false) {}
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        return new CaseExecutorSelectStatement($this, $query);
    }
    public function query(string $query, ?int $fetchMode = null, mixed ...$fetchModeArgs): PDOStatement|false
    {
        $statement = $this->prepare($query);
        $statement->execute();
        return $statement;
    }
    public function select(string $query, array $params): array
    {
        if (!str_starts_with(ltrim($query), 'SELECT ')) {
            if (!$this->allowWrites) throw new RuntimeException('Unexpected mutation in SELECT-only test');
            $this->writes[] = [$query, $params];
            return [];
        }
        if (trim($query) === 'SELECT DATABASE()') return [['database' => 'sif_test_uc074_model']];
        $this->queries[] = [$query, $params];
        if (is_callable($this->onSelect)) return ($this->onSelect)($this, $query, $params);
        if ($this->responses === []) throw new RuntimeException('Unexpected SELECT: '.$query);
        $response = array_shift($this->responses);
        return is_callable($response) ? $response($this, $query, $params) : $response;
    }
    public function beginTransaction(): bool { ++$this->begins; return $this->transaction = true; }
    public function inTransaction(): bool { return $this->transaction; }
    public function commit(): bool { ++$this->commits; $this->transaction = false; return true; }
    public function rollBack(): bool { ++$this->rollbacks; $this->transaction = false; return true; }
    public function lastInsertId(?string $name = null): string|false { return (string) (count($this->writes)+1); }
}

final class CaseExecutorSelectStatement extends PDOStatement
{
    private array $rows = [];
    public function __construct(private CaseExecutorSelectPdo $db, private string $sql) {}
    public function execute(?array $params = null): bool
    {
        $this->rows = $this->db->select($this->sql, $params ?? []);
        return true;
    }
    public function fetch(int $mode = PDO::FETCH_DEFAULT, int $cursorOrientation = PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed
    {
        return array_shift($this->rows) ?? false;
    }
    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array
    {
        return $mode===PDO::FETCH_COLUMN ? array_map(static fn(array $row):mixed=>array_values($row)[0],$this->rows) : $this->rows;
    }
    public function fetchColumn(int $column = 0): mixed
    {
        $row = $this->fetch();
        return $row === false ? false : array_values($row)[$column];
    }
}

$passed = 0;
$failed = 0;
$check = static function (string $name, callable $test) use (&$passed, &$failed): void {
    try { $test(); ++$passed; echo "[PASS] $name\n"; }
    catch (Throwable $e) { ++$failed; echo "[FAIL] $name: {$e->getMessage()}\n"; }
};
$same = static function (mixed $expected, mixed $actual): void {
    if ($expected !== $actual) throw new RuntimeException('Unexpected result '.var_export($actual,true));
};
$reject = static function (callable $operation, int $code) use ($same): void {
    try { $operation(); } catch (SifException $e) { $same($code, $e->getCode()); return; }
    throw new RuntimeException('Expected rejection');
};
$actor = ['actor_id' => 'synthetic-secretaria', 'request_id' => '10000000-0000-4000-8000-000000000001', 'roles' => ['SECRETARIA']];
$config = ['env' => 'TEST', 'fiscal_correction' => [
    'enabled' => true, 'workflow_enabled' => true, 'policy_version' => 'synthetic-v1',
    'write_roles' => ['SECRETARIA'], 'workflow_record_write_roles' => ['SECRETARIA'],
    'no_effect_enabled' => true, 'no_effect_write_roles' => ['SECRETARIA'],
    'no_effect_reason_codes' => ['DOCUMENT_REVIEW_UNCHANGED'], 'no_effect_operation_types' => ['INVOICE_REVIEW'],
], 'rectification' => ['enabled' => true, 'write_roles' => ['SECRETARIA']],
    'invoice_issue' => ['write_roles' => ['SECRETARIA']]];
$caseUuid = '11111111-1111-4111-8111-111111111111';
$invoiceUuid = '22222222-2222-4222-8222-222222222222';
$issuedUuid = '33333333-3333-4333-8333-333333333333';
$reference = 'UC074:'.$caseUuid;
$config['fiscal_record_correction'] = ['approval_enabled' => true, 'execution_enabled' => true,
    'approval_roles' => ['SECRETARIA'], 'execution_roles' => ['SECRETARIA'],
    'allowed_record_types' => ['ANULACIO', 'SUBSANACIO'],
    'anulacio_reason_codes' => ['IMPROPER_REGISTRATION'], 'subsanacio_reason_codes' => ['IMPROPER_REGISTRATION']];
$case = ['case_uuid' => $caseUuid, 'uuid_factura' => $invoiceUuid,
    'actor_id' => $actor['actor_id'], 'environment' => 'TEST', 'policy_version' => 'synthetic-v1',
    'request' => ['legal_basis' => 'Synthetic legal basis for modelled test only',
        'business_facts' => 'Synthetic review of an improperly created fiscal record'],
    'proposal' => ['decision' => 'ANULACIO', 'target_uc' => 'UC-075', 'available' => true,
        'reason_code' => 'IMPROPER_REGISTRATION',
        'source_fingerprint' => str_repeat('a',64), 'business_source_fingerprint' => str_repeat('b',64),
        'plan' => ['record_input' => ['reference' => $reference, 'created_by' => $actor['actor_id'],
            'expected_source_fingerprint' => str_repeat('a',64), 'reason' => 'IMPROPER_REGISTRATION',
            'cancellation_mode' => 'NORMAL']]]];

foreach (['RECTIFICATION'=>'UC-005','ANULACIO'=>'UC-075','SUBSANACIO'=>'UC-076',
    'NO_FISCAL_EFFECT'=>'UC-074','NEW_INVOICE'=>'UC-001'] as $decision=>$uc) {
    $check('canonical target permission '.$decision, static function () use ($actor,$config,$case,$decision,$uc,$same): void {
        $c=$case; $c['proposal']['decision']=$decision; $c['proposal']['target_uc']=$uc;
        $db=new CaseExecutorSelectPdo();
        (new FiscalCorrectionCaseExecutor($db,$config))->assertCanExecute($actor,$c);
        $same([], $db->queries);
    });
}
$guardCases = [
    'disabled workflow' => static function (array &$a,array &$c,array &$s):void {$s['fiscal_correction']['workflow_enabled']=false;},
    'wrong owner' => static function (array &$a,array &$c,array &$s):void {$c['actor_id']='another-user';},
    'wrong environment' => static function (array &$a,array &$c,array &$s):void {$c['environment']='PRODUCTION';},
    'stale policy' => static function (array &$a,array &$c,array &$s):void {$c['policy_version']='old-policy';},
    'forged browser fiscal scope' => static function (array &$a,array &$c,array &$s):void {$a['roles']=['STUDENT'];$a['fiscal_correction_scope']=['approve_rectification'=>true];},
    'record executor role missing' => static function (array &$a,array &$c,array &$s):void {$s['fiscal_correction']['workflow_record_write_roles']=[];},
];
foreach ($guardCases as $name=>$mutate) {
    $check($name.' rejected before DB', static function () use ($actor,$config,$case,$mutate,$reject,$same):void {
        $a=$actor;$c=$case;$s=$config;$mutate($a,$c,$s);$db=new CaseExecutorSelectPdo();
        $reject(static fn()=>(new FiscalCorrectionCaseExecutor($db,$s))->assertCanExecute($a,$c),403);
        $same([], $db->queries);
    });
}
$check('target cannot be relabelled by a proposal', static function () use ($actor,$config,$case,$reject):void {
    $c=$case;$c['proposal']['target_uc']='UC-005';
    $reject(static fn()=>(new FiscalCorrectionCaseExecutor(new CaseExecutorSelectPdo(),$config))->assertCanExecute($actor,$c),409);
});
foreach (['RECTIFICATION','NO_FISCAL_EFFECT','NEW_INVOICE'] as $decision) {
    $check('independent executor role '.$decision, static function () use ($actor,$config,$case,$decision,$reject):void {
        $c=$case;$s=$config;$c['proposal']['decision']=$decision;
        $c['proposal']['target_uc']=['RECTIFICATION'=>'UC-005','NO_FISCAL_EFFECT'=>'UC-074','NEW_INVOICE'=>'UC-001'][$decision];
        if($decision==='RECTIFICATION')$s['rectification']['write_roles']=['FACTURACIO'];
        elseif($decision==='NO_FISCAL_EFFECT')$s['fiscal_correction']['no_effect_write_roles']=['FACTURACIO'];
        else $s['invoice_issue']['write_roles']=['FACTURACIO'];
        $reject(static fn()=>(new FiscalCorrectionCaseExecutor(new CaseExecutorSelectPdo(),$s))->assertCanExecute($actor,$c),403);
    });
}
$check('independent transaction required', static function () use ($actor,$config,$case,$reject,$same):void {
    $db=new CaseExecutorSelectPdo();$db->transaction=true;
    $reject(static fn()=>(new FiscalCorrectionCaseExecutor($db,$config))->execute($actor,$case),409);
    $same([], $db->queries);
});

$approvalId='44444444-4444-4444-8444-444444444444';
$approvalRow=static function(array $c) use ($approvalId,$invoiceUuid):array {
    $input=$c['proposal']['plan']['record_input'];$type=$c['proposal']['decision'];
    return ['UUID_EVENT'=>$approvalId,'ACTION'=>'FISCAL_CORRECTION_CLASSIFIED','RESULT'=>'SUCCEEDED',
        'RESOURCE_TYPE'=>'FACTURA','RESOURCE_ID'=>$invoiceUuid,'ACTOR_ID'=>$c['actor_id'],
        'ACTOR_ROLE'=>'SECRETARIA','SOURCE_ENVIRONMENT'=>$c['environment'],
        'CHANGESET_JSON'=>json_encode(['classification'=>['decision'=>$type==='ANULACIO'?'REGISTER_CANCELLATION':'REGISTER_SUBSANATION',
            'source_uc'=>'UC-74','record_type'=>$type,'record_mode'=>$input['cancellation_mode']??$input['subsanation_kind'],
            'reason_code'=>$input['reason'],'policy_version'=>$c['policy_version']],
            'source_fingerprint'=>$c['proposal']['source_fingerprint'],
            'request_fingerprint'=>(new \Prisma\Sif\Service\FiscalRecordUc074Fingerprint())->calculate($type,$input),
            'approved_record_input'=>$input,'approval_evidence'=>$c['request']],JSON_THROW_ON_ERROR)];
};
$queue = static function (array $c,?string $hash=null,bool $approved=false) use ($invoiceUuid,$approvalId):array {
    $input=$c['proposal']['plan']['record_input'];
    if($approved)$input['classification_event_uuid']=$approvalId;
    $hash ??= (new PayloadIdempotencyValidator())->calculateHash([
        'invoice'=>$invoiceUuid,'type'=>$c['proposal']['decision'],'input'=>$input]);
    return ['UUID_FACTURA'=>$invoiceUuid,'PAYLOAD_JSON'=>json_encode([
        'request_hash'=>$hash,'uuid_factura'=>$invoiceUuid,'num_visible'=>'A-2026-1',
        'record_type'=>$c['proposal']['decision'],'fiscal_order'=>2]
        + ($approved?['uc074_classification_event_uuid'=>$approvalId]:[]),JSON_THROW_ON_ERROR)];
};
$check('queue recovery precedes policy/source drift and reuses the same key', static function () use ($actor,$config,$case,$queue,$approvalRow,$same,$reference):void {
    $f=commonRecordFixture();$p=$f->core->handle($f->actor,commonRecordRequest($f));
    commonRecordConfirm($f,$p);
    $stmt=$f->db->prepare("SELECT CHANGESET_JSON FROM sif_audit_event WHERE RESOURCE_TYPE = 'FISCAL_CORRECTION_CASE' AND RESOURCE_ID = ? ORDER BY ID DESC LIMIT 1");
    $stmt->execute([$p['case_uuid']]);$c=json_decode($stmt->fetchColumn(),true,64,JSON_THROW_ON_ERROR)['case'];
    $config=$f->config;$config['fiscal_correction']['policy_version']='NEWER-SYNTHETIC-POLICY';
    $commits=$f->db->commits;$audit=$f->db->countRows('sif_audit_event');
    $result=(new FiscalCorrectionCaseExecutor($f->db,$config))->execute($f->actor,$c);
    $same(true,$result['idempotency_reused']);$same(2,$result['fiscal_order']);
    $same($commits,$f->db->commits);$same($audit,$f->db->countRows('sif_audit_event'));
    $same(2,$f->db->countRows('factura_registres'));$same(2,$f->db->countRows('fiscal_queue'));
});
$check('same queue reference with changed evidence is rejected', static function () use ($actor,$config,$case,$queue,$approvalRow,$reject):void {
    $db=new CaseExecutorSelectPdo([[$approvalRow($case)],[$queue($case,str_repeat('c',64),true)]]);
    $reject(static fn()=>(new FiscalCorrectionCaseExecutor($db,$config))->reconcile($actor,$case),409);
});
foreach (['payment','refund_amount','credit','payment_allocations'] as $field) {
    $check('record plan cannot execute '.$field, static function () use ($actor,$config,$case,$field,$reject,$same):void {
        $c=$case;$c['proposal']['plan']['record_input'][$field]=[];$db=new CaseExecutorSelectPdo();
        $reject(static fn()=>(new FiscalCorrectionCaseExecutor($db,$config))->reconcile($actor,$c),422);
        $same([],$db->queries);
    });
}

$payload=(new InvoicePayloadValidator())->validate(Fixtures::invoicePayload([
    'idempotency_key'=>'RECTIFICATIVA|REF:'.$reference,'series'=>'R','type'=>'R1',
    'source_channel'=>'INTRANET','created_by'=>$actor['actor_id']]));
$r=$case;$r['proposal']['decision']='RECTIFICATION';$r['proposal']['target_uc']='UC-005';
$r['proposal']['plan']=['invoice_payload'=>$payload,'payload_idempotency_key'=>$payload['idempotency_key'],
    'payload_hash'=>(new PayloadIdempotencyValidator())->calculateHash($payload)];
$check('rectification recovery matches the canonical complete payload hash', static function () use ($actor,$config,$r,$issuedUuid,$same):void {
    $db=new CaseExecutorSelectPdo([[['UUID_FACTURA'=>$issuedUuid,'IDEMPOTENCY_PAYLOAD_HASH'=>$r['proposal']['plan']['payload_hash']]]]);
    $result=(new FiscalCorrectionCaseExecutor($db,$config))->reconcile($actor,$r);
    $same($issuedUuid,$result['uuid_factura']);$same('UC-005',$result['executor_uc']);
    $same([$r['proposal']['plan']['payload_idempotency_key']],$db->queries[0][1]);
});
$check('committed invoice key cannot recover a different payload', static function () use ($actor,$config,$r,$issuedUuid,$reject):void {
    $db=new CaseExecutorSelectPdo([[['UUID_FACTURA'=>$issuedUuid,'IDEMPOTENCY_PAYLOAD_HASH'=>str_repeat('d',64)]]]);
    $reject(static fn()=>(new FiscalCorrectionCaseExecutor($db,$config))->reconcile($actor,$r),409);
});
$check('tampered frozen rectification rejected before canonical lookup', static function () use ($actor,$config,$r,$reject,$same):void {
    $c=$r;$c['proposal']['plan']['invoice_payload']['billing']['name']='Other recipient';$db=new CaseExecutorSelectPdo();
    $reject(static fn()=>(new FiscalCorrectionCaseExecutor($db,$config))->reconcile($actor,$c),409);
    $same([],$db->queries);
});

$n=$case;$n['proposal']['decision']='NO_FISCAL_EFFECT';$n['proposal']['target_uc']='UC-074';
$n['proposal']['plan']=['no_effect_input'=>['reason_code'=>'DOCUMENT_REVIEW_UNCHANGED',
    'source_operation_type'=>'INVOICE_REVIEW','source_operation_id'=>$caseUuid,
    'approval_evidence'=>['legal_basis'=>'Synthetic documentary review only',
        'business_facts'=>'Immutable invoice verified without fiscal change','no_fiscal_change_confirmed'=>true]]];
$classified=(new FiscalNoEffectApprovalPolicy('synthetic-v1',['DOCUMENT_REVIEW_UNCHANGED'],['INVOICE_REVIEW']))
    ->classify($n['proposal']['plan']['no_effect_input']);
$event=['UUID_EVENT'=>'44444444-4444-4444-8444-444444444444','RESOURCE_ID'=>$invoiceUuid,
    'ACTOR_ID'=>$actor['actor_id'],'SOURCE_ENVIRONMENT'=>'TEST','CHANGESET_JSON'=>json_encode($classified+[
        'source_fingerprint'=>$n['proposal']['source_fingerprint'],
        'business_source_fingerprint'=>$n['proposal']['business_source_fingerprint']],JSON_THROW_ON_ERROR)];
$check('no-effect recovery retains documentary evidence after current policy drift', static function () use ($actor,$config,$n,$event,$same,$reference):void {
    $s=$config;$s['fiscal_correction']['policy_version']='synthetic-v2';
    $s['fiscal_correction']['no_effect_reason_codes']=[];$s['fiscal_correction']['no_effect_operation_types']=[];
    $db=new CaseExecutorSelectPdo([[$event]]);
    $result=(new FiscalCorrectionCaseExecutor($db,$s))->reconcile($actor,$n);
    $same('NO_FISCAL_EFFECT_APPROVED',$result['status']);$same(true,$result['idempotency_reused']);
    $same([$reference],$db->queries[0][1]);
});
foreach (['RESOURCE_ID','ACTOR_ID','SOURCE_ENVIRONMENT'] as $field) {
    $check('no-effect recovery rejects unrelated '.$field, static function () use ($actor,$config,$n,$event,$field,$reject):void {
        $e=$event;$e[$field]='unrelated';
        $reject(static fn()=>(new FiscalCorrectionCaseExecutor(new CaseExecutorSelectPdo([[$e]]),$config))->reconcile($actor,$n),409);
    });
}
$check('no-effect source cannot attest a course cancellation', static function () use ($actor,$config,$n,$event,$reject):void {
    $c=$n;$c['proposal']['plan']['no_effect_input']['source_operation_type']='CANCELLATION';
    $reject(static fn()=>(new FiscalCorrectionCaseExecutor(new CaseExecutorSelectPdo([[$event]]),$config))->reconcile($actor,$c),409);
});

$invoice=['UUID_FACTURA'=>$invoiceUuid,'NUM_VISIBLE'=>'A-2026-1','ESTAT_FACTURA'=>'ISSUED',
    'ESTAT_AEAT'=>'ACCEPTED','TIPUS_FACTURA'=>'F1','TOTAL'=>'120.00'];
$record=['ID'=>1,'FISCAL_ORDER'=>1,'TIPUS_REGISTRE'=>'ALTA','ESTAT_AEAT'=>'ACCEPTED',
    'HASH_FACT'=>str_repeat('a',64),'PAYLOAD_JSON'=>'{"synthetic":true}'];
putenv('SIF_ENV=test'); // Synthetic model only; capability additionally checks SELECT DATABASE().
$recordService=static fn(CaseExecutorSelectPdo $db):FiscalRecordService=>new FiscalRecordService(
    new TransactionRunner($db),new ManualPaymentInvoiceRepository(),
    new FiscalRecordRepository(new HashCalculator()),new FiscalRecordPayloadBuilder(), null, null,
    FiscalRecordLegacyTestAuthorization::forIsolatedTest('test', 'mysql:host=localhost;dbname=sif_test_uc074_model'));
$check('new record rejects stale source under invoice and record lock, before writes', static function () use ($case,$invoice,$record,$recordService,$reject,$same):void {
    $db=new CaseExecutorSelectPdo([[$invoice],[$record],[],[]]);
    $reject(static fn()=>$recordService($db)->createCancellationByUuid($invoice['UUID_FACTURA'],$case['proposal']['plan']['record_input']),409);
    $same(1,$db->begins);$same(1,$db->rollbacks);
    foreach($db->queries as [$sql])$same(true,str_ends_with($sql,'FOR UPDATE'));
});
$check('record replay survives own mutation before expected-source validation', static function () use ($case,$invoice,$record,$recordService,$queue,$same):void {
    $i=$invoice;$i['ESTAT_FACTURA']='CANCELLED';$r=$record;$r['TIPUS_REGISTRE']='ANULACIO';
    $db=new CaseExecutorSelectPdo([[$i],[$r],[],[$queue($case)],[['HASH_FACT'=>str_repeat('f',64)]]]);
    $result=$recordService($db)->createCancellationByUuid($i['UUID_FACTURA'],$case['proposal']['plan']['record_input']);
    $same(true,$result['idempotency_reused']);$same(1,$db->commits);$same(0,$db->rollbacks);
});

$official=AeatFixtures::snapshot();
$officialRecord=$record;$officialRecord['PAYLOAD_JSON']=json_encode(['aeat'=>$official],JSON_THROW_ON_ERROR);
$source=(new FiscalCorrectionSourceFingerprint())->calculate($invoice,$officialRecord);
$delivery=['ID'=>1,'STATUS'=>'DONE','ATTEMPTS'=>1,'PAYLOAD_JSON'=>json_encode(['fiscal_order'=>1],JSON_THROW_ON_ERROR)];
foreach (['ANULACIO'=>'UC-075','SUBSANACIO'=>'UC-076'] as $decision=>$uc) {
    $check($uc.' real canonical creation appends record, chain and queue in one transaction', static function () use ($actor,$config,$case,$invoice,$officialRecord,$source,$delivery,$official,$decision,$uc,$same):void {
        $f=commonRecordFixture();
        $proposal=$f->core->handle($f->actor,commonRecordRequest($f,$decision));
        $result=commonRecordConfirm($f,$proposal)['result'];
        $same('FISCAL_COMMITTED',$result['status']);$same($uc,$result['executor_uc']);
        $same(2,$result['fiscal_order']);$same(false,$result['idempotency_reused']);
        $same(2,$f->db->countRows('factura_registres'));$same(2,$f->db->countRows('fiscal_queue'));
        $row=$f->db->query('SELECT * FROM factura_registres WHERE FISCAL_ORDER = 2')->fetch(PDO::FETCH_ASSOC);
        $persisted=json_decode($row['PAYLOAD_JSON'],true,512,JSON_THROW_ON_ERROR);
        $same($decision,$persisted['record_type']);$same(2,$persisted['fiscal_order']);
        $same($decision==='ANULACIO'?'RegistroAnulacion':'RegistroAlta',$persisted['aeat']['type']);
        $queue=$f->db->query('SELECT * FROM fiscal_queue WHERE ID > 1')->fetch(PDO::FETCH_ASSOC);
        $same($row['PAYLOAD_JSON'],$queue['PAYLOAD_JSON']);
        $same('AEAT|'.$decision.'|REF:UC074:'.$proposal['case_uuid'],$queue['IDEMPOTENCY_KEY']);
        $same($result['decision_event_uuid'],$persisted['uc074_classification_event_uuid']);
        $same(1,(int)$f->db->query("SELECT COUNT(*) FROM sif_audit_event WHERE ACTION = 'FISCAL_CORRECTION_CLASSIFIED'")->fetchColumn());
        if($decision==='ANULACIO')$same('CANCELLED',$f->db->query('SELECT ESTAT_FACTURA FROM factura')->fetchColumn());
        else $same(1,$f->db->countRows('factura_registre_control'));
    });
}
$check('no-effect real canonical approval writes evidence without fiscal or payment mutation', static function () use ($actor,$config,$n,$invoice,$officialRecord,$source,$delivery,$same):void {
    $c=$n;$c['state']='EXECUTION_STARTED';
    $c['request']=['cause'=>'NO_CHANGE_REVIEW','details'=>[],'source_type'=>'INVOICE_REVIEW',
        'source_id'=>$invoice['UUID_FACTURA']];
    $c['proposal']['source_fingerprint']=$source;
    $c['proposal']['business_source_fingerprint']=FiscalCorrectionCaseSource::businessFingerprint(
        $c['request'],$c['case_uuid'],$invoice,$officialRecord,['status'=>'DONE','attempts'=>1]);
    $caseRow=['RESOURCE_ID'=>$c['case_uuid'],'ACTOR_ID'=>$c['actor_id'],'SOURCE_ENVIRONMENT'=>$c['environment'],
        'CHANGESET_JSON'=>json_encode(['schema_version'=>1,'case'=>$c],JSON_THROW_ON_ERROR)];
    $db=new CaseExecutorSelectPdo([[],[['locked'=>1]],[$invoice],[$officialRecord],[$caseRow],
        [$delivery],[],[['released'=>1]]],true);
    $result=(new FiscalCorrectionCaseExecutor($db,$config))->execute($actor,$c);
    $same('NO_FISCAL_EFFECT_APPROVED',$result['status']);$same('UC-074',$result['executor_uc']);
    $same(false,$result['idempotency_reused']);$same(1,$db->commits);$same(0,$db->rollbacks);
    $same(2,count($db->writes));$same([],$db->responses);
    $same(true,str_starts_with($db->writes[0][0],'INSERT INTO operational_event'));
    $same(true,str_starts_with($db->writes[1][0],'INSERT INTO sif_audit_event'));
    $same('NONE',$db->writes[0][1][6]);$same('NONE',$db->writes[0][1][7]);
    $audit=$db->writes[1][1];$same('UC074:'.$c['case_uuid'],$audit[1]);
    $same('FISCAL_CORRECTION_CLASSIFIED',$audit[4]);$same('SUCCEEDED',$audit[5]);
    $same($result['decision_event_uuid'],$audit[0]);
    $saved=json_decode($audit[16],true,512,JSON_THROW_ON_ERROR);
    $same('NO_FISCAL_EFFECT',$saved['classification']['decision']);
    $same($c['proposal']['source_fingerprint'],$saved['source_fingerprint']);
    $same($c['proposal']['business_source_fingerprint'],$saved['business_source_fingerprint']);
});

$rectificationOriginal=$invoice+[
    'ID'=>1,'TIPUS_SERIE'=>'A','ANY_FACT'=>2024,'DATA_EMISSIO'=>'2024-01-01',
    'BILLING_NOM_RAO'=>'CLIENT DE PROVES','BILLING_NIF_CIF'=>'12345678Z',
    'BILLING_ADRECA'=>'Carrer Sintetic 1','BILLING_CP'=>'08001','BILLING_POBLACIO'=>'Barcelona',
    'BILLING_PROVINCIA'=>'Barcelona','BILLING_PAIS'=>'ES','IMPORT_BASE'=>'100.00',
    'BASE_IMPOSABLE'=>'100.00','IVA_REGIM'=>'TAXABLE','IVA_PCT'=>'21.00','IVA_IMPORT'=>'21.00'];
$rectificationOriginal['NUM_VISIBLE']='12345678/G33';$rectificationOriginal['TOTAL']='121.00';
$correction=['amount'=>'-12.10','reason'=>'DOCUMENTED_MANUAL_RECTIFICATION',
    'mode'=>'DIFERENCIES','reference'=>$reference,'fiscal'=>[
        'import_base'=>'-10.00','taxable_base'=>'-10.00','iva_regim'=>'TAXABLE',
        'iva_pct'=>'21.00','iva_import'=>'-2.10','total'=>'-12.10']];
$approval=['reason_code'=>'DOCUMENTED_MANUAL_RECTIFICATION','invoice_type'=>'R1','rectification_mode'=>'DIFERENCIES'];
$realCandidate=null;
$check('canonical rectification proposal validates exact payload without an approval write', static function () use ($actor,$config,$rectificationOriginal,$officialRecord,$correction,$approval,$same,&$realCandidate):void {
    $db=new CaseExecutorSelectPdo([[$rectificationOriginal],[$officialRecord]]);
    $executor=new FiscalCorrectionCaseExecutor($db,$config);
    $classifier=(new ReflectionMethod(FiscalCorrectionCaseExecutor::class,'classifier'))->invoke($executor);
    $scope=(new InternalFiscalCorrectionScopeResolver(['SECRETARIA']))->resolve($actor);
    $realCandidate=$classifier->proposeRectification($scope,$rectificationOriginal['UUID_FACTURA'],$correction,$approval);
    $same('-12.10',$realCandidate['preview']['totals']['total']);
    $same('R1',$realCandidate['invoice_payload']['type']);
    $same($actor['actor_id'],$realCandidate['invoice_payload']['created_by']);
    $same((new PayloadIdempotencyValidator())->calculateHash($realCandidate['invoice_payload']),$realCandidate['payload_hash']);
    $same([],$db->writes);$same(1,$db->commits);$same([],$db->responses);
});
$check('UC005 common approval rejects source drift after its last proposal read before any approval write', static function () use ($actor,$config,$case,$rectificationOriginal,$officialRecord,$approval,$same,&$realCandidate):void {
    if ($realCandidate===null) throw new RuntimeException('Canonical proposal control did not succeed');
    $c=$case; $c['proposal']['decision']='RECTIFICATION'; $c['proposal']['target_uc']='UC-005';
    $c['proposal']['source_fingerprint']=$realCandidate['source_fingerprint'];
    $c['proposal']['plan']=['correction'=>$realCandidate['correction'],'approval'=>$approval,
        'invoice_payload'=>$realCandidate['invoice_payload'],'payload_hash'=>$realCandidate['payload_hash'],
        'payload_idempotency_key'=>$realCandidate['payload_idempotency_key']];
    $changedRecord=array_replace($officialRecord,['HASH_FACT'=>str_repeat('c',64)]);
    // Recovery is empty; propose sees the reviewed source; approval's locked
    // read sees a different source. This models ordering, not MySQL concurrency.
    $db=new CaseExecutorSelectPdo([[],[$rectificationOriginal],[$officialRecord],
        [$rectificationOriginal],[$changedRecord],[]],true);
    $failure=null;
    try { (new FiscalCorrectionCaseExecutor($db,$config))->execute($actor,$c); }
    catch (Throwable $error) { $failure=$error; }
    $same([], $db->writes);
    $same(true, $failure instanceof SifException);
    $same(409, $failure->getCode());
    $same('Original source changed after proposal', $failure->getMessage());
    $same(true, str_contains($db->queries[3][0],'FOR UPDATE'));
    $same(true, str_contains($db->queries[4][0],'FOR UPDATE'));
    $same(1, $db->commits); $same(1, $db->rollbacks);
});
$check('UC005 command adapter rejects malformed source evidence before preview/audit', static function () use ($actor,$config,$rectificationOriginal,$same,$reject,&$realCandidate):void {
    if($realCandidate===null)throw new RuntimeException('Canonical proposal control did not succeed');
    foreach([str_repeat('x',64),[],null] as $malformed){
        $db=new CaseExecutorSelectPdo([[$rectificationOriginal]],true);
        $executor=new FiscalCorrectionCaseExecutor($db,$config);
        $commands=(new ReflectionMethod(FiscalCorrectionCaseExecutor::class,'rectificationCommands'))->invoke($executor);
        $scope=(new InternalRectificationScopeResolver(['SECRETARIA']))->resolve($actor);
        $classification=$realCandidate['classification'];$classification['source_fingerprint']=$malformed;
        $reject(static fn()=>$commands->preview($scope,$rectificationOriginal['UUID_FACTURA'],
            $realCandidate['correction'],$classification),409);
        $same([],$db->writes);
    }
});
$check('UC005 adapter reaches real approval, strict resolver, preview and issuer disappearance guard', static function () use ($actor,$config,$case,$rectificationOriginal,$officialRecord,$approval,$same,&$realCandidate):void {
    if($realCandidate===null)throw new RuntimeException('Canonical proposal control did not succeed');
    $c=$case;$c['proposal']['decision']='RECTIFICATION';$c['proposal']['target_uc']='UC-005';
    $c['proposal']['source_fingerprint']=$realCandidate['source_fingerprint'];
    $c['proposal']['plan']=['correction'=>$realCandidate['correction'],'approval'=>$approval,
        'invoice_payload'=>$realCandidate['invoice_payload'],'payload_hash'=>$realCandidate['payload_hash'],
        'payload_idempotency_key'=>$realCandidate['payload_idempotency_key']];
    $approvalRow=static function(CaseExecutorSelectPdo $db):array {
        foreach($db->writes as [$sql,$params]){
            if(str_starts_with($sql,'INSERT INTO sif_audit_event')&&$params[4]==='FISCAL_CORRECTION_CLASSIFIED'){
                return [['UUID_EVENT'=>$params[0],'ACTION'=>$params[4],'RESULT'=>$params[5],
                    'RESOURCE_TYPE'=>$params[6],'RESOURCE_ID'=>$params[7],'REASON_CODE'=>$params[13],
                    'SOURCE_ENVIRONMENT'=>$params[8],'CHANGESET_JSON'=>$params[16]]];
            }
        }
        throw new RuntimeException('Actual classifier did not append an approval');
    };
    // The original exists through the two command preparations, then disappears
    // at the REAL ManualRectificationService lookup. This deliberately tests a
    // canonical safe error, not successful invoice issuance.
    $db=new CaseExecutorSelectPdo([[],[$rectificationOriginal],[$officialRecord],
        [$rectificationOriginal],[$officialRecord],[],$approvalRow,
        [$rectificationOriginal],[$officialRecord],[$rectificationOriginal],[$officialRecord],
        [$rectificationOriginal],[$officialRecord],[$rectificationOriginal],[$officialRecord],[]],true);
    try{(new FiscalCorrectionCaseExecutor($db,$config))->execute($actor,$c);
        throw new RuntimeException('Disappeared original was issued');
    }catch(SifException $e){
        $same(422,$e->getCode());$same('SIF invoice not found for manual rectification',$e->getMessage());
    }
    $actions=[];
    foreach($db->writes as [$sql,$params]){
        if(str_starts_with($sql,'INSERT INTO sif_audit_event'))$actions[]=$params[4].':'.$params[5];
        $same(false,str_starts_with($sql,'INSERT INTO factura'));
        $same(false,str_starts_with($sql,'INSERT INTO fiscal_queue'));
    }
    $same(['FISCAL_CORRECTION_CLASSIFIED:SUCCEEDED','RECTIFICATION_PREVIEW:SUCCEEDED',
        'RECTIFICATION_CONFIRM:REQUESTED','RECTIFICATION_CONFIRM:FAILED'],$actions);
    $same(2,$db->commits);$same([],$db->responses);
});
$check('UC005 actual issue stores frozen hash, recovers its mutation and rejects locked source drift', static function () use ($actor,$config,$case,$rectificationOriginal,$officialRecord,$approval,$same,&$realCandidate):void {
    if($realCandidate===null)throw new RuntimeException('Canonical proposal control did not succeed');
    $c=$case;$c['proposal']['decision']='RECTIFICATION';$c['proposal']['target_uc']='UC-005';
    $c['proposal']['source_fingerprint']=$realCandidate['source_fingerprint'];
    $c['proposal']['plan']=['correction'=>$realCandidate['correction'],'approval'=>$approval,
        'invoice_payload'=>$realCandidate['invoice_payload'],'payload_hash'=>$realCandidate['payload_hash'],
        'payload_idempotency_key'=>$realCandidate['payload_idempotency_key']];
    $db=new CaseExecutorSelectPdo([],true);
    $driftAtCommit=false;
    $db->onSelect=static function(CaseExecutorSelectPdo $db,string $query,array $params) use ($rectificationOriginal,$officialRecord,&$driftAtCommit):array {
        $sql=preg_replace('/\s+/',' ',trim($query));
        if(str_starts_with($sql,'SELECT * FROM factura WHERE IDEMPOTENCY_KEY')){
            foreach($db->writes as [$statement,$p])if(str_starts_with($statement,'INSERT INTO factura (')&&$p[1]===$params[0])
                return [['UUID_FACTURA'=>$p[0],'IDEMPOTENCY_PAYLOAD_HASH'=>$p[2]]];
            return [];
        }
        if(str_starts_with($sql,'SELECT * FROM factura WHERE UUID_FACTURA'))return [array_replace($rectificationOriginal,
            array_filter($db->writes,static fn(array $write):bool=>str_contains($write[0],"ESTAT_FACTURA = 'RECTIFIED'"))!==[]
                ?['ESTAT_FACTURA'=>'RECTIFIED']:[])];
        if(str_starts_with($sql,'SELECT * FROM factura_registres WHERE UUID_FACTURA')){
            $newInvoiceSeen=array_filter($db->writes,static fn(array $write):bool=>str_starts_with($write[0],'INSERT INTO factura ('))!==[];
            return [array_replace($officialRecord,$driftAtCommit&&$newInvoiceSeen&&str_ends_with($sql,'FOR UPDATE')
                ?['HASH_FACT'=>str_repeat('c',64)]:[])];
        }
        if(str_contains($sql,'FROM sif_audit_event')&&str_contains($sql,'WHERE UUID_EVENT = ?')){
            foreach($db->writes as [$statement,$p])if(str_starts_with($statement,'INSERT INTO sif_audit_event')&&$p[0]===$params[0])
                return [['UUID_EVENT'=>$p[0],'ACTION'=>$p[4],'RESULT'=>$p[5],'RESOURCE_TYPE'=>$p[6],
                    'RESOURCE_ID'=>$p[7],'REASON_CODE'=>$p[13],'SOURCE_ENVIRONMENT'=>$p[8],'CHANGESET_JSON'=>$p[16]]];
            return [];
        }
        if(str_contains($sql,'FROM sif_audit_event')&&str_contains($sql,'JSON_EXTRACT'))return [];
        if(str_starts_with($sql,'SELECT PAYLOAD_JSON FROM factura_registres'))return [['PAYLOAD_JSON'=>$officialRecord['PAYLOAD_JSON']]];
        if(str_starts_with($sql,'SELECT LAST_NUM FROM fiscal_sequence'))return [['LAST_NUM'=>0]];
        if(str_starts_with($sql,'SELECT * FROM fiscal_chain_state'))return [['LAST_FISCAL_ORDER'=>1,'LAST_HASH'=>$officialRecord['HASH_FACT']]];
        if(str_starts_with($sql,'SELECT ID FROM factura_registres WHERE FISCAL_ORDER'))return [['ID'=>1]];
        if(str_contains($sql,'FROM document_job')&&str_contains($sql,'IDEMPOTENCY_KEY = ?')){
            foreach($db->writes as [$statement,$p])if(str_starts_with($statement,'INSERT INTO document_job')&&$p[3]===$params[0])
                return [['ID'=>1,'UUID_JOB'=>$p[0],'UUID_FACTURA'=>$p[1],'DOCUMENT_TYPE'=>$p[2],
                    'IDEMPOTENCY_KEY'=>$p[3],'GENERATOR_VERSION'=>$p[4],'STATUS'=>'PENDING','CORRELATION_ID'=>$p[5]]];
            return [];
        }
        if(str_starts_with($sql,'SELECT f.ESTAT_FACTURA'))return [['ESTAT_FACTURA'=>'ISSUED','ESTAT_COBRAMENT'=>'PENDING',
            'ESTAT_AEAT'=>'PENDING','FISCAL_ORDER'=>2,'FISCAL_QUEUE_STATUS'=>'PENDING','DOCUMENT_STATUS'=>null,
            'DOCUMENT_TYPE'=>null,'PDF_JOB_STATUS'=>'PENDING','PDF_DOCUMENT_STATUS'=>null]];
        if(str_starts_with($sql,'SELECT UUID_FACTURA_RECTIFICADA FROM factura_rectificacio')){
            $rows=[];foreach($db->writes as [$statement,$p])if(str_starts_with($statement,'INSERT INTO factura_rectificacio')&&$p[0]===$params[0])
                $rows[]=['UUID_FACTURA_RECTIFICADA'=>$p[1]];
            return $rows;
        }
        throw new RuntimeException('Unhandled real pipeline SELECT: '.$sql);
    };
    // Process-local synthetic issuer configuration; no deployment flag changed.
    $environment=['SIF_ENV'=>'TEST','SIF_ISSUER_NIF'=>'89890001K','SIF_ISSUER_NAME'=>'EMISOR DE PRUEBAS',
        'SIF_ISSUER_ADDRESS'=>'Carrer Sintetic 1','SIF_ISSUER_POSTAL_CODE'=>'08001',
        'SIF_ISSUER_CITY'=>'Barcelona','SIF_ISSUER_PROVINCE'=>'Barcelona','SIF_ISSUER_COUNTRY'=>'ES',
        'SIF_WEB_FACT_RELS_OUTBOX_ENABLED'=>'0'];
    $previous=[];foreach($environment as $key=>$value){$previous[$key]=getenv($key);putenv($key.'='.$value);}
    try{
        $executor=new FiscalCorrectionCaseExecutor($db,$config);
        $result=$executor->execute($actor,$c);
        $same('FISCAL_COMMITTED',$result['status']);$same('UC-005',$result['executor_uc']);
        $same(false,$result['idempotency_reused']);$same(3,$db->commits);$same(0,$db->rollbacks);
        $insertions=array_values(array_filter($db->writes,static fn(array $write):bool=>str_starts_with($write[0],'INSERT INTO factura (')));
        $same(1,count($insertions));$insert=$insertions[0][1];
        $same($realCandidate['payload_hash'],$insert[2]);$same($realCandidate['payload_idempotency_key'],$insert[1]);
        $same('R1',$insert[7]);$same('-12.10',$insert[26]);
        $before=count($db->writes);
        $recovered=$executor->execute($actor,$c);
        $same(true,$recovered['idempotency_reused']);$same($result['uuid_factura'],$recovered['uuid_factura']);
        $same($before,count($db->writes));$same(3,$db->commits);
        $driftAtCommit=true;
        $changedDb=new CaseExecutorSelectPdo([],true);$changedDb->onSelect=$db->onSelect;
        try{
            (new FiscalCorrectionCaseExecutor($changedDb,$config))->execute($actor,$c);
            throw new RuntimeException('Changed immutable source was committed');
        }catch(SifException $e){
            $same(409,$e->getCode());$same('UC-074 approved original fiscal source changed before commit',$e->getMessage());
        }
        // The real TransactionRunner rolled back the issue transaction. This
        // SQL double proves that control flow, not MySQL rollback durability.
        $same(2,$changedDb->commits);$same(1,$changedDb->rollbacks);
        $terminal=array_values(array_filter($changedDb->writes,static fn(array $write):bool=>
            str_starts_with($write[0],'INSERT INTO sif_audit_event')&&$write[1][4]==='RECTIFICATION_CONFIRM'));
        $same('FAILED',$terminal[count($terminal)-1][1][5]);
    }finally{foreach($previous as $key=>$value)putenv($value===false?$key:$key.'='.$value);}
});

echo "\nUC-074 concrete executor: $passed passed, $failed failed; SQL PDO doubles/SQLite memory, no MySQL/transport execution\n";
exit($failed===0 && $passed>0 ? 0 : 1);
