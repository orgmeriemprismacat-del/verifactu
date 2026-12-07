<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\EnrollmentPaymentFlowLockRepository;

/**
 * Backend-only source-level cancellation, including a legacy IDPAG payment
 * link that has not yet produced any Redsys intent.
 *
 * Does not cancel the original course debt, invoice or a settled CHARGE.
 * Before calling, the API must validate a signed internal request, actor role
 * and explicitly authorized backoffice action.
 */
final class PaymentLinkSourceBlockService
{
    /** Read-only preflight for the exact original link; block() rechecks it. */
    public function preview(\PDO $sifDb, \PDO $legacyDb, array $input): array
    {
        $this->assertDevelopmentOnly($sifDb);
        $sourceType = $input['source_type'] ?? null;
        $sourceId = $input['source_id'] ?? null;
        $idpag = $input['idpag'] ?? null;
        if (!in_array($sourceType, ['CURS', 'USOC_ALUMNE'], true)
            || !is_string($sourceId)
            || preg_match('/^[1-9][0-9]{0,17}$/D', $sourceId) !== 1
            || (string) (int) $sourceId !== $sourceId
            || !is_int($idpag) || $idpag < 1
        ) {
            throw SifException::validation('Invalid original payment link identity');
        }
        $query = $legacyDb->prepare('SELECT ID, IDPAG FROM inscripcions WHERE ID = ?');
        $query->execute([(int) $sourceId]);
        $legacy = $query->fetch(\PDO::FETCH_ASSOC);
        $query->closeCursor();
        if (!is_array($legacy)
            || (int) $legacy['ID'] !== (int) $sourceId
            || (int) $legacy['IDPAG'] !== $idpag
        ) {
            throw SifException::conflict('Original course enrollment and IDPAG do not match');
        }
        $query = $sifDb->prepare(
            'SELECT 1 FROM payment_link_source_block
             WHERE SOURCE_TYPE = ? AND SOURCE_ID = ? AND IDPAG = ? LIMIT 1'
        );
        $query->execute([$sourceType, $sourceId, $idpag]);
        $blocked = $query->fetchColumn() !== false;
        $query->closeCursor();
        return [
            'ok' => true, 'read_only' => true,
            'anchor_enrollment_id' => (int) $sourceId,
            'idpag' => $idpag, 'link_blocked' => $blocked,
        ];
    }

