<?php
declare(strict_types=1);

// Pure fixtures, no MySQL or network. The code under test must only SELECT.
require_once dirname(__DIR__, 2) . '/src/Exception/SifException.php';
require_once dirname(__DIR__, 2) . '/src/Service/LegacyPaymentRecoveryPreviewService.php';

use Prisma\Sif\Service\LegacyPaymentRecoveryPreviewService;
use Prisma\Sif\Exception\SifException;

final class RecoveryTestStatement extends PDOStatement
{
    private array $fixture;
    public function __construct(array $fixture) { $this->fixture = $fixture; }
    public function execute(?array $params = null): bool
    {
        if ($params !== ($this->fixture['params'] ?? [])) {
            throw new RuntimeException('Wrong prepared SQL parameters');
        }
        return true;
    }
    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array
    {
        return $this->fixture['rows'] ?? [];
    }
    public function fetchColumn(int $column = 0): mixed
    {
        return $this->fixture['count'] ?? false;
    }
}
final class RecoveryTestDb extends PDO
{
    public array $requests = [];
    private array $fixtures;
    public function __construct(array $fixtures) { $this->fixtures = $fixtures; }
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        if (!preg_match('/^\s*SELECT\s/i', $query)) {
            throw new RuntimeException('Economic mutation forbidden in recovery preview');
        }
        $test = array_shift($this->fixtures);
        if ($test === null || !str_contains($query, $test['sql'])) {
            throw new RuntimeException('Unexpected SQL: ' . substr($query, 0, 100));
        }
        $this->requests[] = $query;
        return new RecoveryTestStatement($test);
    }
}
function checkRecovery(bool $value, string $label): void
{
    if (!$value) { fwrite(STDERR, "FAIL: $label\n"); exit(1); }
}
function rejectedRecovery(callable $fn): void
{
    try { $fn(); } catch (SifException $e) { return; }
    fwrite(STDERR, "FAIL: should have been rejected\n"); exit(1);
}
$svc = new LegacyPaymentRecoveryPreviewService();
checkRecovery(LegacyPaymentRecoveryPreviewService::validateInput(
    ['identity_type'=>'ENROLLMENT_ID','id'=>7])['id'] === 7, 'accepted correct request');
foreach ([
    ['identity_type'=>'ENROLLMENT_ID','id'=>'7'],
    ['identity_type'=>'ENROLLMENT_ID','id'=>0],
    ['identity_type'=>'LEGACY_IDPAG','id'=>-5],
    ['identity_type'=>'PAYMENT_TOKEN','id'=>41],
    ['identity_type'=>'LEGACY_IDPAG','id'=>41,'token'=>'untrusted'],
    ['identity_type'=>'LEGACY_IDPAG','id'=>41,'amount'=>'1.00']
] as $invalid) {
    rejectedRecovery(static fn()=>LegacyPaymentRecoveryPreviewService::validateInput($invalid));
}
$legacy = new RecoveryTestDb([
    ['sql'=>'SELECT IDPAG FROM inscripcions WHERE ID = ?', 'params'=>[7], 'rows'=>[['IDPAG'=>41]]],
    ['sql'=>'FROM inscripcions WHERE IDPAG = ?', 'params'=>[41], 'rows'=>[
        ['ID'=>7,'IDPAG'=>41,'TIPUS_INSC'=>'I','INSC_STATUS'=>'0','FACTURA_RELACIONADA'=>null]
    ]]
]);
$sif = new RecoveryTestDb([
    ['sql'=>'FROM redsys_payment_intent WHERE IDPAG = ?', 'params'=>[41],
        'rows'=>[['STATUS'=>'PENDING']]],
    ['sql'=>'FROM redsys_notifications n', 'params'=>[41],
        'rows'=>[['STATUS'=>'RECEIVED','SIGNATURE_VALID'=>0]]],
    ['sql'=>'FROM fact_rels WHERE IDPAG = ?', 'params'=>[41,7], 'count'=>0],
    ['sql'=>'FROM payment_transaction pt', 'params'=>[41,7,7,41,7], 'count'=>0],
    ['sql'=>'FROM redsys_callback_queue q', 'params'=>[41], 'count'=>1],
    ['sql'=>'FROM invoice_before_payment_coverage', 'params'=>[7], 'count'=>0],
    ['sql'=>'FROM enrollment_fund_movement WHERE', 'params'=>[7,7], 'count'=>0],
    ['sql'=>'FROM enrollment_cancellation_case WHERE', 'params'=>[7], 'count'=>0]
]);
$result=$svc->preview($legacy,$sif,['identity_type'=>'ENROLLMENT_ID','id'=>7]);
checkRecovery($result['status']==='REVIEW_REQUIRED', 'never authorizes');
checkRecovery($result['payment_authorized'] === false, 'no payment authorization');
checkRecovery($result['billing_confirmed'] === false, 'billing not confirmed');
checkRecovery($result['may_create_intent'] === false, 'no new intent');
checkRecovery($result['idpag'] === 41, 'ID resolved to distinct IDPAG');
checkRecovery($result['evidence']['sif_intents'] === 1, 'observes SIF intent');
checkRecovery($result['evidence']['sif_callback_jobs'] === 1, 'observes callback job');
checkRecovery(in_array('CALLBACK_SIGNATURE_REVIEW',$result['reason_codes'],true), 'bad signature visible as reason');
checkRecovery(in_array('EXISTING_FISCAL_OR_PAYMENT_EVIDENCE',$result['reason_codes'],true), 'never assumes fresh charge');
checkRecovery(!str_contains(json_encode($result),'DNI') &&
    !str_contains(json_encode($result),'DS_ORDER'), 'no PII/DS_ORDER leakage');

