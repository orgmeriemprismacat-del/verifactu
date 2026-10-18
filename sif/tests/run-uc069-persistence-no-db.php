<?php

declare(strict_types=1);

/** UC-069 atomicity/replay contract test with a strict in-memory PDO seam.
 * This does NOT test MySQL statements, locking or production schema.
 */

namespace Prisma\Sif\Repository {
    use Prisma\Sif\Domain\UuidGenerator;
    final class SifAuditEventRepository
    {
        public function __construct(private ?UuidGenerator $uuids = null) {}
        public function append(\PDO $db, array $event): string
        {
            if (!$db instanceof \Uc069TestPDO) {
                throw new \RuntimeException('Wrong test DB');
            }
            if ($db->failAudit) {
                throw new \RuntimeException('SIMULATED_AUDIT_WRITE_FAILURE');
            }
            $db->audits[] = $event;
            return 'test-audit';
        }
    }
}

namespace {
    require __DIR__ . '/bootstrap.php';

    use Prisma\Sif\Exception\SifException;
    use Prisma\Sif\Repository\InvoiceBeforePaymentFiscalConfirmationRepository;
    use Prisma\Sif\Service\PayloadIdempotencyValidator;

    final class Uc069TestPDO extends PDO
    {
        public array $profiles = [];
        public array $audits = [];
        public bool $failAudit = false;
        private ?array $txSnapshot = null;

        public function __construct() {}
        public function prepare(string $query, array $options = []): PDOStatement|false
        {
            return new Uc069TestStatement($this, $query);
        }
        private bool $txActive = false;
        public function beginTransaction(): bool
        {
            if ($this->txActive) throw new RuntimeException('Nested transaction in UC069 test double');
            $this->txSnapshot = [$this->profiles, $this->audits];
            $this->txActive = true;
            return true;
        }
        public function commit(): bool
        {
            if (!$this->txActive) throw new RuntimeException('Commit without transaction');
            $this->txSnapshot = null;
            $this->txActive = false;
            return true;
        }
        public function rollBack(): bool
        {
            if (!$this->txActive) throw new RuntimeException('Rollback without transaction');
            if ($this->txSnapshot !== null) {
                [$this->profiles, $this->audits] = $this->txSnapshot;
            }
            $this->txSnapshot = null;
            $this->txActive = false;
            return true;
        }
        public function inTransaction(): bool
        {
            return $this->txActive;
        }
    }

    final class Uc069TestStatement extends PDOStatement
    {
        private mixed $result = false;
        private int $count = 0;
        public function __construct(private Uc069TestPDO $db, private string $statement) {}
        public function execute(?array $params = null): bool
        {
            $params ??= [];
            if (str_starts_with(ltrim($this->statement), 'SELECT SNAPSHOT_HASH')) {
                if ($params !== ['FACTURA', $params[1] ?? null]) {
                    throw new RuntimeException('Unexpected SELECT arguments');
                }
                $this->result = $this->db->profiles[$params[1]] ?? false;
            } elseif (str_starts_with(ltrim($this->statement), 'SELECT COUNT(*) FROM sif_audit_event')) {
                if (count($params) !== 5) throw new RuntimeException('Unexpected audit lookup');
                $this->count = 0;
                foreach ($this->db->audits as $event) {
                    if ([$event['resource_type'], $event['resource_id'], $event['action'], $event['result'], $event['after_hash']] === $params) {
                        $this->count++;
                    }
                }
            } elseif (str_starts_with(ltrim($this->statement), 'INSERT INTO billing_profile_history')) {
                if (count($params) !== 9 || $params[1] !== 'FACTURA') {
                    throw new RuntimeException('Unexpected billing INSERT');
                }
                if (isset($this->db->profiles[$params[2]])) {
                    throw new RuntimeException('Duplicate profile insert');
                }
                $this->db->profiles[$params[2]] = [
                    'UUID_PROFILE_VERSION' => $params[0],
                    'SUBJECT_TYPE' => $params[1],
                    'SUBJECT_ID' => $params[2],
                    'VERSION_NO' => $params[3],
                    'BILLING_SNAPSHOT_JSON' => $params[4],
                    'SNAPSHOT_HASH' => $params[5],
                    'CHANGE_REASON' => $params[6],
                    'ACTOR_ID' => $params[7],
                    'CORRELATION_ID' => $params[8],
                ];
            } else {
                throw new RuntimeException('Unexpected SQL statement in isolated contract test');
            }
            return true;
        }
        public function fetchColumn(int $column = 0): mixed
        {
            return $this->count;
        }
        public function fetch(int $mode = PDO::FETCH_DEFAULT, int $cursorOrientation = PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed
        {
            $row = $this->result;
            $this->result = false;
            return $row;
        }
    }

