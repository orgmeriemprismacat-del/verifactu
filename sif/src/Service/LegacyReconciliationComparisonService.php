<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Domain\DecimalAmount;
use Prisma\Sif\Repository\PaymentActionEventRepository;
use Prisma\Sif\Repository\EnrollmentFundMovementRepository;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\SifAuditEventRepository;
use Prisma\Sif\Repository\TpvReconciliationRepository;

/** UC-082: bounded diagnostics only. Never repairs fiscal, financial or WEB data. */
final class LegacyReconciliationComparisonService
{
    private const RULE = 'UC082-ENROLLMENT-3';

    public function __construct(private \PDO $sif, private \PDO $legacy)
    {
        foreach ([$sif, $legacy] as $db) {
            if ($db->getAttribute(\PDO::ATTR_DRIVER_NAME) !== 'mysql'
                || $db->getAttribute(\PDO::ATTR_ERRMODE) !== \PDO::ERRMODE_EXCEPTION) {
                throw SifException::validation('Reconciliation requires MySQL with exception error mode');
            }
        }
    }

    public function compare(array $enrollmentIds, string $key, array $context, bool $preview = false, ?string $expectedHash = null): array
    {
        foreach (['actor_id', 'request_id', 'correlation_id', 'environment', 'reason'] as $field) {
            if (!is_string($context[$field] ?? null) || trim($context[$field]) === ''
                || strlen($context[$field]) > 120 || preg_match('/[\x00-\x1f\x7f]/', $context[$field])) {
                throw SifException::validation('Invalid reconciliation context: ' . $field);
            }
        }
        $gateway = new PaymentActionGateway($this->sif, new TransactionRunner($this->sif),
            new PaymentActionEventRepository(new UuidGenerator()));
        $audit = (new PaymentAuditContextFactory())->build(['env' => $context['environment']],
            ['actor_id' => $context['actor_id'], 'request_id' => $context['request_id'], 'roles' => $context['roles'] ?? ['SYSTEM']],
            ['correlation_id' => $context['correlation_id']], 'RECONCILE', $context['channel'] ?? 'CLI', $context['reason']);
        $audit['actor_type'] = ($context['channel'] ?? 'CLI') === 'SIF_PANEL' ? 'HUMAN' : 'PROCESS';
        $attempt = $gateway->begin($audit);
        try {
            return $this->execute($enrollmentIds, $key, $context, $gateway, $attempt, $preview, $expectedHash);
        } catch (\Throwable $error) {
            $attempt->fail($error);
            throw $error;
        }
    }

