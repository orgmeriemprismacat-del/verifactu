<?php
declare(strict_types=1);

namespace Prisma\Sif\Tests\Unit;

require dirname(__DIR__, 2) . '/src/autoload.php';

use Prisma\Sif\Service\WebInvoiceRelationWriter;
use PDO;
use PDOStatement;
use PDOException;
use RuntimeException;
use DomainException;

/** No PDO drivers or live databases required; all SQL results are fixtures. */
final class BridgeFakePdo extends PDO
{
    public array $invoice = [];
    public array $originals = [];
    public array $relations = [];
    public array $enrollments = [];
    public array $links = [];
    public bool $failInsert = false;
    private bool $inside = false;

    public function __construct() {}
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        return new BridgeFakeStatement($this, $query);
    }
    public function beginTransaction(): bool { $this->inside=true; return true; }
    public function commit(): bool { $this->inside=false; return true; }
    public function rollBack(): bool { $this->inside=false; return true; }
    public function inTransaction(): bool { return $this->inside; }

    public function run(string $sql, array $params): array
    {
        if (str_contains($sql, 'FROM factura WHERE UUID_FACTURA')) {
            return $this->invoice === [] ? [] : [$this->invoice];
        }
        if (str_contains($sql, 'FROM factura_rectificacio')) {
            return array_map(static fn (string $id): array => [$id], $this->originals);
        }
        if (str_contains($sql, 'COUNT(*) FROM fact_rels')) {
            return [['n' => 1]];
        }
        if (str_contains($sql, 'FROM fact_rels r')) {
            return array_values(array_filter($this->relations,
                static fn (array $r): bool => in_array($r['UUID_FACTURA'], $params, true)));
        }
        if (str_contains($sql, 'FROM inscripcions WHERE ID IN')) {
            return array_values(array_filter($this->enrollments,
                static fn (array $r): bool => in_array((int) $r['ID'], $params, true)));
        }
        if (str_contains($sql, 'FROM inscripcions WHERE FACTURA_RELACIONADA IN')) {
            return array_values(array_filter($this->enrollments,
                static fn (array $r): bool => in_array((int) $r['FACTURA_RELACIONADA'], $params, true)));
        }
        if (str_contains($sql, 'FROM fact_rels WHERE LOWER(SIF_UUID_FACTURA)')) {
            return array_values(array_filter($this->links,
                static fn (array $r): bool => strtolower($r['SIF_UUID_FACTURA']) === $params[0]));
        }
        if (str_contains($sql, 'FROM fact_rels WHERE IDEMPOTENCY_KEY IN')) {
            return array_values(array_filter($this->links,
                static fn (array $r): bool => in_array($r['IDEMPOTENCY_KEY'], $params, true)));
        }
        if (str_contains($sql, 'INSERT INTO fact_rels')) {
            if ($this->failInsert) throw new PDOException('synthetic WEB outage');
            foreach ($this->links as $row) {
                if ($row['IDEMPOTENCY_KEY'] === $params[3]) {
                    throw new PDOException('duplicate idempotency key');
                }
            }
            $this->links[] = [
                'ID' => count($this->links) + 1,
                'FACTURA_RELACIONADA' => $params[0],
                'SIF_UUID_FACTURA' => $params[1],
                'TIPUS_DOCUMENT' => $params[2],
                'SYNC_STATE' => 'VERIFIED',
                'IDEMPOTENCY_KEY' => $params[3],
            ];
            return [];
        }
        if (str_contains($sql, "UPDATE fact_rels SET SYNC_STATE='VERIFIED'")) {
            foreach ($this->links as &$row) {
                if ($row['ID'] === $params[0] && $row['SYNC_STATE'] === 'PENDING') {
                    $row['SYNC_STATE'] = 'VERIFIED';
                }
            }
            unset($row);
            return [];
        }
        throw new RuntimeException('Unknown SQL in fixture: ' . $sql);
    }
}

final class BridgeFakeStatement extends PDOStatement
{
    private array $results = [];
    public function __construct(private BridgeFakePdo $db, private string $sql) {}
    public function execute(?array $params = null): bool
    {
        $this->results = $this->db->run($this->sql, $params ?? []);
        return true;
    }
    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array
    {
        if ($mode === PDO::FETCH_COLUMN) {
            return array_map(static fn (array $row): mixed => reset($row), $this->results);
        }
        return $this->results;
    }
    public function fetchColumn(int $column = 0): mixed
    {
        if ($this->results === []) return false;
        return array_values($this->results[0])[$column] ?? false;
    }
}

function bridgeCheck(bool $ok, string $message): void
{
    if (!$ok) throw new RuntimeException('FAIL: ' . $message);
}

function bridgeConflict(callable $work, string $code): void
{
    try {
        $work();
    } catch (DomainException $error) {
        bridgeCheck($error->getMessage() === $code, 'expected ' . $code);
        return;
    }
    throw new RuntimeException('Expected conflict ' . $code);
}

