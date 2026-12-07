<?php
declare(strict_types=1);
/**
 * UC-107 metadata read-error regression. PHP -n, fake mysqli, NO real MySQL,
 * Moodle, HTTP, SMTP, payments or UC107-FIN environment tests.
 *
 * Run: php -n web/tests/uc107_recovery_engine_fetch_failclosed_offline_test.php
 */
if (extension_loaded('mysqli')) {
    throw new RuntimeException('UC107_SYNTHETIC_MYSQLI_REQUIRED: run with php -n');
}
require_once __DIR__ . '/fixtures/uc107_confirmation_recovery_mysqli_model.php';
require_once __DIR__ . '/../app/inc/Uc107ConfirmationRecovery.php';

final class Uc107MetadataProbeDb extends mysqli
{
    /** @var array<string,?string> */
    public array $engines = [
        'inscripcions' => 'InnoDB',
        'uc107_confirmation_reissue_audit' => 'InnoDB',
        'uc106_campus_enrollment_binding' => 'InnoDB',
    ];
    public bool $failAfterAll = false;
    public ?int $failAtRow = null;
    public int $metadataStatementsClosed = 0;

    public function prepare(string $sql): mysqli_stmt|false
    {
        if (str_contains($sql, 'information_schema.TABLES')) {
            return new Uc107MetadataProbeStmt($this, $sql);
        }
        return parent::prepare($sql);
    }
}

final class Uc107MetadataProbeStmt extends mysqli_stmt
{
    /** @var list<array{string,?string}> */
    private array $metadataRows = [];
    /** @var array<int,mixed> */
    private array $bound = [];
    private int $cursor = 0;

    public function __construct(private Uc107MetadataProbeDb $model, private string $query)
    {
        parent::__construct($model, $query);
    }

    public function execute(): bool
    {
        $names = ['inscripcions', 'uc107_confirmation_reissue_audit'];
        if (str_contains($this->query, 'uc106_campus_enrollment_binding')) {
            $names[] = 'uc106_campus_enrollment_binding';
        }
        foreach ($names as $name) {
            if (array_key_exists($name, $this->model->engines)) {
                $this->metadataRows[] = [$name, $this->model->engines[$name]];
            }
        }
        return true;
    }

    public function store_result(): bool { return true; }

    public function bind_result(mixed &...$refs): bool
    {
        $this->bound = &$refs;
        return true;
    }

    public function fetch(): ?bool
    {
        if ($this->model->failAtRow !== null && $this->cursor === $this->model->failAtRow) {
            return false;
        }
        if ($this->cursor >= count($this->metadataRows)) {
            return $this->model->failAfterAll ? false : null;
        }
        foreach ($this->metadataRows[$this->cursor++] as $key => $value) {
            $this->bound[$key] = $value;
        }
        return true;
    }

    public function close(): void { ++$this->model->metadataStatementsClosed; }
}

$checks = 0;
$pass = static function (bool $condition, string $what) use (&$checks): void {
    if (!$condition) throw new LogicException('UC107_METADATA_FETCH_FAIL: ' . $what);
    ++$checks;
};
$refuse = static function (callable $action, string $what) use ($pass): void {
    try {
        $action();
    } catch (RuntimeException $error) {
        $pass(
            $error->getMessage() === 'UC107_RECOVERY_AUDIT_UNAVAILABLE'
                && $error->getCode() === 503,
            $what . ' must deny with generic 503'
        );
        return;
    }
    throw new LogicException('UC107_METADATA_FETCH_FAIL: unexpected success ' . $what);
};

$method = new ReflectionMethod(Uc107ConfirmationRecovery::class, 'assertInnoDb');
$call = static fn (Uc107MetadataProbeDb $db, bool $portal) =>
    $method->invoke(null, $db, $portal);

$secretary = new Uc107MetadataProbeDb();
$call($secretary, false);
$pass($secretary->metadataStatementsClosed === 1, 'secretary normal EOF accepted and closed');
$portal = new Uc107MetadataProbeDb();
$call($portal, true);
$pass($portal->metadataStatementsClosed === 1, 'portal normal EOF accepted with all 3 InnoDB tables');

