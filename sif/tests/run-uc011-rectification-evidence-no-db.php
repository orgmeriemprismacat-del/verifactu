<?php

declare(strict_types=1);

// UC-011 pure and FakePDO tests. No MySQL, network, AEAT, ledger or invoice issue.
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Service\HistoricalRectificationEvidence;
use Prisma\Sif\Repository\HistoricalInvoiceRectificationLinkRepository;
use Prisma\Sif\Service\HistoricalInvoiceLegacyPayloadAdapter;
use Prisma\Sif\Exception\SifException;

final class Uc011RectificationTestStatement extends \PDOStatement
{
    private array $data = [];
    public function __construct(private Uc011RectificationTestPdo $db, private string $sql) {}
    public function execute(?array $params = null): bool
    {
        $this->data = $this->db->data($this->sql, $params ?? []);
        return true;
    }
    public function fetch(int $mode = \PDO::FETCH_DEFAULT, int $cursorOrientation = \PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed
    {
        return $this->data[0] ?? false;
    }
    public function fetchAll(int $mode = \PDO::FETCH_DEFAULT, mixed ...$args): array
    {
        if ($mode === \PDO::FETCH_COLUMN) {
            return array_map(static fn (array $row): mixed => reset($row), $this->data);
        }
        return $this->data;
    }
    public function fetchColumn(int $column = 0): mixed
    {
        return $this->data[0][0] ?? false;
    }
}
final class Uc011RectificationTestPdo extends \PDO
{
    public array $linked = [];
    public bool $missingParent = false;
    public bool $badOrigin = false;
    public string $series = 'A';
    public string $aeatStatus = 'NO_VERIFACTU';
    public bool $archiveApproved = true;
    public int $insertCount = 0;
    public array $additionalOriginals = [];
    public array $additionalSourceIds = [];
    public int $failNthInsert = 0;
    public int $rollbacks = 0;
    public int $commits = 0;
    private bool $transaction = false;