function bridgeFixture(string $type = 'F1'): array
{
    $uuid = 'aaaaaaaa-1111-4111-8111-000000000001';
    $sif = new BridgeFakePdo();
    $web = new BridgeFakePdo();
    $sif->invoice = [
        'UUID_FACTURA' => $uuid,
        'TIPUS_FACTURA' => $type,
        'ESTAT_FACTURA' => 'ISSUED',
        'ESTAT_AEAT' => 'PENDING',
        'SOURCE_CHANNEL' => 'INTRANET',
    ];
    $sif->relations = [
        [
            'UUID_FACTURA' => $uuid,
            'SOURCE_TYPE' => 'INSCRIPCIO',
            'SOURCE_ID' => '101',
            'FACTURA_RELACIONADA' => 700,
            'ID_FACTURA_LINIA' => 10,
            'LINE_UUID' => $uuid,
            'LINE_SOURCE_TYPE' => 'INSCRIPCIO',
            'LINE_SOURCE_ID' => '101',
        ],
        [
            'UUID_FACTURA' => $uuid,
            'SOURCE_TYPE' => 'INSCRIPCIO',
            'SOURCE_ID' => '102',
            'FACTURA_RELACIONADA' => 700,
            'ID_FACTURA_LINIA' => 11,
            'LINE_UUID' => $uuid,
            'LINE_SOURCE_TYPE' => 'INSCRIPCIO',
            'LINE_SOURCE_ID' => '102',
        ],
    ];
    $web->enrollments = [
        ['ID'=>101,'FACTURA_RELACIONADA'=>700,'ANY'=>2026,'ENTITAT'=>null],
        ['ID'=>102,'FACTURA_RELACIONADA'=>700,'ANY'=>2026,'ENTITAT'=>null],
        // Another member of the group is not automatically a fiscal source.
        ['ID'=>103,'FACTURA_RELACIONADA'=>700,'ANY'=>2026,'ENTITAT'=>null],
    ];
    return [$sif, $web, $uuid];
}

final class WebInvoiceRelationWriterNoDbTest
{
    public function testGroupBridgeReplayOutageRectificationAndHistory(): void
    {
$writer = new WebInvoiceRelationWriter();
[$sif, $web, $uuid] = bridgeFixture();
bridgeCheck($writer->sync($sif, $web, $uuid) === 'DONE', 'new invoice written');
bridgeCheck(count($web->links) === 1, 'group/document, not per-inscription rows');
bridgeCheck($web->links[0]['TIPUS_DOCUMENT'] === 'INVOICE', 'correct type');
bridgeCheck($writer->sync($sif, $web, $uuid) === 'DONE', 'replay');
bridgeCheck(count($web->links) === 1, 'replay keeps one row');

[$sif, $web, $uuid] = bridgeFixture();
$web->failInsert = true;
try {
    $writer->sync($sif, $web, $uuid);
    throw new RuntimeException('Expected simulated WEB outage');
} catch (PDOException $error) {
    bridgeCheck(!$web->inTransaction(), 'WEB rollback on network outage');
    bridgeCheck($web->links === [], 'no WEB rows persisted');
}
$web->failInsert = false;
bridgeCheck($writer->sync($sif, $web, $uuid) === 'DONE', 'same UUID recoverable');
bridgeCheck(count($web->links) === 1, 'retry does not create second bridge');

[$sif, $web, $uuid] = bridgeFixture();
$web->enrollments[2]['ANY'] = 2025;
bridgeConflict(fn () => $writer->sync($sif, $web, $uuid), 'SIF_WEB_ORIGIN_SCOPE_CONFLICT');

[$sif, $web, $uuid] = bridgeFixture();
$sif->relations[0]['LINE_UUID'] = 'bbbbbbbb-1111-4111-8111-000000000001';
bridgeConflict(fn () => $writer->sync($sif, $web, $uuid), 'SIF_ORIGIN_LINE_MISMATCH');

[$sif, $web, $uuid] = bridgeFixture();
$sif->invoice['ESTAT_FACTURA'] = 'HISTORICAL';
$sif->invoice['ESTAT_AEAT'] = 'NO_VERIFACTU';
$sif->invoice['SOURCE_CHANNEL'] = 'MIGRACIO';
bridgeConflict(fn () => $writer->sync($sif, $web, $uuid), 'DOCUMENT_NOT_CURRENT_ISSUED');
bridgeCheck($web->links === [], 'historical rows untouched');

[$sif, $web, $uuid] = bridgeFixture();
$sif->invoice['TIPUS_FACTURA'] = 'R4';
$sif->originals = ['bbbbbbbb-1111-4111-8111-000000000001'];
foreach ($sif->relations as &$rel) {
    $rel['UUID_FACTURA'] = $sif->originals[0];
    $rel['LINE_UUID'] = $sif->originals[0];
}
unset($rel);
bridgeCheck($writer->sync($sif, $web, $uuid) === 'DONE', 'rectification resolved via original');
bridgeCheck(count($web->links) === 1
    && $web->links[0]['TIPUS_DOCUMENT'] === 'RECTIFICATIVA',
    'rectification group/document correctly linked');



    }
    public function testLegacyKeysMixedCaseUuidAndPendingLinkRemainIdempotent(): void
    {
        [$sif, $web, $uuid] = bridgeFixture();
        $key = hash('sha256', 'SIF|WEB|FACT_RELS|V1|700|' . $uuid);
        $web->links[] = [
            'ID'=>1, 'FACTURA_RELACIONADA'=>700,
            'SIF_UUID_FACTURA'=>strtoupper($uuid),
            'TIPUS_DOCUMENT'=>'INVOICE',
            'SYNC_STATE'=>'PENDING',
            'IDEMPOTENCY_KEY'=>$key,
        ];
        $writer = new WebInvoiceRelationWriter();
        bridgeCheck($writer->sync($sif, $web, $uuid) === 'DONE', 'historical-format key accepted');
        bridgeCheck(count($web->links) === 1, 'no duplicate for existing pair');
        bridgeCheck($web->links[0]['SYNC_STATE'] === 'VERIFIED', 'only verified new document link');
        bridgeCheck($web->links[0]['IDEMPOTENCY_KEY'] === $key, 'legacy key never changed');
        bridgeCheck($writer->sync($sif, $web, $uuid) === 'DONE', 'idempotent legacy retry');
        bridgeCheck(count($web->links) === 1, 'legacy retry still one row');
    }

