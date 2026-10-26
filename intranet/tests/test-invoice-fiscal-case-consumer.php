<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/InvoiceFiscalCaseRequest.php';
require_once dirname(__DIR__) . '/InvoiceFiscalCaseAccess.php';
require_once dirname(__DIR__) . '/InvoiceFiscalCaseClient.php';

// Pure DTO, edit-policy and endpoint configuration tests. No SQL, sessions or HTTP.
$uuid = '11111111-1111-4111-8111-111111111111';
$operation = '22222222-2222-4222-8222-222222222222';
$base = ['action' => 'propose_case', 'operation_request_id' => $operation,
    'uuid_factura' => $uuid, 'cause' => 'RECTIFICATION', 'business_facts' => 'Synthetic factual description',
    'legal_basis' => 'Synthetic documented legal basis', 'details' => new stdClass()];
$passed = 0;
$failed = [];
$case = static function (string $name, callable $test) use (&$passed, &$failed): void {
    try { $test(); $passed++; echo "PASS $name\n"; }
    catch (Throwable $error) { $failed[] = $name . ': ' . $error->getMessage(); }
};
$same = static function (mixed $expected, mixed $actual): void {
    if ($expected !== $actual) throw new RuntimeException('Unexpected result');
};
$reject = static function (int $status, callable $test): void {
    try { $test(); }
    catch (Throwable $error) {
        if ($error->getCode() === $status) return;
        throw new RuntimeException('Expected status ' . $status . ', got ' . $error->getCode());
    }
    throw new RuntimeException('Expected rejection ' . $status);
};
$normalize = static fn (array $input): array => InvoiceFiscalCaseRequest::normalize((object) $input);

$case('case proposal retains a JSON object and binds the source to the selected invoice', static function () use ($base, $normalize, $same, $uuid): void {
    $result = $normalize($base);
    $same('INVOICE_REVIEW', $result['source_type']);
    $same($uuid, $result['source_id']);
    $same('{}', json_encode($result['details']));
});
foreach (['RECIPIENT_CORRECTION', 'RECTIFICATION', 'REGISTRATION_CANCELLATION', 'REGISTRATION_SUBSANATION',
    'NO_CHANGE_REVIEW', 'NEW_ORDINARY', 'BEFORE_PAYMENT', 'OTHER'] as $cause) {
    $case('cause is transported without choosing a treatment: ' . $cause, static function () use ($base, $normalize, $same, $cause): void {
        $result = $normalize(array_replace($base, ['cause' => $cause]));
        $same($cause, $result['cause']);
        $same(false, isset($result['decision']));
    });
}
foreach (['source_type' => 'ENROLLMENT', 'source_id' => 'other', 'actor' => 'forged', 'roles' => ['ADMIN'],
    'confirmed' => true, 'decision' => 'NO_FISCAL_EFFECT', 'execute' => true] as $key => $value) {
    $case('browser cannot inject ' . $key, static function () use ($base, $normalize, $reject, $key, $value): void {
        $reject(422, static fn () => $normalize($base + [$key => $value]));
    });
}
foreach (array_keys($base) as $key) {
    $case('missing proposal field rejected: ' . $key, static function () use ($base, $normalize, $reject, $key): void {
        $input = $base;
        unset($input[$key]);
        $reject(422, static fn () => $normalize($input));
    });
}
foreach (['details' => [], 'cause' => 'refund', 'uuid_factura' => 'foreign', 'operation_request_id' => [$operation],
    'business_facts' => 'short', 'legal_basis' => str_repeat('x', 2001)] as $key => $value) {
    $case('invalid proposal field rejected: ' . $key, static function () use ($base, $normalize, $reject, $key, $value): void {
        $reject(422, static fn () => $normalize(array_replace($base, [$key => $value])));
    });
}
$case('Unicode narratives retain their content and ordinary multiline facts', static function () use ($base, $normalize, $same): void {
    $text = "  Revisió d’una prestació\namb informació verificable.  ";
    $result = $normalize(array_replace($base, ['business_facts' => $text]));
    $same(trim($text), $result['business_facts']);
});
foreach (["Synthetic\0facts", "Synthetic\xC2\x85facts", "Synthetic\xC3facts"] as $index => $text) {
    $case('control or malformed UTF-8 facts rejected #' . $index, static function () use ($base, $normalize, $reject, $text): void {
        $reject(422, static fn () => $normalize(array_replace($base, ['business_facts' => $text])));
    });
}
$confirm = ['action' => 'confirm_case', 'case_uuid' => $uuid, 'proposal_fingerprint' => str_repeat('a', 64), 'confirmed' => true];
$case('confirmation carries only an existing case, fingerprint and explicit acceptance', static function () use ($normalize, $same, $confirm): void {
    $same($confirm, $normalize($confirm));
});
foreach ([false, 'true', 1, null] as $value) {
    $case('confirmation must be a real true boolean: ' . get_debug_type($value), static function () use ($normalize, $reject, $confirm, $value): void {
        $reject(422, static fn () => $normalize(array_replace($confirm, ['confirmed' => $value])));
    });
}
$case('a confirmation cannot replace the proposal facts or fiscal type', static function () use ($normalize, $reject, $confirm): void {
    $reject(422, static fn () => $normalize($confirm + ['details' => (object) ['type' => 'R4']]));
});
$case('case status requires only its case UUID', static function () use ($normalize, $same, $uuid): void {
    $input = ['action' => 'case_status', 'case_uuid' => $uuid];
    $same($input, $normalize($input));
});