    $snapshot = [
        'idempotency_key' => 'INTRANET|FACTURA_ABANS_COBRAR|SEL:uc069-fixture',
        'source_channel' => 'INTRANET',
        'uc004_invoice_before_payment' => 1,
        'billing' => ['name' => 'Escola Sintètica', 'nif' => 'B12345678', 'address' => 'Carrer de Prova 1', 'city' => 'Barcelona', 'country' => 'ES'],
        'totals' => ['total' => '80.00', 'iva_regim' => 'EXEMPT', 'exemption_reason' => 'E1'],
        'lines' => [['concept' => 'Curs', 'total' => '80.00']],
        'uc004_context' => ['billing_entity_id' => 7, 'inscription_ids' => [11]],
    ];
    $digest = (new PayloadIdempotencyValidator())->calculateHash($snapshot);
    $confirmation = [
        'snapshot' => $snapshot,
        'snapshot_hash' => $digest,
        'idempotency_key' => $snapshot['idempotency_key'],
        'actor_id' => 'operador-test',
        'actor_role' => 'FACTURACIO',
        'request_id' => 'uc069-test-001',
        'correlation_id' => 'UC004:' . hash('sha256', $snapshot['idempotency_key']),
        'entity_id' => 7,
        'inscription_ids' => [11],
    ];
    $uuidInvoice = 'bd0d77a9-1cb3-42b9-b8c8-a1a946152d42';
    $created = ['ok' => true, 'uuid_factura' => $uuidInvoice, 'idempotency_reused' => false];
    $replay = ['ok' => true, 'uuid_factura' => $uuidInvoice, 'idempotency_reused' => true];
    $tests = 0;
    $failures = 0;
    $verify = static function (string $name, callable $assertion) use (&$tests, &$failures): void {
        try {
            $assertion();
            echo "[PASS] $name\n";
            $tests++;
        } catch (Throwable $error) {
            fwrite(STDERR, "[FAIL] $name: {$error->getMessage()}\n");
            $failures++;
        }
    };
    $denies = static function (callable $action, int $code): void {
        try {
            $action();
        } catch (SifException $e) {
            if ($e->getCode() === $code) return;
            throw $e;
        }
        throw new RuntimeException("Expected SIF conflict $code");
    };

