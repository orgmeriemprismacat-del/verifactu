<?php

declare(strict_types=1);

/**
 * UC-058: use the real course notification producer against synthetic PDO.
 * Never connects MySQL, Redsys, SMTP, AEAT or creates a fiscal document.
 */
if (PHP_SAPI !== 'cli' || count($argv) !== 1) {
    exit(2);
}
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\CoursePaymentPostcommitNoticeRecovery;

final class RecoveryProbePdo extends PDO
{
    public array $tables = [];
    public array $outbox = [];
    public array $queries = [];
    public int $writes = 0;
    public int $commits = 0;
    public int $rollbacks = 0;
    private bool $inTx = false;

    public function __construct(array $tables) { $this->tables = $tables; }

    public function inTransaction(): bool { return $this->inTx; }
    public function beginTransaction(): bool { $this->inTx = true; return true; }
    public function commit(): bool { ++$this->commits; $this->inTx = false; return true; }
    public function rollBack(): bool { ++$this->rollbacks; $this->inTx = false; return true; }
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        $this->queries[] = $query;
        if (str_contains($query, 'UPDATE ') || str_contains($query, 'DELETE ')
            || str_contains($query, 'INSERT INTO ') && !str_contains($query, 'notification_outbox')) {
            throw new LogicException('Recovery reached unexpected financial/queue writer');
        }
        $table = '';
        foreach ([
            'redsys_payment_intent i' => 'bank',
            'errors_verifactu' => 'incident',
            'payment_transaction WHERE DS_ORDER' => 'charge',
            'payment_transaction WHERE IDPAG' => 'all_charges',
            'course_payment_fiscal_link' => 'fiscal',
            'factura WHERE' => 'invoice',
            'payment_allocation' => 'allocation',
            'fact_rels' => 'origin',
            'inscripcions' => 'web',
            'notification_outbox' => 'outbox',
        ] as $needle => $name) {
            if (str_contains($query, $needle)) { $table = $name; break; }
        }
        if ($table === '') {
            throw new LogicException('Unrecognized recovery query');
        }
        return new RecoveryProbeStatement($this, $table,
            str_contains($query, 'INSERT INTO notification_outbox'));
    }
}

final class RecoveryProbeStatement extends PDOStatement
{
    public function __construct(
        private RecoveryProbePdo $db,
        private string $table,
        private bool $insert
    ) {}

    public function execute(?array $params = null): bool
    {
        if ($this->insert) {
            ++$this->db->writes;
            $this->db->outbox = [
                'UUID_NOTIFICATION' => $params[0],
                'IDEMPOTENCY_KEY' => $params[1],
                'TEMPLATE_CODE' => $params[2],
                'TEMPLATE_VERSION' => $params[3],
                'RECIPIENT_TYPE' => $params[4],
                'RECIPIENT_HASH' => $params[5],
                'PAYLOAD_JSON' => $params[6],
                'UUID_FACTURA' => $params[7],
                'UUID_PAYMENT' => $params[8],
                'STATUS' => 'PENDING',
                'CORRELATION_ID' => $params[9],
            ];
        }
        return true;
    }

    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array
    {
        if ($this->table === 'outbox') {
            return $this->db->outbox === [] ? [] : [$this->db->outbox];
        }
        return $this->db->tables[$this->table] ?? [];
    }
    public function errorCode(): ?string { return '00000'; }
    public function rowCount(): int { return $this->insert ? 1 : 0; }
}

$passed = 0;
$failed = 0;
$check = static function (bool $ok, string $label) use (&$passed, &$failed): void {
    echo ($ok ? 'PASS ' : 'FAIL '), $label, PHP_EOL;
    if ($ok) ++$passed; else ++$failed;
};
$blocked = static function (callable $fn): bool {
    try { $fn(); } catch (SifException $e) { return true; }
    return false;
};