$uncertain = new Uc107MetadataProbeDb();
$uncertain->failAfterAll = true;
$refuse(static fn () => $call($uncertain, false), 'secretary read error AFTER all rows');
$pass($uncertain->metadataStatementsClosed === 1, 'secretary metadata failure closes statement');

$uncertainPortal = new Uc107MetadataProbeDb();
$uncertainPortal->failAfterAll = true;
$refuse(static fn () => $call($uncertainPortal, true), 'portal read error AFTER all rows');
$pass($uncertainPortal->metadataStatementsClosed === 1, 'portal metadata failure closes statement');

$middle = new Uc107MetadataProbeDb();
$middle->failAtRow = 1;
$refuse(static fn () => $call($middle, false), 'incomplete metadata read');
$pass($middle->metadataStatementsClosed === 1, 'mid-stream metadata failure closes statement');

$myisam = new Uc107MetadataProbeDb();
$myisam->engines['uc106_campus_enrollment_binding'] = 'MyISAM';
$refuse(static fn () => $call($myisam, true), 'MyISAM Moodle binding');
$pass($myisam->metadataStatementsClosed === 1, 'wrong engine closes statement');

$missing = new Uc107MetadataProbeDb();
unset($missing->engines['uc107_confirmation_reissue_audit']);
$refuse(static fn () => $call($missing, false), 'missing audit table');

$secretaryNoBinding = new Uc107MetadataProbeDb();
unset($secretaryNoBinding->engines['uc106_campus_enrollment_binding']);
$call($secretaryNoBinding, false);
$pass($secretaryNoBinding->metadataStatementsClosed === 1,
    'secretary remains independent of Moodle binding metadata');
$refuse(static fn () => $call($secretaryNoBinding, true),
    'portal missing Moodle binding');

// End-to-end preflight boundary for secretary: no issuance or transaction may
// start when the metadata result is uncertain even though all rows were seen.
putenv('SIF_ENV=development');
putenv('UC107_CONFIRMATION_RECOVERY_ENABLED=1');
putenv('UC107_CONFIRMATION_RECOVERY_STAFF_ROLES=SECRETARIA');
$blocked = new Uc107MetadataProbeDb();
$blocked->failAfterAll = true;
$blocked->enrollments[] = [
    'id' => '101', 'idpag' => '901', 'owner' => '0', 'state' => '0', 'type' => 'I'
];
$refuse(
    static fn () => Uc107ConfirmationRecovery::forSecretary(
        $blocked, '101', 'staff.operator', ['SECRETARIA'], 'CASE-123',
        true, str_repeat('a', 64)
    ),
    'blocked before issuing a bearer'
);
$pass($blocked->transactionStarts === 0, 'no DB transaction started under uncertain metadata');
$pass($blocked->audits === [], 'no audit or bearer persisted under uncertain metadata');

$blockedPortal = new Uc107MetadataProbeDb();
$blockedPortal->failAfterAll = true;
$refuse(
    static fn () => Uc107ConfirmationRecovery::forStudent(
        $blockedPortal,
        ['origin' => 'https://campus.example.test', 'user_id' => '501',
            'username' => 'student.one'],
        '101', str_repeat('b', 64)
    ),
    'Moodle portal blocked before issuing a bearer'
);
$pass($blockedPortal->transactionStarts === 0, 'portal never begins a transaction after metadata failure');
$pass($blockedPortal->audits === [], 'portal never writes an audit on metadata failure');

$nullEngine = new Uc107MetadataProbeDb();
$nullEngine->engines['inscripcions'] = null;
$refuse(static fn () => $call($nullEngine, false), 'null table engine rejected');
$pass($nullEngine->metadataStatementsClosed === 1, 'unknown engine closes statement');

echo "UC107 metadata fetch fail-closed: {$checks} PASS, 0 FAIL (PHP fake mysqli)\n";