final class FiscalPolicyFixtureStatement
{
    public int $num_rows;
    private mixed $bound;
    public array $bindings = [];
    public function __construct(private string $roles, int $rows) { $this->num_rows = $rows; }
    public function bind_param(string $type, mixed &$page): void { $this->bindings = [$type, $page]; }
    public function execute(): bool { return true; }
    public function store_result(): void {}
    public function bind_result(mixed &$roles): void { $this->bound =& $roles; }
    public function fetch(): bool { $this->bound = $this->roles; return true; }
}
final class FiscalPolicyFixtureConnection
{
    public bool $closed = false;
    public bool $disconnected = false;
    public string $query = '';
    public FiscalPolicyFixtureStatement $statement;
    public function __construct(string $roles, int $rows = 1) { $this->statement = new FiscalPolicyFixtureStatement($roles, $rows); }
    public function connectarBD(): void {}
    public function prepare(string $query): object { $this->query = $query; return $this->statement; }
    public function closeStmt(): void { $this->closed = true; }
    public function desconectarBD(): void { $this->disconnected = true; }
}
$case('real page edit policy is parameterized and matched to authenticated role identifiers', static function () use ($same): void {
    $connection = new FiscalPolicyFixtureConnection('7|42');
    InvoiceFiscalCaseAccess::assertCanEdit(['reader', ['42']], static fn () => $connection);
    $same('SELECT ROLS_EDITAR FROM apartats WHERE URL = ? LIMIT 2', $connection->query);
    $same(['s', '/alumnes/factura/'], $connection->statement->bindings);
    $same(true, $connection->closed && $connection->disconnected);
});
foreach ([['', 1, ['42']], ['7|42', 0, ['42']], ['7|42', 2, ['42']], ['7|42', 1, ['99']], ['7|42', 1, []]] as $index => [$roles, $rows, $actorRoles]) {
    $case('missing ambiguous or unauthorized edit policy fails closed #' . $index, static function () use ($roles, $rows, $actorRoles, $reject, $same): void {
        $connection = new FiscalPolicyFixtureConnection($roles, $rows);
        $reject(403, static fn () => InvoiceFiscalCaseAccess::assertCanEdit(['reader', $actorRoles], static fn () => $connection));
        $same(true, $connection->closed && $connection->disconnected);
    });
}
$case('missing authenticated identity is not a page capability', static function () use ($reject): void {
    $reject(401, static fn () => InvoiceFiscalCaseAccess::assertCanEdit(['', ['42']]));
});