$legacyPack=new RecoveryTestDb([[
 'sql'=>'FROM inscripcions WHERE IDPAG = ?', 'params'=>[99],
 'rows'=>[
  ['ID'=>3,'IDPAG'=>99,'TIPUS_INSC'=>'P','INSC_STATUS'=>'1','FACTURA_RELACIONADA'=>1],
  ['ID'=>4,'IDPAG'=>99,'TIPUS_INSC'=>'I','INSC_STATUS'=>'M','FACTURA_RELACIONADA'=>null]
 ]
]]);
$sifPack=new RecoveryTestDb([
 ['sql'=>'FROM redsys_payment_intent WHERE IDPAG = ?', 'params'=>[99], 'rows'=>[]],
 ['sql'=>'FROM redsys_notifications n', 'params'=>[99], 'rows'=>[]],
 ['sql'=>'FROM fact_rels WHERE IDPAG = ?', 'params'=>[99,3,4], 'count'=>1],
 ['sql'=>'FROM payment_transaction pt', 'params'=>[99,3,4,3,4,99,3,4], 'count'=>1],
 ['sql'=>'FROM redsys_callback_queue q', 'params'=>[99], 'count'=>0],
 ['sql'=>'FROM invoice_before_payment_coverage', 'params'=>[3,4], 'count'=>1],
 ['sql'=>'FROM enrollment_fund_movement WHERE', 'params'=>[3,4,3,4], 'count'=>2],
 ['sql'=>'FROM enrollment_cancellation_case WHERE', 'params'=>[3,4], 'count'=>1]
]);
$pack=$svc->preview($legacyPack,$sifPack,['identity_type'=>'LEGACY_IDPAG','id'=>99]);
checkRecovery($pack['evidence']['enrollments']===2, 'shared enrollment count');
checkRecovery($pack['evidence']['sif_before_payment_claims']===1, 'prior billing');
checkRecovery($pack['evidence']['sif_enrollment_fund_movements']===2, 'transfer/refund evidence linked to enrollment');
checkRecovery($pack['evidence']['sif_enrollment_cancellation_cases']===1, 'cancellation evidence linked to enrollment');
checkRecovery(in_array('ENROLLMENT_LIFECYCLE_REVIEW',$pack['reason_codes'],true), 'lifecycle requires human reconciliation');
checkRecovery(in_array('MULTIPLE_ENROLLMENTS',$pack['reason_codes'],true), 'shared group review');
checkRecovery($pack['may_create_intent']===false, 'no new intent for pack');

$dup = new RecoveryTestDb([[
 'sql'=>'FROM inscripcions WHERE IDPAG = ?', 'params'=>[12],
 'rows'=>[
  ['ID'=>4,'IDPAG'=>12,'TIPUS_INSC'=>'I','INSC_STATUS'=>'1','FACTURA_RELACIONADA'=>null],
  ['ID'=>4,'IDPAG'=>12,'TIPUS_INSC'=>'I','INSC_STATUS'=>'1','FACTURA_RELACIONADA'=>null]
 ]
]]);
rejectedRecovery(static fn()=> $svc->preview($dup,new RecoveryTestDb([]),
    ['identity_type'=>'LEGACY_IDPAG','id'=>12]));
echo "PASS: legacy payment recovery preview pure validation/reconciliation, fail closed\n";
