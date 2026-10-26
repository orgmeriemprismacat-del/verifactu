<?php

declare(strict_types=1);

/** Real codecs/hashes and PDO doubles; no SQL connection, HTTP or writes. */
require __DIR__ . '/bootstrap.php';

use Prisma\Sif\Aeat\RecordFactory;
use Prisma\Sif\Domain\HashCalculator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\{FiscalRecordPayloadBuilder, FiscalRecordUc075CancellationOrigin};
use Prisma\Sif\Tests\Support\AeatFixtures;

final class Uc075OriginStatement extends PDOStatement
{
    public array $parameters = [];
    public function __construct(private array|false $row) {}
    public function execute(?array $params = null): bool { $this->parameters = $params ?? []; return true; }
    public function fetch(int $mode = PDO::FETCH_DEFAULT, int $cursorOrientation = PDO::FETCH_ORI_NEXT,
        int $cursorOffset = 0): mixed { return $this->row; }
}
final class Uc075OriginPdo extends PDO
{
    public array $sql = [];
    public ?Uc075OriginStatement $statement = null;
    public function __construct(private array|false $row, private bool $transaction = true,
        private bool $fail = false) {}
    public function inTransaction(): bool { return $this->transaction; }
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        $this->sql[] = $query;
        if ($this->fail) { throw new PDOException('synthetic SQL failure'); }
        return $this->statement = new Uc075OriginStatement($this->row);
    }
}

$checks = 0;
$pass = static function (bool $condition, string $name) use (&$checks): void {
    if (!$condition) { throw new RuntimeException('[FAIL] ' . $name); }
    ++$checks;
    echo '[PASS] ' . $name . PHP_EOL;
};
$reject = static function (callable $run, string $name) use ($pass): void {
    try { $run(); } catch (SifException $e) { $pass($e->getCode() === 409, $name); return; }
    throw new RuntimeException('[FAIL] ' . $name . ': accepted');
};
$uuid = '00000000-0000-4000-8000-000000000075';
$invoice = ['UUID_FACTURA' => $uuid, 'NUM_VISIBLE' => '12345678/G33',
    'ESTAT_FACTURA' => 'CANCELLED', 'ESTAT_AEAT' => 'REJECTED'];
$row = static function (int $id, int $order, string $type, array $payload, ?string $previousHash = null) use ($uuid): array {
    return ['ID' => $id, 'UUID_FACTURA' => $uuid, 'FISCAL_ORDER' => $order,
        'TIPUS_REGISTRE' => $type, 'ESTAT_AEAT' => 'REJECTED',
        'HASH_FACT' => (new HashCalculator())->calculate($payload, $previousHash),
        'HASH_FACT_ANT' => $previousHash, 'PAYLOAD_JSON' => json_encode($payload, JSON_THROW_ON_ERROR)];
};
$fixture = static function (string $type = 'ALTA') use ($row, $uuid, $invoice): array {
    $original = AeatFixtures::snapshot();
    if ($type === 'SUBSANACIO') {
        $fields = $original['record'];
        $fields['DescripcionOperacion'] = 'Correcció sintètica anterior';
        $original = (new RecordFactory())->correct($original, $fields, $original, 'SUBSANACION',
            new DateTimeImmutable('2026-10-26T11:00:00+01:00'));
    }
    $sourcePayload = ['uuid_factura' => $uuid, 'fiscal_order' => 1, 'type' => 'F1', 'aeat' => $original];
    if ($type === 'SUBSANACIO') { $sourcePayload['record_type'] = $type; }
    $source = $row(1, 1, $type, $sourcePayload);
    $cancel = (new RecordFactory())->cancel($original, $original, 'NORMAL',
        new DateTimeImmutable('2026-10-26T12:00:00+01:00'));
    $previousPayload = ['uuid_factura' => $uuid, 'fiscal_order' => 2, 'record_type' => 'ANULACIO',
        'aeat' => $cancel, 'aeat_original' => $original];
    $previous = $row(2, 2, 'ANULACIO', $previousPayload, $source['HASH_FACT']);
    $previous['QUEUE_STATUS'] = 'SENT'; $previous['QUEUE_ATTEMPTS'] = 1;
    $payload = (new FiscalRecordPayloadBuilder())->cancellation($invoice, $previous,
        ['reason' => 'SYNTHETIC_ONLY', 'reference' => 'UC075-SYNTHETIC', 'cancellation_mode' => 'RECHAZO_PREVIO']);
    return [$source, $previous, $payload, $original];
};
$restore = static fn (PDO $db, array $previous, array $payload): array =>
    (new FiscalRecordUc075CancellationOrigin())->restore($db, $invoice, $previous, $payload);

