<?php

declare(strict_types=1);

require_once __DIR__ . '/../src/autoload.php';

use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\RedsysPaymentIntentRepository;
use Prisma\Sif\Service\RedsysPaymentIntentService;

final class SharedRetirementStatement extends PDOStatement
{
    public function __construct(private mixed $result, private string $state = '00000', private bool $ok = true) {}
    public function execute(?array $params = null): bool { return $this->ok; }
    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array { return $this->result; }
    public function fetch(int $mode = PDO::FETCH_DEFAULT, int $cursorOrientation = PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed { return $this->result; }
    public function fetchColumn(int $column = 0): mixed { return $this->result; }
    public function errorCode(): ?string { return $this->state; }
}

final class SharedRetirementDb extends PDO
{
    public array $queries = [];
    public function __construct(private array $responses, private bool $active = true) {}
    public function inTransaction(): bool { return $this->active; }
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        $this->queries[] = $query;
        if (!str_starts_with(trim($query), 'SELECT') || !str_contains($query, 'FOR UPDATE')
            || $this->responses === []) {
            throw new RuntimeException('Unexpected SQL: ' . $query);
        }
        return array_shift($this->responses);
    }
}

function expect(callable $run, int $code): void
{
    try { $run(); } catch (SifException $e) {
        if ($e->getCode() === $code) return;
        throw $e;
    }
    throw new RuntimeException('Expected SIF failure ' . $code);
}
function stmt(mixed $value, string $state = '00000'): SharedRetirementStatement
{
    return new SharedRetirementStatement($value, $state);
}

$service = new RedsysPaymentIntentService(new RedsysPaymentIntentRepository(), new UuidGenerator());
foreach (['PACK', 'GRUP'] as $kind) {
    $idpag = 42;
    $operation = '11111111-1111-4111-8111-111111111111';
    $snapshot = json_encode(['operation'=>['uuid'=>$operation]], JSON_THROW_ON_ERROR);
    $intent = [
        'UUID_INTENT'=>'22222222-2222-4222-8222-222222222222',
        'DS_ORDER'=>'123456789012', 'SOURCE_TYPE'=>$kind, 'IDPAG'=>$idpag,
        'SOURCE_ID'=>$kind === 'PACK' ? '7' : 'IDPAG:42|PAID_BEFORE:1000',
        'STATUS'=>'CANCELLED', 'EXPIRES_AT'=>'2020-01-01 01:00:00',
        'SNAPSHOT_JSON'=>$snapshot,
    ];
    $proof = array_intersect_key($intent, array_flip(['UUID_INTENT','DS_ORDER','SOURCE_TYPE','IDPAG','SOURCE_ID'])) + [
        'UUID_OPERATION'=>$operation, 'SNAPSHOT_SHA256'=>hash('sha256', $snapshot),
        'BANK_REFERENCE'=>'verified-bank-reference', 'BANK_EVIDENCE_SHA256'=>str_repeat('a',64),
        'VERIFIED_BY'=>'test-reviewer', 'BANK_VERIFIED_AT'=>'2020-01-01 02:00:00',
    ];
    $run = fn(SharedRetirementDb $db) => $service->assertRetiredSharedOrdersStillUnpaid($db, $kind, $idpag);
    $empty = new SharedRetirementDb([stmt([])]);
    $run($empty);
    if (count($empty->queries) !== 1 || !str_contains($empty->queries[0], 'i.IDPAG = ?')
        || str_contains($empty->queries[0], 'i.SOURCE_ID = ?')) throw new RuntimeException('Invalid scope/query');
    $prefix = fn(array $p) => [stmt([$intent]), stmt([$p]), stmt($intent)];
    $safe = new SharedRetirementDb([...$prefix($proof), ...array_fill(0,5,stmt(false))]);
    $run($safe);
    if (count($safe->queries) !== 8) throw new RuntimeException('All five bank evidence sources must be checked');
    foreach (['redsys_signed_callback_evidence','redsys_notifications','payment_transaction',
        'payment_external_receipt_claim','redsys_callback_queue'] as $offset=>$table) {
        $checks = array_fill(0,5,stmt(false));
        $checks[$offset] = stmt(1);
        $db = new SharedRetirementDb([...$prefix($proof), ...$checks]);
        expect(fn()=>$run($db),409);
        if (!str_contains(end($db->queries),$table)) throw new RuntimeException('Missing evidence gate: '.$table);
    }
    expect(fn()=>$run(new SharedRetirementDb([stmt([$intent]),stmt([])])),409);
    expect(fn()=>$run(new SharedRetirementDb([stmt([$intent]),stmt([array_replace($proof,['UUID_OPERATION'=>'other'])])])),409);
    expect(fn()=>$run(new SharedRetirementDb([stmt([$intent]),stmt([array_replace($proof,['SNAPSHOT_SHA256'=>str_repeat('f',64)])])])),409);
    expect(fn()=>$run(new SharedRetirementDb([stmt([$intent]),stmt([array_replace($proof,['VERIFIED_BY'=>'REDSYS_SIGNED_DENIAL'])])])),409);
    expect(fn()=>$run(new SharedRetirementDb([stmt([], 'HY000')])),503);
    expect(fn()=>$run(new SharedRetirementDb([stmt([$intent]),stmt([], 'HY000')])),503);
    expect(fn()=>$run(new SharedRetirementDb([...$prefix($proof),stmt(false,'HY000')])),503);
    expect(fn()=>$run(new SharedRetirementDb([],false)),409);
    echo "PASS: $kind IDPAG-wide retirement, exact proof, all bank ledgers, SQL and transaction failures\n";
}
