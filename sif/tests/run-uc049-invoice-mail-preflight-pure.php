<?php

declare(strict_types=1);

/**
 * UC-049: read-only preview only, no SMTP/HTTP/MySQL or writes to SIF.
 * Use: php sif/tests/run-uc049-invoice-mail-preflight-pure.php
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(2);
}
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\DocumentAccessRepository;
use Prisma\Sif\Repository\InvoiceReadRepository;
use Prisma\Sif\Service\PrivateDocumentStore;
use Prisma\Sif\Service\Uc049InvoiceEmailPreflight;
use Prisma\Sif\Service\Uc049InvoiceMailInspectionService;

$passed = 0;
$failed = 0;
$assert = static function (bool $success, string $name) use (&$passed, &$failed): void {
    if ($success) {
        $passed++;
        echo "PASS {$name}\n";
    } else {
        $failed++;
        fwrite(STDERR, "FAIL {$name}\n");
    }
};
$expect = static function (int $httpCode, callable $fn, string $name) use ($assert): void {
    try {
        $fn();
        $assert(false, $name);
    } catch (SifException $e) {
        $assert($e->getCode() === $httpCode, $name);
    } catch (Throwable $e) {
        $assert(false, $name . ' unexpected ' . $e::class);
    }
};

$uuid = '11111111-2222-4333-8444-555555555555';
$actor = [
    'actor_id' => 'secretaria-qa', 'roles' => ['FACTURACIO'],
    'invoice_scope_source' => 'INTERNAL_ROLE',
    'invoice_scope_role' => 'FACTURACIO',
    'invoice_scope' => ['all' => true, 'projection' => 'FULL'],
];
$invoice = [
    'UUID_FACTURA' => $uuid, 'ESTAT_FACTURA' => 'ISSUED',
    'NUM_VISIBLE' => 'A-2026-0001', 'BILLING_EMAIL' => 'Factura.Exemple@example.org',
    'BILLING_NOM_RAO' => 'Entitat QA', 'BILLING_NIF_CIF' => 'B12345678',
    'ESTAT_COBRAMENT' => 'PENDING',
];
$pdf = "%PDF-1.4\nA PDF fixture\n%%EOF\n";
$document = [
    'ID' => 7, 'UUID_FACTURA' => $uuid, 'TIPUS' => 'PDF', 'ESTAT' => 'READY',
    'PATH_FITXER' => 'invoice.pdf', 'STORAGE_REF' => 'invoice.pdf',
    'HASH_FITXER' => hash('sha256', $pdf),
];
$relations = [[
    'UUID_FACTURA' => $uuid, 'SOURCE_TYPE' => 'INSCRIPCIO',
    'VISIBLE_ALUMNE' => 1,
]];
$policy = new Uc049InvoiceEmailPreflight();
$review = $policy->inspect($actor, $invoice, $relations, $document, $pdf, 'factura.exemple@example.org');
$assert($review['ok'] === true && $review['status'] === 'REVIEW_REQUIRED', 'valid fiscal PDF remains review-only');
$assert($review['send_allowed'] === false && $review['outbox_queued'] === false, 'no implicit SMTP or outbox permission');
$assert($review['document_integrity_verified'] === true, 'verified bytes reported');
$assert($review['recipient_authorization'] === 'NOT_PROVEN', 'billing email is not authorization');
$assert($review['relation_scope'] === 'SINGLE_ENROLLMENT_UNVERIFIED', 'single relation still unverified');
$assert($review['reason'] === 'VERIFIED_RECIPIENT_EVIDENCE_MISSING', 'recipient evidence explicitly missing');
$assert(!str_contains($review['subject_preview'], "\r") && !str_contains($review['subject_preview'], "\n"), 'safe subject');
$assert(!str_contains($review['text_preview'], 'pagada'), 'no claim of payment');
$assert(!str_contains(json_encode($review), 'factura.exemple@example.org'), 'preview omits raw mailbox');
$assert(!array_key_exists('bytes', $review), 'preview never returns private PDF bytes');
$assert($review['recipient_hash'] === hash('sha256', 'factura.exemple@example.org'), 'frozen email hash normalized');

$utf8Actor = array_replace($actor, ['actor_id' => 'secretaria-mèriem']);
$assert($policy->inspect($utf8Actor, $invoice, $relations, $document, $pdf)['status'] === 'REVIEW_REQUIRED',
    'signed UTF-8 internal actor passes the canonical preview gate');
foreach ([
    'embedded null' => "actor\0suffix",
    'zero width format' => "actor\u{200B}suffix",
    'html delimiter' => 'actor<script>',
    'overlong UTF-8 actor' => str_repeat('à', 121),
    'invalid UTF-8' => "actor\xFF",
] as $name => $badActorId) {
    $expect(403, static fn() => $policy->inspect(
        array_replace($actor, ['actor_id' => $badActorId]),
        $invoice, $relations, $document, $pdf
    ), 'reject unsafe actor identity: ' . $name);
}
foreach (['actor_id', 'roles', 'invoice_scope_source', 'invoice_scope_role', 'invoice_scope'] as $name) {
    $bad = $actor;
    $bad[$name] = $name === 'roles' ? [] : '';
    $expect(403, static fn() => $policy->inspect($bad, $invoice, $relations, $document, $pdf), 'deny invalid actor ' . $name);
}
foreach ([
    'role does not match' => ['invoice_scope_role' => 'SUPORT'],
    'minimal' => ['invoice_scope' => ['all' => true, 'projection' => 'MINIMAL']],
    'not all' => ['invoice_scope' => ['all' => false, 'projection' => 'FULL']],
    'external source' => ['invoice_scope_source' => 'FORM'],
    'newline actor' => ['actor_id' => "user\r\nBcc:foo"],
] as $name => $patch) {
    $expect(403, static fn() => $policy->inspect(array_replace($actor, $patch), $invoice, $relations, $document, $pdf), 'deny actor ' . $name);
}
foreach ([
    'invoice uuid array' => ['UUID_FACTURA' => ['not-a-uuid']],
    'invoice visible number array' => ['NUM_VISIBLE' => ['A-2026-0001']],
    'invoice visible number boolean' => ['NUM_VISIBLE' => true],
    'billing email array' => ['BILLING_EMAIL' => ['invoice@example.org']],
    'invoice not issued' => ['ESTAT_FACTURA' => 'DRAFT'],
    'invoice cancelled' => ['ESTAT_FACTURA' => 'CANCELLED'],
    'invalid uuid' => ['UUID_FACTURA' => 'bad'],
    'header injection' => ['NUM_VISIBLE' => "A-2026\r\nBcc:"],
    'blank visible number' => ['NUM_VISIBLE' => ''],
    'missing email' => ['BILLING_EMAIL' => ''],
    'bad email' => ['BILLING_EMAIL' => 'bad'],
    'newline email' => ['BILLING_EMAIL' => "to@example.org\nBcc:x"],
] as $name => $patch) {
    $expect(409, static fn() => $policy->inspect($actor, array_replace($invoice, $patch), $relations, $document, $pdf), $name);
}
foreach ([
    'wrong target' => 'attacker@example.org',
    'mail newline' => "factura.exemple@example.org\r\nBcc:alice@example.org",
] as $name => $target) {
    $expect(403, static fn() => $policy->inspect($actor, $invoice, $relations, $document, $pdf, $target), $name);
}
foreach ([
    'wrong invoice uuid' => ['UUID_FACTURA' => 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa'],
    'nonready CREATED' => ['ESTAT' => 'CREATED'],
    'unpublished ERROR' => ['ESTAT' => 'ERROR'],
    'wrong format XML' => ['TIPUS' => 'XML'],
] as $name => $patch) {
    $expect(409, static fn() => $policy->inspect($actor, $invoice, $relations, array_replace($document, $patch), $pdf), $name);
}
foreach (['0', '01', '2147483648', 0, 1.2, true, [], null] as $value) {
    $expect(422, static fn() => $policy->inspect($actor, $invoice, $relations, array_replace($document, ['ID' => $value]), $pdf), 'invalid document id: ' . get_debug_type($value));
}
$expect(409, static fn() => $policy->inspect($actor, $invoice, $relations, $document, '%PDF-1.4\nother\n%%EOF'), 'byte corruption');
$expect(409, static fn() => $policy->inspect($actor, $invoice, $relations, $document, 'not-a-pdf'), 'invalid PDF magic');
$expect(409, static fn() => $policy->inspect($actor, $invoice, $relations, $document, '%PDF-1.4 no EOF'), 'missing PDF EOF');
$expect(409, static fn() => $policy->inspect($actor, $invoice, $relations, array_replace($document, ['HASH_FITXER' => str_repeat('g', 64)]), $pdf), 'invalid checksum');

foreach ([
    'group' => [[...$relations[0], 'SOURCE_TYPE' => 'GRUP']],
    'business' => [[...$relations[0], 'SOURCE_TYPE' => 'ENTITAT']],
    'hidden from student' => [[...$relations[0], 'VISIBLE_ALUMNE' => 0]],
    'different invoice' => [[...$relations[0], 'UUID_FACTURA' => 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa']],
    'two relations' => [$relations[0], $relations[0]],
    'no relations' => [],
] as $name => $rel) {
    $candidate = $policy->inspect($actor, $invoice, $rel, $document, $pdf);
    $assert($candidate['relation_scope'] === 'COMPLEX_REVIEW_REQUIRED'
        && $candidate['send_allowed'] === false, 'complex relations fail closed: ' . $name);
}

// Direct pure preflight must not throw PHP warnings for malformed rows.
set_error_handler(static function (int $severity, string $message): never {
    throw new ErrorException($message, 0, $severity);
});
try {
    foreach ([
        'document UUID array' => [$invoice, array_replace($document, ['UUID_FACTURA' => [$uuid]])],
        'invoice status array' => [array_replace($invoice, ['ESTAT_FACTURA' => ['ISSUED']]), $document],
        'document type array' => [$invoice, array_replace($document, ['TIPUS' => ['PDF']])],
        'document status array' => [$invoice, array_replace($document, ['ESTAT' => ['READY']])],
        'document hash array' => [$invoice, array_replace($document, ['HASH_FITXER' => [hash('sha256', $pdf)]])],
    ] as $name => [$candidateInvoice, $candidateDocument]) {
        $expect(409, static fn() => $policy->inspect(
            $actor, $candidateInvoice, $relations, $candidateDocument, $pdf
        ), 'pure preflight rejects malformed ' . $name . ' without warnings');
    }
    foreach ([
        'relation UUID array' => [[...$relations[0], 'UUID_FACTURA' => [$uuid]]],
        'relation source array' => [[...$relations[0], 'SOURCE_TYPE' => ['INSCRIPCIO']]],
        'relation visibility array' => [[...$relations[0], 'VISIBLE_ALUMNE' => ['1']]],
        'non-array relation' => ['unexpected'],
    ] as $name => $candidateRelations) {
        $candidate = $policy->inspect($actor, $invoice, $candidateRelations, $document, $pdf);
        $assert(($candidate['relation_scope'] ?? null) === 'COMPLEX_REVIEW_REQUIRED'
            && ($candidate['send_allowed'] ?? null) === false
            && ($candidate['recipient_authorization'] ?? null) === 'NOT_PROVEN',
            'pure preflight malformed ' . $name . ' is review-only without warnings');
    }
} finally {
    restore_error_handler();
}

// Use the actual final repositories with an isolated PDO/PDOStatement emulator:
// extending final DocumentAccessRepository/InvoiceReadRepository is illegal PHP.
// This fixture rejects every write and binds the exact query parameters;
// no PDO driver, schema, socket, transaction or external service is required.
final class Uc049FixtureStatement extends PDOStatement {
    private int $cursor = 0;
    private ?array $expected = null;
    public function __construct(
        private array $rows,
        private array $boundValues
    ) {}
    public function execute(?array $params = null): bool {
        if ($params !== $this->boundValues) {
            throw new RuntimeException('Unexpected bound parameter in UC049 read-only test');
        }
        $this->expected = $params;
        return true;
    }
    public function fetch(
        int $mode = PDO::FETCH_DEFAULT,
        int $cursorOrientation = PDO::FETCH_ORI_NEXT,
        int $cursorOffset = 0
    ): mixed {
        if ($this->expected === null || $mode !== PDO::FETCH_ASSOC) {
            throw new RuntimeException('Invalid UC049 fixture fetch');
        }
        return $this->rows[$this->cursor++] ?? false;
    }
    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array {
        if ($this->expected === null || $mode !== PDO::FETCH_ASSOC) {
            throw new RuntimeException('Invalid UC049 fixture fetchAll');
        }
        return $this->rows;
    }
}
final class Uc049ReadOnlyFixturePdo extends PDO {
    /** @var list<string> */
    public array $queries = [];
    public function __construct(
        private ?array $document,
        private ?array $invoice,
        private array $relations
    ) {}
    public function prepare(string $query, array $options = []): PDOStatement|false {
        if (preg_match('/\b(?:INSERT|UPDATE|DELETE|REPLACE|ALTER|DROP|CREATE)\b/i', $query)) {
            throw new RuntimeException('Write query attempted during UC049 read-only inspection');
        }
        if (!str_contains($query, '?') || count($options) !== 0) {
            throw new RuntimeException('Unbound UC049 repository query');
        }
        $this->queries[] = $query;
        if (str_contains($query, 'FROM factura_documents')) {
            return new Uc049FixtureStatement(
                $this->document !== null ? [$this->document] : [],
                [7]
            );
        }
        if (str_contains($query, 'FROM factura WHERE')) {
            return new Uc049FixtureStatement(
                $this->invoice !== null ? [$this->invoice] : [],
                ['11111111-2222-4333-8444-555555555555']
            );
        }
        if (str_contains($query, 'FROM fact_rels')) {
            return new Uc049FixtureStatement(
                $this->relations,
                ['11111111-2222-4333-8444-555555555555']
            );
        }
        throw new RuntimeException('Unexpected UC049 repository query shape');
    }
}
$fixtureService = static function (
    Uc049ReadOnlyFixturePdo $db,
    PrivateDocumentStore $store,
    Uc049InvoiceEmailPreflight $policy,
    Closure $frozenReader
): Uc049InvoiceMailInspectionService {
    return new Uc049InvoiceMailInspectionService(
        $db,
        new DocumentAccessRepository(),
        new InvoiceReadRepository(),
        $store,
        $policy,
        $frozenReader
    );
};
$frozen = [
    'invoice' => ['uuid_factura' => $uuid, 'num_visible' => 'A-2026-0001'],
    'record' => ['record_type' => 'ALTA', 'hash' => str_repeat('a', 64)],
    'payload' => ['billing' => [
        'email' => 'Factura.Exemple@example.org',
        'name' => 'Entitat QA', 'nif' => 'B12345678',
    ]],
];
$frozenReader = static fn(PDO $db, string $requestedUuid): array => $frozen;
$root = sys_get_temp_dir() . '/uc049-preview-' . bin2hex(random_bytes(6));
mkdir($root, 0700);
try {
    file_put_contents($root . '/invoice.pdf', $pdf);
    $store = new PrivateDocumentStore($root);
    $db = new Uc049ReadOnlyFixturePdo($document, $invoice, $relations);
    $service = $fixtureService($db, $store, $policy, $frozenReader);
    $fromStore = $service->inspect($actor, 7);
    $assert($fromStore['document_sha256'] === $document['HASH_FITXER']
        && $fromStore['send_allowed'] === false, 'real private storage read, still not sendable');
    $assert(count($db->queries) === 3
        && str_contains($db->queries[0], 'factura_documents')
        && str_contains($db->queries[1], 'FROM factura WHERE')
        && str_contains($db->queries[2], 'fact_rels'),
        'real final repositories perform exactly three parameterized reads');
    $beforeDenied = count($db->queries);
    $expect(403, static fn() => $service->inspect(array_replace($actor, ['roles' => []]), 7), 'actor rejected before private file read');
    $assert(count($db->queries) === $beforeDenied, 'denied actor executes zero new SQL statements');
    $expect(422, static fn() => $service->inspect($actor, 0), 'document ID zero rejected');
    $expect(403, static fn() => $service->inspect($actor, 7, 'elsewhere@example.org'), 'service rejects recipient mismatch');
    $expect(404, static fn() => $fixtureService(
        new Uc049ReadOnlyFixturePdo(null, $invoice, $relations),
        $store, $policy, $frozenReader
    )->inspect($actor, 7), 'missing document produces 404 without SMTP');
    $expect(404, static fn() => $fixtureService(
        new Uc049ReadOnlyFixturePdo($document, null, $relations),
        $store, $policy, $frozenReader
    )->inspect($actor, 7), 'missing invoice produces 404 without SMTP');
    foreach ([
        'wrong frozen UUID' => ['invoice' => ['uuid_factura' => 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa', 'num_visible' => 'A-2026-0001']],
        'wrong frozen number' => ['invoice' => ['uuid_factura' => $uuid, 'num_visible' => 'A-2026-9999']],
        'missing ALTA' => ['record' => ['record_type' => 'OTHER', 'hash' => str_repeat('a', 64)]],
        'invalid ALTA hash' => ['record' => ['record_type' => 'ALTA', 'hash' => 'bad']],
        'different frozen email' => ['payload' => ['billing' => ['email' => 'else@example.org']]],
    ] as $name => $change) {
        $changedFrozen = array_replace($frozen, $change);
        $failedFrozen = $fixtureService(
            new Uc049ReadOnlyFixturePdo($document, $invoice, $relations), $store,
            $policy, static fn(PDO $db, string $invoiceUuid): array => $changedFrozen
        );
        $expect(409, static fn() => $failedFrozen->inspect($actor, 7), 'frozen fiscal evidence ' . $name);
    }
    // Remove the custody bytes deliberately: invalid metadata must still
    // produce the relevant 409/403 BEFORE any attempt to read the private PDF.
    unlink($root . '/invoice.pdf');
    // Warnings in malformed-row handling are test failures, not benign output.
    set_error_handler(static function (int $severity, string $message): never {
        throw new ErrorException($message, 0, $severity);
    });
    try {
        // A malicious/malformed repository row must not cross the invoice
        // boundary, even when an earlier lookup was parameterized by UUID.
        $inconsistentInvoice = $fixtureService(
            new Uc049ReadOnlyFixturePdo(
                $document,
                array_replace($invoice, ['UUID_FACTURA' => 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa']),
                $relations
            ), $store, $policy, $frozenReader
        );
        $expect(409, static fn() => $inconsistentInvoice->inspect($actor, 7),
            'invoice-document identity mismatch rejected before custody read');
        $inconsistentDocument = $fixtureService(
            new Uc049ReadOnlyFixturePdo(
                array_replace($document, ['ID' => 8]), $invoice, $relations
            ), $store, $policy, $frozenReader
        );
        $expect(409, static fn() => $inconsistentDocument->inspect($actor, 7),
            'document lookup identity mismatch rejected before custody read');
        $invalidDocumentUuid = $fixtureService(
            new Uc049ReadOnlyFixturePdo(
                array_replace($document, ['UUID_FACTURA' => 'malformed']), $invoice, $relations
            ), $store, $policy, $frozenReader
        );
        $expect(409, static fn() => $invalidDocumentUuid->inspect($actor, 7),
            'malformed document UUID rejected before custody read');
        // No UC-069 history reader is injected in this fixture (as in the QA
        // CLI). It MUST still compare fiscal name/NIF against ALTA before
        // touching an intentionally missing private PDF.
        foreach ([
            'mutable name changed' => ['BILLING_NOM_RAO' => 'Wrong recipient'],
            'mutable NIF changed' => ['BILLING_NIF_CIF' => 'B87654321'],
            'mutable name missing' => ['BILLING_NOM_RAO' => null],
            'mutable NIF malformed' => ['BILLING_NIF_CIF' => ['B12345678']],
        ] as $label => $change) {
            $altered = $fixtureService(
                new Uc049ReadOnlyFixturePdo(
                    $document, array_replace($invoice, $change), $relations
                ), $store, $policy, $frozenReader
            );
            $expect(409, static fn() => $altered->inspect($actor, 7),
                'fiscal identity without history reader denied before custody: ' . $label);
        }
        foreach ([
            'immutable fiscal name missing' => ['name' => null],
            'immutable fiscal NIF changed' => ['nif' => 'B87654321'],
            'immutable fiscal name malformed' => ['name' => ['Entitat QA']],
        ] as $label => $change) {
            $invalidFrozen = array_replace($frozen, [
                'payload' => ['billing' => array_replace(
                    $frozen['payload']['billing'], $change
                )],
            ]);
            $altered = $fixtureService(
                new Uc049ReadOnlyFixturePdo($document, $invoice, $relations),
                $store, $policy,
                static fn(PDO $db, string $invoiceUuid): array => $invalidFrozen
            );
            $expect(409, static fn() => $altered->inspect($actor, 7),
                'fiscal ALTA without history reader denied before custody: ' . $label);
        }
        foreach ([
            'array fiscal invoice status' => [$document, array_replace($invoice, ['ESTAT_FACTURA' => ['ISSUED']]), $frozenReader],
            'array visible number' => [$document, array_replace($invoice, ['NUM_VISIBLE' => ['A-2026-0001']]), $frozenReader],
            'array frozen billing email' => [$document, $invoice, static fn(PDO $db, string $u): array =>
                array_replace($frozen, ['payload' => ['billing' => ['email' => ['x@example.org']]]])],
            'array frozen UUID' => [$document, $invoice, static fn(PDO $db, string $u): array =>
                array_replace($frozen, ['invoice' => ['uuid_factura' => [$u], 'num_visible' => 'A-2026-0001']])],
            'array frozen ALTA hash' => [$document, $invoice, static fn(PDO $db, string $u): array =>
                array_replace($frozen, ['record' => ['record_type' => 'ALTA', 'hash' => [str_repeat('a', 64)]]])],
            'array document status' => [array_replace($document, ['ESTAT' => ['READY']]), $invoice, $frozenReader],
            'array document type' => [array_replace($document, ['TIPUS' => ['PDF']]), $invoice, $frozenReader],
            'array storage reference' => [array_replace($document, ['STORAGE_REF' => ['invoice.pdf']]), $invoice, $frozenReader],
            'array legacy path' => [array_replace($document, ['STORAGE_REF' => null, 'PATH_FITXER' => ['invoice.pdf']]), $invoice, $frozenReader],
        ] as $label => [$candidateDocument, $candidateInvoice, $candidateFrozen]) {
            $typedService = $fixtureService(
                new Uc049ReadOnlyFixturePdo($candidateDocument, $candidateInvoice, $relations),
                $store, $policy, $candidateFrozen
            );
            $expect(409, static fn() => $typedService->inspect($actor, 7),
                'malformed row fails without PHP warning or custody read: ' . $label);
        }
        $notIssued = $fixtureService(
            new Uc049ReadOnlyFixturePdo(
                $document, array_replace($invoice, ['ESTAT_FACTURA' => 'DRAFT']), $relations
            ), $store, $policy, $frozenReader
        );
        $expect(409, static fn() => $notIssued->inspect($actor, 7),
            'non-issued invoice rejected before private PDF access');
        $expect(403, static fn() => $service->inspect($actor, 7, 'elsewhere@example.org'),
            'recipient mismatch rejected before private PDF access');
        $invalidHash = $fixtureService(
            new Uc049ReadOnlyFixturePdo(
                array_replace($document, ['HASH_FITXER' => 'bad-hash']), $invoice, $relations
            ), $store, $policy, $frozenReader
        );
        $expect(409, static fn() => $invalidHash->inspect($actor, 7),
            'invalid persisted hash rejected before private PDF access');
    } finally {
        restore_error_handler();
        file_put_contents($root . '/invoice.pdf', $pdf);
    }
    file_put_contents($root . '/invoice.pdf', "%PDF-1.4\ntampered\n%%EOF\n");
    $expect(409, static fn() => $service->inspect($actor, 7), 'tampered stored bytes not accepted');
    file_put_contents($root . '/invoice.pdf', $pdf);
    if (DIRECTORY_SEPARATOR !== '\\') {
        symlink('invoice.pdf', $root . '/alias.pdf');
        $alias = array_replace($document, ['STORAGE_REF' => 'alias.pdf']);
        $aliasService = $fixtureService(
            new Uc049ReadOnlyFixturePdo($alias, $invoice, $relations),
            $store, $policy, $frozenReader
        );
        $expect(403, static fn() => $aliasService->inspect($actor, 7), 'symlink storage alias rejected');
        unlink($root . '/alias.pdf');
    }
} finally {
    @unlink($root . '/invoice.pdf');
    @rmdir($root);
}

echo "UC049: {$passed} PASS / {$failed} FAIL (pure + private local fixture only)\n";
exit($failed ? 1 : 0);
