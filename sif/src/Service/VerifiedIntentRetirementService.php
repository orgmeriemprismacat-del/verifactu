<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\RedsysPaymentIntentRepository;

/** Administrative CLI only. Retire an unpaid attempt; standard PAY opens its successor. */
final class VerifiedIntentRetirementService
{
    public function __construct(private bool $shared = false) {}

    public function retire(\PDO $db, array $proof, string $actor, bool $apply = false, ?ExpiredRedsysRecoveryProof $automated = null): array
    {
        if ($db->inTransaction()) {
            throw SifException::conflict('Verified retirement needs its own transaction');
        }
        if ($automated !== null) {
            ExpiredRedsysRecoveryPolicy::assertCli($db, $actor, $apply);
            ExpiredRedsysRecoveryPolicy::assertProof($automated);
            if ($proof !== $automated->canonical()) throw SifException::conflict('Automated bank proof changed');
        }
        $actor = trim($actor);
        $order = $proof['ds_order'] ?? null;
        if ($actor === '' || strlen($actor) > 120
            || !is_string($order) || preg_match('/^[A-Za-z0-9]{4,40}$/D', $order) !== 1
            || ($proof['bank_verified_unpaid'] ?? null) !== true
            || ($proof['bank_final_closed'] ?? null) !== true
            || !is_string($proof['evidence_sha256'] ?? null)
            || preg_match('/^[a-f0-9]{64}$/D', $proof['evidence_sha256']) !== 1
            || !is_string($proof['bank_reference'] ?? null)
            || trim($proof['bank_reference']) === '' || strlen($proof['bank_reference']) > 180
        ) {
            throw SifException::validation('Final unpaid bank verification and evidence are required');
        }
        $utc = new \DateTimeZone('UTC');
        $rawVerified = $proof['verified_at'] ?? null;
        $verifiedAt = is_string($rawVerified)
            ? \DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $rawVerified, $utc) : false;
        if (!$verifiedAt || $verifiedAt->format('Y-m-d H:i:s') !== $rawVerified
            || $verifiedAt > new \DateTimeImmutable('now', $utc)) {
            throw SifException::validation('Bank verification must have an exact past UTC timestamp');
        }
        $tables = ['redsys_payment_intent', 'commercial_operation', 'redsys_verified_intent_retirement', 'enrollment_payment_flow_lock'];
        if ($this->shared) {
            $tables = array_merge($tables, ['commercial_operation_line', 'operation_line_invoice_link',
                'factura_linia', 'factura', 'factura_registres', 'factura_rectificacio',
                'payment_allocation', 'payment_transaction']);
        }
        $engines = $db->prepare("SELECT TABLE_NAME, ENGINE FROM information_schema.TABLES
            WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN ('" . implode("','", $tables) . "')");
        $engines->execute();
        $transactional = [];
        foreach ($engines->fetchAll(\PDO::FETCH_ASSOC) as $table) {
            $transactional[(string) $table['TABLE_NAME']] = strtoupper((string) $table['ENGINE']);
        }
        foreach ($tables as $name) {
            if (($transactional[$name] ?? '') !== 'INNODB') {
                throw SifException::conflict('Verified retirement requires all writable tables to be InnoDB');
            }
        }
        $intents = new RedsysPaymentIntentRepository();
        $initial = $intents->findByDsOrder($db, $order);
        if (!$initial || (string) $initial['DS_ORDER'] !== $order
            || !in_array($initial['SOURCE_TYPE'], $this->shared ? ['GRUP', 'PACK'] : ['CURS', 'USOC_ALUMNE'], true)
            || (!$this->shared && preg_match('/^[1-9][0-9]*$/D', (string) $initial['SOURCE_ID']) !== 1)
            || (int) ($initial['IDPAG'] ?? 0) < 1) {
            throw SifException::conflict('Verified retirement requires an exact supported channel attempt');
        }
        $initialSnapshot = json_decode((string) ($initial['SNAPSHOT_JSON'] ?? ''), true);
        $initialOperation = is_array($initialSnapshot) ? ($initialSnapshot['operation']['uuid'] ?? null) : null;
        if ($this->shared && (!is_string($initialOperation)
            || preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/iD', $initialOperation) !== 1)) {
            throw SifException::conflict('Shared attempt has no authoritative operation');
        }
        // Course uses the canonical source lock; shared recovery serializes its
        // administrative attempts and relies on the canonical operation row lock.
        // Then use the same order lock as callback/worker.
        // Acquire both BEFORE opening a transaction to avoid row/advisory deadlocks.
        $sourceLock = $this->shared
            ? 'sif:uc112:shared:' . substr(hash('sha256', strtolower($initialOperation)), 0, 40)
            : 'sif:uc014:course:' . $initial['SOURCE_ID'];
        $stmt = $db->prepare('SELECT GET_LOCK(?, 8)');
        $stmt->execute([$sourceLock]);
        if ((int) $stmt->fetchColumn() !== 1) {
            throw SifException::conflict('Course checkout is already being prepared');
        }
        $orderLock = null;
        try {
            $orderLock = RedsysOrderCriticalSection::acquire($db, $order);
            $db->beginTransaction();
            try {
                // Canonical intent creation already created this coordination
                // row. Require it rather than inventing one for a legacy row.
                // UC-021 and checkout lock it before commercial/fiscal changes.
                $sharedOperation = null;
                if ($this->shared) {
                    // Shared checkout and fiscal coverage lock the operation
                    // before intent rows. Keep that same row-lock order.
                    $operation = $db->prepare('SELECT * FROM commercial_operation WHERE UUID_OPERATION = ? FOR UPDATE');
                    $operation->execute([$initialOperation]);
                    $sharedOperation = $operation->fetch(\PDO::FETCH_ASSOC);
                    if (!$sharedOperation) throw SifException::conflict('Shared commercial operation is missing');
                } else {
                    $enrollment = $db->prepare("SELECT SOURCE_ID FROM enrollment_payment_flow_lock
                        WHERE SOURCE_TYPE = 'INSCRIPCIO' AND SOURCE_ID = ? FOR UPDATE");
                    $enrollment->execute([$initial['SOURCE_ID']]);
                    if ($enrollment->fetchColumn() === false) {
                        throw SifException::conflict('Canonical enrollment coordination row is missing');
                    }
                }
                $intent = $intents->findByDsOrder($db, $order, true);
                if (!$intent || $intent['UUID_INTENT'] !== $initial['UUID_INTENT']
                    || $intent['DS_ORDER'] !== $order || $intent['SOURCE_ID'] !== $initial['SOURCE_ID']
                    || $intent['SOURCE_TYPE'] !== $initial['SOURCE_TYPE'] || $intent['IDPAG'] !== $initial['IDPAG']
                    // CURS/USOC have immutable TPV terms too, not just GRUP/PACK.
                    // A source row may have changed between the unlocked first
                    // read and this authoritative reread under the order lock.
                    || ($intent['SNAPSHOT_JSON'] ?? null) !== ($initial['SNAPSHOT_JSON'] ?? null)
                    || ($intent['EXPECTED_AMOUNT'] ?? null) !== ($initial['EXPECTED_AMOUNT'] ?? null)
                    || ($intent['CURRENCY'] ?? null) !== ($initial['CURRENCY'] ?? null)
                    || ($intent['TERMINAL'] ?? null) !== ($initial['TERMINAL'] ?? null)
                    || ($intent['EXPIRES_AT'] ?? null) !== ($initial['EXPIRES_AT'] ?? null)) {
                    throw SifException::conflict('Course intent changed during bank reconciliation');
                }
                if ($automated !== null) {
                    $automated->assertMatches($intent);
                    $revocation = $db->prepare('SELECT 1 FROM redsys_payment_intent_revocation WHERE UUID_INTENT=? LIMIT 1 FOR UPDATE');
                    if (!$revocation || !$revocation->execute([$intent['UUID_INTENT']])) throw SifException::unavailable('Intent revocation custody unavailable');
                    if ($revocation->fetchColumn() !== false) throw SifException::conflict('Revoked order requires explicit reconciliation');
                }
                // A replay is not proof that no late signed callback, bank
                // notification or queued charge appeared after the retirement.
                // Check the bank/payment evidence under the same order lock
                // before reporting even an idempotently reused result.
                // A signed receipt, any callback or any money/queue state requires
                // its existing reconciliation workflow, never this no-callback route.
                foreach ([
                    'SELECT 1 FROM redsys_signed_callback_evidence WHERE DS_ORDER = ? LIMIT 1',
                    'SELECT 1 FROM redsys_notifications WHERE DS_ORDER = ? LIMIT 1',
                    'SELECT 1 FROM payment_transaction WHERE DS_ORDER = ? LIMIT 1',
                    'SELECT 1 FROM course_payment_fiscal_link WHERE DS_ORDER = ? LIMIT 1',
                ] as $sql) {
                    $check = $db->prepare($sql);
                    if (!$check || $check->execute([$order]) !== true) throw SifException::unavailable('Bank retirement evidence unavailable');
                    if ($check->fetchColumn() !== false) {
                        throw SifException::conflict('Bank evidence or payment already exists; reconcile before renewal');
                    }
                }
                $claim = $db->prepare('SELECT 1 FROM payment_external_receipt_claim WHERE RECEIPT_KEY = ? LIMIT 1');
                if (!$claim || $claim->execute(['DS_ORDER|' . $order]) !== true) throw SifException::unavailable('Bank retirement claim unavailable');
                if ($claim->fetchColumn() !== false) {
                    throw SifException::conflict('An external receipt claim prevents verified retirement');
                }
                $queued = $db->prepare('SELECT 1 FROM redsys_callback_queue WHERE UUID_INTENT = ? LIMIT 1');
                if (!$queued || $queued->execute([$intent['UUID_INTENT']]) !== true) throw SifException::unavailable('Bank retirement queue unavailable');
                if ($queued->fetchColumn() !== false) {
                    throw SifException::conflict('A queued receipt prevents verified retirement');
                }
                $saved = $db->prepare('SELECT * FROM redsys_verified_intent_retirement WHERE UUID_INTENT = ? FOR UPDATE');
                if (!$saved || $saved->execute([$intent['UUID_INTENT']]) !== true) throw SifException::unavailable('Bank retirement ledger unavailable');
                $retired = $saved->fetch(\PDO::FETCH_ASSOC);
                if ($retired) {
                    if ($intent['STATUS'] !== 'CANCELLED'
                        || ($retired['DS_ORDER'] ?? null) !== $order
                        || ($retired['UUID_OPERATION'] ?? null) !== $initialOperation
                        || (string) ($retired['IDPAG'] ?? '') !== (string) $intent['IDPAG']
                        || ($retired['SOURCE_TYPE'] ?? null) !== $intent['SOURCE_TYPE']
                        || ($retired['SOURCE_ID'] ?? null) !== $intent['SOURCE_ID']
                        || $retired['BANK_EVIDENCE_SHA256'] !== $proof['evidence_sha256']
                        || $retired['BANK_REFERENCE'] !== trim($proof['bank_reference'])
                        || $retired['BANK_VERIFIED_AT'] !== $rawVerified
                        || $retired['VERIFIED_BY'] !== $actor
                        || $retired['SNAPSHOT_SHA256'] !== hash('sha256', (string) $intent['SNAPSHOT_JSON'])) {
                        throw SifException::conflict('Retirement replay differs from its bank evidence');
                    }
                    $db->commit();
                    return ['retired' => true, 'idempotency_reused' => true];
                }
                $rawExpiry = (string) ($intent['EXPIRES_AT'] ?? '');
                $expiry = \DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $rawExpiry, $utc);
                if ($intent['STATUS'] !== 'PENDING' || !$expiry
                    || $expiry->format('Y-m-d H:i:s') !== $rawExpiry
                    || $expiry > $verifiedAt || $expiry > new \DateTimeImmutable('now', $utc)) {
                    throw SifException::conflict('Only an expired pending attempt verified after expiry can retire');
                }
                if ($this->shared) {
                    if (($initialSnapshot['recipient_scoped_protocol'] ?? null) === 'UC088_V1'
                        && $intent['SOURCE_TYPE'] === 'PACK') {
                        // UC088 has a selected receipt, not the legacy PACK
                        // paid_before/total projection. Use its own locked
                        // scope, request and exact allocations instead.
                        (new \Prisma\Sif\Repository\SharedRecipientScopeRepository())
                            ->lockForVerifiedPackRetirement($db,$initialOperation,(int)$intent['IDPAG'],$intent);
                    } else {
                        $fiscal = (new \Prisma\Sif\Repository\SharedCommercialInvoiceCoverageRepository())
                            ->lockCoverage($db, $initialOperation);
                        VerifiedSharedIntentRetirementPolicy::assertCompatible($intent, $initialSnapshot, $sharedOperation, $fiscal);
                    }
                    $active = $intents->findUnnotifiedByIdpag($db, (string) $intent['SOURCE_TYPE'], (int) $intent['IDPAG'], true, true);
                } else {
                    $coverage = $db->prepare("SELECT 1 FROM invoice_before_payment_coverage
                        WHERE SOURCE_TYPE = 'INSCRIPCIO' AND SOURCE_ID = ? LIMIT 1 FOR UPDATE");
                    $coverage->execute([$intent['SOURCE_ID']]);
                    if ($coverage->fetchColumn() !== false) {
                        throw SifException::conflict('Preissued fiscal coverage needs its collection workflow');
                    }
                    $active = array_merge(
                        $intents->findUnnotifiedBySource($db, 'CURS', (string) $intent['SOURCE_ID'], true),
                        $intents->findUnnotifiedBySource($db, 'USOC_ALUMNE', (string) $intent['SOURCE_ID'], true)
                    );
                }
                if (count($active) !== 1 || $active[0]['UUID_INTENT'] !== $intent['UUID_INTENT']) {
                    throw SifException::conflict('Other unresolved course attempts prevent retirement');
                }
                $snapshot = json_decode((string) $intent['SNAPSHOT_JSON'], true);
                $operationUuid = is_array($snapshot) ? ($snapshot['operation']['uuid'] ?? null) : null;
                if (!is_string($operationUuid) || preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/iD', $operationUuid) !== 1) {
                    throw SifException::conflict('Attempt has no authoritative commercial operation');
                }
                if ($this->shared) {
                    $row = $sharedOperation;
                } else {
                    $operation = $db->prepare('SELECT * FROM commercial_operation WHERE UUID_OPERATION = ? FOR UPDATE');
                    $operation->execute([$operationUuid]);
                    $row = $operation->fetch(\PDO::FETCH_ASSOC);
                }
                if (!$row || (!$this->shared && ($row['UUID_INTENT'] !== $intent['UUID_INTENT']
                    || trim((string) ($row['UUID_FACTURA'] ?? '')) !== ''
                    || trim((string) ($row['UUID_PAYMENT'] ?? '')) !== ''
                    || $row['STATUS'] !== 'INTENT_CREATED'))) {
                    throw SifException::conflict('Commercial operation cannot safely reopen');
                }
                if(!$this->shared)ManualUsocStudentInstallment::assertRetirableCard($db,$intent,$snapshot,$row);
                if (!$apply) {
                    $db->rollBack();
                    return ['eligible' => true, 'retired' => false, 'dry_run' => true];
                }
                $insert = $db->prepare('INSERT INTO redsys_verified_intent_retirement
                    (UUID_INTENT, DS_ORDER, UUID_OPERATION, IDPAG, SOURCE_TYPE, SOURCE_ID,
                     SNAPSHOT_SHA256, BANK_REFERENCE, BANK_EVIDENCE_SHA256, BANK_VERIFIED_AT, VERIFIED_BY)
                    VALUES (?,?,?,?,?,?,?,?,?,?,?)');
                if (!$insert || $insert->execute([
                        $intent['UUID_INTENT'], $order, $operationUuid, $intent['IDPAG'],
                        $intent['SOURCE_TYPE'], $intent['SOURCE_ID'], hash('sha256', (string) $intent['SNAPSHOT_JSON']),
                        trim($proof['bank_reference']), $proof['evidence_sha256'], $rawVerified, $actor,
                    ]) !== true) {
                    throw SifException::unavailable('Verified retirement proof was not persisted');
                }
                $cancel = $db->prepare("UPDATE redsys_payment_intent SET STATUS = 'CANCELLED'
                    WHERE UUID_INTENT = ? AND STATUS = 'PENDING'");
                $cancel->execute([$intent['UUID_INTENT']]);
                if ($cancel->rowCount() !== 1) throw SifException::conflict('Intent retirement lost its state');
                if (!$this->shared || ($row['UUID_INTENT'] ?? null) === $intent['UUID_INTENT']) {
                    $sql = $this->shared
                        ? 'UPDATE commercial_operation SET UUID_INTENT = NULL WHERE UUID_OPERATION = ? AND UUID_INTENT = ?'
                        : "UPDATE commercial_operation SET UUID_INTENT = NULL, STATUS = 'READY_FOR_PAYMENT'
                           WHERE UUID_OPERATION = ? AND UUID_INTENT = ? AND UUID_FACTURA IS NULL AND UUID_PAYMENT IS NULL AND STATUS = 'INTENT_CREATED'";
                    $release = $db->prepare($sql);
                    $release->execute([$operationUuid, $intent['UUID_INTENT']]);
                    if ($release->rowCount() !== 1) throw SifException::conflict('Commercial retirement lost its state');
                }
                if ($db->commit() !== true) throw SifException::unavailable('Verified retirement commit unconfirmed');
                return ['retired' => true, 'idempotency_reused' => false];
            } catch (\Throwable $error) {
                if ($db->inTransaction()) $db->rollBack();
                throw $error;
            }
        } finally {
            try {
                if ($orderLock !== null) RedsysOrderCriticalSection::release($db, $orderLock);
            } finally {
                $release = $db->prepare('SELECT RELEASE_LOCK(?)');
                $release->execute([$sourceLock]);
                if ((int) $release->fetchColumn() !== 1) {
                    throw new \RuntimeException('Course reconciliation source lock was not released');
                }
            }
        }
    }
}