    public function __construct() {}
    public function beginTransaction(): bool { $this->transaction = true; return true; }
    public function inTransaction(): bool { return $this->transaction; }
    public function rollBack(): bool
    {
        $this->linked = [];
        $this->rollbacks++;
        $this->transaction = false;
        return true;
    }
    public function commit(): bool
    {
        $this->commits++;
        $this->transaction = false;
        return true;
    }
    public function prepare(string $query, array $options = []): \PDOStatement|false
    {
        return new Uc011RectificationTestStatement($this, $query);
    }
    public function data(string $sql, array $params): array
    {
        if (str_contains($sql, 'INSERT INTO factura_rectificacio')) {
            $this->insertCount++;
            if ($this->failNthInsert !== 0 && $this->insertCount === $this->failNthInsert) {
                throw new \RuntimeException('UC011_SYNTHETIC_SECOND_PARENT_FAILED');
            }
            $this->linked[] = [
                'UUID_FACTURA_RECTIFICADA' => $params[1],
                'MOTIU' => $params[2],
                'MODE_RECTIFICACIO' => $params[3],
                'DETAILS' => $params[4],
            ];
            return [];
        }
        if (str_contains($sql, 'FROM factura_rectificacio')) {
            return $this->linked;
        }
        if (str_contains($sql, 'FROM sif_audit_event')) {
            return [[0 => $this->archiveApproved ? 1 : 0]];
        }
        if (str_contains($sql, 'FROM fact_rels')) {
            $id = $this->additionalSourceIds[$params[0] ?? ''] ?? '9123';
            return [['SOURCE_ID' => $this->badOrigin ? '999' : $id]];
        }
        if (str_contains($sql, 'FROM factura')) {
            if (isset($this->additionalOriginals[$params[0] ?? ''])) {
                return [$this->additionalOriginals[$params[0]]];
            }
            return $this->missingParent ? [] : [[
                'UUID_FACTURA' => '11111111-2222-3333-4444-555555555555',
                'NUM_VISIBLE' => $this->series === 'D' ? 'D2024/1' : 'A2024/101',
                'TIPUS_SERIE' => $this->series,
                'EMISSOR_NIF' => 'G12345678', 'ESTAT_FACTURA' => 'HISTORICAL',
                'ESTAT_AEAT' => $this->aeatStatus, 'SOURCE_CHANNEL' => 'MIGRACIO',
            ]];
        }
        throw new \RuntimeException('Unexpected SQL in UC011 fake PDO');
    }
}
$evidence = ['rectification' => [
    'original_link_verified' => true, 'mode_verified' => true, 'reason_verified' => true,
    'original_legacy_id' => 9123,
    'original_uuid_factura' => '11111111-2222-3333-4444-555555555555',
    'original_num_visible' => 'A2024/101',
    'mode' => 'DIFERENCIES', 'reason' => 'RETORN_PARCIAL',
    'review_reference' => 'UC011-SYNTHETIC-REVIEW-9124',
]];
$passed = 0; $failed = 0;
$case = static function (string $title, callable $fn) use (&$passed, &$failed): void {
    try { $fn(); $passed++; echo "[PASS] {$title}\n"; }
    catch (\Throwable $e) { $failed++; echo "[FAIL] {$title}: " . get_class($e) . "\n"; }
};
$reject = static function (callable $fn): void {
    try { $fn(); }
    catch (SifException $e) { if (in_array($e->getCode(), [409, 422], true)) return; throw $e; }
    throw new \RuntimeException('Expected UC011 fail-closed rejection');
};
$payload = [
    'series' => 'R', 'type' => 'R1', 'legacy_id' => 9124,
    'issuer' => ['nif' => 'G12345678'],
    'rectification' => HistoricalRectificationEvidence::prepare($evidence, 9124),
];
$result = ['uuid_factura' => 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee', 'idempotency_reused' => false];
$case('prepared-R-evidence-valid', static function () use ($payload): void {
    HistoricalRectificationEvidence::assertPrepared($payload['rectification'], 9124);
});
$case('prepared-R-without-child-ID-rejected', static function () use ($payload, $reject): void {
    $reject(static fn () => HistoricalRectificationEvidence::assertPrepared(
        $payload['rectification'], 0
    ));
});
$case('prepared-R-with-zero-year-original-rejected', static function () use ($payload, $reject): void {
    $bad = $payload['rectification'];
    $bad['original_num_visible'] = 'A0000/0001';
    $reject(static fn () => HistoricalRectificationEvidence::assertPrepared($bad, 9124));
});
foreach ([
    'review-reference-hash' => ['review_reference_sha256' => 'unverified'],
    'original-uuid' => ['original_uuid_factura' => 'INVALID'],
    'original-number' => ['original_num_visible' => 'A2024/0'],
    'original-id-same-as-child' => ['original_legacy_id' => 9124],
    'original-id-wrong-type' => ['original_legacy_id' => '9123'],
    'mode-unreviewed' => ['mode' => 'UNKNOWN'],
    'reason-unreviewed' => ['reason' => ''],
    'archive-decision-for-A' => ['original_archive_decision' => 'APPROVED'],
    'extra-unexpected-field' => ['unverified_extra' => true],
] as $label => $changes) {
    $case('reject-tampered-prepared-R-'.$label, static function () use (
        $payload, $changes, $reject
    ): void {
        $damaged = array_replace($payload['rectification'], $changes);
        $reject(static fn () => HistoricalRectificationEvidence::assertPrepared($damaged, 9124));
    });
}
$case('explicit-R-review', static function () use ($payload): void {
    if ($payload['rectification']['mode'] !== 'DIFERENCIES') throw new \RuntimeException('Mode not retained');
});
foreach (['original_link_verified', 'mode_verified', 'reason_verified'] as $name) {
    $case('reject-review-'.$name, static function () use ($evidence, $name, $reject): void {
        $test = $evidence; $test['rectification'][$name] = false;
        $reject(static fn (): array => HistoricalRectificationEvidence::prepare($test, 9124));
    });
}
foreach (['original_legacy_id'=>9124, 'original_uuid_factura'=>'bogus',
    'original_num_visible'=>'', 'mode'=>'S', 'reason'=>'', 'review_reference'=>'x'] as $name=>$invalid) {
    $case('reject-field-'.$name, static function () use ($evidence, $name, $invalid, $reject): void {
        $test = $evidence; $test['rectification'][$name] = $invalid;
        $reject(static fn (): array => HistoricalRectificationEvidence::prepare($test, 9124));
    });
}
$case('insert-once-and-replay', static function () use ($payload, $result): void {
    $db = new Uc011RectificationTestPdo(); $links = new HistoricalInvoiceRectificationLinkRepository();
    $links->reconcile($db, $payload, $result);
    $links->reconcile($db, $payload, array_replace($result, ['idempotency_reused'=>true]));
    if ($db->insertCount !== 1) throw new \RuntimeException('Duplicate link');
});
$case('mysql-json-object-order-and-spacing-replay', static function () use ($payload, $result): void {
    $db = new Uc011RectificationTestPdo();
    $links = new HistoricalInvoiceRectificationLinkRepository();
    $links->reconcile($db, $payload, $result);
    $details = json_decode($db->linked[0]['DETAILS'], true, 32, JSON_THROW_ON_ERROR);
    $db->linked[0]['DETAILS'] = json_encode(array_reverse($details, true),
        JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR);
    $links->reconcile($db, $payload, array_replace($result, ['idempotency_reused' => true]));
    if ($db->insertCount !== 1) throw new \RuntimeException('JSON replay inserted another link');
});
foreach (['invalid-json', 'scalar', 'list', 'null', 'changed-id',
    'string-id', 'extra-field', 'missing-field', 'boolean-type'] as $kind) {
    $case('mysql-json-details-reject-'.$kind, static function () use ($payload, $result, $kind, $reject): void {
        $db = new Uc011RectificationTestPdo();
        $links = new HistoricalInvoiceRectificationLinkRepository();
        $links->reconcile($db, $payload, $result);
        $details = json_decode($db->linked[0]['DETAILS'], true, 32, JSON_THROW_ON_ERROR);
        if ($kind === 'changed-id') $details['legacy_original_id']++;
        elseif ($kind === 'string-id') $details['legacy_original_id'] = (string) $details['legacy_original_id'];
        elseif ($kind === 'extra-field') $details['extra'] = true;
        elseif ($kind === 'missing-field') unset($details['review_reference_sha256']);
        elseif ($kind === 'boolean-type') $details['historical_only'] = 1;
        $db->linked[0]['DETAILS'] = match ($kind) {
            'invalid-json' => '{', 'scalar' => '42', 'list' => '[]', 'null' => 'null',
            default => json_encode($details, JSON_THROW_ON_ERROR),
        };
        $reject(static fn () => $links->reconcile($db, $payload,
            array_replace($result, ['idempotency_reused' => true])));
        if ($db->insertCount !== 1) throw new \RuntimeException('Rejected JSON changed the link set');
    });
}
$case('missing-parent-rejected', static function () use ($payload, $result, $reject): void {
    $db = new Uc011RectificationTestPdo(); $db->missingParent = true;
    $reject(static fn () => (new HistoricalInvoiceRectificationLinkRepository())->reconcile($db, $payload, $result));
});
$case('wrong-source-id-rejected', static function () use ($payload, $result, $reject): void {
    $db = new Uc011RectificationTestPdo(); $db->badOrigin = true;
    $reject(static fn () => (new HistoricalInvoiceRectificationLinkRepository())->reconcile($db, $payload, $result));
});
$case('original-not-NO_VERIFACTU-rejected', static function () use (
    $payload, $result, $reject
): void {
    $db = new Uc011RectificationTestPdo(); $db->aeatStatus = 'PENDING';
    $reject(static fn () => (new HistoricalInvoiceRectificationLinkRepository())->reconcile(
        $db, $payload, $result
    ));
});
$case('replay-without-link-rejected', static function () use ($payload, $result, $reject): void {
    $db = new Uc011RectificationTestPdo();
    $reject(static fn () => (new HistoricalInvoiceRectificationLinkRepository())->reconcile(
        $db, $payload, array_replace($result, ['idempotency_reused'=>true])
    ));
});
$case('nonmatching-replay-rejected', static function () use ($payload, $result, $reject): void {
    $db = new Uc011RectificationTestPdo(); $links = new HistoricalInvoiceRectificationLinkRepository();
    $links->reconcile($db, $payload, $result);
    $change = $payload; $change['rectification']['mode'] = 'SUBSTITUCIO';
    $reject(static fn () => $links->reconcile($db, $change, $result));
});
$case('D-archive-requires-reviewed-decision', static function () use ($evidence, $reject): void {
    $test = $evidence; $test['rectification']['original_num_visible'] = 'D2024/1';
    $reject(static fn (): array => HistoricalRectificationEvidence::prepare($test, 9124));
});
$case('D-archive-evidence-and-audit', static function () use ($evidence, $payload, $result): void {
    $test = $evidence; $test['rectification']['original_num_visible'] = 'D2024/1';
    $test['rectification']['archive_alias_audit_verified'] = true;
    $test['rectification']['archive_alias_decision'] = 'DEC-DATA-HISTORICAL-D-ARCHIVE-2026-10-14-01';
    $p = $payload; $p['rectification'] = HistoricalRectificationEvidence::prepare($test, 9124);
    $db = new Uc011RectificationTestPdo(); $db->series = 'D';
    (new HistoricalInvoiceRectificationLinkRepository())->reconcile($db, $p, $result);
    if ($db->insertCount !== 1) throw new \RuntimeException('D link missing');
});
$case('D-archive-missing-audit-rejected', static function () use ($evidence, $payload, $result, $reject): void {
    $test = $evidence; $test['rectification']['original_num_visible'] = 'D2024/1';
    $test['rectification']['archive_alias_audit_verified'] = true;
    $test['rectification']['archive_alias_decision'] = 'DEC-DATA-HISTORICAL-D-ARCHIVE-2026-10-14-01';
    $p = $payload; $p['rectification'] = HistoricalRectificationEvidence::prepare($test, 9124);
    $db = new Uc011RectificationTestPdo(); $db->series = 'D'; $db->archiveApproved = false;
    $reject(static fn () => (new HistoricalInvoiceRectificationLinkRepository())->reconcile($db, $p, $result));
});
$case('multi-original-reviewed-sorted-insert-replay', static function () use ($evidence, $result): void {
    $secondUuid = '22222222-3333-4444-5555-666666666666';
    $secondParent = [
        'original_link_verified' => true,
        'original_legacy_id' => 9125,
        'original_uuid_factura' => $secondUuid,
        'original_num_visible' => 'A2024/102',
        'review_reference' => 'UC011-ORIGINAL-9125-REVIEW',
    ];
    $firstParent = [
        'original_link_verified' => true,
        'original_legacy_id' => 9123,
        'original_uuid_factura' => '11111111-2222-3333-4444-555555555555',
        'original_num_visible' => 'A2024/101',
        'review_reference' => 'UC011-ORIGINAL-9123-REVIEW',
    ];
    $review = ['rectification' => [
        'original_link_verified' => true, 'mode_verified' => true,
        'reason_verified' => true, 'mode' => 'DIFERENCIES',
        'reason' => 'RETORN_PARCIAL',
        'originals' => [$secondParent, $firstParent],
    ]];
    $multi = HistoricalRectificationEvidence::prepare($review, 9124);
    $review['rectification']['originals'] = [$firstParent, $secondParent];
    if ($multi !== HistoricalRectificationEvidence::prepare($review, 9124)) {
        throw new \RuntimeException('R original order affects idempotency material');
    }
    $p = [
        'series' => 'R', 'type' => 'R4', 'legacy_id' => 9124,
        'issuer' => ['nif' => 'G12345678'], 'rectification' => $multi,
    ];
    $db = new Uc011RectificationTestPdo();
    $db->additionalOriginals[$secondUuid] = [
        'UUID_FACTURA' => $secondUuid, 'NUM_VISIBLE' => 'A2024/102',
        'TIPUS_SERIE' => 'A', 'EMISSOR_NIF' => 'G12345678',
        'ESTAT_FACTURA' => 'HISTORICAL', 'ESTAT_AEAT' => 'NO_VERIFACTU',
        'SOURCE_CHANNEL' => 'MIGRACIO',
    ];
    $db->additionalSourceIds[$secondUuid] = '9125';
    $repo = new HistoricalInvoiceRectificationLinkRepository();
    $repo->reconcile($db, $p, $result);
    // Model MySQL's JSON representation on both stored parent links.
    foreach ($db->linked as &$storedLink) {
        $decoded = json_decode($storedLink['DETAILS'], true, 32, JSON_THROW_ON_ERROR);
        $storedLink['DETAILS'] = json_encode(array_reverse($decoded, true),
            JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR);
    }
    unset($storedLink);
    $repo->reconcile($db, $p, array_replace($result, ['idempotency_reused' => true]));
    if ($db->insertCount !== 2 || count($db->linked) !== 2) {
        throw new \RuntimeException('Multiple originals not persisted/replayed exactly once');
    }
    $tampered = $p;
    $tampered['rectification']['originals'][1]['mode'] = 'SUBSTITUCIO';
    try {
        $repo->reconcile($db, $tampered, $result);
    } catch (SifException $error) {
        if ($error->getCode() === 422) {
            return;
        }
        throw $error;
    }
    throw new \RuntimeException('Contradictory per-original mode was accepted');
});
$case('multi-original-second-link-failure-rolls-back', static function () use ($evidence, $result): void {
    $parent = [
        'original_link_verified' => true,
        'original_legacy_id' => 9123,
        'original_uuid_factura' => '11111111-2222-3333-4444-555555555555',
        'original_num_visible' => 'A2024/101',
        'review_reference' => 'UC011-REVIEW-SYNTHETIC-PARENT-9123',
    ];
    $second = $parent;
    $second['original_legacy_id'] = 9125;
    $second['original_uuid_factura'] = '22222222-3333-4444-5555-666666666666';
    $second['original_num_visible'] = 'A2024/102';
    $second['review_reference'] = 'UC011-REVIEW-SYNTHETIC-PARENT-9125';
    $p = [
        'series' => 'R', 'type' => 'R4', 'legacy_id' => 9124,
        'issuer' => ['nif' => 'G12345678'],
        'rectification' => HistoricalRectificationEvidence::prepare([
            'rectification' => [
                'original_link_verified' => true,
                'mode_verified' => true,
                'reason_verified' => true,
                'mode' => 'DIFERENCIES',
                'reason' => 'RETORN_PARCIAL',
                'originals' => [$second, $parent],
            ],
        ], 9124),
    ];
    $db = new Uc011RectificationTestPdo();
    $db->failNthInsert = 2;
    $db->additionalOriginals[$second['original_uuid_factura']] = [
        'UUID_FACTURA' => $second['original_uuid_factura'],
        'NUM_VISIBLE' => $second['original_num_visible'],
        'TIPUS_SERIE' => 'A',
        'EMISSOR_NIF' => 'G12345678',
        'ESTAT_FACTURA' => 'HISTORICAL',
        'ESTAT_AEAT' => 'NO_VERIFACTU',
        'SOURCE_CHANNEL' => 'MIGRACIO',
    ];
    $db->additionalSourceIds[$second['original_uuid_factura']] = '9125';
    $runner = new \Prisma\Sif\Database\TransactionRunner($db);
    try {
        $runner->run(static function (\PDO $connection) use ($p, $result): void {
            (new HistoricalInvoiceRectificationLinkRepository())->reconcile(
                $connection, $p, $result
            );
        });
        throw new \RuntimeException('Multi-parent second insert unexpectedly committed');
    } catch (\RuntimeException $error) {
        if ($error->getMessage() !== 'UC011_SYNTHETIC_SECOND_PARENT_FAILED') {
            throw $error;
        }
    }
    if ($db->rollbacks !== 1 || $db->commits !== 0 || $db->linked !== []) {
        throw new \RuntimeException('A partially linked R escaped rollback');
    }
});
$case('multi-original-duplicate-review-reference-rejected', static function () use ($evidence, $reject): void {
    $first = $evidence['rectification'];
    $second = $first;
    $second['original_legacy_id'] = 9125;
    $second['original_uuid_factura'] = '22222222-3333-4444-5555-666666666666';
    $second['original_num_visible'] = 'A2024/102';
    $group = ['rectification' => [
        'original_link_verified' => true, 'mode_verified' => true, 'reason_verified' => true,
        'mode' => 'DIFERENCIES', 'reason' => 'RETORN_PARCIAL',
        'originals' => [$first, $second],
    ]];
    $reject(static fn () => HistoricalRectificationEvidence::prepare($group, 9124));
});
$case('date-source-retained', static function (): void {
    $adapter = new HistoricalInvoiceLegacyPayloadAdapter();
    $method = new \ReflectionMethod($adapter, 'verifiedHistoricalPaymentDate');
    if ($method->invoke($adapter, '2024-04-15 13:25:00') !== '2024-04-15 13:25:00'
        || $method->invoke($adapter, null) !== null) {
        throw new \RuntimeException('Date did not propagate');
    }
});
$case('invalid-date-rejected', static function () use ($reject): void {
    $method = new \ReflectionMethod(new HistoricalInvoiceLegacyPayloadAdapter(), 'verifiedHistoricalPaymentDate');
    $reject(static fn () => $method->invoke(new HistoricalInvoiceLegacyPayloadAdapter(), '0000-00-00 00:00:00'));
});
echo json_encode(['suite'=>'uc011-reviewed-rectification','passed'=>$passed,'failed'=>$failed,
    'mysql_real'=>'NOT_RUN','fiscal_import'=>'NOT_RUN'], JSON_THROW_ON_ERROR), "\n";
exit($failed === 0 ? 0 : 1);
