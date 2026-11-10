<?php

declare(strict_types=1);

/**
 * Real scoped composer, templates, environment policy and PrivateDocumentStore.
 * PDO, metadata, inspector, recipient resolver and audit repositories are doubles.
 * A namespaced I/O trace delegates every byte read to native file_get_contents.
 * Synthetic temporary custody only: no SMTP, MySQL, network or production data.
 */
namespace Prisma\Sif\Tests {
    final class Uc049ScopedComposerState {
        public static array $events = [];
        public static array $audits = [];
        public static array $resolverCalls = [];
        public static array $inspectionCalls = [];
        public static ?array $document = null;
        public static array $review = [];
        public static array $recipient = [];
        public static ?int $resolverFailure = null;
        public static ?int $inspectorFailure = null;
        public static ?string $auditFailure = null;
        public static ?string $invalidAuditId = null;
        public static string $privateRoot = '';
    }
}
namespace Prisma\Sif\Repository {
    use Prisma\Sif\Domain\UuidGenerator;
    use Prisma\Sif\Tests\Uc049ScopedComposerState as State;

    final class DocumentAccessRepository {
        public function findById(\PDO $db, int $id): ?array {
            State::$events[] = 'metadata';
            if ($id !== 7) throw new \RuntimeException('Unexpected document id');
            return State::$document;
        }
    }
    final class InvoiceReadRepository {}
    final class FiscalDocumentAccessRepository {
        public function __construct(UuidGenerator $uuid) {}
        public function append(\PDO $db, array $event): string {
            State::$events[] = 'audit_' . $event['result'];
            State::$audits[] = $event;
            if (State::$auditFailure === $event['result']) throw new \RuntimeException('Synthetic audit persistence failure');
            if (State::$invalidAuditId === $event['result']) return '';
            return '99999999-8888-4777-8666-' . str_pad((string) count(State::$audits), 12, '0', STR_PAD_LEFT);
        }
    }
}
namespace Prisma\Sif\Service {
    use Prisma\Sif\Exception\SifException;
    use Prisma\Sif\Tests\Uc049ScopedComposerState as State;

    // Instrument the real store without replacing its custody/hash checks or
    // its native filesystem read. All fixtures belong to this runner's root.
    function file_get_contents(string $filename, bool $useIncludePath = false, mixed $context = null, int $offset = 0, ?int $length = null): string|false {
        if (!str_starts_with($filename, State::$privateRoot . DIRECTORY_SEPARATOR)) {
            throw new \RuntimeException('Test attempted byte access outside its private fixture');
        }
        State::$events[] = 'bytes';
        return $length === null
            ? \file_get_contents($filename, $useIncludePath, $context, $offset)
            : \file_get_contents($filename, $useIncludePath, $context, $offset, $length);
    }

    // Fiscal AEAT readiness is separately covered by its real pure policy test.
    // This fixture only exercises the original document/recipient boundaries.
    final class AeatInvoiceDeliveryGate {
        public function inspect(\PDO $db, string $invoiceUuid): array {
            return ['ready' => true, 'reason' => 'AEAT_ACCEPTED'];
        }
    }
    final class Uc049FiscalMailRecipientResolver {
        public function revalidate(\PDO $db, string $invoiceUuid, string $expectedHash): array {
            State::$events[] = 'revalidate';
            State::$resolverCalls[] = ['invoice_uuid' => $invoiceUuid, 'recipient_hash' => $expectedHash];
            if (State::$resolverFailure !== null) throw new SifException('Synthetic missing fiscal confirmation', State::$resolverFailure);
            if ((State::$recipient['invoice_uuid'] ?? null) !== $invoiceUuid
                || (State::$recipient['recipient_hash'] ?? null) !== $expectedHash) {
                throw SifException::conflict('Synthetic recipient drift');
            }
            return State::$recipient;
        }
    }
    final class Uc049InvoiceMailInspectionService {
        public function __construct(mixed ...$dependencies) {
            State::$events[] = 'inspector_construct';
            if (!$dependencies[0] instanceof \PDO || !$dependencies[3] instanceof PrivateDocumentStore) {
                throw new \RuntimeException('Inspector did not receive real custody store');
            }
        }
        public function inspect(array $actor, int $documentId): array {
            State::$events[] = 'inspect';
            State::$inspectionCalls[] = ['actor' => $actor, 'document_id' => $documentId];
            if (State::$inspectorFailure !== null) throw new SifException('Synthetic inspection rejection', State::$inspectorFailure);
            return State::$review;
        }
    }
}
namespace {
    if (PHP_SAPI !== 'cli') exit(2);
    require dirname(__DIR__) . '/src/autoload.php';

