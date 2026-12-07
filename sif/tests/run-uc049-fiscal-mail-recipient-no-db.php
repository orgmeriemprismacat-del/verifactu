<?php

declare(strict_types=1);

/**
 * Native PHP regression tests for the typed UC-049 fiscal contact route.
 * Real resolver, ALTA snapshot repository, contact evidence reader and hashes;
 * only PDO is simulated. No MySQL, network, SMTP, document bytes or writes.
 */
if (PHP_SAPI !== 'cli') {
    exit(2);
}
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Domain\HashCalculator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\PayloadIdempotencyValidator;
use Prisma\Sif\Service\Uc049FiscalMailRecipientResolver;

final class Uc049FiscalRecipientDb extends PDO
{
    public array $queries = [];
    public array $current = [];
    public array $metadata = [];
    public array $alta = [];
    public array $profiles = [];
    public int $auditCount = 1;
    public bool $transaction = false;
    public int $mode = PDO::ERRMODE_EXCEPTION;
    public ?array $fault = null;

    public function __construct(public string $uuid) {}
    public function inTransaction(): bool { return $this->transaction; }
    public function getAttribute(int $attribute): mixed
    {
        if ($attribute !== PDO::ATTR_ERRMODE) throw new RuntimeException('Unexpected PDO attribute');
        return $this->mode;
    }
    public function beginTransaction(): bool { throw new RuntimeException('Resolver must not BEGIN'); }
    public function commit(): bool { throw new RuntimeException('Resolver must not COMMIT'); }
    public function rollBack(): bool { throw new RuntimeException('Resolver must not ROLLBACK'); }
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        $sql = preg_replace('/\s+/', ' ', trim($query));
        if ($options !== [] || !str_starts_with($sql, 'SELECT ')
            || preg_match('/\b(INSERT|UPDATE|DELETE|REPLACE|DROP|ALTER|CREATE|LOCK)\b/i', $sql)
        ) throw new RuntimeException('Resolver attempted writer/locking SQL');

        if (str_contains($sql, 'FROM factura WHERE') && str_contains($sql, 'BILLING_EMAIL')) {
            $kind = 'CURRENT';
            if ($sql !== 'SELECT UUID_FACTURA, ESTAT_FACTURA, BILLING_NOM_RAO, BILLING_NIF_CIF, BILLING_EMAIL FROM factura WHERE UUID_FACTURA = ? LIMIT 2') {
                throw new RuntimeException('Unexpected current invoice SQL');
            }
        } elseif (str_contains($sql, 'FROM factura WHERE')) {
            $kind = 'SNAPSHOT_INVOICE';
        } elseif (str_contains($sql, 'FROM factura_registres')) {
            $kind = 'ALTA';
            if (!str_contains($sql, "WHERE UUID_FACTURA = ? AND TIPUS_REGISTRE = 'ALTA' ORDER BY FISCAL_ORDER ASC LIMIT 1")) {
                throw new RuntimeException('Unexpected ALTA boundary');
            }
        } elseif (str_contains($sql, 'FROM billing_profile_history')) {
            $kind = 'PROFILE';
            if (!str_contains($sql, 'WHERE SUBJECT_TYPE = ? AND SUBJECT_ID = ? ORDER BY VERSION_NO DESC LIMIT 2')) {
                throw new RuntimeException('Profile not bound to invoice');
            }
        } elseif (str_contains($sql, 'FROM sif_audit_event')) {
            $kind = 'AUDIT';
            if (!str_contains($sql, 'WHERE RESOURCE_TYPE = ? AND RESOURCE_ID = ? AND ACTION = ? AND RESULT = ? AND AFTER_HASH = ?')) {
                throw new RuntimeException('Audit not bound to confirmed snapshot');
            }
        } else {
            throw new RuntimeException('Unexpected resolver SQL');
        }
        $this->queries[] = ['kind' => $kind, 'sql' => $sql, 'params' => null];
        if ($this->hasFault($kind, 'prepare_false')) return false;
        if ($this->hasFault($kind, 'prepare_throw')) throw new PDOException('Synthetic prepare failure');
        return new Uc049FiscalRecipientStatement($this, $kind, count($this->queries) - 1);
    }
    public function hasFault(string $kind, string $fault): bool
    {
        return $this->fault === [$kind, $fault];
    }
}