    public function testConflictingOrReviewedExistingLinkIsNotOverwritten(): void
    {
        [$sif, $web, $uuid] = bridgeFixture();
        $web->links[] = [
            'ID'=>1, 'FACTURA_RELACIONADA'=>999,
            'SIF_UUID_FACTURA'=>$uuid, 'TIPUS_DOCUMENT'=>'INVOICE',
            'SYNC_STATE'=>'PENDING', 'IDEMPOTENCY_KEY'=>'old:unknown',
        ];
        bridgeConflict(
            fn () => (new WebInvoiceRelationWriter())->sync($sif, $web, $uuid),
            'EXISTING_WEB_DOCUMENT_CONFLICT'
        );
        bridgeCheck($web->links[0]['FACTURA_RELACIONADA'] === 999, 'group unchanged');
        $web->links[0]['FACTURA_RELACIONADA'] = 700;
        $web->links[0]['SYNC_STATE'] = 'REVIEW_REQUIRED';
        bridgeConflict(
            fn () => (new WebInvoiceRelationWriter())->sync($sif, $web, $uuid),
            'EXISTING_LINK_REQUIRES_REVIEW'
        );
        bridgeCheck($web->links[0]['SYNC_STATE'] === 'REVIEW_REQUIRED', 'human review preserved');
    }

    public function testAlreadyRectifiedOriginalRetainsValidDocumentProjection(): void
    {
        [$sif, $web, $uuid] = bridgeFixture();
        $sif->invoice['ESTAT_FACTURA'] = 'RECTIFIED';
        bridgeCheck((new WebInvoiceRelationWriter())->sync($sif, $web, $uuid) === 'DONE',
            'original can be projected after later rectification');
        bridgeCheck(count($web->links) === 1, 'original still one WEB document link');
    }

    public function testMixedGroupEvidenceCannotCreateVerifyOrReverifyLink(): void
    {
        foreach ([null,'PENDING','VERIFIED'] as $state) {
            foreach ([false,true] as $reverse) {
                [$sif,$web,$uuid]=bridgeFixture();
                if ($state!==null) $web->links[]=[
                    'ID'=>1,'FACTURA_RELACIONADA'=>700,'SIF_UUID_FACTURA'=>$uuid,
                    'TIPUS_DOCUMENT'=>'INVOICE','SYNC_STATE'=>$state,'IDEMPOTENCY_KEY'=>'original-key',
                ];
                $duplicate=$sif->relations[0];$duplicate['FACTURA_RELACIONADA']=null;
                $sif->relations[]=$duplicate;
                if ($reverse) $sif->relations=array_reverse($sif->relations);
                $before=$web->links;$invoice=$sif->invoice;$relations=$sif->relations;
                $writer=new WebInvoiceRelationWriter();
                for ($attempt=0;$attempt<2;$attempt++) {
                    bridgeConflict(fn()=>$writer->sync($sif,$web,$uuid),'SIF_WEB_ORIGIN_SCOPE_CONFLICT');
                    bridgeCheck($web->links===$before,'conflict/retry preserves links and keys');
                    bridgeCheck(!$web->inTransaction(),'conflict releases WEB transaction');
                    bridgeCheck($sif->invoice===$invoice && $sif->relations===$relations,'fiscal source unchanged');
                }
            }
        }
    }

}
