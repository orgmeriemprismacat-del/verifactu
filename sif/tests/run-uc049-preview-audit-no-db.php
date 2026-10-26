<?php

declare(strict_types=1);

/**
 * Offline audit-before-private-read UC049 contract.
 * Real final repositories + native PDO/PDOStatement sentinels, no PDO driver.
 * No MySQL schema, SMTP, API credentials, filesystem PDF or fiscal mutation.
 */
if (PHP_SAPI !== 'cli') {
    exit(2);
}
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\DocumentAccessRepository;
use Prisma\Sif\Repository\FiscalDocumentAccessRepository;
use Prisma\Sif\Service\Uc049InvoiceEmailPreflight;
use Prisma\Sif\Service\Uc049InvoiceMailInspectionService;
use Prisma\Sif\Service\Uc049PreviewAuditService;

final class Uc049AuditStatement extends PDOStatement
{
    public function __construct(
        private Uc049AuditFakeDb $db,
        private string $query
    ) {
    }

    public function execute(?array $params = null): bool
    {
        if (!is_array($params)) {
            throw new RuntimeException('Missing bound SQL values');
        }
        if (str_contains($this->query, 'FROM factura_documents')) {
            if ($params !== [$this->db->expectedDocumentId]) {
                throw new RuntimeException('Wrong document-id binding');
            }
            return true;
        }
        if (str_contains($this->query, 'INSERT INTO fiscal_document_access')) {
            if (count($params) !== 14 || $params[1] !== $this->db->expectedDocumentId) {
                throw new RuntimeException('Wrong audit binding');
            }
            if ($this->db->failAuditAttempt === count($this->db->events) + 1) {
                throw new PDOException('Simulated audit store failure');
            }
            $this->db->events[] = $params;
            $this->db->timeline[] = 'AUDIT_' . $params[4];
            return true;
        }
        throw new RuntimeException('Unexpected SQL in UC049 audit test');
    }

    public function fetch(int $mode = PDO::FETCH_DEFAULT, int $cursorOrientation = PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed
    {
        if ($mode !== PDO::FETCH_ASSOC || !str_contains($this->query, 'FROM factura_documents')) {
            throw new RuntimeException('Unexpected audit SELECT result');
        }
        return $this->db->document ?? false;
    }
}

final class Uc049AuditFakeDb extends PDO
{
    public array $timeline = [];
    public array $events = [];
    public ?array $document;
    public int $expectedDocumentId = 7;
    public int $failAuditAttempt = 0;
    public bool $insideTransaction = false;
    public int $errorMode = PDO::ERRMODE_EXCEPTION;

    public function inTransaction(): bool
    {
        return $this->insideTransaction;
    }

    public function getAttribute(int $attribute): mixed
    {
        if ($attribute === PDO::ATTR_ERRMODE) {
            return $this->errorMode;
        }
        throw new RuntimeException('Unexpected UC049 PDO attribute');
    }

    public function __construct(?array $document)
    {
        $this->document = $document;
    }

    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        if ($options !== []) {
            throw new RuntimeException('Unexpected prepare options');
        }
        if (str_contains($query, 'FROM factura_documents') && str_contains($query, 'WHERE ID = ?')) {
            $this->timeline[] = 'DOCUMENT_LOOKUP';
        } elseif (str_contains($query, 'INSERT INTO fiscal_document_access')) {
            $this->timeline[] = 'AUDIT_PREPARE';
        } else {
            throw new RuntimeException('SQL outside UC049 audit scope');
        }
        return new Uc049AuditStatement($this, $query);
    }
}