    $verify('atomic first confirmation inserts one version and audit', static function () use ($confirmation, $created, $uuidInvoice, $digest): void {
        $db = new Uc069TestPDO();
        $db->beginTransaction();
        (new InvoiceBeforePaymentFiscalConfirmationRepository())->record($db, $confirmation, $created);
        $db->commit();
        if (count($db->profiles) !== 1 || count($db->audits) !== 1) throw new RuntimeException('Wrong record counts');
        if ($db->profiles[$uuidInvoice]['SNAPSHOT_HASH'] !== $digest || $db->profiles[$uuidInvoice]['VERSION_NO'] !== 1) throw new RuntimeException('Profile mismatch');
        if ($db->audits[0]['actor_type'] !== 'HUMAN' || $db->audits[0]['actor_role'] !== 'FACTURACIO' || $db->audits[0]['after_hash'] !== $digest) throw new RuntimeException('Audit mismatch');
    });
    $verify('exact retry does not duplicate evidence', static function () use ($confirmation, $created, $replay): void {
        $db = new Uc069TestPDO();
        $repo = new InvoiceBeforePaymentFiscalConfirmationRepository();
        $repo->record($db, $confirmation, $created);
        $repo->record($db, $confirmation, $replay);
        if (count($db->profiles) !== 1 || count($db->audits) !== 1) throw new RuntimeException('Idempotency failed');
    });
    $verify('retry without historical evidence fails closed', static function () use ($confirmation, $replay, $denies): void {
        $db = new Uc069TestPDO();
        $denies(static fn () => (new InvoiceBeforePaymentFiscalConfirmationRepository())->record($db, $confirmation, $replay), 409);
        if ($db->profiles !== []) throw new RuntimeException('Invented retrospective acceptance');
    });
    $verify('different recipient on retry conflicts', static function () use ($confirmation, $created, $replay, $denies): void {
        $db = new Uc069TestPDO();
        $repo = new InvoiceBeforePaymentFiscalConfirmationRepository();
        $repo->record($db, $confirmation, $created);
        $other = $confirmation;
        $other['snapshot']['billing']['nif'] = 'B87654321';
        $other['snapshot_hash'] = (new PayloadIdempotencyValidator())->calculateHash($other['snapshot']);
        $denies(static fn () => $repo->record($db, $other, $replay), 409);
    });
    $verify('initial issuance cannot overwrite version', static function () use ($confirmation, $created, $denies): void {
        $db = new Uc069TestPDO();
        $repo = new InvoiceBeforePaymentFiscalConfirmationRepository();
        $repo->record($db, $confirmation, $created);
        $denies(static fn () => $repo->record($db, $confirmation, $created), 409);
    });
    $verify('corrupted historic snapshot blocks a retry', static function () use ($confirmation, $created, $replay, $denies): void {
        $db = new Uc069TestPDO();
        $repo = new InvoiceBeforePaymentFiscalConfirmationRepository();
        $repo->record($db, $confirmation, $created);
        $uuid = $created['uuid_factura'];
        $db->profiles[$uuid]['BILLING_SNAPSHOT_JSON'] = '{"not":"same"}';
        $denies(static fn () => $repo->record($db, $confirmation, $replay), 409);
    });
    $verify('missing or duplicate audit blocks replay', static function () use ($confirmation, $created, $replay, $denies): void {
        $db = new Uc069TestPDO();
        $repo = new InvoiceBeforePaymentFiscalConfirmationRepository();
        $repo->record($db, $confirmation, $created);
        $originalAudit = $db->audits[0];
        $db->audits = [];
        $denies(static fn () => $repo->record($db, $confirmation, $replay), 409);
        $db->audits = [$originalAudit, $originalAudit];
        $denies(static fn () => $repo->record($db, $confirmation, $replay), 409);
    });
    $verify('audit failure rolls back the profile', static function () use ($confirmation, $created): void {
        $db = new Uc069TestPDO();
        $db->failAudit = true;
        $db->beginTransaction();
        try {
            (new InvoiceBeforePaymentFiscalConfirmationRepository())->record($db, $confirmation, $created);
            throw new RuntimeException('Expected simulated audit failure');
        } catch (RuntimeException $error) {
            if ($error->getMessage() === 'Expected simulated audit failure') throw $error;
            $db->rollBack();
        }
        if ($db->profiles !== [] || $db->audits !== []) throw new RuntimeException('Transaction did not roll back');
    });
    $verify('invalid invoice result cannot add evidence', static function () use ($confirmation, $denies): void {
        $db = new Uc069TestPDO();
        $denies(static fn () => (new InvoiceBeforePaymentFiscalConfirmationRepository())->record($db, $confirmation, [
            'ok' => true, 'uuid_factura' => 'wrong', 'idempotency_reused' => false,
        ]), 409);
        if ($db->profiles !== []) throw new RuntimeException('Unexpected persistence');
    });
    $verify('tampered confirmation digest fails before inserts', static function () use ($confirmation, $created, $denies): void {
        $db = new Uc069TestPDO();
        $other = $confirmation;
        $other['snapshot_hash'] = str_repeat('f', 64);
        $denies(static fn () => (new InvoiceBeforePaymentFiscalConfirmationRepository())->record($db, $other, $created), 409);
        if ($db->profiles !== []) throw new RuntimeException('Unexpected persistence');
    });

