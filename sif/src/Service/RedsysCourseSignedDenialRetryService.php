<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\CommercialOperationRepository;
use Prisma\Sif\Repository\EnrollmentPaymentFlowLockRepository;
use Prisma\Sif\Repository\RedsysPaymentIntentRepository;

/**
 * UC-014 ordinary CURS only. Called with the canonical course source
 * GET_LOCK already held. The caller MUST commit/rollback the transaction
 * after creating the replacement intent, then release the returned order lock.
 *
 * No callback/uncertain result => no renewal. A signed definitive KO retains
 * the original intent, callback and immutable evidence and retires only its
 * commercial pointer in the same transaction as the successor.
 */
final class RedsysCourseSignedDenialRetryService
{
    public function prepare(\PDO $db, int $idpag, int $inscriptionId): ?string
    {
        if ($db->inTransaction() || $idpag <= 0 || $inscriptionId <= 0) {
            throw SifException::conflict('Course signed KO renewal requires an independent enrollment scope');
        }

        try {
            $lookup = $db->prepare(
                "SELECT i.UUID_INTENT, i.DS_ORDER
                 FROM redsys_payment_intent i
                 INNER JOIN redsys_notifications n
                   ON n.DS_ORDER = i.DS_ORDER AND BINARY n.DS_ORDER = BINARY i.DS_ORDER
                 WHERE i.SOURCE_TYPE = 'CURS' AND i.SOURCE_ID = ?
                   AND i.IDPAG = ? AND i.STATUS = 'PENDING'
                   AND n.STATUS = 'ERROR' AND n.SIGNATURE_VALID = 1
                 ORDER BY i.DS_ORDER LIMIT 2"
            );
            if ($lookup === false
                || $lookup->execute([(string) $inscriptionId, $idpag]) !== true) {
                throw SifException::unavailable('Course signed KO candidate lookup unavailable');
            }
            $candidates = $lookup->fetchAll(\PDO::FETCH_ASSOC);
            if (!is_array($candidates)
                || !in_array($lookup->errorCode(), ['00000', '02000'], true)) {
                throw SifException::unavailable('Course signed KO candidate lookup unavailable');
            }
        } catch (\PDOException $exception) {
            throw SifException::unavailable('Course signed KO candidate lookup unavailable');
        }

        if ($candidates === []) {
            return null;
        }
        if (count($candidates) !== 1) {
            throw SifException::conflict('Multiple signed failed course intents require reconciliation');
        }
        $candidate = $candidates[0];
        $order = $candidate['DS_ORDER'] ?? null;
        if (!is_string($order)
            || preg_match('/^[0-9]{4}[A-Za-z0-9]{0,8}$/D', $order) !== 1) {
            throw SifException::conflict('Signed failed course order has an invalid identity');
        }

        // Same order lock as ingress/worker; acquired BEFORE the transaction.
        $orderLock = RedsysOrderCriticalSection::acquire($db, $order);
        $prepared = false;
        try {
            if ($db->beginTransaction() !== true) {
                throw SifException::unavailable('Course signed KO renewal transaction unavailable');
            }
            (new EnrollmentPaymentFlowLockRepository())->lockInscription($db, $inscriptionId);

            $intents = new RedsysPaymentIntentRepository();
            $intent = $intents->findByDsOrder($db, $order, true);
            if ($intent === null
                || ($intent['UUID_INTENT'] ?? null) !== ($candidate['UUID_INTENT'] ?? null)
                || ($intent['DS_ORDER'] ?? null) !== $order
                || ($intent['STATUS'] ?? null) !== 'PENDING'
                || ($intent['SOURCE_TYPE'] ?? null) !== 'CURS'
                || (string) ($intent['SOURCE_ID'] ?? '') !== (string) $inscriptionId
                || (string) ($intent['IDPAG'] ?? '') !== (string) $idpag) {
                throw SifException::conflict('Course signed KO changed during locked renewal');
            }
            $snapshot = json_decode((string) ($intent['SNAPSHOT_JSON'] ?? ''), true);
            $operationUuid = is_array($snapshot) ? ($snapshot['operation']['uuid'] ?? null) : null;
            if (!is_string($operationUuid)
                || preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/iD', $operationUuid) !== 1) {
                throw SifException::conflict('Signed KO has no authoritative course operation');
            }
            $operations = new CommercialOperationRepository();
            $operation = $operations->findByUuid($db, $operationUuid, true);
            $sourceKey = $operation['SOURCE_ID'] ?? null;
            $expectedSourceKey = '/^ID_INSC:' . $inscriptionId
                . '\|IDPAG:' . $idpag . '\|PAID_BEFORE:[0-9]+$/D';
            if ($operation === null
                || ($operation['UUID_INTENT'] ?? null) !== $intent['UUID_INTENT']
                || ($operation['STATUS'] ?? null) !== 'INTENT_CREATED'
                || ($operation['SOURCE_TYPE'] ?? null) !== 'CURS_PAYMENT'
                || ($operation['OPERATION_TYPE'] ?? null) !== 'COURSE_PAYMENT'
                || ($operation['SOURCE_CHANNEL'] ?? null) !== 'WEB'
                || ($operation['CURRENCY'] ?? null) !== 'EUR'
                || !is_string($sourceKey) || preg_match($expectedSourceKey, $sourceKey) !== 1
                || ($operation['IDEMPOTENCY_KEY'] ?? null) !== 'UC014|CURS_PAYMENT|' . $sourceKey
                || (string) ($operation['NET_AMOUNT'] ?? '') !== (string) ($intent['EXPECTED_AMOUNT'] ?? '')
                || trim((string) ($operation['UUID_PAYMENT'] ?? '')) !== ''
                || trim((string) ($operation['UUID_FACTURA'] ?? '')) !== '') {
                throw SifException::conflict('Signed KO commercial operation cannot safely reopen');
            }

            $digest = (new RedsysCourseSignedDenialEvidence())->verify($db, $intent);
            $alreadyRetired = $db->prepare(
                'SELECT 1 FROM redsys_verified_intent_retirement WHERE UUID_INTENT = ? FOR UPDATE'
            );
            if ($alreadyRetired === false
                || $alreadyRetired->execute([$intent['UUID_INTENT']]) !== true
                || $alreadyRetired->fetchColumn() !== false) {
                throw SifException::conflict('Signed KO order was already retired or cannot be checked');
            }

            $utcNow = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
            $insert = $db->prepare(
                'INSERT INTO redsys_verified_intent_retirement
                 (UUID_INTENT, DS_ORDER, UUID_OPERATION, IDPAG, SOURCE_TYPE, SOURCE_ID,
                  SNAPSHOT_SHA256, BANK_REFERENCE, BANK_EVIDENCE_SHA256, BANK_VERIFIED_AT, VERIFIED_BY)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
            );
            if ($insert === false || $insert->execute([
                $intent['UUID_INTENT'], $order, $operationUuid, $idpag, 'CURS',
                (string) $inscriptionId,
                hash('sha256', (string) $intent['SNAPSHOT_JSON']),
                RedsysCourseSignedDenialEvidence::reference($order),
                $digest, $utcNow->format('Y-m-d H:i:s'),
                RedsysCourseSignedDenialEvidence::RETIRED_BY,
            ]) !== true) {
                throw SifException::unavailable('Signed course denial retirement journal unavailable');
            }
            $cancel = $db->prepare(
                "UPDATE redsys_payment_intent SET STATUS = 'CANCELLED'
                 WHERE UUID_INTENT = ? AND DS_ORDER = ? AND STATUS = 'PENDING'"
            );
            if ($cancel === false || $cancel->execute([$intent['UUID_INTENT'], $order]) !== true
                || $cancel->rowCount() !== 1) {
                throw SifException::conflict('Signed KO intent could not be retired atomically');
            }
            $release = $db->prepare(
                "UPDATE commercial_operation
                 SET UUID_INTENT = NULL, STATUS = 'READY_FOR_PAYMENT'
                 WHERE UUID_OPERATION = ? AND UUID_INTENT = ?
                   AND STATUS = 'INTENT_CREATED'
                   AND UUID_PAYMENT IS NULL AND UUID_FACTURA IS NULL"
            );
            if ($release === false || $release->execute([$operationUuid, $intent['UUID_INTENT']]) !== true
                || $release->rowCount() !== 1) {
                throw SifException::conflict('Signed KO commercial pointer could not be released atomically');
            }

            $prepared = true; // Do NOT commit: replacement belongs to the same transaction.
            return $orderLock;
        } finally {
            if (!$prepared) {
                try {
                    if ($db->inTransaction()) {
                        $db->rollBack();
                    }
                } finally {
                    RedsysOrderCriticalSection::release($db, $orderLock);
                }
            }
        }
    }
}
