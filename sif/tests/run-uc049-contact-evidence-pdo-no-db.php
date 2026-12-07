<?php

declare(strict_types=1);

/**
 * UC-049 native PHP test: real UC-069 contact-evidence reader and hash validator.
 * No DB driver, network, HTTP, PDF, SMTP, or filesystem mutation beyond this script.
 */
if (PHP_SAPI !== 'cli') {
    exit(2);
}
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\PayloadIdempotencyValidator;
use Prisma\Sif\Service\Uc049FiscalContactEvidenceReader;

final class Uc049ContactStatement extends PDOStatement
{
    private bool $executed = false;
    public function __construct(private array $rows, private array $expected) {}
    public function execute(?array $params = null): bool
    {
        if ($params !== $this->expected) throw new RuntimeException('Unexpected SQL bindings');
        $this->executed = true;
        return true;
    }
    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array
    {
        if (!$this->executed || $mode !== PDO::FETCH_ASSOC) throw new RuntimeException('Invalid fetchAll');
        return $this->rows;
    }
    public function fetchColumn(int $column = 0): mixed
    {
        if (!$this->executed) throw new RuntimeException('Invalid fetchColumn');
        return $this->rows[0][$column] ?? false;
    }
}

final class Uc049ContactDb extends PDO
{
    public array $queries = [];
    public function __construct(private string $uuid, private array $profiles, private int $auditCount) {}
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        if ($options !== [] || preg_match('/\b(INSERT|UPDATE|DELETE|REPLACE|DROP|ALTER|CREATE|FOR UPDATE)\b/i', $query)) {
            throw new RuntimeException('Unexpected writer or lock');
        }
        if (str_contains($query, 'FROM billing_profile_history')) {
            $this->queries[] = 'PROFILE';
            return new Uc049ContactStatement($this->profiles, ['FACTURA', $this->uuid]);
        }
        if (str_contains($query, 'FROM sif_audit_event')) {
            $this->queries[] = 'AUDIT';
            return new Uc049ContactStatement([[0 => $this->auditCount]], [
                'FACTURA', $this->uuid, 'CONFIRM_FISCAL_SNAPSHOT', 'SUCCEEDED',
                strtolower((string) ($this->profiles[0]['SNAPSHOT_HASH'] ?? '')),
            ]);
        }
        throw new RuntimeException('Unexpected SQL');
    }
}

$uuid = '11111111-2222-4333-8444-555555555555';
$billing = ['name' => 'Empresa Prova SL', 'nif' => 'B12345678', 'email' => 'factura@example.test'];
$payload = ['billing' => $billing, 'type' => 'F1'];
$hash = (new PayloadIdempotencyValidator())->calculateHash($payload);
$profile = [
    'SNAPSHOT_HASH' => $hash,
    'BILLING_SNAPSHOT_JSON' => json_encode($payload, JSON_THROW_ON_ERROR),
    'VERSION_NO' => 1,
    'CHANGE_REASON' => 'UC069_CONFIRMED_BEFORE_ISSUE',
];
$reader = new Uc049FiscalContactEvidenceReader();
$pass = 0; $fail = 0;
$check = static function (bool $condition, string $label) use (&$pass, &$fail): void {
    if ($condition) { ++$pass; echo "PASS {$label}\n"; }
    else { ++$fail; fwrite(STDERR, "FAIL {$label}\n"); }
};
$expect = static function (int $status, callable $fn, string $label) use ($check): void {
    try { $fn(); $check(false, $label); }
    catch (SifException $e) { $check($e->getCode() === $status, $label); }
    catch (Throwable $e) { $check(false, $label . ' unexpected ' . $e::class); }
};
set_error_handler(static fn(int $severity, string $message): never => throw new ErrorException($message, 0, $severity));
try {
    $db = new Uc049ContactDb($uuid, [], 0);
    $result = $reader->inspect($db, $uuid, $billing['email'], $billing);
    $check($result === ['state' => 'NO_OPERATOR_CONFIRMATION_RECORD', 'mailbox_authorization' => 'NOT_PROVEN', 'send_allowed' => false], 'no profile is review-only');
    $check($db->queries === ['PROFILE'], 'absent profile requires only one SELECT');
    $db = new Uc049ContactDb($uuid, [$profile], 1);
    $result = $reader->inspect($db, $uuid, $billing['email'], $billing);
    $check($result === ['state' => 'UC069_OPERATOR_SNAPSHOT_CONFIRMED', 'mailbox_authorization' => 'NOT_PROVEN', 'send_allowed' => false], 'confirmed fiscal profile never grants send');
    $check($db->queries === ['PROFILE', 'AUDIT'], 'confirmed profile requires unique audit');

    foreach ([0, 2] as $count) {
        $db = new Uc049ContactDb($uuid, [$profile], $count);
        $expect(409, static fn() => $reader->inspect($db, $uuid, $billing['email'], $billing), "audit count {$count} denied");
    }
    foreach (['name', 'nif', 'email'] as $field) {
        $changedBilling = $billing;
        $changedBilling[$field] = match ($field) { 'name' => 'Altra Empresa', 'nif' => 'B88888888', default => 'other@example.test' };
        $changedPayload = ['billing' => $changedBilling, 'type' => 'F1'];
        $row = $profile;
        $row['SNAPSHOT_HASH'] = (new PayloadIdempotencyValidator())->calculateHash($changedPayload);
        $row['BILLING_SNAPSHOT_JSON'] = json_encode($changedPayload, JSON_THROW_ON_ERROR);
        $db = new Uc049ContactDb($uuid, [$row], 1);
        $expect(409, static fn() => $reader->inspect($db, $uuid, $billing['email'], $billing), "changed fiscal {$field} denied with recomputed hash");
    }
    foreach ([
        'invalid JSON' => ['BILLING_SNAPSHOT_JSON' => '{'],
        'incorrect hash' => ['SNAPSHOT_HASH' => str_repeat('a', 64)],
        'invalid version' => ['VERSION_NO' => ['1']],
        'missing change reason' => ['CHANGE_REASON' => 'UNKNOWN'],
        'invalid hash type' => ['SNAPSHOT_HASH' => ['bad']],
    ] as $case => $change) {
        $db = new Uc049ContactDb($uuid, [array_replace($profile, $change)], 1);
        $expect(409, static fn() => $reader->inspect($db, $uuid, $billing['email'], $billing), $case);
    }
    $db = new Uc049ContactDb($uuid, [$profile, $profile], 1);
    $expect(409, static fn() => $reader->inspect($db, $uuid, $billing['email'], $billing), 'duplicate profiles denied');
    $db = new Uc049ContactDb($uuid, [$profile], 1);
    $expect(409, static fn() => $reader->inspect($db, $uuid, 'wrong@example.test', $billing), 'wrong provided mailbox denied before query');
    $check($db->queries === [], 'wrong mailbox performs no SQL');
    $db = new Uc049ContactDb($uuid, [$profile], 1);
    $expect(409, static fn() => $reader->inspect($db, $uuid, $billing['email'], ['email' => $billing['email']]), 'missing frozen fiscal receiver denied');
    $check($db->queries === [], 'missing fiscal receiver performs no SQL');
} finally { restore_error_handler(); }
echo "UC049 contact reader native PDO: {$pass} PASS / {$fail} FAIL\n";
exit($fail === 0 ? 0 : 1);
