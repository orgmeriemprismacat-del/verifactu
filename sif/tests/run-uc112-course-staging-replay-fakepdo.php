<?php

declare(strict_types=1);

/**
 * UC-112 positive CURS staging: synthetic SQL adapter exercising the REAL
 * commercial stager and repositories, without MySQL, bank or fiscal writes.
 * Usage: php sif/tests/run-uc112-course-staging-replay-fakepdo.php
 */
require __DIR__ . '/../src/autoload.php';

use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\CoursePaymentCommercialStager;

final class Uc112StageReplayPdo extends PDO
{
    public array $operations = [];
    public array $parties = [];
    public array $lines = [];
    public int $reads = 0;
    public int $writes = 0;
    // Keep metadata reads separate from the existing commercial-read counts.
    public int $documentCapacityReads = 0;
    public array $documentColumnRows = [
        [
            'DATA_TYPE' => 'varchar', 'CHARACTER_MAXIMUM_LENGTH' => 30,
            'IS_NULLABLE' => 'YES', 'EXTRA' => '',
        ],
    ];
    public ?string $documentCapacityFailure = null;
    public bool $transactionOpen = true;
    // Mimic two requests racing for the same idempotency key.
    public bool $missNextIdempotencyLookup = false;
    // [SQLSTATE, MySQL errno] to throw on the next commercial insert.
    public ?array $insertIntegrityError = null;

    public function __construct() {}

    public function inTransaction(): bool
    {
        return $this->transactionOpen;
    }

    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        return new Uc112StageReplayStmt($this, $query);
    }
}

final class Uc112StageReplayStmt extends PDOStatement
{
    private array $rows = [];
    private int $affected = 0;
    private bool $metadataQuery = false;
    private bool $metadataFetched = false;

    public function __construct(private Uc112StageReplayPdo $db, private string $sql) {}

    public function execute(?array $params = null): bool
    {
        $params ??= [];
        $s = preg_replace('/\s+/', ' ', strtoupper(trim($this->sql)));
        $this->rows = [];
        $this->affected = 0;
        $this->metadataQuery = false;
        $this->metadataFetched = false;

        if (str_starts_with($s, 'SELECT DATA_TYPE, CHARACTER_MAXIMUM_LENGTH, IS_NULLABLE, EXTRA FROM INFORMATION_SCHEMA.COLUMNS')
            && str_contains($s, "TABLE_NAME = 'COMMERCIAL_OPERATION_PARTY'")
            && str_contains($s, "COLUMN_NAME = 'NIF_CIF'")) {
            $this->metadataQuery = true;
            $this->rows = $this->db->documentColumnRows;
            ++$this->db->documentCapacityReads;
            return $this->db->documentCapacityFailure !== 'execute_false';
        }

        if (str_starts_with($s, 'INSERT INTO COMMERCIAL_OPERATION (')
            && $this->db->insertIntegrityError !== null) {
            [$sqlState, $nativeCode] = $this->db->insertIntegrityError;
            $this->db->insertIntegrityError = null;
            $error = new PDOException('Synthetic MySQL integrity error', (int) $sqlState);
            $error->errorInfo = [$sqlState, $nativeCode, 'Synthetic integrity error'];
            throw $error;
        }

        if (preg_match('/^INSERT INTO (COMMERCIAL_OPERATION|COMMERCIAL_OPERATION_PARTY|COMMERCIAL_OPERATION_LINE)\s*\((.*?)\)\s*VALUES/si', $this->sql, $match) === 1) {
            $table = strtoupper($match[1]);
            $columns = preg_split('/\s*,\s*/', trim($match[2]));
            if (count($columns) !== count($params)) {
                throw new LogicException('SQL fixture insert columns/values mismatch');
            }
            $row = array_combine(array_map('strtoupper', $columns), $params);
            if ($table === 'COMMERCIAL_OPERATION') {
                $this->db->operations[(string) $row['UUID_OPERATION']] = $row;
            } elseif ($table === 'COMMERCIAL_OPERATION_PARTY') {
                $key = $row['UUID_OPERATION'] . '|' . $row['PARTY_KEY'] . '|' . $row['PARTY_ROLE'];
                $this->db->parties[$key] = $row;
            } else {
                $key = $row['UUID_OPERATION'] . '|' . $row['ORDRE'];
                $this->db->lines[$key] = $row;
            }
            ++$this->db->writes;
            $this->affected = 1;
            return true;
        }

        if (str_starts_with($s, 'SELECT * FROM COMMERCIAL_OPERATION WHERE IDEMPOTENCY_KEY = ?')) {
            if ($this->db->missNextIdempotencyLookup) {
                $this->db->missNextIdempotencyLookup = false;
            } else {
                foreach ($this->db->operations as $row) {
                    if ($row['IDEMPOTENCY_KEY'] === $params[0]) {
                        $this->rows = [$row];
                    }
                }
            }
        } elseif (str_starts_with($s, 'SELECT * FROM COMMERCIAL_OPERATION WHERE UUID_OPERATION = ?')) {
            $this->rows = isset($this->db->operations[$params[0]])
                ? [$this->db->operations[$params[0]]] : [];
        } elseif (str_starts_with($s, 'SELECT * FROM COMMERCIAL_OPERATION_PARTY WHERE UUID_OPERATION = ?')) {
            $key = $params[0] . '|' . $params[1] . '|' . $params[2];
            $this->rows = isset($this->db->parties[$key]) ? [$this->db->parties[$key]] : [];
        } elseif (str_starts_with($s, 'SELECT * FROM COMMERCIAL_OPERATION_LINE WHERE UUID_OPERATION = ?')) {
            $key = $params[0] . '|' . $params[1];
            $this->rows = isset($this->db->lines[$key]) ? [$this->db->lines[$key]] : [];
        } elseif (str_starts_with($s, 'UPDATE COMMERCIAL_OPERATION SET UUID_INTENT = ?')) {
            $uuid = $params[1];
            if (isset($this->db->operations[$uuid])
                && ($this->db->operations[$uuid]['UUID_INTENT'] ?? null) === null) {
                $this->db->operations[$uuid]['UUID_INTENT'] = $params[0];
                ++$this->db->writes;
                $this->affected = 1;
            }
            return true;
        } elseif (str_starts_with($s, 'UPDATE COMMERCIAL_OPERATION SET STATUS = ?')) {
            $uuid = $params[1];
            if (isset($this->db->operations[$uuid])) {
                $this->db->operations[$uuid]['STATUS'] = $params[0];
                ++$this->db->writes;
                $this->affected = 1;
            }
            return true;
        } else {
            throw new LogicException('Unexpected synthetic SQL: ' . $s);
        }
        ++$this->db->reads;
        return true;
    }