    use Prisma\Sif\Exception\SifException;
    use Prisma\Sif\Service\Uc049DevQaInvoiceMailComposer as Composer;
    use Prisma\Sif\Service\Uc049InvoiceMailScope as Scope;
    use Prisma\Sif\Tests\Uc049ScopedComposerState as State;

    final class Uc049ScopedComposerDb extends PDO {
        public bool $transaction = false;
        public int $mode = PDO::ERRMODE_EXCEPTION;
        public bool $prepareOk = true;
        public bool $executeOk = true;
        public string $sqlState = '00000';
        public mixed $billing = ['BILLING_EMAIL' => 'Fiscal@Example.Test', 'NUM_VISIBLE' => 'F-2026-049'];
        public function __construct() {}
        public function inTransaction(): bool { return $this->transaction; }
        public function getAttribute(int $attribute): mixed {
            if ($attribute !== PDO::ATTR_ERRMODE) throw new RuntimeException('Unexpected PDO attribute');
            return $this->mode;
        }
        public function prepare(string $query, array $options = []): PDOStatement|false {
            if ($query !== 'SELECT BILLING_EMAIL, NUM_VISIBLE FROM factura WHERE UUID_FACTURA = ?' || $options !== []) {
                throw new RuntimeException('Unexpected composer SQL');
            }
            State::$events[] = 'billing_prepare';
            return $this->prepareOk ? new Uc049ScopedComposerStatement($this) : false;
        }
    }
    final class Uc049ScopedComposerStatement extends PDOStatement {
        public function __construct(private Uc049ScopedComposerDb $db) {}
        public function execute(?array $params = null): bool {
            if ($params !== ['11111111-2222-4333-8444-555555555555']) throw new RuntimeException('Wrong invoice binding');
            State::$events[] = 'billing_execute';
            return $this->db->executeOk;
        }
        public function fetch(int $mode = PDO::FETCH_DEFAULT, int $orientation = PDO::FETCH_ORI_NEXT, int $offset = 0): mixed {
            if ($mode !== PDO::FETCH_ASSOC) throw new RuntimeException('Unexpected fetch mode');
            State::$events[] = 'billing_fetch';
            return $this->db->billing;
        }
        public function errorCode(): ?string { return $this->db->sqlState; }
    }

