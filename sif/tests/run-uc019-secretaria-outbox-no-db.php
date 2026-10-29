<?php

declare(strict_types=1);

require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Repository\NotificationOutboxRepository;
use Prisma\Sif\Service\UsocSecretaryNotificationPlan;
use Prisma\Sif\Service\UsocSecretaryNotificationService;

final class Uc019OutboxSpyPdo extends PDO
{
    public bool $transaction = false;
    public int $insertions = 0;
    public ?array $message = null;
    public array $writes = [];
    public array $journal;
    public array $web;
    public string $mode;

    public function __construct(string $mode = 'SIF')
    {
        $this->mode = $mode;
        $this->journal = [
            'REQUEST_ID' => '123e4567-e89b-42d3-a456-426614174000',
            'ACTOR_ID' => 'secretaria.1', 'ID_INSC' => 101,
            'DESIRED_VALID_DESC' => 1, 'STATE' => 'COMMITTED',
        ];
        $this->web = [
            'ID' => 101, 'IDPAG' => 202,
            'CORREU' => 'student@example.com',
            'TIPUS_DESC' => 4, 'VALID_DESC' => 1,
            'USOC_PAYMENT_MODEL' => 'AFFILIATE_DISCOUNT', 'ENTITAT' => '',
        ];
    }

    public function inTransaction(): bool { return $this->transaction; }
    public function beginTransaction(): bool { $this->transaction = true; return true; }
    public function commit(): bool { $this->transaction = false; return true; }
    public function rollBack(): bool { $this->transaction = false; return true; }
    public function prepare(string $sql, array $options = []): PDOStatement|false
    {
        if ($this->mode === 'WEB' && str_contains($sql, 'FROM inscripcions')) {
            return new Uc019OutboxSpyStmt($this, 'web');
        }
        if ($this->mode === 'SIF' && str_contains($sql, 'FROM usoc_validation_decision')) {
            return new Uc019OutboxSpyStmt($this, 'journal');
        }
        if ($this->mode === 'SIF' && str_contains($sql, 'FROM notification_outbox')) {
            return new Uc019OutboxSpyStmt($this, 'lookup');
        }
        if ($this->mode === 'SIF' && str_contains($sql, 'INSERT INTO notification_outbox')) {
            return new Uc019OutboxSpyStmt($this, 'insert');
        }
        throw new RuntimeException('Unexpected statement: ' . $sql);
    }
}
final class Uc019OutboxSpyStmt extends PDOStatement
{
    private mixed $params = null;
    public function __construct(private Uc019OutboxSpyPdo $db, private string $kind) {}
    public function execute(?array $params = null): bool
    {
        $this->params = $params;
        if ($this->kind === 'insert') {
            $this->db->insertions++;
            $this->db->message = [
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
        if ($this->kind === 'web') return [$this->db->web];
        if ($this->kind === 'lookup') {
            $row = $this->fetch($mode);
            return is_array($row) ? [$row] : [];
        }
        throw new RuntimeException('Unexpected fetchAll');
    }
    public function fetch(int $mode = PDO::FETCH_DEFAULT, int $cursorOrientation = PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed
    {
        if ($this->kind === 'journal') return $this->db->journal;
        if ($this->kind === 'lookup') {
            if ($this->db->message === null) return false;
            return $this->db->message['IDEMPOTENCY_KEY'] === ($this->params[0] ?? null)
                ? $this->db->message : false;
        }
        throw new RuntimeException('Unexpected fetch');
    }
}

$passed = 0;
$assert = static function (bool $value, string $label) use (&$passed): void {
    if (!$value) throw new RuntimeException('FAIL: ' . $label);
    $passed++;
};
$refuse = static function (callable $run, string $label) use ($assert): void {
    try { $run(); } catch (SifException $error) {
        $assert($error->getCode() === 409 || $error->getCode() === 422, $label);
        return;
    }
    throw new RuntimeException('FAIL: accepted invalid ' . $label);
};
$request = '123e4567-e89b-42d3-a456-426614174000';
$sif = new Uc019OutboxSpyPdo('SIF');
$web = new Uc019OutboxSpyPdo('WEB');
$service = new UsocSecretaryNotificationService(
    new NotificationOutboxRepository(new UuidGenerator()),
    new UsocSecretaryNotificationPlan()
);
$first = $service->enqueueCommitted($sif, $web, $request, 'secretaria.1', 101, 1);
$assert(($first['status'] ?? null) === 'PENDING', 'outbox inserted');
$assert(($first['idempotency_reused'] ?? true) === false, 'first insert');
$assert($sif->insertions === 1, 'insert once');
$assert(!$sif->inTransaction(), 'transaction committed');
$assert(($first['payment_link_created'] ?? true) === false, 'no implicit bearer link');
$assert($sif->message['UUID_PAYMENT'] === null && $sif->message['UUID_FACTURA'] === null, 'no fiscal or payment fiction');
$payload = json_decode((string) $sif->message['PAYLOAD_JSON'], true, 32, JSON_THROW_ON_ERROR);
$assert(!isset($payload['email']) && !isset($payload['payment_url']), 'no PII or URL in payload');
$again = $service->enqueueCommitted($sif, $web, $request, 'secretaria.1', 101, 1);
$assert($again['idempotency_reused'] === true, 'idempotent');
$assert($again['uuid_notification'] === $first['uuid_notification'], 'replay same notice');
$assert($sif->insertions === 1, 'replay no second row');

$sif->journal['STATE'] = 'REQUESTED';
$refuse(static fn () => $service->enqueueCommitted($sif, $web, $request, 'secretaria.1', 101, 1), 'no send before COMMITTED');
$sif->journal['STATE'] = 'COMMITTED';
$web->web['CORREU'] = 'other@example.com';
$refuse(static fn () => $service->enqueueCommitted($sif, $web, $request, 'secretaria.1', 101, 1), 'recipient drift');
$web->web['CORREU'] = 'student@example.com';
$web->web['VALID_DESC'] = 2;
$refuse(static fn () => $service->enqueueCommitted($sif, $web, $request, 'secretaria.1', 101, 1), 'state drift');
$web->web['VALID_DESC'] = 1;
$refuse(static fn () => $service->enqueueCommitted($sif, $web, $request, 'another-actor', 101, 1), 'actor mismatch');
$web->web['USOC_PAYMENT_MODEL'] = 'ENTITY_FINANCING';
$web->web['ENTITAT'] = '';
$refuse(static fn () => $service->enqueueCommitted($sif, $web, $request, 'secretaria.1', 101, 1), 'financed without USOC entity');
$assert($sif->insertions === 1, 'negative cases no write');
echo "UC019 durable decision notices: {$passed} PASS / 0 FAIL\n";