    private function execute(array $enrollmentIds, string $key, array $context,
        PaymentActionGateway $gateway, PaymentActionAttempt $attempt, bool $preview, ?string $expectedHash): array
    {
        // Context must be built by an authenticated adapter, never from HTTP payload roles.
        if (($context['can_reconcile'] ?? false) !== true) {
            throw SifException::forbidden('Reconciliation permission required');
        }
        if ($key === '' || strlen($key) > 120 || preg_match('/[^A-Za-z0-9_.:-]/', $key)) {
            throw SifException::validation('Invalid reconciliation key');
        }
        if ($enrollmentIds === [] || count($enrollmentIds) > 500) {
            throw SifException::validation('Reconciliation scope requires 1 to 500 enrollments');
        }
        foreach ($enrollmentIds as $id) {
            if (!is_int($id) || $id <= 0) throw SifException::validation('Invalid enrollment identity');
        }
        $enrollmentIds = array_values(array_unique($enrollmentIds));
        sort($enrollmentIds, SORT_NUMERIC);
        if ($this->sif === $this->legacy || $this->sif->inTransaction() || $this->legacy->inTransaction()) {
            throw SifException::conflict('Reconciliation requires two independent idle sessions');
        }
        $storedKey = 'UC082:' . strtolower($key);
        $lock = 'uc082:' . substr(hash('sha256', $storedKey), 0, 56);
        $locked = $this->rows($this->sif, 'SELECT GET_LOCK(?, 5) AS acquired', [$lock]);
        if ((int) ($locked[0]['acquired'] ?? 0) !== 1) throw SifException::conflict('Reconciliation is busy');
        try {
            // Read actual rows on each server. No cross-schema JOIN or distributed commit.
            $captureStartedAt = gmdate('Y-m-d H:i:s');
            $snapshot = $this->capture($enrollmentIds);
            $hash = LegacyReconciliationEvidence::hash($snapshot);
            if ($expectedHash !== null && !hash_equals($hash, $expectedHash)) throw SifException::conflict('Preview is stale; compare the current sources again');
            $capturedAt = gmdate('Y-m-d H:i:s');
            return $gateway->runStarted($attempt, function (\PDO $db) use ($storedKey, $context, $snapshot, $hash, $capturedAt, $captureStartedAt, $preview): array {
                if ($preview) return ['ok' => true, 'preview' => true, 'input_hash' => $hash, 'snapshot' => $snapshot, 'repairs_executed' => false];
                $repository = new TpvReconciliationRepository(new UuidGenerator());
                $run = $repository->findRunByIdempotencyKey($db, $storedKey, true);
                $reused = $run !== null;
                if ($run !== null && ($run['RECONCILIATION_TYPE'] !== 'SIF_LEGACY'
                    || !hash_equals((string) $run['INPUT_HASH'], $hash))) {
                    throw SifException::conflict('Reconciliation key belongs to another snapshot; use a new key');
                }
                if ($run === null) {
                    $uuid = (new UuidGenerator())->generate();
                    $db->prepare("INSERT INTO reconciliation_run
                        (UUID_RUN, RECONCILIATION_TYPE, SOURCE_SYSTEM, INPUT_HASH, IDEMPOTENCY_KEY,
                         STATUS, STARTED_BY, CORRELATION_ID, STARTED_AT)
                        VALUES (?, 'SIF_LEGACY', 'WEB', ?, ?, 'RUNNING', ?, ?, NOW(6))")
                        ->execute([$uuid, $hash, $storedKey, $context['actor_id'], $context['correlation_id']]);
                    $summary = ['rule_version' => self::RULE, 'scope' => $snapshot['scope'],
                        'input_hash' => $hash, 'capture_window_utc' => [$captureStartedAt, $capturedAt],
                        'snapshot' => $snapshot, 'enrollments' => count($snapshot['scope']), 'differences' => 0];
                    foreach ($snapshot['enrollments'] as $entry) {
                        foreach ($entry['differences'] as $code) {
                            $repository->appendItem($db, $uuid, [
                                'item_type' => 'LEGACY_ENROLLMENT', 'source_reference' => 'INSCRIPCIO:' . $entry['id'],
                                'result' => 'PENDING', 'difference_code' => $code,
                                'resolution_action' => 'REVIEW_SOURCE', 'resolution_status' => 'PENDING',
                                // No notes, names, documents, signed callbacks or tokens are stored.
                                'difference' => ['source_id' => $entry['id'], 'rule_version' => self::RULE,
                                    'snapshot_hash' => LegacyReconciliationEvidence::hash($entry),
                                    'invoice_uuids' => array_column($entry['invoices'], 'UUID_FACTURA')],
                            ]);
                            $summary['differences']++;
                        }
                    }
                    $repository->finishRun($db, $uuid, $summary);
                } else {
                    if ($run['STATUS'] !== 'COMPLETED') {
                        // This writer commits the whole run atomically; never silently adopt foreign partial runs.
                        throw SifException::conflict('Incomplete reconciliation requires investigation');
                    }
                    $uuid = $run['UUID_RUN'];
                    $summary = json_decode($run['SUMMARY_JSON'], true, 512, JSON_THROW_ON_ERROR);
                }
                $items = $repository->findItems($db, $uuid);
                if (count($items) !== ($summary['differences'] ?? null)) {
                    throw SifException::conflict('Reconciliation item count does not match its summary');
                }
                (new SifAuditEventRepository())->append($db, [
                    'request_id' => $context['request_id'], 'correlation_id' => $context['correlation_id'],
                    'action' => 'RECONCILE_SIF_LEGACY', 'result' => $reused ? 'REUSED' : 'COMPLETED',
                    'resource_type' => 'RECONCILIATION_RUN', 'resource_id' => $uuid,
                    'source_environment' => $context['environment'], 'source_channel' => $context['channel'] ?? 'CLI',
                    'actor_type' => ($context['channel'] ?? 'CLI') === 'SIF_PANEL' ? 'HUMAN' : 'PROCESS', 'actor_id' => $context['actor_id'],
                    'reason_code' => $context['reason'], 'after_hash' => $hash,
                ]);
                return ['ok' => true, 'uuid_run' => $uuid, 'status' => 'COMPLETED',
                    'idempotency_reused' => $reused, 'summary' => $summary,
                    'items' => $items, 'repairs_executed' => false, 'payment_audit_after_hash' => $hash,
                    'payment_audit_changeset' => ['uuid_run' => $uuid, 'rule_version' => self::RULE]];
            });
        } finally {
            $this->rows($this->sif, 'SELECT RELEASE_LOCK(?)', [$lock]);
        }
    }

    /** Internal resolver: caller holds the SIF source locks until its terminal commit. */
    public function captureForVerification(array $ids): array
    {
        if (!$this->sif->inTransaction() || $this->legacy->inTransaction()) throw SifException::conflict('Invalid verification sessions');
        return $this->capture($ids, false);
    }

    private function capture(array $ids, bool $ownTransactions = true): array
    {
        foreach ([[$this->sif, ['factura', 'fact_rels', 'payment_transaction', 'payment_allocation', 'enrollment_fund_movement',
                    'reconciliation_run', 'reconciliation_item', 'sif_audit_event', 'payment_action_event']],
                  [$this->legacy, ['inscripcions']]] as [$db, $tables]) {
            foreach ($tables as $table) {
                $engines = $this->rows($db, 'SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?', [$table]);
                if (count($engines) !== 1 || strtoupper((string) $engines[0]['ENGINE']) !== 'INNODB') {
                    throw SifException::unavailable('Reconciliation needs transactional source tables');
                }
            }
        }
        $summaryReader = new LegacyReconciliationSummaryReader($this->sif, $this->legacy);
        $summarySchema = $summaryReader->schema();
        LegacyReconciliationSummaryReader::schemaStatus($summarySchema);
        $detailReader = new LegacyReconciliationDetailReader($this->sif, $this->legacy);
        $snapshot = ['rule_version' => self::RULE, 'scope' => $ids, 'enrollments' => []];
        // During final verification SIF belongs to the gateway and remains locked.
        // WEB still needs one consistent read snapshot across all proof collections.
        $owned = $ownTransactions ? [$this->sif, $this->legacy] : [$this->legacy];
        try {
            foreach ($owned as $db) {
                if ($db->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ') === false
                    || $db->exec('SET TRANSACTION READ ONLY') === false) {
                    throw SifException::unavailable('Cannot select reconciliation read isolation');
                }
                if (!$db->beginTransaction()) throw SifException::unavailable('Cannot capture reconciliation source');
            }
            foreach ($ids as $id) {
                $legacy = $this->rows($this->legacy,
                    'SELECT ID, IDPAG, FACTURA_RELACIONADA, A_PAGAR, PAGAMENT, NULL AS OBSERVACIONS
                     FROM inscripcions WHERE ID = ?', [$id]);
                $invoices = $this->rows($this->sif,
                    "SELECT DISTINCT f.UUID_FACTURA, f.NUM_VISIBLE, f.ESTAT_COBRAMENT, r.IDPAG, r.FACTURA_RELACIONADA
                     FROM fact_rels r JOIN factura f ON f.UUID_FACTURA = r.UUID_FACTURA
                     WHERE r.SOURCE_TYPE = 'INSCRIPCIO' AND r.SOURCE_ID = ?
                     ORDER BY f.UUID_FACTURA, r.IDPAG, r.FACTURA_RELACIONADA", [$id]);
                $payments = $this->rows($this->sif,
                    "SELECT DISTINCT p.UUID_PAYMENT, p.IDPAG, p.DS_ORDER, p.IMPORT, p.ESTAT,
                            p.TIPUS_MOVIMENT, a.UUID_FACTURA, a.IMPORT_ASSIGNAT,
                            (SELECT SUM(total.IMPORT_ASSIGNAT) FROM payment_allocation total
                             WHERE total.UUID_PAYMENT = p.UUID_PAYMENT) AS TOTAL_ALLOCATED
                     FROM fact_rels r JOIN payment_allocation a ON a.UUID_FACTURA = r.UUID_FACTURA
                     JOIN payment_transaction p ON p.UUID_PAYMENT = a.UUID_PAYMENT
                     WHERE r.SOURCE_TYPE = 'INSCRIPCIO' AND r.SOURCE_ID = ?
                     ORDER BY p.UUID_PAYMENT, a.UUID_FACTURA, a.IMPORT_ASSIGNAT", [$id]);
                $funds = $this->rows($this->sif, 'SELECT UUID_MOVEMENT, MOVEMENT_TYPE, ID_INSC_ORIGEN,
                    ID_INSC_DESTI, IMPORT, CURRENCY, REVERSES_UUID_MOVEMENT FROM enrollment_fund_movement
                    WHERE ID_INSC_ORIGEN=? OR ID_INSC_DESTI=? ORDER BY ID', [$id, $id]);
                $available = (new EnrollmentFundMovementRepository(new UuidGenerator()))->availableAmountForInscription($this->sif, $id);
                $codes = [];
                foreach ($funds as $fund) if ($fund['CURRENCY'] !== 'EUR') $codes[] = 'CURRENCY_UNVERIFIED';
                foreach ($payments as $payment) {
                    if ($payment['ESTAT'] !== 'CONFIRMED') $codes[] = 'PAYMENT_UNVERIFIED';
                    if ($this->cents($payment['TOTAL_ALLOCATED']) > $this->cents($payment['IMPORT'])) {
                        $codes[] = 'ALLOCATION_AMOUNT_MISMATCH';
                    }
                }
                if ($legacy === []) $codes[] = 'LEGACY_SOURCE_MISSING';
                if ($invoices === []) $codes[] = 'SIF_SOURCE_MISSING';
                $markerCounts = [];
                if ($legacy !== []) {
                    $row = $legacy[0];
                    $this->sameReference($row['IDPAG'], $row['IDPAG']);
                    $this->sameReference($row['FACTURA_RELACIONADA'], $row['FACTURA_RELACIONADA']);
                    foreach ($invoices as $invoice) {
                        if (!$this->sameReference($row['IDPAG'], $invoice['IDPAG'])
                            || !$this->sameReference($row['FACTURA_RELACIONADA'], $invoice['FACTURA_RELACIONADA'])) {
                            $codes[] = 'SOURCE_CONFLICT';
                        }
                    }
                    // Legacy summary is not bank evidence, nor an individual allocation ledger.
                    if ($funds !== [] && $this->cents($row['PAGAMENT']) !== $this->cents($available)) {
                        $codes[] = 'INDIVIDUAL_AMOUNT_MISMATCH';
                    }
                    if ($funds === [] && $this->cents($row['PAGAMENT']) !== 0) {
                        $codes[] = $payments === [] ? 'PAYMENT_UNVERIFIED' : 'INDIVIDUAL_ALLOCATION_UNVERIFIED';
                    }
                    $this->cents($row['A_PAGAR']);
                    // DEC-UC047-STATE: notes are history even before the required
                    // structured schema is installed. Missing schema stays pending.
                    $row['OBSERVACIONS'] = $markerCounts;
                    $legacy = [$row];
                }
                $summary = $summaryReader->capture($id, $invoices, $summarySchema, $markerCounts);
                $detail = $detailReader->capture($id);
                $codes = [...$codes, ...$summary['diagnostic_codes'], ...$detail['diagnostic_codes']];
                $snapshot['enrollments'][] = ['id' => $id, 'legacy' => $legacy, 'invoices' => $invoices,
                    'payments' => $payments, 'funds' => $funds, 'available_amount' => $available,
                    'differences' => array_values(array_unique($codes)), 'summary' => $summary, 'detail' => $detail];
            }
            foreach (array_reverse($owned) as $db) {
                if (!$db->commit()) throw SifException::unavailable('Source capture was not confirmed');
            }
        } catch (\Throwable $error) {
            foreach (array_reverse($owned) as $db) if ($db->inTransaction()) $db->rollBack();
            throw $error;
        }
        return $snapshot;
    }

    private function sameReference(mixed $left, mixed $right): bool
    {
        $normalize = static function (mixed $value): string {
            if ($value === null || $value === '' || (string) $value === '0') return '0';
            if (!preg_match('/^[1-9][0-9]*$/D', (string) $value)) throw SifException::validation('Invalid source reference');
            return (string) $value;
        };
        return $normalize($left) === $normalize($right);
    }

    private function cents(mixed $amount): int
    {
        try {
            return DecimalAmount::cents($amount);
        } catch (\InvalidArgumentException) {
            throw SifException::validation('Invalid legacy decimal amount');
        }
    }

    private function rows(\PDO $db, string $sql, array $parameters = []): array
    {
        $statement = $db->prepare($sql);
        if (!$statement || !$statement->execute($parameters)) throw SifException::unavailable('Reconciliation source unavailable');
        return $statement->fetchAll(\PDO::FETCH_ASSOC);
    }
}