    function uc049ScopedFixture(string $scope, string $bytes): array {
        State::$events = State::$audits = State::$resolverCalls = State::$inspectionCalls = [];
        State::$resolverFailure = State::$inspectorFailure = null;
        State::$auditFailure = State::$invalidAuditId = null;
        $uuid = '11111111-2222-4333-8444-555555555555';
        $command = '12345678-1234-4234-8234-123456789012';
        $email = 'fiscal@example.test';
        $sha = hash('sha256', $bytes);
        $definition = Scope::definition($scope);
        State::$document = [
            'ID' => 7, 'UUID_FACTURA' => $uuid, 'TIPUS' => 'PDF', 'ESTAT' => 'READY',
            'STORAGE_REF' => 'invoice.pdf', 'PATH_FITXER' => null, 'HASH_FITXER' => $sha,
        ];
        State::$review = [
            'status' => 'REVIEW_REQUIRED', 'invoice_uuid' => $uuid,
            'document_sha256' => $sha, 'recipient_hash' => hash('sha256', $email),
            'subject_preview' => 'Factura F-2026-049 — PrisMa',
            'text_preview' => "S'ha emès la factura F-2026-049.\nAquest avís no acredita el cobrament.",
            'document_integrity_verified' => true,
            'relation_scope' => 'SINGLE_ENROLLMENT_UNVERIFIED',
            'reason' => 'VERIFIED_RECIPIENT_EVIDENCE_MISSING',
            'fiscal_contact_evidence' => 'UC069_OPERATOR_SNAPSHOT_CONFIRMED',
            'recipient_authorization' => 'NOT_PROVEN', 'send_allowed' => false, 'outbox_queued' => false,
        ];
        State::$recipient = [
            'invoice_uuid' => $uuid, 'recipient_email' => $email, 'recipient_hash' => hash('sha256', $email),
            'policy_code' => 'UC049_CONFIRMED_FISCAL_CONTACT_V1',
            'fiscal_contact_evidence' => 'UC069_OPERATOR_SNAPSHOT_CONFIRMED',
        ];
        $payload = [
            'purpose' => $scope, 'command_id' => $command, 'document_id' => 7, 'invoice_uuid' => $uuid,
            'document_sha256' => $sha, 'relation_scope' => State::$review['relation_scope'],
            'fiscal_contact_evidence' => State::$review['fiscal_contact_evidence'],
            'actor_sha256' => hash('sha256', 'synthetic-internal-operator'),
        ];
        return [
            'TEMPLATE_CODE' => $definition['template_code'], 'TEMPLATE_VERSION' => 'v1',
            'RECIPIENT_TYPE' => $definition['recipient_type'], 'RECIPIENT_HASH' => hash('sha256', $email),
            'STATUS' => 'PENDING', 'UUID_PAYMENT' => null, 'UUID_FACTURA' => $uuid,
            'IDEMPOTENCY_KEY' => $definition['key_prefix'] . $command,
            'CORRELATION_ID' => $definition['key_prefix'] . $command,
            'PAYLOAD_JSON' => json_encode($payload, JSON_THROW_ON_ERROR),
        ];
    }
    function uc049ScopedPayload(array $row, array $changes): array {
        $payload = json_decode($row['PAYLOAD_JSON'], true, 32, JSON_THROW_ON_ERROR);
        $row['PAYLOAD_JSON'] = json_encode(array_replace($payload, $changes), JSON_THROW_ON_ERROR);
        return $row;
    }

    $passed = 0; $failed = 0;
    $check = static function (bool $ok, string $label) use (&$passed, &$failed): void {
        if ($ok) { ++$passed; echo "PASS {$label}\n"; }
        else { ++$failed; fwrite(STDERR, "FAIL {$label}\n"); }
    };
    $reject = static function (int $code, callable $run, string $label) use ($check): void {
        try { $run(); $check(false, $label . ': unexpectedly composed'); }
        catch (SifException $error) { $check($error->getCode() === $code, $label . ' (HTTP ' . $error->getCode() . ')'); }
        catch (Throwable $error) { $check(false, $label . ': unexpected ' . $error::class); }
    };
    $savedEnv = [];
    foreach (['SIF_ENV', 'SIF_NOTIFICATION_SMTP_ENABLED', 'SIF_DEV_SMTP_TEST_RECIPIENT', 'SIF_NOTIFICATION_ALLOW_PRODUCTION'] as $name) {
        $savedEnv[$name] = getenv($name);
    }
    $root = sys_get_temp_dir() . '/uc049-scoped-composer-' . getmypid() . '-' . bin2hex(random_bytes(5));
    if (!mkdir($root, 0700)) throw new RuntimeException('Cannot create private fixture');
    State::$privateRoot = $root;
    $file = $root . '/invoice.pdf';
    $bytes = "%PDF-1.4\n1 0 obj<</Type/Catalog>>endobj\n%%EOF\n";
    if (file_put_contents($file, $bytes) !== strlen($bytes)) throw new RuntimeException('Cannot write synthetic PDF fixture');
    $fiscal = new Composer(Scope::FISCAL);
    $qa = new Composer();
    set_error_handler(static fn(int $severity, string $message): never => throw new ErrorException($message, 0, $severity));