final class Uc049FiscalRecipientStatement extends PDOStatement
{
    private bool $executed = false;
    private ?string $state = null;
    public function __construct(private Uc049FiscalRecipientDb $db, private string $kind, private int $index) {}
    public function execute(?array $params = null): bool
    {
        $expected = match ($this->kind) {
            'PROFILE' => ['FACTURA', $this->db->uuid],
            'AUDIT' => ['FACTURA', $this->db->uuid, 'CONFIRM_FISCAL_SNAPSHOT', 'SUCCEEDED',
                strtolower($this->db->profiles[0]['SNAPSHOT_HASH'])],
            default => [$this->db->uuid],
        };
        if ($params !== $expected) throw new RuntimeException('Incorrect SQL bindings');
        $this->db->queries[$this->index]['params'] = $params;
        if ($this->db->hasFault($this->kind, 'execute_throw')) throw new PDOException('Synthetic execute failure');
        if ($this->db->hasFault($this->kind, 'execute_false')) return false;
        $this->executed = true;
        $this->state = $this->db->hasFault($this->kind, 'execute_sqlstate') ? 'HY000' : '00000';
        return true;
    }
    public function errorCode(): ?string { return $this->state; }
    private function beforeFetch(): void
    {
        if (!$this->executed || $this->db->hasFault($this->kind, 'fetch_throw')) {
            throw new PDOException('Synthetic unreadable result');
        }
        if ($this->db->hasFault($this->kind, 'fetch_sqlstate')) $this->state = 'HY000';
    }
    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array
    {
        $this->beforeFetch();
        if ($mode !== PDO::FETCH_ASSOC || $args !== []) throw new RuntimeException('Unexpected fetch mode');
        return match ($this->kind) {
            'CURRENT' => $this->db->current,
            'PROFILE' => $this->db->profiles,
            default => throw new RuntimeException('Unexpected fetchAll'),
        };
    }
    public function fetch(int $mode = PDO::FETCH_DEFAULT, int $cursorOrientation = PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed
    {
        $this->beforeFetch();
        if ($mode !== PDO::FETCH_ASSOC) throw new RuntimeException('Unexpected fetch mode');
        return match ($this->kind) {
            'SNAPSHOT_INVOICE' => $this->db->metadata[0] ?? false,
            'ALTA' => $this->db->alta[0] ?? false,
            default => throw new RuntimeException('Unexpected fetch'),
        };
    }
    public function fetchColumn(int $column = 0): mixed
    {
        $this->beforeFetch();
        if ($this->kind !== 'AUDIT' || $column !== 0) throw new RuntimeException('Unexpected fetchColumn');
        return $this->db->auditCount;
    }
}

function uc049RecipientFixture(): Uc049FiscalRecipientDb
{
    $uuid = '11111111-2222-4333-8444-555555555555';
    $db = new Uc049FiscalRecipientDb($uuid);
    $billing = ['name' => 'Empresa Sintetica SL', 'nif' => 'B12345678', 'email' => 'fiscal@example.test'];
    $invoice = [
        'number' => 'F-2026-0049', 'type' => 'F1', 'billing' => $billing,
        'totals' => ['base' => '100.00', 'tax' => '21.00', 'total' => '121.00'],
        'lines' => [['description' => 'Formacio sintetica', 'total' => '121.00']],
    ];
    $payload = [
        'uuid_factura' => $uuid, 'num_visible' => $invoice['number'],
        'type' => $invoice['type'], 'billing' => $billing,
        'totals' => $invoice['totals'], 'lines' => $invoice['lines'],
        'fiscal_snapshot' => ['invoice' => $invoice],
    ];
    $db->current = [[
        'UUID_FACTURA' => $uuid, 'ESTAT_FACTURA' => 'ISSUED',
        'BILLING_NOM_RAO' => $billing['name'], 'BILLING_NIF_CIF' => $billing['nif'], 'BILLING_EMAIL' => $billing['email'],
    ]];
    $db->metadata = [[
        'UUID_FACTURA' => $uuid, 'NUM_VISIBLE' => $invoice['number'], 'TIPUS_FACTURA' => 'F1',
        'TIPUS_SERIE' => 'F', 'ANY_FACT' => 2026, 'DATA_EMISSIO' => '2026-10-27 10:00:00',
        'ESTAT_FACTURA' => 'ISSUED', 'ESTAT_COBRAMENT' => 'PENDING', 'ESTAT_AEAT' => 'PENDING',
    ]];
    $db->alta = [[
        'ID' => 49, 'UUID_FACTURA' => $uuid, 'FISCAL_ORDER' => 1, 'TIPUS_REGISTRE' => 'ALTA',
        'HASH_FACT' => (new HashCalculator())->calculate($payload, null), 'HASH_FACT_ANT' => null,
        'PAYLOAD_JSON' => json_encode($payload, JSON_THROW_ON_ERROR), 'DATE_CREATED' => '2026-10-27 10:00:00',
    ]];
    $confirmation = ['billing' => $billing, 'type' => 'F1'];
    $db->profiles = [[
        'SNAPSHOT_HASH' => (new PayloadIdempotencyValidator())->calculateHash($confirmation),
        'BILLING_SNAPSHOT_JSON' => json_encode($confirmation, JSON_THROW_ON_ERROR),
        'VERSION_NO' => 1, 'CHANGE_REASON' => 'UC069_CONFIRMED_BEFORE_ISSUE',
    ]];
    return $db;
}

function uc049RewriteAlta(Uc049FiscalRecipientDb $db, callable $change): void
{
    $payload = json_decode($db->alta[0]['PAYLOAD_JSON'], true, 32, JSON_THROW_ON_ERROR);
    $change($payload);
    $db->alta[0]['PAYLOAD_JSON'] = json_encode($payload, JSON_THROW_ON_ERROR);
    $db->alta[0]['HASH_FACT'] = (new HashCalculator())->calculate($payload, $db->alta[0]['HASH_FACT_ANT']);
}

function uc049RewriteConfirmation(Uc049FiscalRecipientDb $db, callable $change): void
{
    $snapshot = json_decode($db->profiles[0]['BILLING_SNAPSHOT_JSON'], true, 32, JSON_THROW_ON_ERROR);
    $change($snapshot);
    $db->profiles[0]['BILLING_SNAPSHOT_JSON'] = json_encode($snapshot, JSON_THROW_ON_ERROR);
    $db->profiles[0]['SNAPSHOT_HASH'] = (new PayloadIdempotencyValidator())->calculateHash($snapshot);
}

$actor = [
    'actor_id' => 'gestora-sintetica', 'roles' => ['GESTIO'],
    'invoice_scope' => ['all' => true, 'projection' => 'FULL'],
    'invoice_scope_source' => 'INTERNAL_ROLE', 'invoice_scope_role' => 'GESTIO',
    'source_channel' => 'INTERNAL_API', 'request_id' => 'aaaaaaaa-bbbb-4ccc-8ddd-eeeeeeeeeeee',
];
$resolver = new Uc049FiscalMailRecipientResolver();
$pass = 0; $fail = 0;
$check = static function (bool $condition, string $label) use (&$pass, &$fail): void {
    if ($condition) { ++$pass; echo "PASS {$label}\n"; }
    else { ++$fail; fwrite(STDERR, "FAIL {$label}\n"); }
};
$expect = static function (int $status, callable $call, string $label, ?string $message = null) use ($check): void {
    try { $call(); $check(false, $label . ': unexpectedly accepted'); }
    catch (SifException $error) {
        $check($error->getCode() === $status && ($message === null || str_contains($error->getMessage(), $message)),
            $label . ' (HTTP ' . $error->getCode() . ')');
    } catch (Throwable $error) { $check(false, $label . ': unexpected ' . $error::class); }
};
$resolve = static fn(Uc049FiscalRecipientDb $db, ?string $hash = null): array => $resolver->resolve($db, $actor, $db->uuid, $hash);
set_error_handler(static fn(int $severity, string $message): never => throw new ErrorException($message, 0, $severity));

try {
    $db = uc049RecipientFixture();
    $expected = [
        'invoice_uuid' => $db->uuid, 'recipient_email' => 'fiscal@example.test',
        'recipient_hash' => hash('sha256', 'fiscal@example.test'),
        'policy_code' => 'UC049_CONFIRMED_FISCAL_CONTACT_V1',
        'fiscal_contact_evidence' => 'UC069_OPERATOR_SNAPSHOT_CONFIRMED',
    ];
    $check($resolve($db) === $expected, 'confirmed company fiscal contact resolves with typed policy and internal email');
    $check(array_column($db->queries, 'kind') === ['CURRENT', 'SNAPSHOT_INVOICE', 'ALTA', 'PROFILE', 'AUDIT'],
        'real ALTA repository and confirmation reader both run before authorization');
    $check($resolve(uc049RecipientFixture(), $expected['recipient_hash']) === $expected, 'matching preview recipient hash is accepted');
    $db = uc049RecipientFixture();
    $check($resolver->revalidate($db, $db->uuid, $expected['recipient_hash']) === $expected,
        'worker revalidates durable recipient without fabricating a human actor');
    $db = uc049RecipientFixture();
    $check($resolver->resolve($db, $actor + ['recipient_email' => 'override@example.test'], strtoupper($db->uuid)) === $expected,
        'caller metadata cannot override authoritative recipient and UUID is normalized');

    $db = uc049RecipientFixture();
    $db->current[0]['BILLING_EMAIL'] = ' Fiscal@Example.Test ';
    uc049RewriteAlta($db, static function (array &$payload): void {
        $payload['billing']['email'] = 'FISCAL@example.test';
        $payload['fiscal_snapshot']['invoice']['billing'] = $payload['billing'];
    });
    uc049RewriteConfirmation($db, static function (array &$snapshot): void { $snapshot['billing']['email'] = ' Fiscal@Example.Test '; });
    $check($resolve($db) === $expected, 'email normalization yields one canonical recipient hash');

    $db = uc049RecipientFixture();
    $db->current[0]['BILLING_NOM_RAO'] = 'Persona Sintetica';
    $db->current[0]['BILLING_NIF_CIF'] = '12345678Z';
    uc049RewriteAlta($db, static function (array &$payload): void {
        $payload['billing']['name'] = 'Persona Sintetica'; $payload['billing']['nif'] = '12345678Z';
        $payload['fiscal_snapshot']['invoice']['billing'] = $payload['billing'];
    });
    uc049RewriteConfirmation($db, static function (array &$snapshot): void {
        $snapshot['billing']['name'] = 'Persona Sintetica'; $snapshot['billing']['nif'] = '12345678Z';
    });
    $check($resolve($db) === $expected, 'confirmed individual follows the same established contact route');

    foreach ([
        'missing actor' => [],
        'partial scope' => array_replace($actor, ['invoice_scope' => ['all' => true, 'projection' => 'SUMMARY']]),
        'unbound role' => array_replace($actor, ['invoice_scope_role' => 'ANOTHER_ROLE']),
        'external channel' => array_replace($actor, ['source_channel' => 'WEB']),
        'missing request' => array_replace($actor, ['request_id' => null]),
        'invalid request' => array_replace($actor, ['request_id' => 'not-a-uuid']),
    ] as $label => $invalidActor) {
        $db = uc049RecipientFixture();
        $expect(403, static fn() => $resolver->resolve($db, $invalidActor, $db->uuid), $label . ' denied');
        $check($db->queries === [], $label . ' performs no reads');
    }
    $db = uc049RecipientFixture();
    $expect(422, static fn() => $resolver->resolve($db, $actor, 'invalid'), 'invalid invoice UUID denied');
    $check($db->queries === [], 'invalid UUID performs no reads');
    foreach (['', 'not-a-hash', str_repeat('A', 64)] as $invalidHash) {
        $db = uc049RecipientFixture();
        $expect(409, static fn() => $resolver->revalidate($db, $db->uuid, $invalidHash), 'worker requires canonical expected recipient hash');
        $check($db->queries === [], 'invalid expected hash performs no reads');
    }
    $db = uc049RecipientFixture();
    $expect(409, static fn() => $resolve($db, hash('sha256', 'other@example.test')), 'different recipient hash rejected');
    $check(!in_array('PROFILE', array_column($db->queries, 'kind'), true), 'recipient mismatch stops before confirmation');

    foreach (['transaction', 'silent'] as $boundary) {
        $db = uc049RecipientFixture();
        $db->transaction = $boundary === 'transaction';
        $db->mode = $boundary === 'silent' ? PDO::ERRMODE_SILENT : PDO::ERRMODE_EXCEPTION;
        $expect(409, static fn() => $resolve($db), $boundary . ' PDO boundary denied');
        $check($db->queries === [], $boundary . ' performs no reads');
    }
    $db = uc049RecipientFixture(); $db->current = [];
    $expect(404, static fn() => $resolve($db), 'missing invoice is not an authorized contact');
    $db = uc049RecipientFixture(); $db->current[] = $db->current[0];
    $expect(409, static fn() => $resolve($db), 'ambiguous invoice identity denied');
    foreach ([
        'UUID_FACTURA' => '99999999-2222-4333-8444-555555555555',
        'ESTAT_FACTURA' => 'DRAFT', 'BILLING_NOM_RAO' => 'Altra Empresa',
        'BILLING_NIF_CIF' => 'B87654321', 'BILLING_EMAIL' => 'other@example.test',
    ] as $field => $value) {
        $db = uc049RecipientFixture(); $db->current[0][$field] = $value;
        $expect(409, static fn() => $resolve($db), 'current ' . $field . ' drift denied');
    }
    $db = uc049RecipientFixture(); $db->metadata[0]['ESTAT_FACTURA'] = 'DRAFT';
    $expect(409, static fn() => $resolve($db), 'snapshot metadata must also be ISSUED');
    $db = uc049RecipientFixture(); $db->alta = [];
    $expect(409, static fn() => $resolve($db), 'missing immutable ALTA denied');
    foreach ([
        'HASH_FACT' => str_repeat('0', 64), 'TIPUS_REGISTRE' => 'ANULACIO', 'PAYLOAD_JSON' => '{',
    ] as $field => $value) {
        $db = uc049RecipientFixture(); $db->alta[0][$field] = $value;
        $expect(409, static fn() => $resolve($db), 'invalid ALTA ' . $field . ' denied');
    }
    $db = uc049RecipientFixture();
    uc049RewriteAlta($db, static function (array &$payload): void { $payload['billing']['email'] = 'other@example.test'; });
    $expect(409, static fn() => $resolve($db), 'duplicated immutable billing fields must agree even with valid hash');
    $db = uc049RecipientFixture();
    uc049RewriteAlta($db, static function (array &$payload): void { $payload['uuid_factura'] = '99999999-2222-4333-8444-555555555555'; });
    $expect(409, static fn() => $resolve($db), 'valid ALTA hash cannot authorize another invoice');

    $db = uc049RecipientFixture(); $db->profiles = [];
    $expect(409, static fn() => $resolve($db), 'missing UC069 is concrete data/confirmation conflict', Uc049FiscalMailRecipientResolver::CONFIRMATION_REQUIRED);
    $check(!in_array('AUDIT', array_column($db->queries, 'kind'), true), 'missing confirmation does not fabricate an approval audit');
    $db = uc049RecipientFixture(); $db->profiles = [];
    $expect(409, static fn() => $resolver->revalidate($db, $db->uuid, $expected['recipient_hash']),
        'worker also requires invoice-bound confirmation', Uc049FiscalMailRecipientResolver::CONFIRMATION_REQUIRED);
    foreach ([0, 2] as $count) {
        $db = uc049RecipientFixture(); $db->auditCount = $count;
        $expect(409, static fn() => $resolve($db), 'nonunique UC069 audit count ' . $count . ' denied');
    }
    $db = uc049RecipientFixture(); $db->profiles[] = $db->profiles[0];
    $expect(409, static fn() => $resolve($db), 'multiple confirmation versions denied');
    foreach ([
        'VERSION_NO' => 2, 'CHANGE_REASON' => 'UNCONFIRMED_IMPORT',
        'SNAPSHOT_HASH' => str_repeat('0', 64), 'BILLING_SNAPSHOT_JSON' => '{',
    ] as $field => $value) {
        $db = uc049RecipientFixture(); $db->profiles[0][$field] = $value;
        $expect(409, static fn() => $resolve($db), 'invalid confirmation ' . $field . ' denied');
    }
    foreach (['name' => 'Altra Empresa', 'nif' => 'B87654321', 'email' => 'other@example.test'] as $field => $value) {
        $db = uc049RecipientFixture();
        uc049RewriteConfirmation($db, static function (array &$snapshot) use ($field, $value): void { $snapshot['billing'][$field] = $value; });
        $expect(409, static fn() => $resolve($db), 'confirmed ' . $field . ' must match ALTA even with recomputed hash');
    }
    foreach (['CURRENT', 'SNAPSHOT_INVOICE', 'ALTA', 'PROFILE', 'AUDIT'] as $stage) {
        foreach (['prepare_false', 'prepare_throw', 'execute_false', 'execute_throw', 'fetch_throw'] as $fault) {
            $db = uc049RecipientFixture(); $db->fault = [$stage, $fault];
            $expect(503, static fn() => $resolve($db), $stage . ' ' . $fault . ' cannot authorize a recipient');
        }
    }
    foreach (['execute_sqlstate', 'fetch_sqlstate'] as $fault) {
        $db = uc049RecipientFixture(); $db->fault = ['CURRENT', $fault];
        $expect(503, static fn() => $resolve($db), 'current invoice ' . $fault . ' fails closed');
    }
    $check($resolve(uc049RecipientFixture()) === $expected, 'successful contact resolution remains available after denied cases');
} finally {
    restore_error_handler();
}

echo "UC049 fiscal recipient native PHP: {$pass} PASS / {$fail} FAIL (real readers/hashes, fake PDO; no SMTP)\n";
exit($fail === 0 ? 0 : 1);