    public function block(\PDO $sifDb, \PDO $legacyDb, array $input): array
    {
        $this->assertDevelopmentOnly($sifDb);
        $sourceType = $input['source_type'] ?? null;
        $sourceId = $input['source_id'] ?? null;
        $idpag = $input['idpag'] ?? null;
        $reason = $input['reason_code'] ?? null;
        $actor = $input['actor_id'] ?? null;

        if (!in_array($sourceType, ['CURS', 'USOC_ALUMNE'], true)
            || !is_string($sourceId)
            || preg_match('/^[1-9][0-9]{0,17}$/D', $sourceId) !== 1
            || (string) (int) $sourceId !== $sourceId
            || !is_int($idpag) || $idpag <= 0
            || !in_array($reason, [
                'WITHDRAWAL', 'COURSE_CHANGE', 'PAYER_TRANSFER', 'ADMIN_INVALIDATION',
            ], true)
            || !is_string($actor) || trim($actor) !== $actor
            || $actor === '' || strlen($actor) > 120
        ) {
            throw SifException::validation('Invalid payment-link source block request');
        }
        // Individual source revocation cannot represent an atomic GRUP
        // person-to-school transfer. Never leave the group half-reassigned.
        if ($reason === 'PAYER_TRANSFER') {
            throw SifException::conflict(
                'School payer transfer requires an atomic group-level obligation change'
            );
        }
        if ($sifDb->inTransaction()) {
            throw new \LogicException('Payment-link source blocker owns its transaction');
        }

        // A withdrawn course still has the ORIGINAL legacy enrollment row.
        // Never ask the active-enrollment-only query to resolve this debt.
        $identity = $legacyDb->prepare(
            'SELECT ID, IDPAG, DATA_BAIXA FROM inscripcions WHERE ID = ?'
        );
        $identity->execute([(int) $sourceId]);
        $legacy = $identity->fetch(\PDO::FETCH_ASSOC);
        $identity->closeCursor();
        if (!is_array($legacy)
            || (int) ($legacy['ID'] ?? 0) !== (int) $sourceId
            || (int) ($legacy['IDPAG'] ?? 0) !== $idpag
        ) {
            throw SifException::conflict(
                'Original course enrollment and IDPAG do not match the recorded payment link'
            );
        }

        // An ordinary withdrawal can invalidate the link only after the
        // original enrollment is actually marked withdrawn in the source.
        // We never infer a withdrawal or outstanding debt from browser input.
        if ($reason === 'WITHDRAWAL'
            && trim((string) ($legacy['DATA_BAIXA'] ?? '')) === ''
        ) {
            throw SifException::conflict(
                'Original enrollment has no recorded withdrawal; no automatic debt/link mutation'
            );
        }

        // Same named mutex as createForPayCheckout; callbacks also lock intent
        // rows, and both economic checkout paths use enrollment flow locks.
        $lockName = 'sif:uc014:course:' . $sourceId;
        $lock = $sifDb->prepare('SELECT GET_LOCK(?, 8)');
        $lock->execute([$lockName]);
        if ((int) $lock->fetchColumn() !== 1) {
            throw SifException::conflict('Course payment link is being modified');
        }

        try {
            $sifDb->beginTransaction();
            try {
                (new EnrollmentPaymentFlowLockRepository())->lockInscription(
                    $sifDb, (int) $sourceId
                );
                // Re-read the legacy identity after obtaining the shared SIF
                // lock; external academic writers may have changed it while
                // this request was acquiring the lock. This is not a
                // cross-database atomic snapshot: integrated lifecycle events
                // still need their own transactional authorization.
                $identity->execute([(int) $sourceId]);
                $latest = $identity->fetch(\PDO::FETCH_ASSOC);
                $identity->closeCursor();
                if (!is_array($latest)
                    || (int) ($latest['ID'] ?? 0) !== (int) $sourceId
                    || (int) ($latest['IDPAG'] ?? 0) !== $idpag
                    || ($reason === 'WITHDRAWAL'
                        && trim((string) ($latest['DATA_BAIXA'] ?? '')) === '')
                ) {
                    throw SifException::conflict(
                        'Original enrollment identity or withdrawal changed while blocking link'
                    );
                }
                $stmt = $sifDb->prepare(
                    'SELECT SOURCE_TYPE, SOURCE_ID, IDPAG, REASON_CODE, ACTOR_ID
                     FROM payment_link_source_block
                     WHERE SOURCE_TYPE = ? AND SOURCE_ID = ? AND IDPAG = ?
                     FOR UPDATE'
                );
                $stmt->execute([$sourceType, $sourceId, $idpag]);
                $existing = $stmt->fetch(\PDO::FETCH_ASSOC);
                if (is_array($existing)) {
                    if ((string) $existing['REASON_CODE'] !== $reason
                        || (string) $existing['ACTOR_ID'] !== $actor
                    ) {
                        throw SifException::conflict('Original link already blocked by another operation');
                    }
                    $sifDb->commit();
                    return ['ok' => true, 'blocked' => true, 'idempotency_reused' => true];
                }

                // Lock all matching intents before deciding which pending ones
                // may be marked CANCELLED. Confirmed charges are NEVER reversed.
                $stmt = $sifDb->prepare(
                    "SELECT UUID_INTENT, DS_ORDER, STATUS, SOURCE_TYPE
                     FROM redsys_payment_intent
                     WHERE SOURCE_TYPE IN ('CURS','USOC_ALUMNE')
                       AND SOURCE_ID = ? AND IDPAG = ?
                     ORDER BY UUID_INTENT FOR UPDATE"
                );
                $stmt->execute([$sourceId, $idpag]);
                $intents = $stmt->fetchAll(\PDO::FETCH_ASSOC);

                foreach ($intents as $intent) {
                    $status = strtoupper(trim((string) $intent['STATUS']));
                    if ($status === 'CANCELLED') {
                        // An older cancellation should already have its audit;
                        // do not silently repair a partial or corrupt ledger.
                        $prior = $sifDb->prepare(
                            'SELECT UUID_INTENT FROM redsys_payment_intent_revocation
                             WHERE UUID_INTENT = ? FOR UPDATE'
                        );
                        $prior->execute([$intent['UUID_INTENT']]);
                        if ($prior->fetchColumn() === false) {
                            throw SifException::conflict('Cancelled intent lacks audit record');
                        }
                        continue;
                    }
                    if ($status !== 'PENDING') {
                        // REVIEW/settled intents are historical; the global
                        // block prevents any NEW checkout for this source.
                        continue;
                    }

                    $notification = $sifDb->prepare(
                        'SELECT ID FROM redsys_notifications
                         WHERE DS_ORDER = ? LIMIT 1 FOR UPDATE'
                    );
                    $notification->execute([$intent['DS_ORDER']]);
                    $payment = $sifDb->prepare(
                        'SELECT UUID_PAYMENT FROM payment_transaction
                         WHERE DS_ORDER = ? LIMIT 1 FOR UPDATE'
                    );
                    $payment->execute([$intent['DS_ORDER']]);
                    if ($notification->fetchColumn() !== false
                        || $payment->fetchColumn() !== false
                    ) {
                        throw SifException::conflict(
                            'Pending intent already has a bank outcome; reconcile before source invalidation'
                        );
                    }

                    $update = $sifDb->prepare(
                        "UPDATE redsys_payment_intent SET STATUS = 'CANCELLED'
                         WHERE UUID_INTENT = ? AND STATUS = 'PENDING'"
                    );
                    $update->execute([$intent['UUID_INTENT']]);
                    if ($update->rowCount() !== 1) {
                        throw SifException::conflict('Intent changed while invalidating link');
                    }
                    $audit = $sifDb->prepare(
                        'INSERT INTO redsys_payment_intent_revocation
                            (UUID_INTENT, DS_ORDER, IDPAG, SOURCE_TYPE, SOURCE_ID, REASON_CODE, ACTOR_ID)
                         VALUES (?, ?, ?, ?, ?, ?, ?)'
                    );
                    $audit->execute([
                        $intent['UUID_INTENT'], $intent['DS_ORDER'], $idpag,
                        (string) $intent['SOURCE_TYPE'], $sourceId, $reason, $actor,
                    ]);
                }

                $save = $sifDb->prepare(
                    'INSERT INTO payment_link_source_block
                        (SOURCE_TYPE, SOURCE_ID, IDPAG, REASON_CODE, ACTOR_ID)
                     VALUES (?, ?, ?, ?, ?)'
                );
                $save->execute([$sourceType, $sourceId, $idpag, $reason, $actor]);
                $sifDb->commit();
                return [
                    'ok' => true, 'blocked' => true, 'idempotency_reused' => false,
                    'intents_inspected' => count($intents),
                ];
            } catch (\Throwable $e) {
                if ($sifDb->inTransaction()) {
                    $sifDb->rollBack();
                }
                throw $e;
            }
        } finally {
            $release = $sifDb->prepare('SELECT RELEASE_LOCK(?)');
            $release->execute([$lockName]);
        }
    }

    private function assertDevelopmentOnly(\PDO $db): void
    {
        // Operational isolation remains mandatory; menu access is decided by
        // INTRA's apartats and a signed HMAC authorization assertion instead
        // of a second SIF feature flag.
        if (!in_array(strtolower((string) getenv('SIF_ENV')), ['dev', 'development', 'test', 'preproduction'], true)
        ) {
            throw SifException::conflict('Source-level link revocation is disabled');
        }
        $database = (string) $db->query('SELECT DATABASE()')->fetchColumn();
        if ($database !== (getenv('SIF_ENV') === 'preproduction' ? 'sif_pre' : 'sif_dev')
            && preg_match('/^sif_test(?:_[a-z0-9]+)*$/D', $database) !== 1
        ) {
            throw SifException::conflict('Link revocation requires isolated SIF DEV/TEST');
        }
    }
}