foreach (['ALTA', 'SUBSANACIO'] as $type) {
    [$source, $previous, $payload, $original] = $fixture($type);
    $db = new Uc075OriginPdo($source);
    $fixed = $restore($db, $previous, $payload);
    $pass($fixed['aeat_original'] === $original, $type . ' source recovered');
    $before = $payload; $after = $fixed;
    unset($before['aeat_original'], $after['aeat_original']);
    $pass($before === $after, $type . ' predecessor/request/approval fields preserved');
    $pass(count($db->sql) === 1 && str_contains($db->sql[0], 'FOR UPDATE')
        && str_contains($db->sql[0], "TIPUS_REGISTRE IN ('ALTA', 'SUBSANACIO')")
        && $db->statement?->parameters === [$uuid, 2], $type . ' source query is scoped and locked');
}
[$source, $previous, $payload] = $fixture();
$reject(fn () => $restore(new Uc075OriginPdo($source, false), $previous, $payload), 'transaction required');
$reject(fn () => $restore(new Uc075OriginPdo(false), $previous, $payload), 'missing ALTA rejected');
$foreign = $source; $foreign['UUID_FACTURA'] = 'other-invoice';
$reject(fn () => $restore(new Uc075OriginPdo($foreign), $previous, $payload), 'foreign source invoice rejected');
$future = $source; $future['FISCAL_ORDER'] = 3;
$reject(fn () => $restore(new Uc075OriginPdo($future), $previous, $payload), 'source after cancellation rejected');
$corrupt = $source; $corrupt['HASH_FACT'] = str_repeat('a', 64);
$reject(fn () => $restore(new Uc075OriginPdo($corrupt), $previous, $payload), 'source internal hash checked');
$corrupt = $previous; $corrupt['HASH_FACT'] = str_repeat('a', 64);
$reject(fn () => $restore(new Uc075OriginPdo($source), $corrupt, $payload), 'rejected predecessor internal hash checked');
$sourcePayload = json_decode($source['PAYLOAD_JSON'], true, 512, JSON_THROW_ON_ERROR);
$sourcePayload['aeat']['record']['DescripcionOperacion'] = 'Different source after approval';
$sourcePayload['aeat'] = (new RecordFactory())->freeze('RegistroAlta', $sourcePayload['aeat']['header'],
    $sourcePayload['aeat']['record'], null, new DateTimeImmutable('2024-01-01T19:20:30+01:00'));
$changed = $row(1, 1, 'ALTA', $sourcePayload);
$reject(fn () => $restore(new Uc075OriginPdo($changed), $previous, $payload), 'rehashing source cannot replace frozen ALTA');
$priorPayload = json_decode($previous['PAYLOAD_JSON'], true, 512, JSON_THROW_ON_ERROR);
unset($priorPayload['aeat_original']);
$missingOrigin = $row(2, 2, 'ANULACIO', $priorPayload, $source['HASH_FACT']);
$reject(fn () => $restore(new Uc075OriginPdo($source), $missingOrigin, $payload), 'missing frozen source rejected');
$sourcePayload = json_decode($source['PAYLOAD_JSON'], true, 512, JSON_THROW_ON_ERROR);
$sourcePayload['aeat']['record']['Huella'] = str_repeat('A', 64);
$badHuella = $row(1, 1, 'ALTA', $sourcePayload);
try { $restore(new Uc075OriginPdo($badHuella), $previous, $payload); throw new LogicException('accepted'); }
catch (RuntimeException $e) { $pass(!$e instanceof LogicException, 'AEAT huella validated independently of internal hash'); }
foreach ([['record_type' => 'SUBSANACIO']] as $changes) {
    $other = array_replace($payload, $changes);
    $db = new Uc075OriginPdo(false, false, true);
    $pass($restore($db, $previous, $other) === $other && $db->sql === [], 'unrelated mode remains unchanged');
}
$originalPayload = json_decode($source['PAYLOAD_JSON'], true, 512, JSON_THROW_ON_ERROR);
$normal = (new FiscalRecordPayloadBuilder())->cancellation($invoice, $source,
    ['reason' => 'SYNTHETIC_ONLY', 'cancellation_mode' => 'NORMAL']);
$normalDb = new Uc075OriginPdo(false);
$pass($restore($normalDb, $source, $normal) === $normal && $normalDb->sql === [],
    'ordinary cancellation verifies real source without another lookup');
$corruptSource = $source; $corruptSource['HASH_FACT'] = str_repeat('a', 64);
$reject(fn () => $restore(new Uc075OriginPdo(false), $corruptSource, $normal),
    'ordinary cancellation validates predecessor internal hash');
$normal['aeat_original']['record']['Huella'] = str_repeat('A', 64);
try { $restore(new Uc075OriginPdo(false), $source, $normal); throw new LogicException('accepted'); }
catch (RuntimeException $e) { $pass(!$e instanceof LogicException, 'ordinary cancellation validates AEAT huella'); }
try { $restore(new Uc075OriginPdo($source, true, true), $previous, $payload); throw new LogicException('accepted'); }
catch (PDOException $e) { $pass($e->getMessage() === 'synthetic SQL failure', 'SQL failures remain technical exceptions'); }
echo "UC-075 cancellation origin: {$checks} PASS / 0 FAIL; PDO simulated, no MySQL/HTTP\n";