$uuidPayment = '11111111-1111-4111-8111-111111111111';
$uuidInvoice = '22222222-2222-4222-8222-222222222222';
$order = '375760856418';
$snapshot = [
    'inscription' => [
        'ID' => 125314, 'IDPAG' => 2000021, 'A_PAGAR' => '80.00',
        'CURS' => 'TEST', 'CORREU' => 'academic@example.test',
    ],
    'course' => ['NOM_CURS' => 'Curs de proves'],
    'payment' => [
        'idpag' => 2000021, 'amount' => '80.00', 'contract_total' => '80.00',
        'paid_before' => '0.00', 'sif_confirmed_before' => '0.00',
        'opening_legacy_paid' => '0.00',
    ],
    'confirmed_billing' => [
        'email' => 'billing@example.test', 'name' => 'Pagador de proves'
    ],
];
$data = [
    'bank' => [[
        'IDPAG' => 2000021, 'SOURCE_ID' => '125314',
        'SOURCE_TYPE' => 'CURS', 'CURRENCY' => 'EUR',
        'EXPECTED_AMOUNT' => '80.00',
        'SNAPSHOT_JSON' => json_encode($snapshot, JSON_THROW_ON_ERROR),
        'UUID_JOB' => '33333333-3333-4333-8333-333333333333',
        'QUEUE_STATUS' => 'INCIDENT', 'ATTEMPTS' => 1,
        'LAST_ERROR' => 'Invalid course notification recipient',
        'NOTICE_STATUS' => 'VALIDATED', 'SIGNATURE_VALID' => 1,
        'RESPONSE_CODE' => '0000', 'CURRENCY_CODE' => '978',
        'NOTICE_IDPAG' => 2000021, 'NOTICE_AMOUNT' => '80.00',
    ]],
    'incident' => [['ID' => 45]],
    'charge' => [[
        'UUID_PAYMENT' => $uuidPayment, 'IDPAG' => 2000021,
        'TIPUS_MOVIMENT' => 'CHARGE', 'METODE' => 'REDSYS',
        'ESTAT' => 'CONFIRMED', 'IMPORT' => '80.00',
    ]],
    'all_charges' => [['UUID_PAYMENT' => $uuidPayment]],
    'fiscal' => [[
        'ID_INSC' => 125314, 'IDPAG' => 2000021,
        'UUID_FACTURA' => $uuidInvoice, 'UUID_PAYMENT' => $uuidPayment,
        'IMPORT' => '80.00',
    ]],
    'invoice' => [[
        'UUID_FACTURA' => $uuidInvoice, 'NUM_VISIBLE' => 'A2026/002923',
        'ESTAT_FACTURA' => 'ISSUED', 'TOTAL' => '80.00',
    ]],
    'allocation' => [[
        'UUID_FACTURA' => $uuidInvoice, 'IMPORT_ASSIGNAT' => '80.00',
        'TIPUS_ASSIGNACIO' => 'PAYMENT',
    ]],
    'origin' => [['UUID_FACTURA' => $uuidInvoice]],
];
$webData = ['web' => [['IDPAG' => 2000021,
    'A_PAGAR' => '80.00', 'PAGAMENT' => '80.00']]];

$make = static fn(array $sifData = [], array $web = []) => [
    new RecoveryProbePdo($sifData ?: $data),
    new RecoveryProbePdo($web ?: $webData),
];
[$sif, $web] = $make();
$svc = new CoursePaymentPostcommitNoticeRecovery();
$inspect = $svc->run($sif, $web, $order);
$check(($inspect['status'] ?? null) === 'READY_TO_ENQUEUE'
    && ($inspect['invoice_number'] ?? null) === 'A2026/002923'
    && ($inspect['recipient'] ?? null) === 'FROZEN_PAY_BILLING_EMAIL_HASH',
    'read-only proof accepts fully settled CURS with immutable email');
$check($sif->writes === 0 && $sif->commits === 0
    && $web->writes === 0 && $web->commits === 0,
    'INSPECT does not execute any writes or transactions');
$check(!array_key_exists('_snapshot', $inspect)
    && !str_contains((string) json_encode($inspect), 'billing@example.test'),
    'INSPECT returns neither private snapshot nor email');

putenv('SIF_ENV=development');
putenv('SIF_UC058_COURSE_RECOVERY_DEV_ENABLED=0');
$check($blocked(static fn() => $svc->run($sif, $web, $order, true))
    && $sif->writes === 0 && $sif->commits === 0,
    'APPLY requires a distinct opt-in before any DB I/O');

