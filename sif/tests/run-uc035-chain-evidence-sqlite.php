<?php

declare(strict_types=1);

/**
 * UC035 global scan + redacted evidence. Native PHP, SQLite :memory: fixtures.
 * Synthetic CREATE TABLE statements are not migrations. No application config,
 * external service, real invoice, MySQL or hosting environment is accessed.
 */
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Aeat\RecordFactory;
use Prisma\Sif\Aeat\RecordHash;
use Prisma\Sif\Domain\HashCalculator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\FiscalAuditChainVerifier;
use Prisma\Sif\Service\FiscalAuditEvidenceProjector;
use Prisma\Sif\Service\FiscalAuditReadProjector;

if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) {
    fwrite(STDERR, "NO EXECUTAT: native PDO SQLite is required.\n");
    exit(2);
}

final class Uc035ChainFaultStatement extends PDOStatement
{
    protected function __construct(private Uc035ChainTestPdo $owner) {}

    public function execute(?array $params = null): bool
    {
        if ($this->owner->fault === 'execute_false' && str_contains($this->queryString, $this->owner->target)) {
            return false;
        }
        return parent::execute($params);
    }

    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array
    {
        if ($this->owner->fault === 'fetch_throw' && str_contains($this->queryString, $this->owner->target)) {
            throw new PDOException('PRIVATE_SYNTHETIC_SQL_ERROR');
        }
        return parent::fetchAll($mode, ...$args);
    }

    public function errorCode(): ?string
    {
        if ($this->owner->fault === 'fetch_error' && str_contains($this->queryString, $this->owner->target)) {
            return 'HY000';
        }
        return parent::errorCode();
    }
}

final class Uc035ChainTestPdo extends PDO
{
    public array $queries = [];
    public int $failPrepareAt = 0;
    public int $prepareCount = 0;
    public string $fault = '';
    public string $target = '';
    public bool $transactionFault = false;

    public function __construct()
    {
        parent::__construct('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $this->setAttribute(PDO::ATTR_STATEMENT_CLASS, [Uc035ChainFaultStatement::class, [$this]]);
    }

    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        $this->queries[] = $query;
        ++$this->prepareCount;
        if ($this->failPrepareAt === $this->prepareCount) return false;
        return parent::prepare($query, $options);
    }

    public function exec(string $statement): int|false
    {
        $this->queries[] = $statement;
        return parent::exec($statement);
    }

    public function inTransaction(): bool
    {
        if ($this->transactionFault) throw new PDOException('PRIVATE_TRANSACTION_STATE_ERROR');
        return parent::inTransaction();
    }
}

function uc035CESame(mixed $expected, mixed $actual): void
{
    if ($expected !== $actual) {
        throw new RuntimeException('Expected ' . var_export($expected, true) . ', actual ' . var_export($actual, true));
    }
}

function uc035CEHas(string $code, array $list): void
{
    if (!in_array($code, $list, true)) throw new RuntimeException('Expected fixed code ' . $code);
}

function uc035CEJson(array $value): string
{
    return json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION);
}

function uc035CERecord(string $id, string $order, string $uuid, string $number,
    string $kind, ?array $previous, bool $aeat): array
{
    $payload = ['uuid_factura' => $uuid, 'num_visible' => $number, 'fiscal_order' => $order,
        'record_type' => $kind, 'type' => 'F1',
        'billing' => ['name' => 'PRIVATE_PERSON', 'nif' => 'PRIVATE_NIF', 'email' => 'private@example.test'],
        'totals' => ['import_base' => '50.00', 'discount' => '5.00', 'taxable_base' => '45.00',
            'iva_import' => '9.45', 'total' => '54.45'],
        'lines' => [['description' => 'PRIVATE_PARTICIPANT', 'medical_evidence' => 'PRIVATE_MEDICAL']],
        'fiscal_snapshot' => ['invoice' => ['issued_at' => '2026-10-28T10:00:00+01:00',
            'billing' => ['nif' => 'PRIVATE_NIF']], 'issuer' => ['name' => 'PRIVATE_ISSUER']],
        'secret' => 'PRIVATE_TOKEN', 'xml' => '<PRIVATE_XML_NOT_STORED/>'];
    if ($aeat) {
        $type = $kind === 'ANULACIO' ? 'RegistroAnulacion' : 'RegistroAlta';
        $suffix = $kind === 'ANULACIO' ? 'Anulada' : '';
        $previousPayload = $previous === null ? null : json_decode($previous['PAYLOAD_JSON'], true, 512, JSON_THROW_ON_ERROR);
        $record = [
            'IDFactura' => ['IDEmisorFactura' . $suffix => 'A12345678',
                'NumSerieFactura' . $suffix => $number, 'FechaExpedicionFactura' . $suffix => '28-10-2026'],
            'TipoFactura' => 'F1', 'CuotaTotal' => '9.45', 'ImporteTotal' => '54.45',
            'NombreRazonEmisor' => 'PRIVATE_AEAT_NAME', 'DescripcionOperacion' => 'PRIVATE_DESCRIPTION',
            'Encadenamiento' => $previous === null ? ['PrimerRegistro' => 'S'] : [
                'RegistroAnterior' => (new RecordFactory())->identity($previousPayload['aeat'])
                    + ['Huella' => $previousPayload['aeat']['record']['Huella']],
            ],
            'FechaHoraHusoGenRegistro' => '2026-10-28T10:00:00+01:00', 'TipoHuella' => '01',
        ];
        if ($kind === 'SUBSANACIO') $record['Subsanacion'] = 'S';
        $record['Huella'] = (new RecordHash())->calculate($type, $record);
        $payload['aeat'] = ['type' => $type, 'header' => ['ObligadoEmision' => ['NIF' => 'A12345678']],
            'record' => $record];
    }
    $previousHash = $previous['HASH_FACT'] ?? null;
    return ['ID' => $id, 'UUID_FACTURA' => $uuid, 'FISCAL_ORDER' => $order,
        'TIPUS_REGISTRE' => $kind, 'HASH_FACT' => (new HashCalculator())->calculate($payload, $previousHash),
        'HASH_FACT_ANT' => $previousHash, 'PAYLOAD_JSON' => uc035CEJson($payload),
        'AEAT_RESPONSE_JSON' => null, 'ESTAT_AEAT' => 'PENDING',
        'DATE_CREATED' => '2026-10-28 10:00:00', 'DATE_SENT' => null, 'XML_PAYLOAD' => null];
}