    public function fetch(int $mode = PDO::FETCH_DEFAULT, int $cursorOrientation = PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed
    {
        return array_shift($this->rows) ?: false;
    }

    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array
    {
        $rows = $this->rows;
        $this->rows = [];
        $this->metadataFetched = $this->metadataQuery;
        if ($this->metadataQuery && $this->db->documentCapacityFailure === 'fetch_hy000') {
            // A valid-looking prefix cannot prove the metadata read completed.
            return array_slice($rows, 0, 1);
        }
        return $rows;
    }

    public function errorCode(): ?string
    {
        if ($this->metadataQuery) {
            if ($this->db->documentCapacityFailure === 'error_code_empty') {
                return '';
            }
            if ($this->metadataFetched && $this->db->documentCapacityFailure === 'fetch_hy000') {
                return 'HY000';
            }
        }
        return '00000';
    }

    public function errorInfo(): array
    {
        if ($this->metadataQuery) {
            if ($this->metadataFetched && $this->db->documentCapacityFailure === 'fetch_hy000') {
                return ['HY000', 2013, 'Synthetic partial metadata read'];
            }
            if ($this->db->documentCapacityFailure === 'driver_code') {
                return ['00000', 2013, null];
            }
            if ($this->db->documentCapacityFailure === 'driver_message') {
                return ['00000', null, 'Synthetic metadata warning'];
            }
        }
        return ['00000', null, null];
    }

    public function closeCursor(): bool
    {
        if ($this->metadataQuery && $this->db->documentCapacityFailure === 'close_false') {
            return false;
        }
        $this->rows = [];
        return true;
    }

    public function rowCount(): int
    {
        return $this->affected;
    }
}

$passed = 0;
$failed = 0;
$check = static function (string $label, bool $good) use (&$passed, &$failed): void {
    echo ($good ? '[PASS] ' : '[FAIL] ') . $label . PHP_EOL;
    if ($good) ++$passed; else ++$failed;
};
$reject = static function (string $label, int $expectedCode, callable $run) use ($check): void {
    $code = null;
    try {
        $run();
    } catch (SifException $error) {
        $code = $error->getCode();
    } catch (Throwable $error) {
        $code = get_class($error);
    }
    $check($label, $code === $expectedCode);
};

$db = new Uc112StageReplayPdo();
$stager = new CoursePaymentCommercialStager(new UuidGenerator());
$context = [
    'inscription' => [
        'ID' => 7, 'id' => '0007', 'IDPAG' => 42, 'idpag' => '00042',
        'ANY' => 2026, 'MES' => '10', 'CURS' => '15',
        'NOM' => 'Test', 'COGNOMS' => 'Example', 'DNI' => 'SYNTH0001',
        'CORREU' => 'test@example.invalid', 'A_PAGAR' => '50.00',
    ],
    'course' => ['NOM_CURS' => 'Curs sintètic'],
];
$stage = static fn (string $amount, string $paid, string $total, ?array $ctx = null) =>
    $stager->stage($db, $ctx ?? $context, 42, $amount, $paid, $total, true, 'uc112-synthetic');

try {
    $db->transactionOpen = false;
    $reject('a valid CURS stage without an active transaction is denied before any SQL', 409,
        static fn () => $stage('20.00', '0.00', '50.00'));
    $check('no partial commercial rows without transaction',
        $db->reads === 0 && $db->writes === 0
        && $db->operations === [] && $db->parties === [] && $db->lines === []);
    $db->transactionOpen = true;

    $first = $stage('20.00', '0.00', '50.00');
    $check('new staging creates a commercial operation', $first['operation_created'] === true);
    $check('new staging inserts operation, participant and line only once',
        count($db->operations) === 1 && count($db->parties) === 1
        && count($db->lines) === 1 && $db->writes === 3);
    $record = $db->operations[$first['uuid_operation']];
    $price = json_decode((string) $record['PRICE_SNAPSHOT_JSON'], true, 512, JSON_THROW_ON_ERROR);
    $tax = json_decode((string) $record['TAX_SNAPSHOT_JSON'], true, 512, JSON_THROW_ON_ERROR);
    $check('immutable price covers full contract, prior paid and receipt',
        $price['contract_total'] === '50.00'
        && $price['paid_before'] === '0.00'
        && $price['requested_amount'] === '20.00');
    $check('frozen tax is EXEMPT/E1 with exact zero money',
        $tax['regime'] === 'EXEMPT' && $tax['exemption_reason'] === 'E1'
        && $tax['tax_amount'] === '0.00');
    $check('no invented seat hold, invoice or payment',
        $record['CAPACITY_SNAPSHOT_JSON'] === null && !isset($record['UUID_FACTURA']));

    $same = $stage('20.00', '0.00', '50.00');
    $check('same request reuses operation and commercial line',
        !$same['operation_created']
        && $same['uuid_operation'] === $first['uuid_operation']
        && $same['uuid_operation_line'] === $first['uuid_operation_line']);
    $check('replay does not insert more rows', $db->writes === 3);
    $legacyComma = $context;
    $legacyComma['inscription']['A_PAGAR'] = '50,00';
    $legacyCommaReplay = $stage('20.00', '0.00', '50.00', $legacyComma);
    $check('legacy comma decimal price reuses exact same frozen operation',
        $legacyCommaReplay['uuid_operation'] === $first['uuid_operation']
        && !$legacyCommaReplay['operation_created']
        && $db->writes === 3);

    // An intent link and its commercial status change atomically. After a
    // bank-verified retirement both become READY_FOR_PAYMENT / NULL. A
    // partial transition must NEVER mint or relink another Redsys order.
    $operationUuid = $first['uuid_operation'];
    $db->operations[$operationUuid]['STATUS'] = 'INTENT_CREATED';
    $reject('orphan INTENT_CREATED without UUID_INTENT cannot stage a fresh bank order', 409,
        static fn () => $stage('20.00', '0.00', '50.00'));
    $reject('orphan INTENT_CREATED without UUID_INTENT cannot be linked directly', 409,
        static fn () => $stager->attachIntent($db, $operationUuid, 'uc112-test-intent'));
    $db->operations[$operationUuid]['UUID_INTENT'] = '  ';
    $reject('blank stored intent pointer cannot justify INTENT_CREATED replay', 409,
        static fn () => $stage('20.00', '0.00', '50.00'));
    $db->operations[$operationUuid]['STATUS'] = 'READY_FOR_PAYMENT';
    $db->operations[$operationUuid]['UUID_INTENT'] = 'uc112-stale-retired-intent';
    $reject('READY_FOR_PAYMENT with stale UUID_INTENT cannot stage a bank order', 409,
        static fn () => $stage('20.00', '0.00', '50.00'));
    $reject('READY_FOR_PAYMENT with stale UUID_INTENT cannot be silently relinked', 409,
        static fn () => $stager->attachIntent($db, $operationUuid, 'uc112-stale-retired-intent'));
    $db->operations[$operationUuid]['UUID_INTENT'] = null;
    $check('inconsistent intent states never alter commercial rows or bank links',
        $db->writes === 3
        && count($db->operations) === 1
        && count($db->parties) === 1
        && count($db->lines) === 1);

    // PREPARED expectation after UC-020's shared CommercialPdoBoundary:
    // every native INSERT exception becomes a controlled unavailable result.
    // This first attempt cannot reinterpret any integrity error as a replay;
    // a later identical request can still find the original frozen operation.
    $forceInsertError = static function (string $state, ?int $errno) use ($db): void {
        $db->missNextIdempotencyLookup = true;
        $db->insertIntegrityError = [$state, $errno];
    };
    $beforeIntegrityWrites = $db->writes;
    $beforeIntegrityReads = $db->reads;
    $forceInsertError('23000', 1452); // Foreign key, not duplicate key.
    $reject('MySQL FK 1452 becomes controlled unavailable instead of replaying commercial state', 503,
        static fn () => $stage('20.00', '0.00', '50.00'));
    $check('nonduplicate integrity error never writes or rereads a prior operation',
        $db->writes === $beforeIntegrityWrites && $db->reads === $beforeIntegrityReads + 1);

    $beforeIntegrityReads = $db->reads;
    $forceInsertError('23000', null); // SQLSTATE without MySQL native errno.
    $reject('ambiguous SQLSTATE 23000 becomes controlled unavailable', 503,
        static fn () => $stage('20.00', '0.00', '50.00'));
    $check('ambiguous integrity failure leaves no writes or replay lookup',
        $db->writes === $beforeIntegrityWrites
        && $db->reads === $beforeIntegrityReads + 1);

    $beforeIntegrityReads = $db->reads;
    $forceInsertError('23000', 1062);
    $reject('MySQL duplicate 1062 first attempt is controlled unavailable', 503,
        static fn () => $stage('20.00', '0.00', '50.00'));
    $check('duplicate first attempt cannot write or reinterpret a failed INSERT',
        $db->writes === $beforeIntegrityWrites && $db->reads === $beforeIntegrityReads + 1);
    $beforeRetryReads = $db->reads;
    $beforeRetryCapacityReads = $db->documentCapacityReads;
    $recovered = $stage('20.00', '0.00', '50.00');
    $check('later identical request reuses the matching frozen operation',
        !$recovered['operation_created']
        && $recovered['uuid_operation'] === $first['uuid_operation']
        && $recovered['uuid_operation_line'] === $first['uuid_operation_line']
        && $db->reads >= $beforeRetryReads + 3);
    $check('later same-key recovery creates no new commercial rows or capacity read',
        $db->writes === $beforeIntegrityWrites && count($db->operations) === 1
        && $db->documentCapacityReads === $beforeRetryCapacityReads);

    $forceInsertError('23000', 1062);
    // A duplicate may concern a different unique key; without a saved event,
    // the failed INSERT cannot authorize an invented operation or line.
    $reject('duplicate 1062 without matching idempotency key is controlled unavailable', 503,
        static fn () => $stage('30.00', '10.00', '50.00'));
    $check('unmatched duplicate cannot create any new commercial row',
        $db->writes === $beforeIntegrityWrites && count($db->operations) === 1
        && count($db->parties) === 1 && count($db->lines) === 1);

    // Independent consistency of PRICE and TAX snapshots matters on retry.
    // An altered DB row or a partial migration must never become an
    // equivalent/idempotently reusable commercial event.
    $originalTax = $db->operations[$first['uuid_operation']]['TAX_SNAPSHOT_JSON'];
    $db->operations[$first['uuid_operation']]['TAX_SNAPSHOT_JSON'] =
        '{"regime":"TAXABLE","rate":"21.00","tax_amount":"4.20"}';
    $reject('replay refuses a different frozen operation tax snapshot', 409,
        static fn () => $stage('20.00', '0.00', '50.00'));
    $db->operations[$first['uuid_operation']]['TAX_SNAPSHOT_JSON'] = $originalTax;

    $db->operations[$first['uuid_operation']]['UUID_PAYMENT'] = 'uc112-confirmed-receipt';
    $paidWritesBefore = $db->writes;
    $reject('confirmed payment without invoice cannot authorize a new checkout', 409,
        static fn () => $stage('20.00', '0.00', '50.00'));
    $check('confirmed payment retry does not write', $db->writes === $paidWritesBefore);
    unset($db->operations[$first['uuid_operation']]['UUID_PAYMENT']);

    foreach ([
        'STATUS' => 'CANCELLED',
        'OPERATION_TYPE' => 'GIFT_PURCHASE',
        'SOURCE_CHANNEL' => 'INTRANET',
        'CLASSIFICATION' => 'NON_BILLABLE',
        'CLASSIFICATION_REASON' => 'COURSE_PAYMENT_DUE',
    ] as $field => $wrongValue) {
        $originalValue = $db->operations[$first['uuid_operation']][$field];
        $db->operations[$first['uuid_operation']][$field] = $wrongValue;
        $reject('replay rejects changed frozen operation ' . $field, 409,
            static fn () => $stage('20.00', '0.00', '50.00'));
        $db->operations[$first['uuid_operation']][$field] = $originalValue;
    }

    $participantKey = array_key_first($db->parties);
    $participantSnapshot = $db->parties[$participantKey]['SNAPSHOT_JSON'];
    $db->parties[$participantKey]['SNAPSHOT_JSON'] =
        '{"source":"legacy_inscription","source_id":8}';
    $reject('replay rejects participant re-bound to different inscription', 409,
        static fn () => $stage('20.00', '0.00', '50.00'));
    $db->parties[$participantKey]['SNAPSHOT_JSON'] = $participantSnapshot;

    $frozenEmail = $db->parties[$participantKey]['EMAIL'];
    $db->parties[$participantKey]['EMAIL'] = 'forged@example.invalid';
    $reject('replay rejects a changed frozen participant email', 409,
        static fn () => $stage('20.00', '0.00', '50.00'));
    $db->parties[$participantKey]['EMAIL'] = $frozenEmail;
    $changedEmailContext = $context;
    $changedEmailContext['inscription']['CORREU'] = 'other@example.invalid';
    $reject('replay rejects changed trusted contact against frozen email', 409,
        static fn () => $stage('20.00', '0.00', '50.00', $changedEmailContext));

    $lineKey = $first['uuid_operation'] . '|1';
    $originalLine = $db->lines[$lineKey];
    foreach ([
        'STATUS' => 'CANCELLED',
        'LINE_TYPE' => 'DISCOUNT',
        'PARENT_UUID_LINE' => 'some-other-line',
        'DESCRIPTION' => 'Unauthorized new course title',
        'UNIT_PRICE' => '21.00',
        'GROSS_AMOUNT' => '21.00',
        'TAX_AMOUNT' => '4.20',
        'TAX_REGIME' => 'STANDARD',
        'EXEMPTION_OR_NON_SUBJECT_REASON' => 'E2',
        'SNAPSHOT_JSON' => '{"contract_total":"200.00"}',
    ] as $field => $forged) {
        $db->lines[$lineKey][$field] = $forged;
        $reject('replay rejects changed frozen line ' . $field, 409,
            static fn () => $stage('20.00', '0.00', '50.00'));
        $db->lines[$lineKey] = $originalLine;
    }
    $check('failed frozen tax/line replays do not create or update rows', $db->writes === 3);

    $reject('a replay cannot change the receipt for the same payment event', 409,
        static fn () => $stage('21.00', '0.00', '50.00'));
    $check('conflicting replay changes nothing', $db->writes === 3);
    $different = $context;
    $different['inscription']['A_PAGAR'] = '60.00';
    $readsBefore = $db->reads;
    $reject('contract cannot disagree with enrollment A_PAGAR', 409,
        static fn () => $stage('20.00', '0.00', '50.00', $different));
    $check('disagreement is caught before any SQL', $db->reads === $readsBefore && $db->writes === 3);

    $db->transactionOpen = false;
    $writesBeforeLink = $db->writes;
    $readsBeforeLink = $db->reads;
    $reject('linking a CURS intent without a transaction cannot perform partial writes', 409,
        static fn () => $stager->attachIntent($db, $first['uuid_operation'], 'uc112-test-intent'));
    $check('rejected intent transition has no SQL or status change',
        $db->reads === $readsBeforeLink
        && $db->writes === $writesBeforeLink
        && ($db->operations[$first['uuid_operation']]['UUID_INTENT'] ?? null) === null
        && $db->operations[$first['uuid_operation']]['STATUS'] === 'READY_FOR_PAYMENT');
    $db->transactionOpen = true;

    $reject('nonexistent commercial operation cannot be linked', 409,
        static fn () => $stager->attachIntent($db, 'nonexistent-operation', 'uc112-test-intent'));
    foreach ([
        'SOURCE_TYPE' => 'PACK',
        'STATUS' => 'REVIEW',
        'UUID_FACTURA' => 'already-issued-invoice',
        'UUID_PAYMENT' => 'already-confirmed-payment',
    ] as $field => $invalid) {
        $had = array_key_exists($field, $db->operations[$first['uuid_operation']]);
        $original = $db->operations[$first['uuid_operation']][$field] ?? null;
        $beforeWrites = $db->writes;
        $db->operations[$first['uuid_operation']][$field] = $invalid;
        $reject('direct link refuses ineligible operation ' . $field, 409,
            static fn () => $stager->attachIntent($db, $first['uuid_operation'], 'uc112-test-intent'));
        $check('ineligible direct link never writes ' . $field, $db->writes === $beforeWrites);
        if ($had) {
            $db->operations[$first['uuid_operation']][$field] = $original;
        } else {
            unset($db->operations[$first['uuid_operation']][$field]);
        }
    }

    $stager->attachIntent($db, $first['uuid_operation'], 'uc112-test-intent');
    $linked = $stage('20.00', '0.00', '50.00');
    $check('frozen intent UUID survives idempotent replay',
        $linked['uuid_intent'] === 'uc112-test-intent'
        && $db->operations[$first['uuid_operation']]['STATUS'] === 'INTENT_CREATED');
    $reject('different intent cannot overwrite frozen linkage', 409,
        static fn () => $stager->attachIntent($db, $first['uuid_operation'], 'different-intent'));

    $next = $stage('30.00', '20.00', '50.00');
    $check('next valid installment gets another commercial event',
        $next['operation_created'] && $next['uuid_operation'] !== $first['uuid_operation']
        && count($db->operations) === 2);
    $check('next installment retains paid-before balance',
        json_decode($db->operations[$next['uuid_operation']]['PRICE_SNAPSHOT_JSON'], true)['paid_before'] === '20.00');

    // UC087 native fixtures are prepared here; no real schema or SQL engine
    // is involved. Each case owns its synthetic connection and state.
    $capacityStage = static fn (Uc112StageReplayPdo $connection, array $candidate) =>
        (new CoursePaymentCommercialStager(new UuidGenerator()))->stage(
            $connection, $candidate, 42, '20.00', '0.00', '50.00', true, 'uc087-capacity-synthetic'
        );
    $longContext = $context;
    $longDocument = 'ABCDEFGHIJKLMNOPQRSTUVWXY12345';
    $longContext['inscription']['DNI'] = $longDocument;

    $oldCapacityDb = new Uc112StageReplayPdo();
    $oldCapacityDb->documentColumnRows[0]['CHARACTER_MAXIMUM_LENGTH'] = 20;
    $reject('30-character document on schema20 is denied before any commercial INSERT', 409,
        static fn () => $capacityStage($oldCapacityDb, $longContext));
    $check('schema20 refusal leaves no partial operation, participant or line',
        $oldCapacityDb->documentCapacityReads === 1 && $oldCapacityDb->writes === 0
        && $oldCapacityDb->operations === [] && $oldCapacityDb->parties === []
        && $oldCapacityDb->lines === []);

    $longCapacityDb = new Uc112StageReplayPdo();
    $longStage = $capacityStage($longCapacityDb, $longContext);
    $longParticipant = $longCapacityDb->parties[array_key_first($longCapacityDb->parties)];
    $check('schema30 stores the complete 30-character academic document verbatim',
        $longStage['operation_created'] && $longCapacityDb->writes === 3
        && $longParticipant['NIF_CIF'] === $longDocument);
    $capacityReadsBeforeReplay = $longCapacityDb->documentCapacityReads;
    $longCapacityDb->documentColumnRows = [];
    $longReplay = $capacityStage($longCapacityDb, $longContext);
    $check('complete immutable replay does not require a new capacity read or INSERT',
        !$longReplay['operation_created']
        && $longReplay['uuid_operation'] === $longStage['uuid_operation']
        && $longReplay['uuid_operation_line'] === $longStage['uuid_operation_line']
        && $longCapacityDb->documentCapacityReads === $capacityReadsBeforeReplay
        && $longCapacityDb->writes === 3
        && $longCapacityDb->parties[array_key_first($longCapacityDb->parties)]['NIF_CIF'] === $longDocument);

    $shortCapacityDb = new Uc112StageReplayPdo();
    $shortCapacityDb->documentColumnRows[0]['CHARACTER_MAXIMUM_LENGTH'] = 20;
    $shortStage = $capacityStage($shortCapacityDb, $context);
    $check('schema20 continues to store an existing short academic document',
        $shortStage['operation_created'] && $shortCapacityDb->writes === 3
        && $shortCapacityDb->parties[array_key_first($shortCapacityDb->parties)]['NIF_CIF']
            === $context['inscription']['DNI']);

    $readyDocumentColumn = [
        'DATA_TYPE' => 'varchar', 'CHARACTER_MAXIMUM_LENGTH' => 30,
        'IS_NULLABLE' => 'YES', 'EXTRA' => '',
    ];
    foreach ([
        'missing column' => [],
        'wrong column type' => [array_replace($readyDocumentColumn, ['DATA_TYPE' => 'char'])],
        'insufficient actual capacity' => [array_replace($readyDocumentColumn, ['CHARACTER_MAXIMUM_LENGTH' => 8])],
        'not nullable column' => [array_replace($readyDocumentColumn, ['IS_NULLABLE' => 'NO'])],
        'generated column' => [array_replace($readyDocumentColumn, ['EXTRA' => 'VIRTUAL GENERATED'])],
    ] as $capacityLabel => $columnRows) {
        $invalidCapacityDb = new Uc112StageReplayPdo();
        $invalidCapacityDb->documentColumnRows = $columnRows;
        $reject($capacityLabel . ' refuses new staging', 409,
            static fn () => $capacityStage($invalidCapacityDb, $context));
        $check($capacityLabel . ' never leaves commercial writes',
            $invalidCapacityDb->writes === 0 && $invalidCapacityDb->operations === []
            && $invalidCapacityDb->parties === [] && $invalidCapacityDb->lines === []);
    }

    foreach ([
        'execute_false', 'fetch_hy000', 'error_code_empty',
        'driver_code', 'driver_message', 'close_false',
    ] as $capacityFailure) {
        $failedReadDb = new Uc112StageReplayPdo();
        $failedReadDb->documentCapacityFailure = $capacityFailure;
        $reject('metadata ' . $capacityFailure . ' refuses staging as unavailable', 503,
            static fn () => $capacityStage($failedReadDb, $context));
        $check('metadata ' . $capacityFailure . ' cannot authorize commercial INSERT',
            $failedReadDb->documentCapacityReads === 1 && $failedReadDb->writes === 0
            && $failedReadDb->operations === [] && $failedReadDb->parties === []
            && $failedReadDb->lines === []);
    }

    $partialCapacityDb = new Uc112StageReplayPdo();
    $partialStage = $capacityStage($partialCapacityDb, $longContext);
    $partialCapacityDb->parties = [];
    $partialCapacityDb->documentColumnRows[0]['CHARACTER_MAXIMUM_LENGTH'] = 20;
    $partialWritesBefore = $partialCapacityDb->writes;
    $reject('existing operation with missing long-document participant still checks physical capacity', 409,
        static fn () => $capacityStage($partialCapacityDb, $longContext));
    $check('incomplete replay cannot insert a truncated or substitute participant',
        $partialCapacityDb->writes === $partialWritesBefore
        && count($partialCapacityDb->operations) === 1
        && isset($partialCapacityDb->operations[$partialStage['uuid_operation']])
        && $partialCapacityDb->parties === [] && count($partialCapacityDb->lines) === 1);
} catch (Throwable $error) {
    echo '[FAIL] unexpected ' . get_class($error) . ': ' . $error->getMessage() . PHP_EOL;
    ++$failed;
}
echo "UC-112 positive CURS staging replay: {$passed} PASS / {$failed} FAIL (synthetic PDO, no bank/DB)" . PHP_EOL;
exit($failed === 0 && $passed > 0 ? 0 : 1);