    $verify('commit postcondition matches profile and audit', static function () use ($confirmation, $created, $digest): void {
        $db = new Uc069TestPDO();
        $repo = new InvoiceBeforePaymentFiscalConfirmationRepository();
        $db->beginTransaction();
        $repo->record($db, $confirmation, $created);
        $repo->assertRecorded($db, $created, $digest);
        $db->commit();
        if (count($db->profiles) !== 1 || count($db->audits) !== 1) {
            throw new RuntimeException('Postcondition changed transaction evidence');
        }
    });
    $verify('empty callback cannot authorize invoice', static function () use ($created, $digest, $denies): void {
        $db = new Uc069TestPDO();
        $denies(static fn () => (new InvoiceBeforePaymentFiscalConfirmationRepository())
            ->assertRecorded($db, $created, $digest), 409);
    });
    $verify('profile alone cannot authorize invoice', static function () use ($confirmation, $created, $digest, $denies): void {
        $db = new Uc069TestPDO();
        $repo = new InvoiceBeforePaymentFiscalConfirmationRepository();
        $repo->record($db, $confirmation, $created);
        $db->audits = [];
        $denies(static fn () => $repo->assertRecorded($db, $created, $digest), 409);
    });
    $verify('duplicate audit cannot authorize invoice', static function () use ($confirmation, $created, $digest, $denies): void {
        $db = new Uc069TestPDO();
        $repo = new InvoiceBeforePaymentFiscalConfirmationRepository();
        $repo->record($db, $confirmation, $created);
        $db->audits[] = $db->audits[0];
        $denies(static fn () => $repo->assertRecorded($db, $created, $digest), 409);
    });
    $verify('wrong snapshot digest cannot authorize invoice', static function () use ($confirmation, $created, $denies): void {
        $db = new Uc069TestPDO();
        $repo = new InvoiceBeforePaymentFiscalConfirmationRepository();
        $repo->record($db, $confirmation, $created);
        $denies(static fn () => $repo->assertRecorded($db, $created, str_repeat('0', 64)), 409);
    });

    $verify('central issuer wrapper rejects a no-op acceptance callback', static function () use ($snapshot, $created, $denies): void {
        $db = new Uc069TestPDO();
        $wrapped = \Prisma\Sif\Service\InvoiceBeforePaymentFiscalConsentGate::wrapForIssuer(
            $snapshot, static function (PDO $db, array $invoice): void {}, 'development'
        );
        $denies(static fn () => $wrapped($db, $created), 409);
    });
    $verify('central issuer wrapper accepts exact persisted evidence', static function () use ($snapshot, $confirmation, $created): void {
        $db = new Uc069TestPDO();
        $wrapped = \Prisma\Sif\Service\InvoiceBeforePaymentFiscalConsentGate::wrapForIssuer(
            $snapshot, static function (PDO $db, array $invoice) use ($confirmation): void {
                (new InvoiceBeforePaymentFiscalConfirmationRepository())->record($db, $confirmation, $invoice);
            }, 'development'
        );
        $wrapped($db, $created);
        if (count($db->profiles) !== 1 || count($db->audits) !== 1) throw new RuntimeException('Central evidence not recorded');
    });
    $verify('central issuer wrapper forbids missing acceptance outside synthetic test', static function () use ($snapshot, $denies): void {
        $denies(static fn () => \Prisma\Sif\Service\InvoiceBeforePaymentFiscalConsentGate::wrapForIssuer(
            $snapshot, null, 'production'
        ), 403);
        if (\Prisma\Sif\Service\InvoiceBeforePaymentFiscalConsentGate::wrapForIssuer($snapshot, null, 'test') !== null) {
            throw new RuntimeException('Synthetic compatibility changed');
        }
    });

