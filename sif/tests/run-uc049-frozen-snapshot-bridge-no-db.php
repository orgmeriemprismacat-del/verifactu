<?php

declare(strict_types=1);

/**
 * UC-049: exercise the REAL immutable ALTA reader + REAL fiscal document
 * custody integration through final repositories, using only synthetic PDO.
 *
 * php sif/tests/run-uc049-frozen-snapshot-bridge-no-db.php
 *
 * No MySQL driver, HTTP, HMAC secret, SMTP, outbox, real invoice or data writes.
 */
if (PHP_SAPI !== 'cli') {
    exit(2);
}
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Domain\HashCalculator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\DocumentAccessRepository;
use Prisma\Sif\Repository\InvoiceReadRepository;
use Prisma\Sif\Service\PrivateDocumentStore;
use Prisma\Sif\Service\Uc049InvoiceEmailPreflight;
use Prisma\Sif\Service\Uc049InvoiceMailInspectionService;

final class Uc049FrozenBridgeStatement extends PDOStatement
{
    private bool $executed = false;

    public function __construct(
        private array $rows,
        private array $expectedParams
    ) {
    }

    public function execute(?array $params = null): bool
    {
        if ($params !== $this->expectedParams) {
            throw new RuntimeException('UC049 frozen bridge: unexpected bound SQL parameters');
        }
        $this->executed = true;
        return true;
    }

    public function fetch(int $mode = PDO::FETCH_DEFAULT, int $cursorOrientation = PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed
    {
        if (!$this->executed || $mode !== PDO::FETCH_ASSOC) {
            throw new RuntimeException('UC049 frozen bridge: invalid fetch contract');
        }
        return array_shift($this->rows) ?? false;
    }

    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array
    {
        if (!$this->executed || $mode !== PDO::FETCH_ASSOC) {
            throw new RuntimeException('UC049 frozen bridge: invalid fetchAll contract');
        }
        return $this->rows;
    }
}

final class Uc049FrozenBridgePdo extends PDO
{
    public array $queryKinds = [];

    public function __construct(
        private string $invoiceUuid,
        private array $documentRow,
        private array $invoiceRow,
        private ?array $altaRow,
        private array $relations
    ) {
    }

    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        if ($options !== [] || preg_match('/\b(INSERT|UPDATE|DELETE|REPLACE|ALTER|DROP|CREATE)\b/i', $query)) {
            throw new RuntimeException('UC049 frozen bridge: mutating SQL is forbidden');
        }
        if (str_contains($query, 'FROM factura_documents') && str_contains($query, 'WHERE ID = ?')) {
            $this->queryKinds[] = 'DOCUMENT';
            return new Uc049FrozenBridgeStatement([$this->documentRow], [7]);
        }
        if (str_contains($query, 'FROM factura_registres') && str_contains($query, "TIPUS_REGISTRE = 'ALTA'")) {
            $this->queryKinds[] = 'FROZEN_ALTA';
            return new Uc049FrozenBridgeStatement($this->altaRow !== null ? [$this->altaRow] : [], [$this->invoiceUuid]);
        }
        if (str_contains($query, 'FROM factura WHERE') && str_contains($query, 'UUID_FACTURA = ?')) {
            $this->queryKinds[] = 'INVOICE';
            return new Uc049FrozenBridgeStatement([$this->invoiceRow], [$this->invoiceUuid]);
        }
        if (str_contains($query, 'FROM fact_rels') && str_contains($query, 'WHERE UUID_FACTURA = ?')) {
            $this->queryKinds[] = 'RELATIONS';
            return new Uc049FrozenBridgeStatement($this->relations, [$this->invoiceUuid]);
        }
        throw new RuntimeException('UC049 frozen bridge: unexpected SQL statement');
    }
}

$passed = 0;
$failed = 0;
$check = static function (bool $condition, string $label) use (&$passed, &$failed): void {
    if ($condition) {
        ++$passed;
        echo 'PASS ' . $label . "\n";
    } else {
        ++$failed;
        fwrite(STDERR, 'FAIL ' . $label . "\n");
    }
};
$expect = static function (int $status, callable $callback, string $label) use ($check): void {
    try {
        $callback();
        $check(false, $label);
    } catch (SifException $error) {
        $check((int) $error->getCode() === $status, $label);
    } catch (Throwable $error) {
        $check(false, $label . ' unexpected ' . $error::class);
    }
};

