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
use Prisma\Sif\Service\Uc049FiscalContactEvidenceReader;
use Prisma\Sif\Service\PayloadIdempotencyValidator;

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

    public function fetchColumn(int $column = 0): mixed
    {
        if (!$this->executed) {
            throw new RuntimeException('UC049 frozen bridge: unreadable audit COUNT');
        }
        $row = array_shift($this->rows);
        return is_array($row) ? ($row[$column] ?? false) : false;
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
        private array $relations,
        private ?array $profileRow = null,
        private int $auditCount = 0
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
        if (preg_match('/\bFROM\s+factura\s+WHERE\s+UUID_FACTURA\s*=\s*\?/i', $query) === 1) {
            $this->queryKinds[] = 'INVOICE';
            return new Uc049FrozenBridgeStatement([$this->invoiceRow], [$this->invoiceUuid]);
        }
        if (str_contains($query, 'FROM fact_rels') && str_contains($query, 'WHERE UUID_FACTURA = ?')) {
            $this->queryKinds[] = 'RELATIONS';
            return new Uc049FrozenBridgeStatement($this->relations, [$this->invoiceUuid]);
        }
        if (str_contains($query, 'FROM billing_profile_history')) {
            $this->queryKinds[] = 'PROFILE';
            return new Uc049FrozenBridgeStatement(
                $this->profileRow !== null ? [$this->profileRow] : [],
                ['FACTURA', $this->invoiceUuid]
            );
        }
        if (str_contains($query, 'FROM sif_audit_event')) {
            $this->queryKinds[] = 'CONFIRMATION_AUDIT';
            return new Uc049FrozenBridgeStatement(
                [[0 => $this->auditCount]],
                [
                    'FACTURA', $this->invoiceUuid, 'CONFIRM_FISCAL_SNAPSHOT',
                    'SUCCEEDED', strtolower((string) ($this->profileRow['SNAPSHOT_HASH'] ?? '')),
                ]
            );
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
    'BILLING_NOM_RAO' => $billing['name'], 'BILLING_NIF_CIF' => $billing['nif'],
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
    array $rels,
    ?array $profile = null,
    int $auditMatches = 0
) use ($uuid): array {
    $db = new Uc049FrozenBridgePdo($uuid, $doc, $factura, $frozenAlta, $rels, $profile, $auditMatches);
    $service = new Uc049InvoiceMailInspectionService(
        $db,
        new DocumentAccessRepository(),
        new InvoiceReadRepository(),
        $store,
        new Uc049InvoiceEmailPreflight(),
        null,
        new Uc049FiscalContactEvidenceReader()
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
    $check($db->queryKinds === ['DOCUMENT', 'INVOICE', 'INVOICE', 'FROZEN_ALTA', 'RELATIONS', 'PROFILE'],
        'real reader performs six parameterized SELECTs with optional fiscal contact evidence');
    $check(($result['recipient_authorization'] ?? null) === 'NOT_PROVEN'
        && ($result['fiscal_contact_evidence'] ?? null) === 'NO_OPERATOR_CONFIRMATION_RECORD',
        'missing UC069 confirmation does not prevent preview or grant authorization');

    $confirmationHash = (new PayloadIdempotencyValidator())->calculateHash($payload);
    $profile = [
        'SNAPSHOT_HASH' => $confirmationHash,
        'BILLING_SNAPSHOT_JSON' => json_encode($payload, JSON_THROW_ON_ERROR),
        'VERSION_NO' => 1,
        'CHANGE_REASON' => 'UC069_CONFIRMED_BEFORE_ISSUE',
    ];
    [$confirmed, $confirmedDb] = $create(
        $store, $document, $invoice, $alta, $relations, $profile, 1
    );
    $confirmedReview = $confirmed->inspect($actor, 7);
    $check(($confirmedReview['fiscal_contact_evidence'] ?? null) === 'UC069_OPERATOR_SNAPSHOT_CONFIRMED'
        && ($confirmedReview['recipient_authorization'] ?? null) === 'NOT_PROVEN'
        && ($confirmedReview['send_allowed'] ?? null) === false,
        'UC069 fiscal confirmation exists but never grants email delivery');
    $check(array_slice($confirmedDb->queryKinds, -2) === ['PROFILE', 'CONFIRMATION_AUDIT'],
        'UC069 profile and one matching audit read before PDF');

    // Physically remove the bytes: tampered/missing fiscal proof must fail 409
    // BEFORE any PrivateDocumentStore read (which would otherwise return 503).
    unlink($root . '/invoice.pdf');
    try {
        $changedProfile = array_replace($profile, [
            'BILLING_SNAPSHOT_JSON' => json_encode(
                array_replace($payload, ['billing' => array_replace($billing, [
                    'email' => 'other@example.org',
                ])]), JSON_THROW_ON_ERROR
            ),
        ]);
        [$badContact] = $create($store, $document, $invoice, $alta, $relations, $changedProfile, 1);
        $expect(409, static fn() => $badContact->inspect($actor, 7),
            'UC069 contact evidence mismatch refused before private read');
        foreach ([
            'nif' => ['nif' => 'B87654321'],
            'fiscal name' => ['name' => 'Different Fiscal Company'],
        ] as $kind => $change) {
            $changedIdentity = array_replace($payload, [
                'billing' => array_replace($billing, $change),
            ]);
            $wrongIdentityProfile = array_replace($profile, [
                'BILLING_SNAPSHOT_JSON' => json_encode($changedIdentity, JSON_THROW_ON_ERROR),
                'SNAPSHOT_HASH' => (new PayloadIdempotencyValidator())->calculateHash($changedIdentity),
            ]);
            [$wrongIdentity] = $create(
                $store, $document, $invoice, $alta, $relations, $wrongIdentityProfile, 1
            );
            $expect(409, static fn() => $wrongIdentity->inspect($actor, 7),
                'UC069 confirmed ' . $kind . ' differs from frozen fiscal receiver before PDF read');
        }
        [$noConsentAudit] = $create($store, $document, $invoice, $alta, $relations, $profile, 0);
        $expect(409, static fn() => $noConsentAudit->inspect($actor, 7),
            'UC069 profile without matching approval event refused before private read');

        $invalidHashAlta = array_replace($alta, ['HASH_FACT' => str_repeat('f', 64)]);
        [$brokenHash] = $create($store, $document, $invoice, $invalidHashAlta, $relations);
        $expect(409, static fn() => $brokenHash->inspect($actor, 7),
            'tampered ALTA hash rejected before reading custody bytes');
        $missingAlta = $create($store, $document, $invoice, null, $relations);
        $expect(409, static fn() => $missingAlta[0]->inspect($actor, 7),
            'missing fiscal ALTA rejected before reading custody bytes');

        foreach ([
            'fiscal name' => ['BILLING_NOM_RAO' => 'Altered Commercial Name'],
            'fiscal NIF' => ['BILLING_NIF_CIF' => 'B87654321'],
            'fiscal NIF array' => ['BILLING_NIF_CIF' => ['B12345678']],
        ] as $label => $mutated) {
            [$mismatched] = $create(
                $store, $document, array_replace($invoice, $mutated), $alta, $relations
            );
            $expect(409, static fn() => $mismatched->inspect($actor, 7),
                'mutable invoice ' . $label . ' differs from ALTA before private PDF read');
        }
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