    $verify('Profile and replay preserve fiscal domicile and explicit document classification', static function () use ($confirmation, $created, $replay, $uuidInvoice): void {
        $copy = $confirmation;
        $copy['snapshot']['billing']['country'] = 'FR';
        $copy['snapshot']['billing']['id_type'] = 'NIF';
        $copy['snapshot']['uc004_context']['billing_country_source'] = 'OPERATOR_DECLARED';
        $copy['snapshot']['uc004_context']['billing_id_type_source'] = 'OPERATOR_DECLARED';
        $copy['snapshot_hash'] = (new PayloadIdempotencyValidator())->calculateHash($copy['snapshot']);
        $db = new Uc069TestPDO(); $repo = new InvoiceBeforePaymentFiscalConfirmationRepository();
        $repo->record($db, $copy, $created); $repo->record($db, $copy, $replay);
        $json = json_decode($db->profiles[$uuidInvoice]['BILLING_SNAPSHOT_JSON'], true);
        if ($json['billing']['country'] !== 'FR' || $json['billing']['id_type'] !== 'NIF'
            || $json['billing']['nif'] !== 'B12345678' || count($db->audits) !== 1) throw new RuntimeException('Profile reclassified recipient');
    });
    $verify('Changed document jurisdiction cannot rewrite a stored acceptance', static function () use ($confirmation, $created, $replay, $denies): void {
        $db = new Uc069TestPDO(); $repo = new InvoiceBeforePaymentFiscalConfirmationRepository();
        $repo->record($db, $confirmation, $created);
        $copy = $confirmation; $copy['snapshot']['billing']['id_type'] = '03'; $copy['snapshot']['billing']['id_country'] = 'MA';
        $copy['snapshot_hash'] = (new PayloadIdempotencyValidator())->calculateHash($copy['snapshot']);
        $denies(static fn () => $repo->record($db, $copy, $replay), 409);
        if (count($db->profiles) !== 1 || count($db->audits) !== 1) throw new RuntimeException('Historic acceptance changed');
    });

    // Use the actual TransactionRunner against the strict PDO seam.
    $verify('real TransactionRunner commits exact fiscal evidence', static function () use ($confirmation, $created, $digest): void {
        $db = new Uc069TestPDO();
        $repo = new InvoiceBeforePaymentFiscalConfirmationRepository();
        $result = (new \Prisma\Sif\Database\TransactionRunner($db))->run(
            static function (PDO $locked) use ($repo, $confirmation, $created, $digest): string {
                $repo->record($locked, $confirmation, $created);
                $repo->assertRecorded($locked, $created, $digest);
                return 'COMMITTED';
            }
        );
        if ($result !== 'COMMITTED' || $db->inTransaction()
            || count($db->profiles) !== 1 || count($db->audits) !== 1) {
            throw new RuntimeException('TransactionRunner did not commit exact evidence');
        }
    });
    $verify('real TransactionRunner rolls back on audit failure', static function () use ($confirmation, $created): void {
        $db = new Uc069TestPDO();
        $db->failAudit = true;
        try {
            (new \Prisma\Sif\Database\TransactionRunner($db))->run(
                static function (PDO $locked) use ($confirmation, $created): void {
                    (new InvoiceBeforePaymentFiscalConfirmationRepository())->record($locked, $confirmation, $created);
                }
            );
            throw new RuntimeException('Expected simulated audit failure');
        } catch (RuntimeException $error) {
            if ($error->getMessage() !== 'SIMULATED_AUDIT_WRITE_FAILURE') throw $error;
        }
        if ($db->inTransaction() || $db->profiles !== [] || $db->audits !== []) {
            throw new RuntimeException('Audit failure did not roll back evidence');
        }
    });
    $verify('real TransactionRunner keeps evidence unchanged on bad replay', static function () use ($confirmation, $created, $replay): void {
        $db = new Uc069TestPDO();
        $repo = new InvoiceBeforePaymentFiscalConfirmationRepository();
        (new \Prisma\Sif\Database\TransactionRunner($db))->run(
            static function (PDO $locked) use ($repo, $confirmation, $created): void {
                $repo->record($locked, $confirmation, $created);
            }
        );
        $db->audits = []; // Simulate incomplete historical acceptance.
        $previousProfiles = $db->profiles;
        try {
            (new \Prisma\Sif\Database\TransactionRunner($db))->run(
                static function (PDO $locked) use ($repo, $confirmation, $replay): void {
                    $repo->record($locked, $confirmation, $replay);
                }
            );
            throw new RuntimeException('Replay with missing audit succeeded');
        } catch (SifException $error) {
            if ($error->getCode() !== 409) throw $error;
        }
        if ($db->inTransaction() || $db->profiles !== $previousProfiles || $db->audits !== []) {
            throw new RuntimeException('Rejected replay altered historical evidence');
        }
    });

    printf("UC-069 persistence seam: %d PASS / %d FAIL\n", $tests, $failures);
    exit($tests === 23 && $failures === 0 ? 0 : 1);
}