$uuid = '11111111-2222-4333-8444-555555555555';
$number = 'A-2026-0001';
$email = 'factura.exemple@example.org';
$billing = [
    'name' => 'Entitat QA',
    'nif' => 'B12345678',
    'email' => $email,
];
$totals = ['total' => '100.00'];
$lines = [['concept' => 'Formacio', 'total' => '100.00']];
$payload = [
    'uuid_factura' => $uuid,
    'num_visible' => $number,
    'type' => 'F1',
    'billing' => $billing,
    'totals' => $totals,
    'lines' => $lines,
    'fiscal_snapshot' => [
        'invoice' => [
            'number' => $number,
            'type' => 'F1',
            'billing' => $billing,
            'totals' => $totals,
            'lines' => $lines,
        ],
    ],
];
$hash = (new HashCalculator())->calculate($payload, null);
$alta = [
    'ID' => 5, 'UUID_FACTURA' => $uuid, 'FISCAL_ORDER' => 1,
    'TIPUS_REGISTRE' => 'ALTA', 'HASH_FACT' => $hash,
    'HASH_FACT_ANT' => null, 'PAYLOAD_JSON' => json_encode($payload, JSON_THROW_ON_ERROR),
    'DATE_CREATED' => '2026-10-24 10:00:00',
];
$invoice = [
    'UUID_FACTURA' => $uuid, 'NUM_VISIBLE' => $number,
    'TIPUS_FACTURA' => 'F1', 'TIPUS_SERIE' => 'A', 'ANY_FACT' => 2026,
    'DATA_EMISSIO' => '2026-10-24 10:00:00',
    'ESTAT_FACTURA' => 'ISSUED', 'ESTAT_COBRAMENT' => 'PENDING',
    'ESTAT_AEAT' => 'PENDING', 'BILLING_EMAIL' => $email,
];
$pdf = "%PDF-1.4\nUC049 synthetic fiscal PDF\n%%EOF\n";
$document = [
    'ID' => 7, 'UUID_FACTURA' => $uuid, 'TIPUS' => 'PDF',
    'ESTAT' => 'READY', 'PATH_FITXER' => 'invoice.pdf',
    'STORAGE_REF' => 'invoice.pdf', 'HASH_FITXER' => hash('sha256', $pdf),
];
$relations = [['UUID_FACTURA' => $uuid, 'SOURCE_TYPE' => 'INSCRIPCIO', 'VISIBLE_ALUMNE' => 1]];
$actor = [
    'actor_id' => 'secretaria-qa', 'roles' => ['FACTURACIO'],
    'invoice_scope_source' => 'INTERNAL_ROLE',
    'invoice_scope_role' => 'FACTURACIO',
    'invoice_scope' => ['all' => true, 'projection' => 'FULL'],
];
$create = static function (
    PrivateDocumentStore $store,
    array $doc,
    array $factura,
    ?array $frozenAlta,
    array $rels
) use ($uuid): array {
    $db = new Uc049FrozenBridgePdo($uuid, $doc, $factura, $frozenAlta, $rels);
    $service = new Uc049InvoiceMailInspectionService(
        $db,
        new DocumentAccessRepository(),
        new InvoiceReadRepository(),
        $store,
        new Uc049InvoiceEmailPreflight()
    );
    return [$service, $db];
};

$root = sys_get_temp_dir() . '/uc049-frozen-bridge-' . bin2hex(random_bytes(6));
if (!mkdir($root, 0700) && !is_dir($root)) {
    throw new RuntimeException('UC049 frozen bridge could not create isolated directory');
}
try {
    file_put_contents($root . '/invoice.pdf', $pdf);
    $store = new PrivateDocumentStore($root);
    [$service, $db] = $create($store, $document, $invoice, $alta, $relations);
    $result = $service->inspect($actor, 7);
    $check(($result['status'] ?? null) === 'REVIEW_REQUIRED'
        && ($result['send_allowed'] ?? null) === false
        && ($result['outbox_queued'] ?? null) === false,
        'real ALTA verifier and private PDF return review-only');
    $check($db->queryKinds === ['DOCUMENT', 'INVOICE', 'INVOICE', 'FROZEN_ALTA', 'RELATIONS'],
        'real reader performs five parameterized SELECTs in expected order');
    $check(($result['recipient_authorization'] ?? null) === 'NOT_PROVEN',
        'matching frozen invoice email does not grant fiscal recipient authorization');

    // Physically remove the bytes: tampered/missing fiscal proof must fail 409
    // BEFORE any PrivateDocumentStore read (which would otherwise return 503).
    unlink($root . '/invoice.pdf');
    try {
        $invalidHashAlta = array_replace($alta, ['HASH_FACT' => str_repeat('f', 64)]);
        [$brokenHash] = $create($store, $document, $invoice, $invalidHashAlta, $relations);
        $expect(409, static fn() => $brokenHash->inspect($actor, 7),
            'tampered ALTA hash rejected before reading custody bytes');
        $missingAlta = $create($store, $document, $invoice, null, $relations);
        $expect(409, static fn() => $missingAlta[0]->inspect($actor, 7),
            'missing fiscal ALTA rejected before reading custody bytes');

        $differentEmail = array_replace($invoice, ['BILLING_EMAIL' => 'someone-else@example.org']);
        [$wrongRecipient] = $create($store, $document, $differentEmail, $alta, $relations);
        $expect(409, static fn() => $wrongRecipient->inspect($actor, 7),
            'relational email differing from immutable ALTA rejected before private read');

        $differentFrozenPayload = $payload;
        $differentFrozenPayload['fiscal_snapshot']['invoice']['billing']['email'] = 'someone-else@example.org';
        $differentAlta = array_replace($alta, [
            'PAYLOAD_JSON' => json_encode($differentFrozenPayload, JSON_THROW_ON_ERROR),
            'HASH_FACT' => (new HashCalculator())->calculate($differentFrozenPayload, null),
        ]);
        [$inconsistentFrozen] = $create($store, $document, $invoice, $differentAlta, $relations);
        $expect(409, static fn() => $inconsistentFrozen->inspect($actor, 7),
            'ALTA duplicated fiscal billing disagreement rejected before private read');
    } finally {
        file_put_contents($root . '/invoice.pdf', $pdf);
    }
} finally {
    @unlink($root . '/invoice.pdf');
    @rmdir($root);
}

echo "UC049 real frozen ALTA bridge: {$passed} PASS / {$failed} FAIL (native PHP, synthetic PDO only)\n";
exit($failed === 0 ? 0 : 1);