function uc035CEFixture(int $count = 4, bool $aeat = true): array
{
    $db = new Uc035ChainTestPdo();
    $db->exec('CREATE TABLE factura (UUID_FACTURA TEXT PRIMARY KEY, NUM_VISIBLE TEXT,
        ESTAT_FACTURA TEXT, ESTAT_COBRAMENT TEXT, ESTAT_AEAT TEXT)');
    // Keys deliberately have no UNIQUE constraint so corruption can be tested.
    $db->exec('CREATE TABLE factura_registres (ID INTEGER, UUID_FACTURA TEXT, FISCAL_ORDER INTEGER,
        TIPUS_REGISTRE TEXT, HASH_FACT TEXT, HASH_FACT_ANT TEXT, PAYLOAD_JSON TEXT,
        AEAT_RESPONSE_JSON TEXT, ESTAT_AEAT TEXT, DATE_CREATED TEXT, DATE_SENT TEXT, XML_PAYLOAD TEXT)');
    $db->exec('CREATE TABLE fiscal_chain_state (ID INTEGER PRIMARY KEY, LAST_FISCAL_ORDER INTEGER, LAST_HASH TEXT)');
    $invoice = $db->prepare('INSERT OR IGNORE INTO factura VALUES (?, ?, ?, ?, ?)');
    $insert = $db->prepare('INSERT INTO factura_registres VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
    $previous = null;
    $rows = [];
    for ($number = 1; $number <= $count; ++$number) {
        $identity = $number === $count || ($count === 4 && $number === 3) ? 1 : $number;
        $uuid = sprintf('%08x-1111-4111-8111-111111111111', $identity);
        $visible = 'A2026/' . str_pad((string) $identity, 6, '0', STR_PAD_LEFT);
        $kind = $count === 4 && $number === 3 ? 'ANULACIO'
            : ($count === 4 && $number === 4 ? 'SUBSANACIO' : 'ALTA');
        $row = uc035CERecord((string) $number, (string) $number, $uuid, $visible, $kind, $previous, $aeat);
        $invoice->execute([$uuid, $visible, 'ISSUED', 'PENDING', 'PENDING']);
        $insert->execute(array_values($row));
        $rows[] = $row;
        $previous = $row;
    }
    $db->prepare('INSERT INTO fiscal_chain_state VALUES (1, ?, ?)')->execute([$count, $previous['HASH_FACT'] ?? null]);
    $db->queries = [];
    $db->prepareCount = 0;
    return [$db, $rows];
}

function uc035CEVerify(Uc035ChainTestPdo $db): array
{
    $db->beginTransaction();
    try {
        $result = (new FiscalAuditChainVerifier())->verify($db);
        uc035CESame(true, $db->inTransaction());
        return $result;
    } finally {
        if ($db->inTransaction()) $db->rollBack();
    }
}

function uc035CEError(callable $run): void
{
    try {
        $run();
    } catch (SifException $error) {
        uc035CESame(503, $error->getCode());
        uc035CESame(false, str_contains($error->getMessage(), 'PRIVATE_'));
        return;
    }
    throw new RuntimeException('Expected controlled 503 without a partial report');
}

function uc035CECodes(array $result): array
{
    return array_column($result['issues'], 'code');
}

$tests = [];
$tests['global ALTA, other invoice, ANULACIO, SUBSANACIO are verified without writes'] = static function (): void {
    [$db] = uc035CEFixture();
    $report = uc035CEVerify($db);
    uc035CESame('PASS', $report['status']);
    uc035CESame('GLOBAL_SNAPSHOT', $report['scope']);
    uc035CESame(true, $report['complete']);
    uc035CESame(true, $report['full_chain_verified']);
    uc035CESame('4', $report['record_count']);
    uc035CESame('0', $report['issue_count']);
    uc035CESame([], $report['issues']);
    uc035CESame(false, $report['issues_truncated']);
    foreach ($db->queries as $sql) uc035CESame(1, preg_match('/^\s*SELECT\b/i', $sql));
};
$tests['405 rows cross internal batches of 200 in one caller transaction'] = static function (): void {
    [$db] = uc035CEFixture(405, false);
    $report = uc035CEVerify($db);
    uc035CESame('PASS', $report['status']);
    uc035CESame('405', $report['record_count']);
    uc035CESame(true, $report['complete']);
    uc035CESame(3, count(array_filter($db->queries, static fn (string $sql): bool => str_contains($sql, 'LIMIT 200'))));
    uc035CEHas('AEAT_HASH_NOT_AVAILABLE', $report['warnings']);
};
$tests['exactly 400 rows require the final empty batch before completion'] = static function (): void {
    [$db] = uc035CEFixture(400, false);
    $report = uc035CEVerify($db);
    uc035CESame('400', $report['record_count']);
    uc035CESame(true, $report['complete']);
    uc035CESame(3, count(array_filter($db->queries, static fn (string $sql): bool => str_contains($sql, 'LIMIT 200'))));
};
$tests['global scan finds corruption outside selected invoice and all its immediate neighbours'] = static function (): void {
    [$db, $rows] = uc035CEFixture(405, false);
    $a = $rows[0];
    $last = $rows[404] + ['PREVIOUS_FISCAL_ORDER' => '404', 'PREVIOUS_RECORD_HASH' => $rows[403]['HASH_FACT'],
        'PREVIOUS_RECORD_PREVIOUS_HASH' => $rows[403]['HASH_FACT_ANT'], 'PREVIOUS_PAYLOAD_JSON' => $rows[403]['PAYLOAD_JSON']];
    $local = (new FiscalAuditReadProjector())->project([
        'invoice' => ['UUID_FACTURA' => $a['UUID_FACTURA'], 'NUM_VISIBLE' => 'A2026/000001',
            'ESTAT_FACTURA' => 'ISSUED', 'ESTAT_COBRAMENT' => 'PENDING', 'ESTAT_AEAT' => 'PENDING'],
        'records' => [$a, $last], 'queues' => [], 'attempts' => [],
        'chain_head' => ['LAST_FISCAL_ORDER' => '405', 'LAST_HASH' => $last['HASH_FACT']], 'latest_record' => $last,
    ]);
    uc035CESame('PASS', $local['chain']['status']);
    $db->exec("UPDATE factura_registres SET PAYLOAD_JSON = '{}' WHERE FISCAL_ORDER = 50");
    $report = uc035CEVerify($db);
    uc035CESame('FAIL', $report['status']);
    uc035CESame(true, $report['complete']);
    uc035CESame(false, $report['full_chain_verified']);
    uc035CEHas('PAYLOAD_HASH_INVALID', uc035CECodes($report));
    uc035CESame(true, in_array('50', array_column($report['issues'], 'fiscal_order'), true));
};
$tests['missing global order remains a gap instead of a successful shorter chain'] = static function (): void {
    [$db] = uc035CEFixture(20, false);
    $db->exec('DELETE FROM factura_registres WHERE FISCAL_ORDER = 7');
    $report = uc035CEVerify($db);
    uc035CESame('19', $report['record_count']);
    uc035CESame(true, $report['complete']);
    uc035CESame('FAIL', $report['status']);
    uc035CEHas('GLOBAL_FISCAL_ORDER_GAP', uc035CECodes($report));
    uc035CEHas('GLOBAL_PREVIOUS_LINK_INVALID', uc035CECodes($report));
};
$tests['missing tail 30 through 36 fails until identical original records are restored'] = static function (): void {
    // SQLite fixture only; the captured head is never changed.
    [$db, $rows] = uc035CEFixture(36);
    $original = $db->query('SELECT LAST_FISCAL_ORDER, LAST_HASH FROM fiscal_chain_state')->fetch(PDO::FETCH_ASSOC);
    $db->exec('DELETE FROM factura_registres WHERE FISCAL_ORDER >= 30');
    $report = uc035CEVerify($db);
    uc035CESame('29', $report['record_count']);
    uc035CESame('FAIL', $report['status']);
    uc035CESame(false, $report['full_chain_verified']);
    uc035CEHas('CHAIN_HEAD_MISMATCH', uc035CECodes($report));
    $insert = $db->prepare('INSERT INTO factura_registres VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
    foreach (array_slice($rows, 29) as $row) {
        $insert->execute(array_values($row));
    }
    $report = uc035CEVerify($db);
    uc035CESame('36', $report['record_count']);
    uc035CESame('PASS', $report['status']);
    uc035CESame(true, $report['full_chain_verified']);
    uc035CESame($original, $db->query('SELECT LAST_FISCAL_ORDER, LAST_HASH FROM fiscal_chain_state')->fetch(PDO::FETCH_ASSOC));
};
$tests['duplicate order spanning the batch boundary is read and diagnosed'] = static function (): void {
    [$db] = uc035CEFixture(405, false);
    $db->exec('UPDATE factura_registres SET FISCAL_ORDER = 200 WHERE ID = 201');
    $report = uc035CEVerify($db);
    uc035CESame('405', $report['record_count']);
    uc035CESame('FAIL', $report['status']);
    uc035CEHas('DUPLICATE_OR_UNORDERED_FISCAL_ORDER', uc035CECodes($report));
};
$tests['duplicate record IDs at different orders are diagnosed'] = static function (): void {
    [$db] = uc035CEFixture(205, false);
    $db->exec('UPDATE factura_registres SET ID = 5 WHERE FISCAL_ORDER = 204');
    $report = uc035CEVerify($db);
    uc035CESame('205', $report['record_count']);
    uc035CESame('FAIL', $report['status']);
    uc035CEHas('DUPLICATE_RECORD_ID', uc035CECodes($report));
};
$tests['duplicate identical keys omitted by keyset cannot claim complete verification'] = static function (): void {
    [$db] = uc035CEFixture(200, false);
    $db->exec('INSERT INTO factura_registres SELECT * FROM factura_registres WHERE ID = 200');
    $report = uc035CEVerify($db);
    uc035CESame('FAIL', $report['status']);
    uc035CESame(false, $report['complete']);
    uc035CESame(false, $report['full_chain_verified']);
    uc035CEHas('GLOBAL_RECORD_COUNT_MISMATCH', uc035CECodes($report));
};
$tests['record with no real invoice does not borrow identity from its payload'] = static function (): void {
    [$db, $rows] = uc035CEFixture(8, false);
    $db->prepare('DELETE FROM factura WHERE UUID_FACTURA = ?')->execute([$rows[3]['UUID_FACTURA']]);
    $report = uc035CEVerify($db);
    uc035CESame('FAIL', $report['status']);
    uc035CEHas('INVOICE_IDENTITY_INVALID', uc035CECodes($report));
    uc035CEHas('FROZEN_RECORD_IDENTITY_INVALID', uc035CECodes($report));
};
$tests['unknown payload UUID is detected even with a recomputed own digest'] = static function (): void {
    [$db, $rows] = uc035CEFixture(8, false);
    $payload = json_decode($rows[3]['PAYLOAD_JSON'], true, 512, JSON_THROW_ON_ERROR);
    $payload['uuid_factura'] = 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa';
    $hash = (new HashCalculator())->calculate($payload, $rows[3]['HASH_FACT_ANT']);
    $db->prepare('UPDATE factura_registres SET PAYLOAD_JSON = ?, HASH_FACT = ? WHERE ID = 4')
        ->execute([uc035CEJson($payload), $hash]);
    $report = uc035CEVerify($db);
    uc035CEHas('FROZEN_RECORD_IDENTITY_INVALID', uc035CECodes($report));
    uc035CESame('FAIL', $report['status']);
};
$tests['wrong head hash is global failure even when every local record is intact'] = static function (): void {
    [$db] = uc035CEFixture();
    $db->prepare('UPDATE fiscal_chain_state SET LAST_HASH = ?')->execute([str_repeat('f', 64)]);
    $report = uc035CEVerify($db);
    uc035CEHas('CHAIN_HEAD_MISMATCH', uc035CECodes($report));
    uc035CESame('FAIL', $report['status']);
};
$tests['missing or stale head cannot produce PASS'] = static function (): void {
    foreach (['DELETE FROM fiscal_chain_state', 'UPDATE fiscal_chain_state SET LAST_FISCAL_ORDER = 2'] as $sql) {
        [$db] = uc035CEFixture();
        $db->exec($sql);
        $report = uc035CEVerify($db);
        uc035CESame('FAIL', $report['status']);
        uc035CESame(false, $report['full_chain_verified']);
    }
};
$tests['coherent empty chain with zero head or no head is NOT_APPLICABLE'] = static function (): void {
    foreach ([false, true] as $missing) {
        [$db] = uc035CEFixture(0);
        if ($missing) $db->exec('DELETE FROM fiscal_chain_state');
        $report = uc035CEVerify($db);
        uc035CESame('NOT_APPLICABLE', $report['status']);
        uc035CESame('0', $report['record_count']);
        uc035CESame(true, $report['complete']);
        uc035CESame(false, $report['full_chain_verified']);
    }
};
$tests['empty chain with nonzero or invalid head is a visible failure'] = static function (): void {
    [$db] = uc035CEFixture(0);
    $db->exec('UPDATE fiscal_chain_state SET LAST_FISCAL_ORDER = 10');
    $report = uc035CEVerify($db);
    uc035CESame('FAIL', $report['status']);
    uc035CEHas('CHAIN_HEAD_MISMATCH', uc035CECodes($report));
};
$tests['malformed AEAT huella fails instead of being reclassified as missing'] = static function (): void {
    [$db, $rows] = uc035CEFixture();
    $payload = json_decode($rows[2]['PAYLOAD_JSON'], true, 512, JSON_THROW_ON_ERROR);
    $payload['aeat']['record']['Huella'] = str_repeat('A', 64);
    $db->prepare('UPDATE factura_registres SET PAYLOAD_JSON = ?, HASH_FACT = ? WHERE ID = 3')
        ->execute([uc035CEJson($payload), (new HashCalculator())->calculate($payload, $rows[2]['HASH_FACT_ANT'])]);
    $report = uc035CEVerify($db);
    uc035CESame('FAIL', $report['status']);
    uc035CEHas('AEAT_HASH_OR_IDENTITY_INVALID', uc035CECodes($report));
};
$tests['issues are bounded but total count and final scan include all damaged rows'] = static function (): void {
    [$db] = uc035CEFixture(225, false);
    $db->exec("UPDATE factura_registres SET PAYLOAD_JSON = '{PRIVATE_BROKEN'");
    $report = uc035CEVerify($db);
    uc035CESame('225', $report['record_count']);
    uc035CESame(100, count($report['issues']));
    uc035CESame(true, $report['issues_truncated']);
    uc035CESame(true, ctype_digit($report['issue_count']));
    uc035CESame(true, strlen($report['issue_count']) > 3 || strcmp($report['issue_count'], '100') > 0);
    uc035CESame(true, $report['complete']);
    $encoded = json_encode($report, JSON_THROW_ON_ERROR);
    foreach (['PRIVATE_', 'UUID_FACTURA', 'NUM_VISIBLE', 'A2026', 'PAYLOAD_JSON', 'A12345678'] as $private) {
        uc035CESame(false, str_contains($encoded, $private));
    }
};
$tests['BIGINT orders are exact in evidence, never a rounded numeric cursor'] = static function (): void {
    [$db, $rows] = uc035CEFixture(1, false);
    $order = '9007199254740993';
    $payload = json_decode($rows[0]['PAYLOAD_JSON'], true, 512, JSON_THROW_ON_ERROR);
    $payload['fiscal_order'] = $order;
    $hash = (new HashCalculator())->calculate($payload, null);
    $db->prepare('UPDATE factura_registres SET FISCAL_ORDER = ?, PAYLOAD_JSON = ?, HASH_FACT = ?')
        ->execute([$order, uc035CEJson($payload), $hash]);
    $db->prepare('UPDATE fiscal_chain_state SET LAST_FISCAL_ORDER = ?, LAST_HASH = ?')->execute([$order, $hash]);
    $report = uc035CEVerify($db);
    uc035CESame($order, $report['head']['LAST_FISCAL_ORDER']);
    uc035CESame($order, $report['issues'][0]['fiscal_order']);
    uc035CESame('FAIL', $report['status']);
};
$tests['transaction is required before the first SELECT'] = static function (): void {
    [$db] = uc035CEFixture();
    uc035CEError(static fn (): array => (new FiscalAuditChainVerifier())->verify($db));
    uc035CESame([], $db->queries);
};
$tests['a second batch SQL failure throws 503, never a first-page PASS'] = static function (): void {
    [$db] = uc035CEFixture(405, false);
    $db->failPrepareAt = 5;
    uc035CEError(static fn (): array => uc035CEVerify($db));
};
$tests['unavailable transaction state returns controlled 503 without private driver errors'] = static function (): void {
    [$db] = uc035CEFixture();
    $db->beginTransaction();
    $db->transactionFault = true;
    try {
        uc035CEError(static fn (): array => (new FiscalAuditChainVerifier())->verify($db));
        uc035CESame([], $db->queries);
    } finally {
        $db->transactionFault = false;
        $db->rollBack();
    }
};
foreach (['execute_false', 'fetch_error', 'fetch_throw'] as $fault) {
    $tests['SQL boundary ' . $fault . ' is controlled and never returns a partial report'] = static function () use ($fault): void {
        [$db] = uc035CEFixture();
        $db->fault = $fault;
        $db->target = 'FROM factura_registres r';
        uc035CEError(static fn (): array => uc035CEVerify($db));
    };
}
$tests['missing source table is unavailable instead of an empty chain'] = static function (): void {
    [$db] = uc035CEFixture();
    $db->exec('DROP TABLE factura_registres');
    uc035CEError(static fn (): array => uc035CEVerify($db));
};
$tests['evidence contains exact stored byte hashes and safe frozen fields'] = static function (): void {
    [, $rows] = uc035CEFixture();
    $row = $rows[3];
    $row['AEAT_RESPONSE_JSON'] = '{ "status" : "REJECTED", "private" : "PRIVATE_RESPONSE" }';
    $data = (new FiscalAuditEvidenceProjector())->project($row);
    uc035CESame('uc035.evidence.v1', $data['contract_version']);
    uc035CESame(hash('sha256', $row['PAYLOAD_JSON']), $data['payload']['sha256']);
    uc035CESame((string) strlen($row['PAYLOAD_JSON']), $data['payload']['byte_count']);
    uc035CESame(hash('sha256', $row['AEAT_RESPONSE_JSON']), $data['response']['sha256']);
    uc035CESame('AEAT_RESPONSE_JSON', $data['response']['source']);
    uc035CESame('SUBSANACIO', $data['payload']['record_type']);
    uc035CESame('4', $data['payload']['fiscal_order']);
    uc035CESame('54.45', $data['payload']['totals']['total']);
    uc035CESame('1', $data['payload']['line_count']);
    uc035CESame('2026-10-28T10:00:00+01:00', $data['payload']['issued_at']);
    uc035CESame('RECORDED', $data['aeat']['status']);
    uc035CESame('RegistroAlta', $data['aeat']['type']);
};
$tests['reformatting stored JSON changes byte evidence without claiming a canonical digest change'] = static function (): void {
    [, $rows] = uc035CEFixture(1, false);
    $row = $rows[0];
    $projector = new FiscalAuditEvidenceProjector();
    $original = $projector->project($row);
    $payload = json_decode($row['PAYLOAD_JSON'], true, 512, JSON_THROW_ON_ERROR);
    $row['PAYLOAD_JSON'] = json_encode($payload, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT);
    $formatted = $projector->project($row);
    uc035CESame(false, $original['payload']['sha256'] === $formatted['payload']['sha256']);
    uc035CESame($original['payload']['totals'], $formatted['payload']['totals']);
    uc035CESame($rows[0]['HASH_FACT'], (new HashCalculator())->calculate($payload, null));
};
$tests['all personal data, raw XML, paths and free errors remain outside evidence'] = static function (): void {
    [, $rows] = uc035CEFixture();
    $row = $rows[2] + ['PRIVATE_PATH' => '/private/PRIVATE_FILE', 'ERROR_DETAIL' => 'PRIVATE_ERROR'];
    $row['AEAT_RESPONSE_JSON'] = '{"status":"REJECTED","error_detail":"PRIVATE_ERROR"}';
    $row['XML_PAYLOAD'] = '<PRIVATE_XML><NIF>A12345678</NIF><Name>PRIVATE_PERSON</Name></PRIVATE_XML>';
    $data = (new FiscalAuditEvidenceProjector())->project($row);
    $json = json_encode($data, JSON_THROW_ON_ERROR);
    foreach (['PRIVATE_', '/private/', 'private@example.test', 'A12345678', 'A2026/', '<', 'billing', 'description', 'medical'] as $secret) {
        uc035CESame(false, str_contains($json, $secret));
    }
    uc035CESame(hash('sha256', $row['XML_PAYLOAD']), $data['xml']['sha256']);
    uc035CESame('RECORDED', $data['xml']['status']);
    uc035CESame(false, $data['xml']['verified']);
};
$tests['XML presence is based only on the selected persisted column, never a payload string'] = static function (): void {
    [, $rows] = uc035CEFixture();
    $row = $rows[0];
    unset($row['XML_PAYLOAD']);
    $projector = new FiscalAuditEvidenceProjector();
    uc035CESame('NOT_READ', $projector->project($row)['xml']['status']);
    $row['XML_PAYLOAD'] = null;
    uc035CESame('ABSENT', $projector->project($row)['xml']['status']);
    $row['XML_PAYLOAD'] = '';
    uc035CESame('ABSENT', $projector->project($row)['xml']['status']);
    $row['XML_PAYLOAD'] = ['path' => '/private/PRIVATE_XML'];
    uc035CESame('INVALID', $projector->project($row)['xml']['status']);
};
$tests['malformed and non-finite JSON retain byte evidence but expose no content'] = static function (): void {
    [, $rows] = uc035CEFixture();
    foreach (['{PRIVATE_BROKEN', '{"total":1e999}', '{"private":"bad' . "\xff" . '"}', '[]'] as $json) {
        $row = $rows[0];
        $row['PAYLOAD_JSON'] = $json;
        $row['AEAT_RESPONSE_JSON'] = $json;
        $data = (new FiscalAuditEvidenceProjector())->project($row);
        uc035CESame('INVALID', $data['payload']['status']);
        uc035CESame('INVALID', $data['response']['status']);
        uc035CESame(hash('sha256', $json), $data['payload']['sha256']);
        uc035CESame(null, $data['payload']['totals']['total']);
        json_encode($data, JSON_THROW_ON_ERROR);
    }
};
$tests['response alias works but conflicting columns are not silently conflated'] = static function (): void {
    [, $rows] = uc035CEFixture();
    $row = $rows[0];
    unset($row['AEAT_RESPONSE_JSON']);
    $row['RESPONSE_JSON'] = '{"status":"ERROR"}';
    $projector = new FiscalAuditEvidenceProjector();
    $data = $projector->project($row);
    uc035CESame('RESPONSE_JSON', $data['response']['source']);
    uc035CESame('RECORDED', $data['response']['status']);
    $row['AEAT_RESPONSE_JSON'] = '{"status":"ACCEPTED"}';
    $data = $projector->project($row);
    uc035CESame('AMBIGUOUS', $data['response']['source']);
    uc035CESame('INVALID', $data['response']['status']);
    uc035CESame(null, $data['response']['sha256']);
    uc035CEHas('RESPONSE_SOURCE_AMBIGUOUS', $data['warnings']);
};
$tests['absent and unselected JSON are distinguished'] = static function (): void {
    $projector = new FiscalAuditEvidenceProjector();
    $data = $projector->project([]);
    uc035CESame('NOT_READ', $data['payload']['status']);
    uc035CESame('NOT_READ', $data['response']['status']);
    uc035CESame('NOT_AVAILABLE', $data['aeat']['status']);
    $data = $projector->project(['PAYLOAD_JSON' => null, 'AEAT_RESPONSE_JSON' => '']);
    uc035CESame('ABSENT', $data['payload']['status']);
    uc035CESame('ABSENT', $data['response']['status']);
};
$tests['floating, exponential and malformed amounts are never rounded into valid evidence'] = static function (): void {
    [, $rows] = uc035CEFixture();
    foreach ([12.34, 12, '1e5', '12.345', 'PRIVATE_AMOUNT', '001.00'] as $amount) {
        $row = $rows[0];
        $payload = json_decode($row['PAYLOAD_JSON'], true, 512, JSON_THROW_ON_ERROR);
        $payload['totals']['total'] = $amount;
        $payload['aeat']['record']['ImporteTotal'] = $amount;
        $row['PAYLOAD_JSON'] = uc035CEJson($payload);
        $data = (new FiscalAuditEvidenceProjector())->project($row);
        uc035CESame(null, $data['payload']['totals']['total']);
        uc035CESame(null, $data['aeat']['importe_total']);
        uc035CEHas('FROZEN_AMOUNT_INVALID', $data['warnings']);
        uc035CESame('INVALID', $data['aeat']['status']);
    }
};
$tests['BIGINT frozen order and row IDs survive exactly as strings'] = static function (): void {
    $row = ['ID' => '9223372036854775807', 'FISCAL_ORDER' => '9007199254740993',
        'TIPUS_REGISTRE' => 'ALTA', 'PAYLOAD_JSON' => '{"fiscal_order":9007199254740993}'];
    $data = (new FiscalAuditEvidenceProjector())->project($row);
    uc035CESame('9223372036854775807', $data['record']['ID']);
    uc035CESame('9007199254740993', $data['payload']['fiscal_order']);
    $row['FISCAL_ORDER'] = 9007199254740992.0;
    uc035CESame(null, (new FiscalAuditEvidenceProjector())->project($row)['record']['FISCAL_ORDER']);
    $row['ID'] = '9223372036854775808';
    uc035CESame(null, (new FiscalAuditEvidenceProjector())->project($row)['record']['ID']);
};
$tests['metadata disagreement, invalid lines and impossible dates are visible without PII'] = static function (): void {
    [, $rows] = uc035CEFixture();
    $row = $rows[0];
    $payload = json_decode($row['PAYLOAD_JSON'], true, 512, JSON_THROW_ON_ERROR);
    $payload['fiscal_order'] = '12';
    $payload['record_type'] = 'ANULACIO';
    $payload['lines'] = ['PRIVATE_KEY' => 'PRIVATE_LINE'];
    $payload['type'] = 'PRIVATE_TYPE';
    $payload['fiscal_snapshot']['invoice']['issued_at'] = '2026-02-30T10:00:00+01:00';
    $row['PAYLOAD_JSON'] = uc035CEJson($payload);
    $data = (new FiscalAuditEvidenceProjector())->project($row);
    foreach (['FROZEN_RECORD_METADATA_INVALID', 'FROZEN_LINES_INVALID', 'FROZEN_ISSUE_DATE_INVALID', 'FROZEN_INVOICE_TYPE_INVALID'] as $code) {
        uc035CEHas($code, $data['warnings']);
    }
    uc035CESame(null, $data['payload']['line_count']);
    uc035CESame(null, $data['payload']['issued_at']);
    uc035CESame(false, str_contains(json_encode($data, JSON_THROW_ON_ERROR), 'PRIVATE_'));
};
$tests['legacy missing AEAT is not fabricated and malformed AEAT is not hidden'] = static function (): void {
    [, $rows] = uc035CEFixture(1, false);
    $projector = new FiscalAuditEvidenceProjector();
    uc035CESame('NOT_AVAILABLE', $projector->project($rows[0])['aeat']['status']);
    $row = $rows[0];
    $payload = json_decode($row['PAYLOAD_JSON'], true, 512, JSON_THROW_ON_ERROR);
    $payload['aeat'] = ['record' => 'PRIVATE_INVALID'];
    $row['PAYLOAD_JSON'] = uc035CEJson($payload);
    uc035CESame('INVALID', $projector->project($row)['aeat']['status']);
};


// The DEV HTTP preflight combines the canonical checks in one actual SQLite
// snapshot for regression only; physical MySQL/HTTP remains a separate test.
function uc035CEPreflightFixture(int $count = 4, bool $aeat = true): array
{
    [$db, $rows] = uc035CEFixture($count, $aeat);
    $db->exec('CREATE TABLE fiscal_queue (ID INTEGER, UUID_FACTURA TEXT, STATUS TEXT, ATTEMPTS INTEGER, PAYLOAD_JSON TEXT)');
    $db->exec('CREATE TABLE aeat_submission_attempt (ID INTEGER, UUID_ATTEMPT TEXT, FACTURA_REGISTRE_ID INTEGER,
        FISCAL_QUEUE_ID INTEGER, ATTEMPT_NO INTEGER, STATUS TEXT, RESPONSE_JSON TEXT, RESPONSE_CODE TEXT, RESPONSE_CSV TEXT)');
    $db->exec('CREATE TABLE factura_registre_control (ID INTEGER, FACTURA_REGISTRE_ID INTEGER, PREVIOUS_REGISTRE_ID INTEGER)');
    $q = $db->prepare('INSERT INTO fiscal_queue VALUES (?, ?, ?, ?, ?)');
    foreach ($rows as $row) {
        $q->execute([$row['ID'], $row['UUID_FACTURA'], 'PENDING', 0, $row['PAYLOAD_JSON']]);
    }
    return [$db, $rows];
}
function uc035CEPreflight(Uc035ChainTestPdo $db): array
{
    $db->beginTransaction();
    try {
        $r = (new \Prisma\Sif\Service\DevFiscalChainPreflight())->inspect($db);
        uc035CESame(true, $db->inTransaction());
        return $r;
    } finally {
        $db->rollBack();
    }
}
$tests['DEV preflight verifies chain and exact queues in same snapshot without authority to issue'] = static function (): void {
    [$db, $rows] = uc035CEPreflightFixture(4);
    $r = uc035CEPreflight($db);
    uc035CESame(true, $r['ok']);
    uc035CESame('CURRENT_SNAPSHOT_VERIFIED_ONLY', $r['status']);
    uc035CESame('4', $r['chain']['head']['LAST_FISCAL_ORDER']);
    uc035CESame($rows[3]['HASH_FACT'], $r['chain']['head']['LAST_HASH']);
    uc035CESame(4, $r['queues']['queue_states']['PENDING']);
    uc035CESame(false, $r['historical_anchor_verified']);
    uc035CESame(false, $r['issuance_authorized']);
    uc035CESame(false, $r['remote_acceptance_proven']);
    uc035CESame(false, str_contains(json_encode($r), 'PRIVATE_'));
};
$tests['DEV preflight cannot accept valid chain with missing queue'] = static function (): void {
    [$db] = uc035CEPreflightFixture();
    $db->exec('DELETE FROM fiscal_queue WHERE ID = 2');
    $r = uc035CEPreflight($db);
    uc035CESame(true, $r['chain']['full_chain_verified']);
    uc035CESame('FAIL', $r['status']);
    uc035CESame(false, $r['ok']);
    uc035CEHas('RECORD_WITHOUT_EXACT_QUEUE', array_column($r['queues']['issues'], 'code'));
};
$tests['DEV preflight blocks native invoice without ALTA but distinguishes historical invoices'] = static function (): void {
    [$db] = uc035CEPreflightFixture();
    $db->exec("INSERT INTO factura VALUES ('history','H-1','HISTORICAL','PENDING','HISTORICAL')");
    $r = uc035CEPreflight($db);
    uc035CESame(true, $r['ok']);
    uc035CESame(1, $r['dependencies']['historical_or_nonverifactu_without_record']);
    $db->exec("INSERT INTO factura VALUES ('native','A-2','ISSUED','PENDING','PENDING')");
    $r = uc035CEPreflight($db);
    uc035CESame('FAIL', $r['status']);
    uc035CESame(1, $r['dependencies']['native_invoices_without_record']);
};
$tests['DEV preflight detects absent control predecessor'] = static function (): void {
    [$db] = uc035CEPreflightFixture();
    $db->exec('INSERT INTO factura_registre_control VALUES (1, 4, 99)');
    $r = uc035CEPreflight($db);
    uc035CESame('FAIL', $r['status']);
    uc035CESame(1, $r['dependencies']['controls_without_record']);
};
$tests['DEV preflight reports REVIEW for uncertain attempt and never authorizes issue'] = static function (): void {
    [$db] = uc035CEPreflightFixture();
    $db->exec("UPDATE fiscal_queue SET STATUS='REVIEW' WHERE ID=2");
    $db->exec("INSERT INTO aeat_submission_attempt VALUES (1,'PRIVATE_UNCERTAIN',2,2,1,'UNCERTAIN',NULL,NULL,NULL)");
    $r = uc035CEPreflight($db);
    uc035CESame('REVIEW', $r['status']);
    uc035CESame(false, $r['ok']);
    uc035CESame(false, $r['issuance_authorized']);
};
$tests['DEV preflight missing dependency or transaction never reports partial PASS'] = static function (): void {
    [$db] = uc035CEPreflightFixture();
    uc035CEError(static fn() => (new \Prisma\Sif\Service\DevFiscalChainPreflight())->inspect($db));
    $db->exec('DROP TABLE factura_registre_control');
    uc035CEError(static fn() => uc035CEPreflight($db));
};

$passed = 0;
$failed = 0;
foreach ($tests as $name => $test) {
    try {
        $test();
        ++$passed;
        echo "PASS {$name}\n";
    } catch (Throwable $error) {
        ++$failed;
        echo "FAIL {$name}: {$error->getMessage()}\n";
    }
}
echo "UC035 global chain and evidence: {$passed} PASS, {$failed} FAIL; SQLite fixtures only, no MySQL or hosting.\n";
exit($failed === 0 ? 0 : 1);