function fiscalClientEnvironment(array $changes, callable $test): void
{
    $values = ['SIF_ENV' => 'development', 'SIF_INTERNAL_API_ALLOW_HTTP' => '',
        'SIF_INTERNAL_API_URL' => 'https://pay-dev.prisma.cat/api/factures/query.php',
        'SIF_INTERNAL_QUERY_API_URL' => '', 'SIF_INTERNAL_UC074_API_URL' => '', 'SIF_INTERNAL_UC074_SIGNED_PATH' => '',
        'SIF_INTERNAL_API_KEY_ID' => 'fixture', 'SIF_INTERNAL_API_SECRET' => str_repeat('synthetic-', 5),
        'SIF_UC074_WORKFLOW_UI_ENABLED' => '0'];
    $prior = [];
    foreach (array_replace($values, $changes) as $name => $value) { $prior[$name] = getenv($name); putenv($name . '=' . $value); }
    try { $test(); }
    finally { foreach ($prior as $name => $value) putenv($value === false ? $name : $name . '=' . $value); }
}
$case('dedicated client safely derives PAY-DEV from the existing canonical query endpoint', static function (): void {
    fiscalClientEnvironment([], static fn () => new InvoiceFiscalCaseClient());
});
$case('dedicated client accepts only an explicitly configured canonical workflow path', static function (): void {
    fiscalClientEnvironment(['SIF_INTERNAL_UC074_API_URL' => 'https://pay-dev.prisma.cat/api/factures/classify-correction.php'], static fn () => new InvoiceFiscalCaseClient());
});
$case('loopback HTTP is available only in the explicit test environment', static function (): void {
    fiscalClientEnvironment(['SIF_ENV' => 'test', 'SIF_INTERNAL_API_ALLOW_HTTP' => '1',
        'SIF_INTERNAL_API_URL' => 'http://127.0.0.1:4567/api/factures/query.php'], static fn () => new InvoiceFiscalCaseClient());
});
foreach ([
    ['SIF_INTERNAL_UC074_API_URL' => 'https://pay.prisma.cat/api/factures/classify-correction.php'],
    ['SIF_INTERNAL_UC074_API_URL' => 'https://evil.invalid/api/factures/classify-correction.php'],
    ['SIF_INTERNAL_UC074_API_URL' => 'https://pay-dev.prisma.cat:444/api/factures/classify-correction.php'],
    ['SIF_INTERNAL_UC074_API_URL' => 'https://user@pay-dev.prisma.cat/api/factures/classify-correction.php'],
    ['SIF_INTERNAL_UC074_API_URL' => 'https://pay-dev.prisma.cat/api/factures/classify-correction.php?extra=1'],
    ['SIF_INTERNAL_UC074_API_URL' => 'https://pay-dev.prisma.cat/api/factures/classify-correction.php#fragment'],
    ['SIF_INTERNAL_UC074_API_URL' => 'https://pay-dev.prisma.cat/api/factures/rectify.php'],
    ['SIF_INTERNAL_UC074_SIGNED_PATH' => '/api/factures/rectify.php'],
    ['SIF_ENV' => 'production'], ['SIF_INTERNAL_API_SECRET' => 'short'],
    ['SIF_ENV' => 'test', 'SIF_INTERNAL_API_ALLOW_HTTP' => '0', 'SIF_INTERNAL_API_URL' => 'http://127.0.0.1/api/factures/query.php'],
] as $index => $changes) {
    $case('unsafe workflow endpoint or identity rejected #' . $index, static function () use ($changes, $reject): void {
        fiscalClientEnvironment($changes, static fn () => $reject(503, static fn () => new InvoiceFiscalCaseClient()));
    });
}
$case('disabled workflow bootstrap mints no new capability or token', static function () use ($same): void {
    fiscalClientEnvironment([], static fn () => $same(['enabled' => false, 'csrf' => ''], InvoiceFiscalCaseAccess::bootstrap(['reader', ['42']])));
});

foreach ($failed as $error) fwrite(STDERR, $error . "\n");
echo sprintf("Fiscal case consumer: %d PASS / %d FAIL; DTO, edit policy and transport configuration only\n", $passed, count($failed));
exit($failed === [] ? 0 : 1);
