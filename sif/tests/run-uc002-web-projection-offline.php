<?php
declare(strict_types=1);
require dirname(__DIR__) . '/src/autoload.php';
use Prisma\Sif\Service\OrdinaryEnrollmentPaymentProjection;
use Prisma\Sif\Service\CourseLegacyPaymentSyncService;
use Prisma\Sif\Service\Uc002WebPaymentProjectionRuntime;

const PROJ_INVOICE = '11111111-1111-4111-8111-111111111111';
const PROJ_PAYMENT = '22222222-2222-4222-8222-222222222222';
const PROJ_REFUND = '33333333-3333-4333-8333-333333333333';
$passes = 0;
function projCheck(string $label, callable $test): void { global $passes; $test(); ++$passes; echo "PASS $label\n"; }
function projAssert(bool $value): void { if (!$value) throw new RuntimeException('Assertion failed'); }
function projReject(callable $test): void { try { $test(); } catch (Throwable $error) { if (!$error instanceof \Prisma\Sif\Exception\SifException && !in_array($error->getMessage(), ['WEB unavailable', 'Commit failed', 'Lost commit response'], true)) throw $error; return; } throw new RuntimeException('Expected rejection'); }

final class ProjectionFixture {
    public array $trace = [], $rows = [], $lines = [], $funds = [], $payments = [], $ackRows = [];
    public string $engine = 'InnoDB', $invoiceState = 'ISSUED', $invoiceTotal = '110.00';
    public bool $otherInvoice = false, $unscoped = false, $failUpdate = false, $failCommit = false, $ambiguousCommit = false, $manual = true, $ignoreUpdate = false, $ignoreDateUpdate = false, $alterDateUpdate = false;
    public int $lockFailure = 0, $unlockFailure = 0, $lockCount = 0, $updates = 0;
    public array $relations = [['SOURCE_TYPE' => 'INSCRIPCIO']];
    public function __construct() {
        foreach ([10 => '60.00', 20 => '50.00'] as $id => $due) {
            $this->rows[$id] = ['ID' => (string) $id, 'IDPAG' => (string) ($id + 100), 'TIPUS_INSC' => null, 'A_PAGAR' => $due, 'PAGAMENT' => '0.00', 'INSC CURS' => 'M', 'DATA PAG' => null];
            $this->lines[] = ['ID' => (string) $id, 'ORDRE' => 1, 'SOURCE_TYPE' => 'INSCRIPCIO', 'SOURCE_ID' => (string) $id, 'TOTAL' => $due];
        }
        $this->payments = [['UUID_PAYMENT' => PROJ_PAYMENT, 'IMPORT_ASSIGNAT' => '80.00', 'ESTAT' => 'CONFIRMED',
            'TIPUS_MOVIMENT' => 'CHARGE', 'DATA_MOVIMENT' => '2026-10-16',
            'TIPUS_ASSIGNACIO' => 'INVOICE_PAYMENT', 'PAYMENT_TOTAL' => '80.00',
            'PAYMENT_ALLOCATION_COUNT' => '1']];
        $this->ackRows = [[
            'UUID_FACTURA' => PROJ_INVOICE, 'IMPORT_ASSIGNAT' => '80.00', 'TIPUS_ASSIGNACIO' => 'INVOICE_PAYMENT',
            'IDEMPOTENCY_KEY' => 'UC002|COMMAND:original', 'TIPUS_MOVIMENT' => 'CHARGE',
            'ESTAT' => 'CONFIRMED', 'SOURCE_CHANNEL' => 'INTRANET', 'IMPORT' => '80.00',
            'METODE' => 'TRANSFERENCIA', 'REFERENCIA_BANCARIA' => 'TRANSF-001', 'BANK_NAME' => 'Bank A',
        ]];
        foreach ([10 => '60.00', 20 => '20.00'] as $id => $amount) $this->funds[] = ['ID' => (string) $id, 'UUID_PAYMENT' => PROJ_PAYMENT, 'ID_FACTURA_LINIA' => (string) $id, 'ID_INSC_ORIGEN' => null, 'ID_INSC_DESTI' => (string) $id, 'MOVEMENT_TYPE' => 'EXTERNAL_ALLOCATION', 'IMPORT' => $amount, 'CURRENCY' => 'EUR'];
    }
}
final class ProjectionPdo extends PDO {
    public bool $active = false;
    private array $backup = [];
    public function __construct(public ProjectionFixture $f, public string $role) {}
    public function inTransaction(): bool { return $this->active; }
    public function beginTransaction(): bool { $this->f->trace[] = $this->role . '_begin'; $this->active = true; $this->backup = $this->f->rows; return true; }
    public function commit(): bool {
        $this->f->trace[] = $this->role . '_commit';
        if ($this->role === 'web' && $this->f->ambiguousCommit) { $this->active = false; throw new RuntimeException('Lost commit response'); }
        if ($this->role === 'web' && $this->f->failCommit) throw new RuntimeException('Commit failed');
        $this->active = false; return true;
    }
    public function rollBack(): bool { $this->f->trace[] = $this->role . '_rollback'; if ($this->role === 'web') $this->f->rows = $this->backup; $this->active = false; return true; }
    public function prepare(string $query, array $options = []): PDOStatement|false { return new ProjectionStatement($this, $query); }
}
final class ProjectionStatement extends PDOStatement {
    private array $params = [];
    public function __construct(private ProjectionPdo $db, private string $sql) {}
    public function execute(?array $params = null): bool {
        $this->params = $params ?? [];
        $f = $this->db->f;
        if (str_contains($this->sql, 'GET_LOCK')) { $f->trace[] = 'lock:' . $this->params[0]; ++$f->lockCount; }
        elseif (str_contains($this->sql, 'RELEASE_LOCK')) $f->trace[] = 'unlock:' . $this->params[0];
        elseif (str_contains($this->sql, 'FROM inscripcions')) $f->trace[] = 'web_read:' . $this->params[0];
        elseif (str_contains($this->sql, 'UPDATE inscripcions')) {
            projAssert($this->db->role === 'web' && $this->db->active);
            if ($f->failUpdate) throw new RuntimeException('WEB unavailable');
            ++$f->updates; $f->trace[] = 'web_update:' . $this->params[4];
            if ($f->ignoreUpdate) return true;
            $id = (int) $this->params[4]; $f->rows[$id]['PAGAMENT'] = $this->params[0];
            if (!$f->ignoreDateUpdate && $this->params[1] === 1
                && ($f->rows[$id]['DATA PAG'] === null || $f->rows[$id]['DATA PAG'] === '')) {
                $f->rows[$id]['DATA PAG'] = $f->alterDateUpdate ? '2026-10-15' : $this->params[2];
            }
            if ($this->params[3] === 1 && $f->rows[$id]['INSC CURS'] === 'M') $f->rows[$id]['INSC CURS'] = '1';
        }
        elseif (preg_match('/^\s*(?:INSERT|DELETE|UPDATE)/i', $this->sql)) throw new RuntimeException('Forbidden fiscal write');
        return true;
    }
    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array {
        $f = $this->db->f;
        if (str_contains($this->sql, 'information_schema.TABLES')) return [['ENGINE' => $f->engine]];
        if (str_contains($this->sql, 'WHERE pt.UUID_PAYMENT = ?')) {
            projAssert($this->db->role === 'sif' && !$this->db->active);
            $f->trace[] = 'ack_read:' . ($this->params[0] ?? '');
            return $f->ackRows;
        }
        if (str_contains($this->sql, 'SELECT DISTINCT pa.UUID_FACTURA')) return $f->manual ? [['UUID_FACTURA' => PROJ_INVOICE]] : [];
        if (str_contains($this->sql, 'SELECT DISTINCT SOURCE_ID')) return [['SOURCE_ID' => '20'], ['SOURCE_ID' => '10']];
        if (str_contains($this->sql, 'FROM inscripcions')) return isset($f->rows[$this->params[0]]) ? [$f->rows[$this->params[0]]] : [];
        if (str_contains($this->sql, 'FROM fact_rels')) return $f->relations;
        if (str_contains($this->sql, 'FROM factura_linia WHERE')) return $f->lines;
        if (str_contains($this->sql, 'FROM payment_allocation pa')) { projAssert($this->db->active); $f->trace[] = 'sif_payment_snapshot'; return $f->payments; }
        if (str_contains($this->sql, 'FROM enrollment_fund_movement')) return $f->funds;
        throw new RuntimeException('Unexpected SELECT: ' . $this->sql);
    }
    public function fetch(int $mode = PDO::FETCH_DEFAULT, int $cursorOrientation = PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed {
        if (str_contains($this->sql, 'FROM factura WHERE')) return ['TOTAL' => $this->db->f->invoiceTotal, 'ESTAT_FACTURA' => $this->db->f->invoiceState, 'TIPUS_FACTURA' => 'F1', 'TIPUS_SERIE' => 'A'];
        return $this->fetchAll()[0] ?? false;
    }
    public function fetchColumn(int $column = 0): mixed {
        $f = $this->db->f;
        if (str_contains($this->sql, 'GET_LOCK')) return $f->lockCount === $f->lockFailure ? '0' : '1';
        if (str_contains($this->sql, 'RELEASE_LOCK')) return $f->unlockFailure ? '0' : '1';
        if (str_contains($this->sql, 'COUNT(*) FROM factura_linia')) return $f->otherInvoice ? '1' : '0';
        if (str_contains($this->sql, 'COUNT(*) FROM payment_transaction')) return $f->unscoped ? '1' : '0';
        throw new RuntimeException('Unexpected scalar SELECT');
    }
    public function rowCount(): int { return 1; }
}
function projRun(ProjectionFixture $f): array { return (new OrdinaryEnrollmentPaymentProjection())->sync(new ProjectionPdo($f, 'sif'), new ProjectionPdo($f, 'web'), PROJ_INVOICE); }

projCheck('80 receipt projects original 60+20 lots and activates only fully paid enrollment', function (): void {
    $f = new ProjectionFixture(); $r = projRun($f);
    projAssert($r['ok'] && $f->rows[10]['PAGAMENT'] === '60.00' && $f->rows[20]['PAGAMENT'] === '20.00');
    projAssert($f->rows[10]['INSC CURS'] === '1' && $f->rows[20]['INSC CURS'] === 'M');
    projAssert($f->rows[10]['DATA PAG'] === '2026-10-16' && $f->rows[20]['DATA PAG'] === null);
    $begin = array_search('sif_begin', $f->trace, true);
    projAssert($begin > array_search('web_read:20', $f->trace, true));
    projAssert(array_search('sif_commit', $f->trace, true) < array_search('web_update:10', $f->trace, true));
});
projCheck('replay replaces target rather than adding receipt twice', function (): void { $f = new ProjectionFixture(); projRun($f); projRun($f); projAssert($f->rows[20]['PAGAMENT'] === '20.00'); });
projCheck('later receipt projects fresh 60+50 without using old transport amount', function (): void {
    $f = new ProjectionFixture(); projRun($f); $f->payments[0]['IMPORT_ASSIGNAT'] = '110.00'; $f->payments[0]['PAYMENT_TOTAL'] = '110.00'; $f->funds[1]['IMPORT'] = '50.00'; projRun($f); projAssert($f->rows[20]['PAGAMENT'] === '50.00' && $f->rows[20]['INSC CURS'] === '1');
});
projCheck('explicit net discount preserved without changing fiscal rows', function (): void {
    $f = new ProjectionFixture(); $f->lines[0]['TOTAL'] = '70.00'; $f->lines[] = ['ID' => '11', 'ORDRE' => 2, 'SOURCE_TYPE' => 'INSCRIPCIO', 'SOURCE_ID' => '10', 'TOTAL' => '-10.00']; $before = $f->lines; projRun($f); projAssert($f->lines === $before && $f->rows[10]['PAGAMENT'] === '60.00');
});
projCheck('confirmed refund may lower WEB from proven net funds', function (): void {
    $f = new ProjectionFixture(); projRun($f); $f->payments[] = ['UUID_PAYMENT' => PROJ_REFUND, 'IMPORT_ASSIGNAT' => '10.00', 'ESTAT' => 'CONFIRMED', 'TIPUS_MOVIMENT' => 'REFUND', 'DATA_MOVIMENT' => '2026-10-17'];
    $f->funds[] = ['ID' => '30', 'UUID_PAYMENT' => PROJ_REFUND, 'ID_FACTURA_LINIA' => '20', 'ID_INSC_ORIGEN' => '20', 'ID_INSC_DESTI' => null, 'MOVEMENT_TYPE' => 'REFUND_EXIT', 'IMPORT' => '10.00', 'CURRENCY' => 'EUR'];
    projRun($f); projAssert($f->rows[20]['PAGAMENT'] === '10.00');
});
foreach (['nontransactional', 'missing enrollment', 'special enrollment', 'withdrawn', 'wrong contract', 'other invoice', 'unscoped receipt', 'missing ledger', 'pending payment', 'unknown fund', 'discount fund', 'wrong currency', 'foreign invoice source', 'wrong total', 'rectified', 'overfund', 'subcent', 'wrong ledger payment', 'duplicate fund', 'historic installment charge', 'historic shared charge', 'historic partial receipt', 'missing historic charge type', 'missing historic total', 'missing historic allocation count'] as $case) projCheck($case . ' blocks all WEB writes', function () use ($case): void {
    $f = new ProjectionFixture();
    match ($case) {
        'nontransactional' => $f->engine = 'MyISAM',
        'missing enrollment' => $f->rows = [],
        'special enrollment' => $f->rows[20]['TIPUS_INSC'] = 'G',
        'withdrawn' => $f->rows[20]['INSC CURS'] = 'B',
        'wrong contract' => $f->rows[20]['A_PAGAR'] = '49.00',
        'other invoice' => $f->otherInvoice = true,
        'unscoped receipt' => $f->unscoped = true,
        'missing ledger' => $f->funds = [],
        'pending payment' => $f->payments = [],
        'unknown fund' => $f->funds[0]['MOVEMENT_TYPE'] = 'CREDIT_RELEASE',
        'discount fund' => $f->funds[0]['ID_FACTURA_LINIA'] = '11',
        'wrong currency' => $f->funds[0]['CURRENCY'] = 'USD',
        'foreign invoice source' => $f->relations = [['SOURCE_TYPE' => 'PACK']],
        'wrong total' => $f->invoiceTotal = '109.00',
        'rectified' => $f->invoiceState = 'RECTIFIED',
        'overfund' => $f->funds[0]['IMPORT'] = '61.00',
        'subcent' => $f->funds[0]['IMPORT'] = '60.001',
        'wrong ledger payment' => $f->funds[0]['UUID_PAYMENT'] = PROJ_REFUND,
        'duplicate fund' => $f->funds[] = $f->funds[0],
        'historic installment charge' => $f->payments[0]['TIPUS_ASSIGNACIO'] = 'INSTALLMENT_PAYMENT',
        'historic shared charge' => $f->payments[0]['PAYMENT_ALLOCATION_COUNT'] = '2',
        'historic partial receipt' => $f->payments[0]['PAYMENT_TOTAL'] = '80.01',
        'missing historic charge type' => $f->payments[0]['TIPUS_ASSIGNACIO'] = null,
        'missing historic total' => $f->payments[0]['PAYMENT_TOTAL'] = null,
        'missing historic allocation count' => $f->payments[0]['PAYMENT_ALLOCATION_COUNT'] = null,
    };
    projReject(fn () => projRun($f)); projAssert($f->updates === 0);
});
projCheck('second lock timeout releases acquired lock without WEB write', function (): void { $f = new ProjectionFixture(); $f->lockFailure = 2; projReject(fn () => projRun($f)); projAssert($f->updates === 0 && count(array_filter($f->trace, fn ($v) => str_starts_with($v, 'unlock:'))) === 1); });
projCheck('WEB failure rolls back and original receipt remains recoverable', function (): void { $f = new ProjectionFixture(); $original = $f->payments; $f->failUpdate = true; projReject(fn () => projRun($f)); projAssert($f->rows[10]['PAGAMENT'] === '0.00' && $original === $f->payments); $f->failUpdate = false; projRun($f); projAssert($f->rows[20]['PAGAMENT'] === '20.00'); });
projCheck('failed WEB commit rolls back every enrollment', function (): void { $f = new ProjectionFixture(); $f->failCommit = true; projReject(fn () => projRun($f)); projAssert($f->rows[10]['PAGAMENT'] === '0.00' && $f->rows[20]['PAGAMENT'] === '0.00'); });
projCheck('WEB DATE PAG write skipped while amount succeeded rolls back', function (): void {
    $f = new ProjectionFixture(); $f->ignoreDateUpdate = true;
    projReject(fn() => projRun($f));
    projAssert($f->rows[10]['PAGAMENT'] === '0.00'
        && $f->rows[10]['DATA PAG'] === null
        && in_array('web_rollback', $f->trace, true));
});
projCheck('WEB DATE PAG silently altered while amount succeeded rolls back', function (): void {
    $f = new ProjectionFixture(); $f->alterDateUpdate = true;
    projReject(fn() => projRun($f));
    projAssert($f->rows[10]['PAGAMENT'] === '0.00'
        && $f->rows[10]['DATA PAG'] === null && $f->updates > 0);
});
projCheck('WEB existing payment date remains preserved on replay', function (): void {
    $f = new ProjectionFixture(); $f->rows[10]['DATA PAG'] = '2026-10-15';
    $r = projRun($f);
    projAssert($r['ok'] === true && $f->rows[10]['DATA PAG'] === '2026-10-15');
});
projCheck('successful UPDATE without material postcondition rolls back', function (): void { $f = new ProjectionFixture(); $f->ignoreUpdate = true; projReject(fn () => projRun($f)); projAssert($f->rows[10]['PAGAMENT'] === '0.00' && in_array('web_rollback', $f->trace, true)); });
projCheck('lost commit response is recovered by reread without another CHARGE', function (): void { $f = new ProjectionFixture(); $original = $f->payments; $f->ambiguousCommit = true; projReject(fn () => projRun($f)); $f->ambiguousCommit = false; projRun($f); projAssert($f->rows[20]['PAGAMENT'] === '20.00' && $f->payments === $original); });
projCheck('lock-release error does not declare verified success', function (): void { $f = new ProjectionFixture(); $f->unlockFailure = 1; projReject(fn () => projRun($f)); projAssert(count(array_filter($f->trace, fn ($v) => str_starts_with($v, 'unlock:'))) === 2); });
projCheck('preexisting transaction rejected before any read/write', function (): void { $f = new ProjectionFixture(); $sif = new ProjectionPdo($f, 'sif'); $sif->active = true; projReject(fn () => (new OrdinaryEnrollmentPaymentProjection())->sync($sif, new ProjectionPdo($f, 'web'), PROJ_INVOICE)); projAssert($f->trace === []); });
// These cases intentionally exercise the opt-in ordinary handoff, not the
// established IDPAG-only path used while the ordinary-core flag is OFF.
function projWithManualHandoff(bool $projectionEnabled, callable $test): void {
    $saved = [];
    foreach (['SIF_ENV', 'SIF_UC002_ORDINARY_CORE_ENABLED', 'SIF_UC002_WEB_PAYMENT_PROJECTION_ENABLED'] as $name) $saved[$name] = getenv($name);
    putenv('SIF_ENV=test'); putenv('SIF_UC002_ORDINARY_CORE_ENABLED=1');
    putenv('SIF_UC002_WEB_PAYMENT_PROJECTION_ENABLED=' . ($projectionEnabled ? '1' : '0'));
    try { $test(); }
    finally { foreach ($saved as $name => $value) putenv($value === false ? $name : $name . '=' . $value); }
}
projCheck('CURS callback routes manual receipt to full invoice ledger instead of IDPAG sum', function (): void {
    projWithManualHandoff(true, function (): void {
        $f = new ProjectionFixture(); $r = (new CourseLegacyPaymentSyncService())->sync(new ProjectionPdo($f, 'sif'), new ProjectionPdo($f, 'web'), 110, 10, PROJ_INVOICE, 'A2026/1');
        projAssert($r['projected_payment'] === '60.00' && $f->rows[20]['PAGAMENT'] === '20.00');
    });
});
projCheck('disabled CURS handoff refuses an IDPAG-only overwrite', function (): void {
    projWithManualHandoff(false, function (): void {
        $f = new ProjectionFixture();
        projReject(fn () => (new CourseLegacyPaymentSyncService())->sync(new ProjectionPdo($f, 'sif'), new ProjectionPdo($f, 'web'), 110, 10, PROJ_INVOICE, 'A2026/1'));
        projAssert($f->updates === 0);
    });
});
projCheck('CURS handoff cannot project another callback invoice family', function (): void {
    projWithManualHandoff(true, function (): void {
        $f = new ProjectionFixture();
        projReject(fn () => (new CourseLegacyPaymentSyncService())->sync(new ProjectionPdo($f, 'sif'), new ProjectionPdo($f, 'web'), 110, 10, PROJ_REFUND, 'A2026/2'));
        projAssert($f->updates === 0);
    });
});
projCheck('CURS handoff revalidates WEB IDPAG before publishing', function (): void {
    $f = new ProjectionFixture(); projReject(fn () => (new OrdinaryEnrollmentPaymentProjection())->sync(new ProjectionPdo($f, 'sif'), new ProjectionPdo($f, 'web'), PROJ_INVOICE, [10 => 999])); projAssert($f->updates === 0);
});
projCheck('disabled runtime never creates a connection and preserves confirmed receipt', function (): void {
    putenv('SIF_UC002_WEB_PAYMENT_PROJECTION_ENABLED'); $f = new ProjectionFixture();
    $runtime = new Uc002WebPaymentProjectionRuntime(fn () => throw new RuntimeException('Must not connect'));
    $r = $runtime->afterCommit(new ProjectionPdo($f, 'sif'), [], ['source_channel' => 'INTRANET', 'movement_type' => 'CHARGE', 'method' => 'TRANSFERENCIA', 'reference' => 'TRANSF-001', 'bank' => 'Bank A', 'idempotency_key' => 'UC002|COMMAND:original', 'amount' => '80.00', 'allocations' => [['allocation_type' => 'INVOICE_PAYMENT', 'amount' => '80.00', 'uuid_factura' => PROJ_INVOICE]]], ['ok' => true, 'uuid_payment' => PROJ_PAYMENT, 'idempotency_reused' => false]);
    projAssert($r['status'] === 'PENDING' && $r['retry_payment'] === false && $f->trace === []);
});
projCheck('enabled runtime fails safely on missing writer configuration', function (): void {
    putenv('SIF_UC002_WEB_PAYMENT_PROJECTION_ENABLED=1'); $f = new ProjectionFixture();
    $r = (new Uc002WebPaymentProjectionRuntime())->afterCommit(new ProjectionPdo($f, 'sif'), ['env' => 'development'], ['source_channel' => 'INTRANET', 'movement_type' => 'CHARGE', 'method' => 'TRANSFERENCIA', 'reference' => 'TRANSF-001', 'bank' => 'Bank A', 'idempotency_key' => 'UC002|COMMAND:original', 'amount' => '80.00', 'allocations' => [['allocation_type' => 'INVOICE_PAYMENT', 'amount' => '80.00', 'uuid_factura' => PROJ_INVOICE]]], ['ok' => true, 'uuid_payment' => PROJ_PAYMENT, 'idempotency_reused' => false]);
    projAssert($r['status'] === 'PENDING' && $r['retry_payment'] === false && !str_contains(json_encode($r), 'password'));
    putenv('SIF_UC002_WEB_PAYMENT_PROJECTION_ENABLED');
});
projCheck('enabled runtime commits only WEB summary through dedicated writer', function (): void {
    putenv('SIF_UC002_WEB_PAYMENT_PROJECTION_ENABLED=1');
    putenv('SIF_UC002_WEB_WRITER_DSN=mysql:host=127.0.0.1;dbname=sif_test_uc002_projection_web;charset=utf8mb4');
    putenv('SIF_UC002_WEB_WRITER_USER=synthetic_writer'); putenv('SIF_UC002_WEB_WRITER_PASSWORD=synthetic_test_password');
    $f = new ProjectionFixture();
    $runtime = new Uc002WebPaymentProjectionRuntime(fn ($config) => new ProjectionPdo($f, 'web'));
    $r = $runtime->afterCommit(new ProjectionPdo($f, 'sif'), ['env' => 'test', 'legacy_db' => ['user' => 'synthetic_reader']],
        ['source_channel' => 'INTRANET', 'movement_type' => 'CHARGE', 'method' => 'TRANSFERENCIA', 'reference' => 'TRANSF-001', 'bank' => 'Bank A', 'idempotency_key' => 'UC002|COMMAND:original', 'amount' => '80.00', 'allocations' => [['allocation_type' => 'INVOICE_PAYMENT', 'amount' => '80.00', 'uuid_factura' => PROJ_INVOICE]]], ['ok' => true, 'uuid_payment' => PROJ_PAYMENT, 'idempotency_reused' => false]);
    projAssert($r['status'] === 'PROJECTED' && $r['retry_payment'] === false && $f->rows[20]['PAGAMENT'] === '20.00');
    $f->failUpdate = true;
    $r = $runtime->afterCommit(new ProjectionPdo($f, 'sif'), ['env' => 'test', 'legacy_db' => ['user' => 'synthetic_reader']],
        ['source_channel' => 'INTRANET', 'movement_type' => 'CHARGE', 'method' => 'TRANSFERENCIA', 'reference' => 'TRANSF-001', 'bank' => 'Bank A', 'idempotency_key' => 'UC002|COMMAND:original', 'amount' => '80.00', 'allocations' => [['allocation_type' => 'INVOICE_PAYMENT', 'amount' => '80.00', 'uuid_factura' => PROJ_INVOICE]]], ['ok' => true, 'uuid_payment' => PROJ_PAYMENT, 'idempotency_reused' => false]);
    projAssert($r['status'] === 'PENDING' && $r['retry_payment'] === false);
    foreach (['SIF_UC002_WEB_PAYMENT_PROJECTION_ENABLED','SIF_UC002_WEB_WRITER_DSN','SIF_UC002_WEB_WRITER_USER','SIF_UC002_WEB_WRITER_PASSWORD'] as $var) putenv($var);
});
projCheck('eligible postcommit with contradictory typed ACK is PENDING before SIF read/WEB writer', function (): void {
    putenv('SIF_UC002_WEB_PAYMENT_PROJECTION_ENABLED=1');
    try {
        $payload = ['source_channel' => 'INTRANET', 'movement_type' => 'CHARGE', 'method' => 'TRANSFERENCIA', 'reference' => 'TRANSF-001', 'bank' => 'Bank A', 'idempotency_key' => 'UC002|COMMAND:original',
            'amount' => '80.00', 'allocations' => [['allocation_type' => 'INVOICE_PAYMENT',
                'amount' => '80.00', 'uuid_factura' => PROJ_INVOICE]]];
        $base = ['ok' => true, 'uuid_payment' => PROJ_PAYMENT, 'idempotency_reused' => false];
        foreach ([
            'explicit unconfirmed' => ['command_confirmed' => false],
            'explicit recovery required' => ['recovery_required' => true],
            'contradictory fresh mutation' => ['mutation_performed' => false],
            'contradictory replay mutation' => ['idempotency_reused' => true, 'mutation_performed' => true],
            'transport accepted only' => ['_http_status' => 202],
            'no body' => ['_http_status' => 204],
            'HTTP error' => ['_http_status' => 502],
            'untrusted HTTP string' => ['_http_status' => '200'],
            'retry-payment hint' => ['retry_payment' => true],
            'unconfirmed eligible callback' => ['ok' => false],
            'missing receipt UUID' => ['uuid_payment' => null],
        ] as $name => $flags) {
            $f = new ProjectionFixture();
            $writerCalled = false;
            $runtime = new Uc002WebPaymentProjectionRuntime(
                static function () use (&$writerCalled): never {
                    $writerCalled = true;
                    throw new RuntimeException('WEB writer must stay closed');
                }
            );
            $result = $runtime->afterCommit(
                new ProjectionPdo($f, 'sif'),
                ['env' => 'test', 'legacy_db' => ['user' => 'synthetic_reader']],
                $payload, array_replace($base, $flags)
            );
            projAssert($result['status'] === 'PENDING'
                && $result['retry_payment'] === false
                && ($result['code'] ?? null) === 'WEB_PROJECTION_PENDING_OR_REVIEW'
                && !$writerCalled && $f->updates === 0
                && !in_array('ack_read:' . PROJ_PAYMENT, $f->trace, true));
        }
    } finally {
        putenv('SIF_UC002_WEB_PAYMENT_PROJECTION_ENABLED');
    }
});
projCheck('receipt UUID and invoice/idempotency/amount are checked before any WEB write', function (): void {
    putenv('SIF_UC002_WEB_PAYMENT_PROJECTION_ENABLED=1');
    putenv('SIF_UC002_WEB_WRITER_DSN=mysql:host=127.0.0.1;dbname=sif_test_uc002_projection_web;charset=utf8mb4');
    putenv('SIF_UC002_WEB_WRITER_USER=synthetic_writer');
    putenv('SIF_UC002_WEB_WRITER_PASSWORD=synthetic_test_password');
    $payload = ['source_channel' => 'INTRANET', 'movement_type' => 'CHARGE', 'method' => 'TRANSFERENCIA', 'reference' => 'TRANSF-001', 'bank' => 'Bank A', 'idempotency_key' => 'UC002|COMMAND:original',
        'amount' => '80.00', 'allocations' => [['allocation_type' => 'INVOICE_PAYMENT',
            'amount' => '80.00', 'uuid_factura' => PROJ_INVOICE]]];
    foreach ([
        'missing receipt' => [],
        'two invoice allocations' => 'duplicate',
        'foreign invoice' => ['UUID_FACTURA' => PROJ_REFUND],
        'foreign idempotency' => ['IDEMPOTENCY_KEY' => 'OTHER-COMMAND'],
        'unconfirmed receipt' => ['ESTAT' => 'PENDING'],
        'wrong movement type' => ['TIPUS_MOVIMENT' => 'REFUND'],
        'foreign channel' => ['SOURCE_CHANNEL' => 'WEB'],
        'wrong persisted method' => ['METODE' => 'MANUAL'],
        'missing persisted method' => ['METODE' => null],
        'wrong persisted reference' => ['REFERENCIA_BANCARIA' => 'OTHER-TRANSFER'],
        'missing persisted reference' => ['REFERENCIA_BANCARIA' => null],
        'wrong persisted bank' => ['BANK_NAME' => 'Bank B'],
        'wrong payment amount' => ['IMPORT' => '79.99'],
        'wrong invoice allocation' => ['IMPORT_ASSIGNAT' => '79.99'],
        'installment allocation masquerading as ordinary' => ['TIPUS_ASSIGNACIO' => 'INSTALLMENT_PAYMENT'],
        'missing fiscal allocation type' => ['TIPUS_ASSIGNACIO' => null],
    ] as $case => $override) {
        $f = new ProjectionFixture();
        $f->ackRows = $override === [] ? [] :
            ($override === 'duplicate' ? [$f->ackRows[0], $f->ackRows[0]] :
                [array_replace($f->ackRows[0], $override)]);
        $writerCalled = false;
        $runtime = new Uc002WebPaymentProjectionRuntime(
            static function () use (&$writerCalled, $f): ProjectionPdo {
                $writerCalled = true;
                return new ProjectionPdo($f, 'web');
            }
        );
        $result = $runtime->afterCommit(new ProjectionPdo($f, 'sif'),
            ['env' => 'test', 'legacy_db' => ['user' => 'synthetic_reader']],
            $payload, ['ok' => true, 'uuid_payment' => PROJ_PAYMENT, 'idempotency_reused' => false]);
        projAssert($result['status'] === 'PENDING' && $result['retry_payment'] === false
            && ($result['code'] ?? null) === 'WEB_PROJECTION_PENDING_OR_REVIEW'
            && !$writerCalled && $f->updates === 0
            && in_array('ack_read:' . PROJ_PAYMENT, $f->trace, true));
        projCheck('foreign or missing durable receipt is pending: ' . $case, static fn () => null);
    }
    foreach ([
        'bad incoming UUID' => ['uuid_payment' => 'invalid'],
        'wrong invoice in request' => ['invoice' => PROJ_REFUND],
        'wrong key in request' => ['key' => 'UC002|COMMAND:other'],
        'wrong requested allocation' => ['allocation' => '79.99'],
        'not a charge' => ['movement_type' => 'COMPENSATION'],
        'wrong request method' => ['method' => 'REDSYS'],
        'missing request reference' => ['reference' => ''],
        'wrong request reference' => ['reference' => 'OTHER-TRANSFER'],
        'missing bank' => ['bank' => ''],
        'contradictory fiscal invoice ACK' => ['receipt_invoice' => PROJ_REFUND],
        'missing replay verdict' => ['missing_replay' => true],
    ] as $case => $input) {
        $f = new ProjectionFixture();
        $p = $payload;
        $receipt = ['ok' => true, 'uuid_payment' => $input['uuid_payment'] ?? PROJ_PAYMENT, 'idempotency_reused' => false];
        if (isset($input['receipt_invoice'])) $receipt['uuid_factura'] = $input['receipt_invoice'];
        if (isset($input['missing_replay'])) unset($receipt['idempotency_reused']);
        if (isset($input['invoice'])) $p['allocations'][0]['uuid_factura'] = $input['invoice'];
        if (isset($input['key'])) $p['idempotency_key'] = $input['key'];
        if (isset($input['allocation'])) $p['allocations'][0]['amount'] = $input['allocation'];
        foreach (['movement_type','method','reference','bank'] as $field) {
            if (array_key_exists($field, $input)) $p[$field] = $input[$field];
        }
        $writerCalled = false;
        $runtime = new Uc002WebPaymentProjectionRuntime(
            static function () use (&$writerCalled, $f): ProjectionPdo {
                $writerCalled = true;
                return new ProjectionPdo($f, 'web');
            }
        );
        $result = $runtime->afterCommit(new ProjectionPdo($f, 'sif'),
            ['env' => 'test', 'legacy_db' => ['user' => 'synthetic_reader']], $p, $receipt);
        projAssert($result['status'] !== 'PROJECTED' && $result['retry_payment'] === false
            && !$writerCalled && $f->updates === 0);
        projCheck('incoming ACK identity mismatch blocks projection: ' . $case, static fn () => null);
    }
    foreach (['SIF_UC002_WEB_PAYMENT_PROJECTION_ENABLED', 'SIF_UC002_WEB_WRITER_DSN',
        'SIF_UC002_WEB_WRITER_USER', 'SIF_UC002_WEB_WRITER_PASSWORD'] as $var) putenv($var);
});
projCheck('writer config rejects production, reader reuse and nonisolated test target', function (): void {
    projReject(fn () => Uc002WebPaymentProjectionRuntime::writerConfig(['env' => 'production']));
    putenv('SIF_UC002_WEB_WRITER_DSN=mysql:host=127.0.0.1;dbname=web_dev');
    putenv('SIF_UC002_WEB_WRITER_USER=synthetic_writer'); putenv('SIF_UC002_WEB_WRITER_PASSWORD=synthetic_test_password');
    try { Uc002WebPaymentProjectionRuntime::writerConfig(['env' => 'test']); throw new LogicException('Expected fixture rejection'); }
    catch (RuntimeException $error) { projAssert($error->getMessage() === 'SIF_TEST_DATABASE_TARGET_NOT_ISOLATED'); }
    projReject(fn () => Uc002WebPaymentProjectionRuntime::writerConfig(['env' => 'test','legacy_db' => ['user' => 'synthetic_writer']]));
    foreach (['SIF_UC002_WEB_WRITER_DSN','SIF_UC002_WEB_WRITER_USER','SIF_UC002_WEB_WRITER_PASSWORD'] as $var) putenv($var);
});
projCheck('nonordinary or malformed allocation does not invoke WEB consumer', function (): void {
    $f = new ProjectionFixture(); $runtime = new Uc002WebPaymentProjectionRuntime(fn () => throw new RuntimeException('Unexpected connection'));
    foreach ([null, 'not-an-array', [], [['allocation_type' => 'INSTALLMENT_PAYMENT']]] as $allocations) {
        $r = $runtime->afterCommit(new ProjectionPdo($f, 'sif'), [], ['source_channel' => 'INTRANET', 'allocations' => $allocations], ['ok' => true, 'uuid_payment' => PROJ_PAYMENT, 'idempotency_reused' => false]);
        projAssert($r['status'] === 'NOT_APPLICABLE');
    }
});
echo "UC002 WEB projection: $passes passed, 0 failed\n";