    try {
        putenv('SIF_ENV=development');putenv('SIF_NOTIFICATION_SMTP_ENABLED=1');
        putenv('SIF_DEV_SMTP_TEST_RECIPIENT=qa-private@example.test');putenv('SIF_NOTIFICATION_ALLOW_PRODUCTION=0');
        $row = uc049ScopedFixture(Scope::FISCAL, $bytes);
        $result = $fiscal->prepare(new Uc049ScopedComposerDb(), $row, $root);
        $check(State::$events === ['metadata', 'audit_REQUESTED', 'revalidate', 'inspector_construct', 'inspect',
            'billing_prepare', 'billing_execute', 'billing_fetch', 'bytes', 'audit_ALLOWED'],
            'fiscal order is audit, recipient revalidation, inspection, verified bytes and allowed audit');
        $check(State::$resolverCalls === [['invoice_uuid' => $row['UUID_FACTURA'], 'recipient_hash' => $row['RECIPIENT_HASH']]],
            'worker revalidates the exact committed invoice and recipient hash');
        $check($result['ready'] === true && $result['to'] === 'qa-private@example.test',
            'fiscal DEV composition itself redirects to the private mailbox');
        $check($result['subject'] === State::$review['subject_preview'] && $result['text'] === State::$review['text_preview']
            && $result['attachments'] === [['name' => 'factura.pdf', 'bytes' => $bytes]],
            'fiscal template returns its exact reviewed content and real verified attachment bytes');
        $check(!str_starts_with($result['subject'], '[QA]') && !str_contains($result['text'], 'bústia QA')
            && str_contains($result['html'], 'S&#039;ha') && str_contains($result['html'], '<br />'),
            'fiscal template escapes HTML and has no QA-only subject/footer');
        $check(State::$audits[0]['reason_code'] === 'BEFORE_CUSTODY'
            && State::$audits[1]['reason_code'] === Scope::FISCAL
            && State::$audits[1]['correlation_id'] === $row['CORRELATION_ID'],
            'access audits retain the fiscal purpose and exact command correlation');
        $check(State::$inspectionCalls[0]['actor']['invoice_scope']['projection'] === 'FULL'
            && State::$inspectionCalls[0]['document_id'] === 7,
            'system inspector receives the explicit full document-read scope');

        $row = uc049ScopedFixture(Scope::QA, $bytes);
        $row = uc049ScopedPayload($row, ['fiscal_contact_evidence' => 'NO_OPERATOR_CONFIRMATION_RECORD']);
        State::$review['fiscal_contact_evidence'] = 'NO_OPERATOR_CONFIRMATION_RECORD';
        State::$resolverFailure = 409;
        $result = $qa->prepare(new Uc049ScopedComposerDb(), $row, $root);
        $check(State::$resolverCalls === [] && $result['to'] === 'qa-private@example.test',
            'default QA scope preserves redirect-only behavior without fiscal authorization');
        $check(str_starts_with($result['subject'], '[QA] ') && str_contains($result['text'], 'bústia QA')
            && $result['attachments'][0]['name'] === 'factura-dev-qa.pdf',
            'default QA keeps its separate subject, footer and attachment filename');
        $row = uc049ScopedFixture(Scope::FISCAL, $bytes); $row['STATUS'] = 'SENDING';
        $check($fiscal->prepare(new Uc049ScopedComposerDb(), $row, $root)['ready'] === true,
            'claimed fiscal command can be revalidated again before transport');

        foreach (['preproduction', 'production'] as $environment) {
            putenv('SIF_ENV=' . $environment);putenv('SIF_NOTIFICATION_ALLOW_PRODUCTION=0');
            $row = uc049ScopedFixture(Scope::FISCAL, $bytes);
            $reject(503, static fn() => $fiscal->prepare(new Uc049ScopedComposerDb(), $row, $root),
                $environment . ' composition requires existing production activation');
            $check(State::$events === [], $environment . ' disabled composition never reads document metadata');
            putenv('SIF_NOTIFICATION_ALLOW_PRODUCTION=1');putenv('SIF_DEV_SMTP_TEST_RECIPIENT');
            $result = $fiscal->prepare(new Uc049ScopedComposerDb(), $row, $root);
            $check($result['to'] === 'fiscal@example.test' && $result['attachments'][0]['bytes'] === $bytes,
                $environment . ' activated composition addresses only the confirmed fiscal contact');
            $qaRow = uc049ScopedFixture(Scope::QA, $bytes);
            $reject(503, static fn() => $qa->prepare(new Uc049ScopedComposerDb(), $qaRow, $root),
                $environment . ' never accepts the QA template');
        }
        putenv('SIF_ENV=development');putenv('SIF_DEV_SMTP_TEST_RECIPIENT=qa-private@example.test');

        foreach ([[Scope::FISCAL, $qa], [Scope::QA, $fiscal]] as [$storedScope, $otherComposer]) {
            $row = uc049ScopedFixture($storedScope, $bytes);
            $reject(409, static fn() => $otherComposer->prepare(new Uc049ScopedComposerDb(), $row, $root),
                'crossed template and composer scope rejected for ' . $storedScope);
            $check(State::$events === [], 'crossed scope fails before metadata, audit and bytes');
        }
        foreach ([
            'TEMPLATE_VERSION' => 'v2', 'RECIPIENT_TYPE' => 'ARBITRARY_MAILBOX', 'STATUS' => 'SENT',
            'UUID_PAYMENT' => '11111111-2222-4333-8444-555555555555',
            'IDEMPOTENCY_KEY' => 'UC049|DEV_QA|12345678-1234-4234-8234-123456789012',
            'CORRELATION_ID' => 'UC049|FISCAL_CONTACT|aaaaaaaa-bbbb-4ccc-8ddd-eeeeeeeeeeee',
            'UUID_FACTURA' => 'aaaaaaaa-bbbb-4ccc-8ddd-eeeeeeeeeeee', 'RECIPIENT_HASH' => 'not-a-hash',
        ] as $field => $value) {
            $row = uc049ScopedFixture(Scope::FISCAL, $bytes); $row[$field] = $value;
            $reject(409, static fn() => $fiscal->prepare(new Uc049ScopedComposerDb(), $row, $root), 'invalid committed envelope ' . $field);
            $check(State::$events === [], $field . ' fails before private custody');
        }
        foreach ([
            'purpose' => Scope::QA, 'actor_sha256' => 'raw-actor-identity', 'document_sha256' => 'not-a-hash',
            'command_id' => 'aaaaaaaa-bbbb-4ccc-8ddd-eeeeeeeeeeee', 'document_id' => '7',
            'recipient_email' => 'override@example.test',
        ] as $field => $value) {
            $row = uc049ScopedPayload(uc049ScopedFixture(Scope::FISCAL, $bytes), [$field => $value]);
            $reject(409, static fn() => $fiscal->prepare(new Uc049ScopedComposerDb(), $row, $root), 'invalid committed payload ' . $field);
            $check(State::$events === [], 'payload ' . $field . ' fails before private custody');
        }
        foreach (['{', '[]'] as $json) {
            $row = uc049ScopedFixture(Scope::FISCAL, $bytes); $row['PAYLOAD_JSON'] = $json;
            $reject(409, static fn() => $fiscal->prepare(new Uc049ScopedComposerDb(), $row, $root), 'invalid payload JSON cannot reach custody');
        }

        $row = uc049ScopedFixture(Scope::FISCAL, $bytes);State::$resolverFailure = 409;
        $reject(409, static fn() => $fiscal->prepare(new Uc049ScopedComposerDb(), $row, $root . '/missing-root'),
            'confirmation disappearing after enqueue blocks before inspector or custody construction');
        $check(State::$events === ['metadata', 'audit_REQUESTED', 'revalidate', 'audit_FAILED'],
            'missing confirmation records failure without inspector or bytes');
        $row = uc049ScopedFixture(Scope::FISCAL, $bytes);State::$recipient['recipient_hash'] = hash('sha256', 'changed@example.test');
        $reject(409, static fn() => $fiscal->prepare(new Uc049ScopedComposerDb(), $row, $root), 'recipient hash drift blocks queued fiscal message');
        $check(!in_array('inspect', State::$events, true) && !in_array('bytes', State::$events, true),
            'recipient drift cannot reach inspection or PDF bytes');
        $row = uc049ScopedPayload(uc049ScopedFixture(Scope::FISCAL, $bytes), ['fiscal_contact_evidence' => 'NO_OPERATOR_CONFIRMATION_RECORD']);
        $reject(409, static fn() => $fiscal->prepare(new Uc049ScopedComposerDb(), $row, $root), 'changed confirmation evidence blocks before inspection');
        $check(!in_array('inspect', State::$events, true), 'confirmation evidence mismatch never constructs a sendable document');

        foreach ([
            'invoice_uuid' => 'aaaaaaaa-bbbb-4ccc-8ddd-eeeeeeeeeeee',
            'document_sha256' => str_repeat('a', 64), 'recipient_hash' => hash('sha256', 'changed@example.test'),
            'fiscal_contact_evidence' => 'NO_OPERATOR_CONFIRMATION_RECORD',
        ] as $field => $value) {
            $row = uc049ScopedFixture(Scope::FISCAL, $bytes);State::$review[$field] = $value;
            $reject(409, static fn() => $fiscal->prepare(new Uc049ScopedComposerDb(), $row, $root), 'fresh inspection ' . $field . ' must match durable command');
            $check(!in_array('bytes', State::$events, true) && end(State::$events) === 'audit_FAILED',
                'inspection mismatch ' . $field . ' is audited before attachment bytes');
        }
        $row = uc049ScopedFixture(Scope::FISCAL, $bytes);
        State::$review['relation_scope'] = 'COMPLEX_REVIEW_REQUIRED';State::$review['reason'] = 'COMPLEX_FISCAL_RECEIVER_SCOPE';
        $reject(409, static fn() => $fiscal->prepare(new Uc049ScopedComposerDb(), $row, $root), 'changed relation scope blocks composed message');
        $row = uc049ScopedFixture(Scope::FISCAL, $bytes);$db = new Uc049ScopedComposerDb();
        $db->billing['BILLING_EMAIL'] = 'changed@example.test';
        $reject(409, static fn() => $fiscal->prepare($db, $row, $root), 'billing drift after revalidation is checked again before attachment');
        $check(!in_array('bytes', State::$events, true), 'late billing drift exposes no PDF bytes');

        $row = uc049ScopedFixture(Scope::FISCAL, $bytes);
        file_put_contents($file, $bytes . 'tampered');
        $reject(409, static fn() => $fiscal->prepare(new Uc049ScopedComposerDb(), $row, $root),
            'real PrivateDocumentStore denies changed file bytes despite unchanged inspection fixture');
        $check(in_array('bytes', State::$events, true) && end(State::$events) === 'audit_FAILED'
            && !in_array('audit_ALLOWED', State::$events, true), 'integrity failure cannot produce an allowed mail message');
        file_put_contents($file, $bytes);
        $row = uc049ScopedFixture(Scope::FISCAL, $bytes);State::$document['STORAGE_REF'] = 'missing.pdf';
        $reject(503, static fn() => $fiscal->prepare(new Uc049ScopedComposerDb(), $row, $root), 'missing custody file denies composition');
        $row = uc049ScopedFixture(Scope::FISCAL, $bytes);State::$document['STORAGE_REF'] = '';State::$document['PATH_FITXER'] = 'invoice.pdf';
        $check($fiscal->prepare(new Uc049ScopedComposerDb(), $row, $root)['attachments'][0]['bytes'] === $bytes,
            'legacy private reference still passes the same real hash verification');

        foreach (['REQUESTED', 'ALLOWED'] as $resultToFail) {
            $row = uc049ScopedFixture(Scope::FISCAL, $bytes);State::$auditFailure = $resultToFail;
            $reject(503, static fn() => $fiscal->prepare(new Uc049ScopedComposerDb(), $row, $root), $resultToFail . ' audit failure prevents a returned message');
            if ($resultToFail === 'REQUESTED') {
                $check(State::$resolverCalls === [] && !in_array('bytes', State::$events, true), 'REQUESTED audit is durable before recipient checks and bytes');
            } else {
                $check(in_array('bytes', State::$events, true) && end(State::$events) === 'audit_FAILED', 'ALLOWED audit failure suppresses already-read attachment');
            }
        }
        $row = uc049ScopedFixture(Scope::FISCAL, $bytes);State::$invalidAuditId = 'REQUESTED';
        $reject(503, static fn() => $fiscal->prepare(new Uc049ScopedComposerDb(), $row, $root), 'unconfirmed audit identifier fails closed');
        foreach (['prepareOk', 'executeOk', 'sqlState'] as $fault) {
            $row = uc049ScopedFixture(Scope::FISCAL, $bytes);$db = new Uc049ScopedComposerDb();
            $db->$fault = $fault === 'sqlState' ? 'HY000' : false;
            $reject(503, static fn() => $fiscal->prepare($db, $row, $root), 'final billing read failure ' . $fault . ' prevents composition');
            $check(!in_array('bytes', State::$events, true), $fault . ' error cannot expose PDF bytes');
        }

        // Preview/status availability is intentionally wider than transport.
        putenv('SIF_NOTIFICATION_SMTP_ENABLED=0');putenv('SIF_NOTIFICATION_ALLOW_PRODUCTION=0');
        foreach (['development', 'test', 'preproduction', 'production'] as $environment) {
            putenv('SIF_ENV=' . $environment);
            Scope::assertEnvironment(Scope::FISCAL);
            $check(true, $environment . ' fiscal preview/status does not require SMTP activation');
            $reject(503, static fn() => Scope::assertEnvironment(Scope::FISCAL, true),
                $environment . ' fiscal sending remains disabled without SMTP activation');
        }
        putenv('SIF_NOTIFICATION_SMTP_ENABLED=1');putenv('SIF_NOTIFICATION_ALLOW_PRODUCTION=1');putenv('SIF_ENV=test');
        $reject(503, static fn() => Scope::assertEnvironment(Scope::FISCAL, true), 'test environment prohibits real SMTP even with both flags');
        $reject(503, static fn() => Scope::assertEnvironment(Scope::QA), 'test environment never exposes QA scope');
        putenv('SIF_ENV=development');putenv('SIF_DEV_SMTP_TEST_RECIPIENT=');
        $reject(503, static fn() => Scope::assertEnvironment(Scope::FISCAL, true), 'fiscal DEV cannot compose without a private redirect');
        putenv('SIF_DEV_SMTP_TEST_RECIPIENT=qa-private@example.test');
        $row = uc049ScopedFixture(Scope::FISCAL, $bytes);
        $check($fiscal->prepare(new Uc049ScopedComposerDb(), $row, $root)['to'] === 'qa-private@example.test',
            'fiscal DEV still redirects after production flags have been enabled');
    } finally {
        restore_error_handler();
        foreach ($savedEnv as $name => $value) putenv($value === false ? $name : $name . '=' . $value);
        if (is_file($file)) unlink($file);
        if (is_dir($root)) rmdir($root);
    }
    echo "UC049 scoped composer: {$passed} PASS / {$failed} FAIL (real custody/templates, fake DB/readers/audit; no SMTP)\n";
    exit($failed === 0 ? 0 : 1);
}