foreach ([
    ['bad signed callback', 'bank', 'SIGNATURE_VALID', 0],
    ['bank callback not validated', 'bank', 'NOTICE_STATUS', 'RECEIVED'],
    ['queue must be incident', 'bank', 'QUEUE_STATUS', 'QUEUED'],
    ['incident must have exact cause', 'bank', 'LAST_ERROR', 'SOME_OTHER_ERROR'],
    ['bank amount mismatch', 'bank', 'NOTICE_AMOUNT', '81.00'],
    ['intent source must remain CURS', 'bank', 'SOURCE_TYPE', 'GRUP'],
    ['charge not confirmed', 'charge', 'ESTAT', 'PENDING'],
    ['charge not Redsys', 'charge', 'METODE', 'TRANSFERENCIA'],
    ['wrong invoice link', 'fiscal', 'UUID_FACTURA', '44444444-4444-4444-8444-444444444444'],
    ['invoice must be issued', 'invoice', 'ESTAT_FACTURA', 'PENDING'],
    ['unexpected allocation', 'allocation', 'IMPORT_ASSIGNAT', '12.00'],
] as [$label, $table, $field, $value]) {
    $changed = $data; $changed[$table][0][$field] = $value;
    [$sif, $web] = $make($changed);
    $check($blocked(static fn() => (new CoursePaymentPostcommitNoticeRecovery())
            ->run($sif, $web, $order))
        && $sif->writes === 0,
        'fail-closed: ' . $label);
}

$changed = $data;
$changed['all_charges'][] = ['UUID_PAYMENT' =>
    '55555555-5555-4555-8555-555555555555'];
[$sif, $web] = $make($changed);
$check($blocked(static fn() => $svc->run($sif, $web, $order))
    && $sif->writes === 0, 'another prior charge or refund requires individual review');

$changed = $data;
$snap = $snapshot;
$snap['payment']['paid_before'] = '10.00';
$changed['bank'][0]['SNAPSHOT_JSON'] = json_encode($snap, JSON_THROW_ON_ERROR);
[$sif, $web] = $make($changed);
$check($blocked(static fn() => $svc->run($sif, $web, $order)),
    'historic opening payment cannot be inferred from current projection');

$changed = $data;
$snap = $snapshot;
unset($snap['confirmed_billing']);
$changed['bank'][0]['SNAPSHOT_JSON'] = json_encode($snap, JSON_THROW_ON_ERROR);
[$sif, $web] = $make($changed);
$check($blocked(static fn() => $svc->run($sif, $web, $order)),
    'no fallback from missing PAY billing email to academic email');

[$sif, $web] = $make();
$sif->outbox = [
    'UUID_NOTIFICATION' => '66666666-6666-4666-8666-666666666666',
    'STATUS' => 'SENT',
];
$existing = $svc->run($sif, $web, $order);
$check(($existing['status'] ?? null) === 'EXISTING_NOTICE_REQUIRES_REVIEW'
    && ($existing['notice_status'] ?? null) === 'SENT'
    && $sif->writes === 0,
    'existing or sent notice never resent/rewritten');

putenv('SIF_UC058_COURSE_RECOVERY_DEV_ENABLED=1');
[$sif, $web] = $make();
$created = (new CoursePaymentPostcommitNoticeRecovery())->run($sif, $web, $order, true);
$payload = json_decode((string) ($sif->outbox['PAYLOAD_JSON'] ?? ''), true);
$check(($created['status'] ?? null) === 'ENQUEUED'
    && $sif->writes === 1 && $sif->commits === 1,
    'APPLY creates only one committed notification outbox row');
$check(($sif->outbox['RECIPIENT_HASH'] ?? null) === hash('sha256', 'billing@example.test')
    && ($payload['recipient_resolution'] ?? null) === 'FROZEN_PAY_BILLING_EMAIL_HASH',
    'created mail hashes frozen PAY billing address, not academic email');
$check(($payload['payment_amount'] ?? null) === '80.00'
    && ($payload['num_visible'] ?? null) === 'A2026/002923',
    'recovered notification uses existing fiscal invoice and charge');

$again = (new CoursePaymentPostcommitNoticeRecovery())->run($sif, $web, $order, true);
$check(($again['status'] ?? null) === 'EXISTING_NOTICE_REQUIRES_REVIEW'
    && $sif->writes === 1,
    'repeating APPLY never creates a second email or bank/fiscal action');

