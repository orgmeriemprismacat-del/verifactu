<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/**
 * Conclude one previous CURS TPV attempt only when the bank proves a FINAL,
 * SIGNED refusal and there is NO collected money, invoice or queued receipt.
 *
 * Called solely while createCheckoutUsingContext holds the original named
 * enrollment lock. Reuses the callback's order advisory lock and the current
 * UC112 verified-retirement ledger; no new table, invoice or CHARGE.
 */
final class SignedDeniedCourseIntentRetirement
{
    /** Auto-retirement only for the already qualified CURS checkout.
     * Expiry, transport failure or absence of a bank reply never qualifies. */
    public static function automaticEnabled(): bool
    {
        return getenv('SIF_ENV') === 'development'
            || (getenv('SIF_ENV') === 'production'
                && ManualLinkedRuntime::fenceEnabled()
                && PaymentAccessOtpService::courseProductionEnabled());
    }

    public function reconcile(\PDO $db, int $idpag, int $inscriptionId,
        ?string $expectedOrder = null, bool $dryRun = false, ?string $operator = null): bool
    {
        $env = getenv('SIF_ENV');
        $prod = $env === 'production' && self::automaticEnabled() && $operator === null && $expectedOrder === null;
        if ((!in_array($env, ['development', 'preproduction'], true) && !$prod)
            || $db->inTransaction() || $idpag <= 0 || $inscriptionId <= 0) {
            return false; // Do not widen administrative commands or arbitrary internal mutation.
        }

        // Never authorize a bank-state mutation against production data
        // merely because an environment variable says development.
        $schema = $db->query('SELECT DATABASE()');
        $expectedSchema = match ($env) { 'production' => 'factures', 'preproduction' => 'sif_pre', default => 'sif_dev' };
        if (!$schema instanceof \PDOStatement || $schema->fetchColumn() !== $expectedSchema) {
            throw SifException::forbidden($prod ? 'Signed refusal recovery requires factures' : 'Signed refusal recovery requires sif_dev');
        }

        // The caller has already acquired this course-level advisory lock.
        // A direct use outside that serialized PAY checkout is forbidden.
        $name = 'sif:uc014:course:' . $inscriptionId;
        $lock = $db->prepare('SELECT IS_USED_LOCK(?), CONNECTION_ID()');
        if (!$lock instanceof \PDOStatement || !$lock->execute([$name])) {
            throw SifException::unavailable('Course denial owner lock lookup unavailable');
        }
        $owner = $lock->fetch(\PDO::FETCH_NUM);
        if (!is_array($owner) || (string) ($owner[0] ?? '') !== (string) ($owner[1] ?? '')
            || (int) ($owner[1] ?? 0) < 1) {
            throw SifException::conflict('Course signed denial retirement requires source lock');
        }

        // Discovery cannot authorize writes by itself; reread everything
        // under both bank-order lock and InnoDB row locks below.
        $find = $db->prepare(
            "SELECT i.UUID_INTENT, i.DS_ORDER
             FROM redsys_payment_intent i
             JOIN commercial_operation o ON o.UUID_INTENT = i.UUID_INTENT
             JOIN redsys_notifications n
               ON n.DS_ORDER = i.DS_ORDER AND BINARY n.DS_ORDER = BINARY i.DS_ORDER
             WHERE (i.SOURCE_TYPE = 'CURS' OR (i.SOURCE_TYPE='USOC_ALUMNE' AND o.SOURCE_TYPE='USOC_ALUMNE'
                AND o.SOURCE_ID LIKE 'ID_INSC:%|IDPAG:%|FRACTION:%')) AND i.SOURCE_ID = ?
               AND i.IDPAG = ? AND i.STATUS = 'PENDING'
               AND n.STATUS = 'ERROR'
               AND o.STATUS = 'INTENT_CREATED'
             ORDER BY i.DS_ORDER LIMIT 2"
        );
        if (!$find instanceof \PDOStatement
            || !$find->execute([(string) $inscriptionId, $idpag])) {
            throw SifException::unavailable('Terminal refused course intent discovery unavailable');
        }
        $candidates = $find->fetchAll(\PDO::FETCH_ASSOC);
        if (!is_array($candidates)) {
            throw SifException::unavailable('Refused course intent candidate read unavailable');
        }
        if ($candidates === []) return false;
        // An administrative command is bound to the exact selected order.
        if ($expectedOrder !== null
            && (count($candidates) !== 1 || ($candidates[0]['DS_ORDER'] ?? null) !== $expectedOrder)) {
            throw SifException::conflict('Selected refused bank order changed');
        }
        if (count($candidates) !== 1) {
            throw SifException::conflict('Multiple declined bank intents require operator reconciliation');
        }
        $candidate = $candidates[0];
        $order = $candidate['DS_ORDER'] ?? null;
        $uuid = $candidate['UUID_INTENT'] ?? null;
        if (!is_string($order)
            || preg_match('/^[0-9]{4}[A-Za-z0-9]{0,8}$/D', $order) !== 1
            || !is_string($uuid) || trim($uuid) === '') {
            throw SifException::conflict('Refused course bank order identity invalid');
        }

        $orderLock = RedsysOrderCriticalSection::acquire($db, $order);
        try {
            if (!$db->beginTransaction()) {
                throw SifException::unavailable('Refused course reconciliation transaction unavailable');
            }
            try {
                // Same lock order as approved verified retirement: enrollment
                // coordination row, intent, operation, signed bank evidence.
                $coord = $db->prepare(
                    "SELECT SOURCE_ID FROM enrollment_payment_flow_lock
                     WHERE SOURCE_TYPE = 'INSCRIPCIO' AND SOURCE_ID = ? FOR UPDATE"
                );
                if (!$coord instanceof \PDOStatement || !$coord->execute([$inscriptionId])
                    || $coord->fetchColumn() === false) {
                    throw SifException::conflict('Course payment coordination record missing');
                }
                $stmt = $db->prepare(
                    'SELECT * FROM redsys_payment_intent
                     WHERE UUID_INTENT = ? FOR UPDATE'
                );
                if (!$stmt instanceof \PDOStatement || !$stmt->execute([$uuid])) {
                    throw SifException::unavailable('Original refused bank intent lock unavailable');
                }
                $intent = $stmt->fetch(\PDO::FETCH_ASSOC);
                if (!is_array($intent)
                    || (string) ($intent['UUID_INTENT'] ?? '') !== $uuid
                    || ($intent['DS_ORDER'] ?? null) !== $order
                    || (string) ($intent['SOURCE_ID'] ?? '') !== (string) $inscriptionId
                    || (string) ($intent['IDPAG'] ?? '') !== (string) $idpag
                    || !in_array($intent['SOURCE_TYPE']??null,['CURS','USOC_ALUMNE'],true)
                    || ($intent['STATUS'] ?? null) !== 'PENDING') {
                    throw SifException::conflict('Previous refused bank intent changed');
                }
                $snapshot = json_decode((string) ($intent['SNAPSHOT_JSON'] ?? ''), true);
                $operationId = is_array($snapshot)
                    ? ($snapshot['operation']['uuid'] ?? null) : null;
                if (!is_string($operationId)
                    || preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/Di', $operationId) !== 1
                    || (string) ($snapshot['inscription']['ID'] ?? '') !== (string) $inscriptionId
                    || (string) ($snapshot['payment']['idpag'] ?? '') !== (string) $idpag) {
                    throw SifException::conflict('Frozen refused course payment source inconsistent');
                }
                $stmt = $db->prepare(
                    'SELECT * FROM commercial_operation
                     WHERE UUID_OPERATION = ? FOR UPDATE'
                );
                if (!$stmt instanceof \PDOStatement || !$stmt->execute([$operationId])) {
                    throw SifException::unavailable('Refused commercial operation lock unavailable');
                }
                $operation = $stmt->fetch(\PDO::FETCH_ASSOC);
                $partialUsoc=$intent['SOURCE_TYPE']==='USOC_ALUMNE';
                if (!is_array($operation)
                    || ($operation['UUID_INTENT'] ?? null) !== $uuid
                    || ($operation['STATUS'] ?? null) !== 'INTENT_CREATED'
                    || ($operation['PRODUCT_TYPE'] ?? null) !== 'CURS'
                    || ($operation['CLASSIFICATION'] ?? null) !== 'BILLABLE'
                    || ($operation['CURRENCY'] ?? null) !== 'EUR'
                    || (string) ($operation['PRODUCT_CODE'] ?? '')
                        !== (string) ($snapshot['inscription']['CURS'] ?? '')
                    || ($operation['UUID_FACTURA'] ?? null) !== null
                    || ($operation['UUID_PAYMENT'] ?? null) !== null
                    || (!$partialUsoc&&!self::matchesCommercialOwner($operation, $intent, $snapshot, $idpag, $inscriptionId))
                    || ($partialUsoc&&(!isset($snapshot['student_installment'])||$operation['SOURCE_TYPE']!=='USOC_ALUMNE'
                        ||$operation['OPERATION_TYPE']!=='USOC_STUDENT_INVOICE'||$operation['SOURCE_CHANNEL']!=='REDSYS'))) {
                    throw SifException::conflict('Refused commercial operation not safe to reopen');
                }
                if($partialUsoc)ManualUsocStudentInstallment::assertRetirableCard($db,$intent,$snapshot,$operation);
                // A duplicate commercial owner of the same bank UUID would
                // make a one-row release ambiguous, even if this row matches.
                $owners = $db->prepare(
                    'SELECT UUID_OPERATION FROM commercial_operation
                     WHERE UUID_INTENT = ? LIMIT 2 FOR UPDATE'
                );
                if (!$owners instanceof \PDOStatement || !$owners->execute([$uuid])) {
                    throw SifException::unavailable('Commercial intent owner scope unavailable');
                }
                $ownerRows = $owners->fetchAll(\PDO::FETCH_ASSOC);
                if (!is_array($ownerRows) || count($ownerRows) !== 1
                    || (string) ($ownerRows[0]['UUID_OPERATION'] ?? '') !== $operationId) {
                    throw SifException::conflict('Multiple commercial owners of signed bank refusal');
                }
                // The declined order cannot hide a DIFFERENT authorized or
                // unresolved TPV order for this enrollment. A prior settled
                // installment is allowed; unsettled success, pending, REVIEW
                // or an unretired refusal requires reconciliation first.
                $other = $db->prepare(
                    "SELECT i.UUID_INTENT
                     FROM redsys_payment_intent i
                     LEFT JOIN redsys_notifications n
                       ON n.DS_ORDER = i.DS_ORDER
                      AND BINARY n.DS_ORDER = BINARY i.DS_ORDER
                     LEFT JOIN payment_transaction p
                       ON p.DS_ORDER = i.DS_ORDER
                      AND BINARY p.DS_ORDER = BINARY i.DS_ORDER
                     WHERE i.SOURCE_TYPE IN ('CURS','USOC_ALUMNE')
                       AND i.SOURCE_ID = ? AND i.UUID_INTENT <> ?
                       AND (
                         i.STATUS = 'REVIEW'
                         OR (i.STATUS = 'PENDING' AND n.ID IS NULL)
                         OR (n.STATUS = 'REVIEW')
                         OR (n.STATUS = 'VALIDATED'
                             AND (p.UUID_PAYMENT IS NULL
                                  OR p.ESTAT <> 'CONFIRMED'))
                         OR (n.STATUS = 'ERROR' AND i.STATUS = 'PENDING')
                       )
                     ORDER BY i.UUID_INTENT LIMIT 2 FOR UPDATE"
                );
                if (!$other instanceof \PDOStatement
                    || !$other->execute([(string) $inscriptionId, $uuid])) {
                    throw SifException::unavailable('Competing bank order proof unavailable');
                }
                $rivals = $other->fetchAll(\PDO::FETCH_ASSOC);
                if (!is_array($rivals) || $rivals !== []) {
                    throw SifException::conflict('Other unresolved enrollment bank result prevents retry');
                }

                $guard = new SignedDeniedCourseIntentProof();
                $bank = $guard->verify($db, $intent);

                if ($dryRun) {
                    if (!$db->rollBack()) throw SifException::unavailable('Recovery preview rollback failed');
                    return true;
                }
                // A signed bank refusal is a different evidence class from a
                // no-callback external bank verification, so mark it expressly
                // in the immutable proof ledger and revalidate it on renewals.
                $stamp = gmdate('Y-m-d H:i:s');
                $insert = $db->prepare(
                    'INSERT INTO redsys_verified_intent_retirement
                     (UUID_INTENT, DS_ORDER, UUID_OPERATION, IDPAG,
                      SOURCE_TYPE, SOURCE_ID, SNAPSHOT_SHA256,
                      BANK_REFERENCE, BANK_EVIDENCE_SHA256,
                      BANK_VERIFIED_AT, VERIFIED_BY)
                     VALUES (?,?,?,?,?,?,?,?,?,?,?)'
                );
                if (!$insert instanceof \PDOStatement
                    || !$insert->execute([
                        $uuid, $order, $operationId, $idpag, $intent['SOURCE_TYPE'],
                        (string) $inscriptionId,
                        hash('sha256', (string) $intent['SNAPSHOT_JSON']),
                        $bank['bank_reference'], $bank['bank_hash'],
                        $stamp, SignedDeniedCourseIntentProof::VERIFIED_BY,
                    ])) {
                    throw SifException::unavailable('Signed refusal retirement proof not saved');
                }
                $cancel = $db->prepare(
                    "UPDATE redsys_payment_intent SET STATUS = 'CANCELLED'
                     WHERE UUID_INTENT = ? AND STATUS = 'PENDING'"
                );
                if (!$cancel instanceof \PDOStatement || !$cancel->execute([$uuid])
                    || $cancel->rowCount() !== 1) {
                    throw SifException::conflict('Refused bank order cancellation not confirmed');
                }
                $reopen = $db->prepare(
                    "UPDATE commercial_operation
                     SET UUID_INTENT = NULL, STATUS = 'READY_FOR_PAYMENT'
                     WHERE UUID_OPERATION = ? AND UUID_INTENT = ?
                       AND STATUS = 'INTENT_CREATED'
                       AND UUID_FACTURA IS NULL AND UUID_PAYMENT IS NULL"
                );
                if (!$reopen instanceof \PDOStatement
                    || !$reopen->execute([$operationId, $uuid])
                    || $reopen->rowCount() !== 1) {
                    throw SifException::conflict('Refused course operation reopening not confirmed');
                }
                if ($operator !== null) {
                    (new \Prisma\Sif\Repository\OperationalEventRepository(new \Prisma\Sif\Domain\UuidGenerator()))
                        ->append($db, [
                            'operation_type' => 'PAYMENT_INTENT_RETIREMENT',
                            'source_type' => $intent['SOURCE_TYPE'], 'source_id' => (string) $inscriptionId,
                            'fiscal_impact' => 'NONE', 'economic_impact' => 'NONE',
                            'status' => 'COMPLETED', 'reason_code' => 'SIGNED_DENIAL_OPERATOR',
                            'actor_type' => 'USER', 'actor_id' => $operator,
                            'source_channel' => 'SIF_PANEL', 'correlation_id' => $uuid,
                            'occurred_at' => $stamp,
                            'before_snapshot' => ['ds_order' => $order, 'intent_status' => 'PENDING',
                                'operation_status' => 'INTENT_CREATED', 'uuid_operation' => $operationId],
                            'after_snapshot' => ['ds_order' => $order, 'intent_status' => 'CANCELLED',
                                'operation_status' => 'READY_FOR_PAYMENT', 'uuid_operation' => $operationId],
                        ]);
                }
                if (!$db->commit()) {
                    throw SifException::unavailable('Refused course retirement commit not confirmed');
                }
                return true;
            } catch (\Throwable $error) {
                if ($db->inTransaction()) $db->rollBack();
                throw $error;
            }
        } finally {
            RedsysOrderCriticalSection::release($db, $orderLock);
        }
    }
    /**
     * CURS_PAYMENT freezes one receipt; UC020 freezes the entire enrollment.
     * Only the primary, unpaid UC020 intent is eligible here. Later receipts
     * without the primary pointer require a separate enrollment-level path.
     * Do not reinterpret a different commercial operation as UC020.
     */
    public static function matchesCommercialOwner(
        array $operation, array $intent, array $snapshot, int $idpag, int $inscriptionId
    ): bool {
        $key = (string) ($operation['IDEMPOTENCY_KEY'] ?? '');
        $source = (string) ($operation['SOURCE_ID'] ?? '');
        $net = CourseLegacyNoticePolicy::cents($operation['NET_AMOUNT'] ?? null);
        $receipt = CourseLegacyNoticePolicy::cents($intent['EXPECTED_AMOUNT'] ?? null);
        if (($operation['SOURCE_TYPE'] ?? null) === 'CURS_PAYMENT') {
            return $net === $receipt
                && $source === substr($key, strlen('UC014|CURS_PAYMENT|'))
                && str_starts_with($key, 'UC014|CURS_PAYMENT|ID_INSC:' . $inscriptionId . '|IDPAG:' . $idpag . '|');
        }
        if (($operation['SOURCE_TYPE'] ?? null) !== 'CURS'
            || ($operation['OPERATION_TYPE'] ?? null) !== 'ENROLLMENT'
            || ($operation['CLASSIFICATION_REASON'] ?? null) !== 'ALUMNE_PRISMA_VALIDATED'
            || $source !== (string) $inscriptionId
            || $key !== 'UC020|ALUMNE_PRISMA|INSCRIPCIO:' . $inscriptionId
            || ($snapshot['discount']['origin'] ?? null) !== 'ALUMNE_PRISMA'
            || (string) ($snapshot['inscription']['IDPAG'] ?? '') !== (string) $idpag) {
            return false;
        }
        // Compare the frozen receipt against the frozen contract, not against
        // the whole enrollment amount. First attempts can be installments.
        foreach ([
            $snapshot['inscription']['A_PAGAR'] ?? null,
            $snapshot['payment']['contract_total'] ?? null,
            $snapshot['payment']['amount'] ?? null,
            $snapshot['payment']['paid_before'] ?? null,
        ] as $money) {
            if (!CourseLegacyNoticePolicy::isValidMoney($money)) return false;
        }
        $paid = CourseLegacyNoticePolicy::cents($snapshot['payment']['paid_before']);
        return $net > 0 && $receipt > 0
            && $net === CourseLegacyNoticePolicy::cents($snapshot['inscription']['A_PAGAR'])
            && $net === CourseLegacyNoticePolicy::cents($snapshot['payment']['contract_total'])
            && $receipt === CourseLegacyNoticePolicy::cents($snapshot['payment']['amount'])
            && $paid === 0 && $receipt <= $net
            && ($receipt === $net || ($snapshot['payment']['fractional'] ?? null) === true);
    }

}