$uuid = '11111111-2222-4333-8444-555555555555';
$actor = [
    'actor_id' => 'qa-auditor',
    'roles' => ['FACTURACIO'],
    'invoice_scope_source' => 'INTERNAL_ROLE',
    'invoice_scope_role' => 'FACTURACIO',
    'invoice_scope' => ['all' => true, 'projection' => 'FULL'],
    'source_channel' => 'INTERNAL_API',
    'request_id' => '22222222-3333-4333-8444-555555555555',
];
$document = ['ID' => 7, 'UUID_FACTURA' => $uuid, 'HASH_FITXER' => str_repeat('a', 64)];
$review = [
    'ok' => true, 'status' => 'REVIEW_REQUIRED', 'recipient_authorization' => 'NOT_PROVEN',
    'send_allowed' => false, 'outbox_queued' => false, 'document_id' => 7,
    'invoice_uuid' => $uuid, 'document_sha256' => str_repeat('a', 64),
    'document_integrity_verified' => true,
    'fiscal_contact_evidence' => 'NO_OPERATOR_CONFIRMATION_RECORD',
    'relation_scope' => 'SINGLE_ENROLLMENT_UNVERIFIED',
    'reason' => 'VERIFIED_RECIPIENT_EVIDENCE_MISSING',
    'subject_preview' => 'Factura A-2026-0001 — PrisMa',
    'text_preview' => 'S\'ha emès la factura A-2026-0001. Consulta-la al canal autoritzat.',
];
$passed = 0;
$failed = 0;
$assert = static function (bool $valid, string $case) use (&$passed, &$failed): void {
    if ($valid) {
        ++$passed;
        echo "PASS {$case}\n";
    } else {
        ++$failed;
        fwrite(STDERR, "FAIL {$case}\n");
    }
};
$expect = static function (int $status, callable $callback, string $case) use ($assert): void {
    try {
        $callback();
        $assert(false, $case);
    } catch (SifException $error) {
        $assert($error->getCode() === $status, $case);
    } catch (Throwable $error) {
        $assert(false, $case . ': ' . $error::class);
    }
};
$service = static function (
    Uc049AuditFakeDb $db,
    Closure $preview
): Uc049PreviewAuditService {
    // Constructor-free inspector can NEVER be called here: the audit test
    // injects an explicit pure callback. No document bytes exist.
    $inspector = (new ReflectionClass(Uc049InvoiceMailInspectionService::class))->newInstanceWithoutConstructor();
    return new Uc049PreviewAuditService(
        $db, new DocumentAccessRepository(),
        new FiscalDocumentAccessRepository(new UuidGenerator()),
        $inspector, $preview
    );
};
$db = new Uc049AuditFakeDb($document);
$success = $service($db, static function () use ($db, $review): array {
    $db->timeline[] = 'PRIVATE_READ';
    return $review;
});
$result = $success->inspect($actor, 7);
$assert($result === $review, 'read-only preview result preserved');
$assert(count($db->events) === 2, 'two append-only preview audit events');
$assert($db->events[0][3] === 'PREVIEW' && $db->events[0][4] === 'REQUESTED', 'audit started before reading bytes');
$assert($db->events[1][3] === 'PREVIEW' && $db->events[1][4] === 'ALLOWED', 'preview audited as ALLOWED, not SMTP SENT');
$assert($db->events[0][13] !== '' && $db->events[1][13] !== '', 'audit timestamps bound');
$assert($db->events[0][9] === 'INTERNAL_API' && $db->events[0][8] === 'FACTURACIO', 'audit actor role and channel');
$assert($db->events[0][10] === $actor['request_id'] && $db->events[0][11] === $actor['request_id'], 'audit request and correlation identity');
$assert($db->events[0][1] === 7 && $db->events[0][2] === $uuid, 'audit exact document and invoice');
$assert($db->events[1][12] === 'REVIEW_ONLY_NO_SEND', 'not a send/recipient authorization');
$assert(array_search('AUDIT_REQUESTED', $db->timeline, true) < array_search('PRIVATE_READ', $db->timeline, true), 'durable audit precedes private read');
$assert(array_search('PRIVATE_READ', $db->timeline, true) < array_search('AUDIT_ALLOWED', $db->timeline, true), 'terminal audit follows read');
$assert(!str_contains(json_encode($db->events, JSON_THROW_ON_ERROR), 'someone@example.org'), 'no email in audit event');