// The actual Comvive launcher must fail-closed on stale PHP files, before
// opening any database. Validate the Git blob parity contract offline.
$launcher = (string) file_get_contents(
    dirname(__DIR__) . '/scripts/comvive-course-notice-recovery.php'
);
$parityStart = strpos($launcher, '$requiredSources = [');
$dbOpen = strpos($launcher, 'ConnectionFactory::make($config)');
$check($parityStart !== false && $dbOpen !== false
    && $parityStart < $dbOpen
    && str_contains($launcher, 'RECOVERY_DEPLOYMENT_VERSION_MISMATCH')
    && str_contains($launcher, "'MISMATCH_OR_MISSING'")
    && str_contains($launcher, '$report[' . "'source_parity'" . ']'),
    'Comvive checks source parity before DB or possible APPLY');
$expectedSources = [
    'src/Service/CoursePaymentNotificationService.php' =>
        '26bb4a22aa71419d45af49f20f21aef15c0c606e',
    'src/Service/CoursePaymentBillingRecipient.php' =>
        'b3e8e0a0e03dc1f1c3c29f17f54a1820f836263d',
    'scripts/process-course-notification-outbox.php' =>
        '642a274fb40c3960f210a66836caae62197dcf10',
    'src/Service/CoursePaymentPostcommitNoticeRecovery.php' =>
        'bbadba77c9c6def6f653ef7766216dfcfc058d9a',
];
foreach ($expectedSources as $source => $expectedBlobSha) {
    $body = (string) file_get_contents(dirname(__DIR__) . '/' . $source);
    $sha = sha1('blob ' . strlen($body) . "\0" . $body);
    $check($sha === $expectedBlobSha
        && str_contains($launcher, "'" . $expectedBlobSha . "'"),
        'expected Comvive Git blob parity: ' . basename($source));
    $check(sha1('blob ' . strlen($body . ' ') . "\0" . $body . ' ')
        !== $expectedBlobSha,
        'stale/mutated source is detected: ' . basename($source));
}

$launcher = (string) file_get_contents(
    dirname(__DIR__) . '/scripts/comvive-course-notice-recovery.php'
);
$guardStart = strpos($launcher, '$stage = \'CONFIG_LOAD\';');
$guardOrders = strpos($launcher, '$stage = \'ORDER_LIST_GUARD\';');
$connectionAt = strpos($launcher, 'ConnectionFactory::make($config)');
$check($guardStart !== false && $guardOrders !== false
    && $connectionAt !== false
    && $guardStart < $guardOrders && $guardOrders < $connectionAt,
    'startup configuration guards run before opening SIF/WEB connections');
$check(str_contains($launcher, "'diagnostic_version' => 'UC058_RECOVERY_STARTUP_V2'")
    && str_contains($launcher, "'environment' => 'UNVERIFIED'")
    && str_contains($launcher, "'mode' => 'UNVERIFIED'")
    && str_contains($launcher, "'startup_stage'")
    && str_contains($launcher, "'sif_environment_development'")
    && str_contains($launcher, "'runtime_secrets_loaded'"),
    'unverified config is never presented as confirmed DEV/INSPECT');
$check(str_contains($launcher, 'RECOVERY_ORDERS_NOT_CONFIGURED')
    && str_contains($launcher, 'RECOVERY_ORDER_LIST_INVALID')
    && str_contains($launcher, "'orders_configured'")
    && str_contains($launcher, "'order_count'"),
    'missing and invalid order allowlists get distinct sanitized diagnostics');
$check(str_contains($launcher, 'RECOVERY_CONFIG_LOAD_FAILED')
    && str_contains($launcher, 'RECOVERY_DEV_ENV_NOT_CONFIRMED')
    && str_contains($launcher, 'RECOVERY_SIF_DB_UNAVAILABLE')
    && str_contains($launcher, 'RECOVERY_WEB_DB_UNAVAILABLE')
    && str_contains($launcher, 'RECOVERY_DEPLOYMENT_VERSION_MISMATCH'),
    'sanitized startup codes distinguish config, DEV, database and deployment errors');

putenv('SIF_UC058_COURSE_RECOVERY_DEV_ENABLED');
putenv('SIF_ENV');
echo "UC-058 postcommit notice recovery: {$passed} PASS, {$failed} FAIL (synthetic PDO/no SMTP).\n";
exit($failed === 0 ? 0 : 1);