foreach ([
    'CLI actor' => ['source_channel' => 'UC049_PRIVATE_QA_CLI'],
    'missing request' => ['request_id' => null],
    'malformed request' => ['request_id' => 'bad'],
    'missing actor' => ['actor_id' => ''],
    'minimal role' => ['invoice_scope' => ['all' => true, 'projection' => 'MINIMAL']],
] as $case => $changes) {
    $db = new Uc049AuditFakeDb($document);
    $called = false;
    $gate = $service($db, static function () use (&$called): array {
        $called = true;
        return [];
    });
    $expect(403, static fn() => $gate->inspect(array_replace($actor, $changes), 7), 'deny ' . $case);
    $assert($db->timeline === [] && !$called, $case . ' before SQL and PDF');
}
$db = new Uc049AuditFakeDb(null);
$called = false;
$gate = $service($db, static function () use (&$called): array {
    $called = true;
    return [];
});
$expect(404, static fn() => $gate->inspect($actor, 7), 'missing document 404');
$assert(count($db->events) === 0 && !$called, 'missing FK has no fiscal-document audit');
foreach ([
    'foreign uuid' => ['UUID_FACTURA' => 'bad'],
    'different id' => ['ID' => 8],
] as $case => $changes) {
    $db = new Uc049AuditFakeDb(array_replace($document, $changes));
    $called = false;
    $gate = $service($db, static function () use (&$called): array {
        $called = true;
        return [];
    });
    $expect(409, static fn() => $gate->inspect($actor, 7), $case);
    $assert($db->events === [] && !$called, 'bad document identity blocks PDF/audit');
}
$db = new Uc049AuditFakeDb($document);
$db->insideTransaction = true;
$read = false;
$gate = $service($db, static function () use (&$read): array {
    $read = true;
    return [];
});
$expect(409, static fn() => $gate->inspect($actor, 7), 'refuse non-durable outer transaction');
$assert(!$read && $db->timeline === [], 'transactional audit rejects before SQL and private PDF');

$db = new Uc049AuditFakeDb($document);
$db->errorMode = PDO::ERRMODE_SILENT;
$read = false;
$gate = $service($db, static function () use (&$read): array {
    $read = true;
    return [];
});
$expect(503, static fn() => $gate->inspect($actor, 7), 'refuse silent PDO error mode');
$assert(!$read && $db->timeline === [], 'silent DB errors rejected before any SQL');

$db = new Uc049AuditFakeDb($document);
$db->failAuditAttempt = 1;
$called = false;
$gate = $service($db, static function () use (&$called): array {
    $called = true;
    return [];
});
$expect(503, static fn() => $gate->inspect($actor, 7), 'audit unavailable BEFORE bytes');
$assert(!$called && count($db->events) === 0, 'no private read when first audit insert fails');

$db = new Uc049AuditFakeDb($document);
$db->failAuditAttempt = 2;
$gate = $service($db, static fn() => $review);
$expect(503, static fn() => $gate->inspect($actor, 7), 'audit unavailable AFTER bytes');
$assert(count($db->events) === 1 && $db->events[0][4] === 'REQUESTED', 'ambiguous STARTED remains, no successful client response');

foreach ([
    'fail closed on illegal status' => [...$review, 'status' => 'SENT'],
    'fail closed on sending permission' => [...$review, 'send_allowed' => true],
    'fail closed on recipient permission' => [...$review, 'recipient_authorization' => 'PROVEN'],
    'fail closed on changed invoice' => [...$review, 'invoice_uuid' => 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa'],
    'fail closed on wrong document ID' => [...$review, 'document_id' => 9],
    'fail closed on changed PDF hash' => [...$review, 'document_sha256' => str_repeat('b', 64)],
    'fail closed on unknown fiscal confirmation state' =>
        [...$review, 'fiscal_contact_evidence' => 'SENT_TO_CLIENT'],
    'fail closed on absent fiscal confirmation state' =>
        array_diff_key($review, ['fiscal_contact_evidence' => true]),
    'fail closed on invented permissionless review status' =>
        [...$review, 'fiscal_contact_evidence' => 'NOT_EVALUATED'],
    'fail closed on unknown relation scope' =>
        [...$review, 'relation_scope' => 'FISCAL_RECEIVER_VERIFIED'],
    'fail closed on mismatched relation reason' =>
        [...$review, 'reason' => 'COMPLEX_FISCAL_RECEIVER_SCOPE'],
    'fail closed on unverified PDF integrity' =>
        [...$review, 'document_integrity_verified' => false],
    'fail closed on subject header injection' =>
        [...$review, 'subject_preview' => "Factura\r\nBcc: forged@example.test"],
    'fail closed on subject too long' =>
        [...$review, 'subject_preview' => str_repeat('A', 181)],
    'fail closed on invalid text preview' =>
        [...$review, 'text_preview' => ['bad']],
    'fail closed on nul byte in text preview' =>
        [...$review, 'text_preview' => "Invoice\0private"],

] as $case => $badResult) {
    $db = new Uc049AuditFakeDb($document);
    $gate = $service($db, static fn() => $badResult);
    $expect(409, static fn() => $gate->inspect($actor, 7), $case);
    $assert(count($db->events) === 2
        && $db->events[0][4] === 'REQUESTED'
        && $db->events[1][4] === 'FAILED'
        && $db->events[1][12] === 'DOCUMENT_CONFLICT', 'refused review durably audited');
}
$db = new Uc049AuditFakeDb(array_replace($document, ['HASH_FITXER' => 'not-a-hash']));
$read = false;
$gate = $service($db, static function () use (&$read, $review): array {
    $read = true;
    return $review;
});
$expect(409, static fn() => $gate->inspect($actor, 7), 'initial document has invalid SHA-256');
$assert(count($db->events) === 2 && $db->events[1][4] === 'FAILED', 'invalid metadata audited as FAILED');
$assert(!$read && !in_array('PRIVATE_READ', $db->timeline, true), 'malformed SHA blocked before private read');

// Malformed persisted rows and malformed inspector output must remain
// audited fail-closed WITHOUT emitting PHP type-coercion warnings.
set_error_handler(static function (int $severity, string $message): never {
    throw new ErrorException($message, 0, $severity);
});
try {
    $db = new Uc049AuditFakeDb(array_replace($document, ['HASH_FITXER' => ['not-a-hash']]));
    $read = false;
    $gate = $service($db, static function () use (&$read): array {
        $read = true;
        return [];
    });
    $expect(409, static fn() => $gate->inspect($actor, 7), 'malformed hash type gives audited 409 without warnings');
    $assert(count($db->events) === 2 && $db->events[0][4] === 'REQUESTED'
        && $db->events[1][4] === 'FAILED'
        && $db->events[1][12] === 'DOCUMENT_CONFLICT'
        && !$read, 'array metadata SHA causes durable FAILED before private read');
    foreach ([
        'array invoice_uuid' => ['invoice_uuid' => ['wrong']],
        'array document_sha256' => ['document_sha256' => ['wrong']],
        'array status' => ['status' => ['REVIEW_REQUIRED']],
        'array recipient authorization' => ['recipient_authorization' => ['NOT_PROVEN']],
    ] as $name => $patch) {
        $db = new Uc049AuditFakeDb($document);
        $gate = $service($db, static fn(): array => array_replace($review, $patch));
        $expect(409, static fn() => $gate->inspect($actor, 7),
            'malformed preview ' . $name . ' denied without warning');
        $assert(count($db->events) === 2
            && $db->events[0][4] === 'REQUESTED'
            && $db->events[1][4] === 'FAILED',
            'malformed preview ' . $name . ' has terminal FAILED audit');
    }
} finally {
    restore_error_handler();
}

foreach ([403 => 'DENIED', 409 => 'FAILED', 503 => 'FAILED'] as $code => $result) {
    $db = new Uc049AuditFakeDb($document);
    $gate = $service($db, static fn(): never => throw new SifException('Synthetic private failure', $code));
    $expect($code, static fn() => $gate->inspect($actor, 7), 'private read error ' . $code);
    $assert(count($db->events) === 2 && $db->events[1][4] === $result, 'error result audited as ' . $result);
}
echo "UC049 audited preview: {$passed} PASS / {$failed} FAIL (native PHP, no DB)\n";
exit($failed === 0 ? 0 : 1);
