<?php
declare(strict_types=1);

namespace Prisma\Sif\Repository;

/**
 * Append-only ingress journal. The caller must first verify the Redsys MAC.
 * Publishing a signed receipt never creates a payment, invoice, queue job,
 * enrollment or payment allocation.
 */
final class RedsysSignedCallbackEvidenceRepository
{
    /** @return array{duplicate:bool,ds_order:string,payload_hash:string,review_required:bool} */
    public function archiveVerified(
        \PDO $db,
        array $payload,
        bool $reviewRequired = false
    ): array
    {
        $order = $payload['ds_order'] ?? null;
        $amount = $payload['amount'] ?? null;
        $response = $payload['response_code'] ?? null;
        $version = $payload['signature_version'] ?? null;
        $hash = $payload['payload_hash'] ?? null;
        $redsys = $payload['redsys'] ?? null;
        $parameters = is_array($redsys) ? ($redsys['merchant_parameters'] ?? null) : null;
        $signature = is_array($redsys) ? ($redsys['received_signature'] ?? null) : null;

        // Never allow callers to certify an arbitrary synthetic payment as
        // signed evidence. The production boundary calls decodeAndVerify first.
        if (!is_string($order) || preg_match('/^[0-9]{4}[A-Za-z0-9]{0,8}$/D', $order) !== 1
            || !is_string($amount) || preg_match('/^(?:0|[1-9][0-9]{0,9})\.[0-9]{2}$/D', $amount) !== 1
            || $amount === '0.00'
            || !is_string($response) || preg_match('/^[0-9]{1,4}$/D', $response) !== 1
            || !in_array($version, ['HMAC_SHA256_V1', 'HMAC_SHA512_V2'], true)
            || !is_string($hash) || preg_match('/^[a-f0-9]{64}$/D', $hash) !== 1
            || !is_string($parameters) || $parameters === '' || strlen($parameters) > 16384
            || !hash_equals($hash, hash('sha256', $parameters))
            || !is_string($signature) || $signature === '' || strlen($signature) > 256
        ) {
            throw new \RuntimeException('REDSYS_SIGNED_EVIDENCE_INVALID');
        }
        $snapshot = [
            'schema' => 'REDSYS_SIGNED_CALLBACK/1',
            'ds_order' => $order,
            'amount' => $amount,
            'response_code' => $response,
            'currency' => $payload['currency'] ?? null,
            'terminal' => $payload['terminal'] ?? null,
            'merchant_code' => $payload['merchant_code'] ?? null,
            'signature_version' => $version,
            'merchant_parameters' => $parameters,
            'received_signature' => $signature,
            'signed_parameters_sha256' => $hash,
        ];
        if ($snapshot['currency'] !== 'EUR'
            || !is_string($snapshot['terminal']) || $snapshot['terminal'] === ''
            || !is_string($snapshot['merchant_code']) || $snapshot['merchant_code'] === ''
        ) {
            throw new \RuntimeException('REDSYS_SIGNED_EVIDENCE_IDENTITY_INVALID');
        }

        $json = json_encode($snapshot, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        // Independent transaction: durable evidence survives any later
        // rollback/error in the canonical Redsys processing transaction.
        $ownsTransaction = !$db->inTransaction();
        if (!$ownsTransaction) {
            throw new \RuntimeException('REDSYS_EVIDENCE_REQUIRES_OWN_TRANSACTION');
        }
        $db->beginTransaction();
        try {
            $duplicate = false;
            try {
                $db->prepare(
                    "INSERT INTO redsys_signed_callback_evidence
                        (DS_ORDER, PAYLOAD_HASH, IMPORT, RESPONSE_CODE,
                         SIGNATURE_VERSION, SIGNED_PAYLOAD_JSON, STATUS)
                     VALUES (?, ?, ?, ?, ?, ?, ?)"
                )->execute([
                    $order, $hash, $amount, $response, $version, $json,
                    $reviewRequired ? 'REVIEW_REQUIRED' : 'CAPTURED',
                ]);
            } catch (\PDOException $exception) {
                if ((int) ($exception->errorInfo[1] ?? 0) !== 1062) {
                    throw $exception;
                }
                // Current read after duplicate-key wait; do not trust an old
                // REPEATABLE READ snapshot or hide conflicting evidence.
                $stmt = $db->prepare(
                    'SELECT SIGNED_PAYLOAD_JSON FROM redsys_signed_callback_evidence
                     WHERE DS_ORDER = ? AND PAYLOAD_HASH = ? FOR UPDATE'
                );
                $stmt->execute([$order, $hash]);
                $existing = $stmt->fetchColumn();
                if (!is_string($existing)
                    || !$this->sameSnapshot($existing, $snapshot)
                ) {
                    throw new \RuntimeException('REDSYS_SIGNED_EVIDENCE_COLLISION');
                }
                $duplicate = true;
            }
            // Trust restrictions must be durable WITH the evidence, not in a
            // later incident transaction. A crash after COMMIT must never
            // expose a retired-key receipt to automatic settlement. Replays
            // may escalate existing custody, but never downgrade review.
            if ($reviewRequired && $duplicate) {
                $this->markReview($db, $order, $hash);
            }
            $db->commit();
            return [
                'duplicate' => $duplicate,
                'ds_order' => $order,
                'payload_hash' => $hash,
                'review_required' => $this->isReviewRequired($db, $order, $hash),
            ];
        } catch (\Throwable $exception) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $exception;
        }
    }

    /**
     * Safe to repeat after an interruption. No deletion, replacement of signed
     * payload bytes or status transition back from REVIEW_REQUIRED.
     */
    public function markReview(\PDO $db, string $order, string $hash): void
    {
        if (preg_match('/^[0-9]{4}[A-Za-z0-9]{0,8}$/D', $order) !== 1
            || preg_match('/^[a-f0-9]{64}$/D', $hash) !== 1) {
            throw new \RuntimeException('REDSYS_EVIDENCE_REVIEW_IDENTITY_INVALID');
        }
        $stmt = $db->prepare(
            "UPDATE redsys_signed_callback_evidence
             SET STATUS = 'REVIEW_REQUIRED'
             WHERE DS_ORDER = ? AND PAYLOAD_HASH = ?"
        );
        $stmt->execute([$order, $hash]);
        if ($stmt->rowCount() === 0) {
            $found = $db->prepare(
                'SELECT STATUS FROM redsys_signed_callback_evidence
                 WHERE DS_ORDER = ? AND PAYLOAD_HASH = ? LIMIT 1'
            );
            $found->execute([$order, $hash]);
            if ($found->fetchColumn() !== 'REVIEW_REQUIRED') {
                throw new \RuntimeException('REDSYS_EVIDENCE_REVIEW_NOT_FOUND');
            }
        }
    }
    /**
     * Called under the SAME DS_ORDER advisory lock as signed callback ingress,
     * immediately before fiscal payment/invoice processing. Already-queued
     * pre-migration callbacks with no journal row remain compatible.
     */
    public function assertWorkerMaySettle(\PDO $db, string $order): void
    {
        if (preg_match('/^[A-Za-z0-9]{4,40}$/D', $order) !== 1) {
            throw new \RuntimeException('REDSYS_SIGNED_EVIDENCE_ORDER_INVALID');
        }
        // A payment link may be revoked AFTER an otherwise valid Redsys
        // callback was queued but BEFORE the worker settled it. The signed
        // bank receipt stays in custody; the payment needs human review.
        $intent = $db->prepare(
            'SELECT i.STATUS, r.UUID_INTENT AS REVOKED_INTENT
             FROM redsys_payment_intent i
             LEFT JOIN redsys_payment_intent_revocation r
               ON r.UUID_INTENT = i.UUID_INTENT
             WHERE i.DS_ORDER = ? AND BINARY i.DS_ORDER = BINARY ?
             LIMIT 1'
        );
        $intent->execute([$order, $order]);
        $intentState = $intent->fetch(\PDO::FETCH_ASSOC);
        if (is_array($intentState)
            && (in_array(strtoupper((string) $intentState['STATUS']),
                    ['CANCELLED', 'REVIEW'], true)
                || $intentState['REVOKED_INTENT'] !== null)
        ) {
            throw \Prisma\Sif\Exception\SifException::conflict(
                'Revoked or review Redsys intent cannot be auto-settled'
            );
        }
        $stmt = $db->prepare(
            'SELECT PAYLOAD_HASH, IMPORT, RESPONSE_CODE, STATUS
             FROM redsys_signed_callback_evidence
             WHERE DS_ORDER = ? AND BINARY DS_ORDER = BINARY ?
             LIMIT 3'
        );
        $stmt->execute([$order, $order]);
        $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);
        if ($rows === []) {
            // Pre-deployment queue entries may have a validated notification
            // but no newly created evidence journal record.
            return;
        }
        if (count($rows) !== 1 || (string) $rows[0]['STATUS'] !== 'CAPTURED'
            || !ctype_digit((string) $rows[0]['RESPONSE_CODE'])
            || (int) $rows[0]['RESPONSE_CODE'] > 99
        ) {
            throw \Prisma\Sif\Exception\SifException::conflict(
                'Redsys signed evidence requires review before settlement'
            );
        }
        $notification = $db->prepare(
            'SELECT IMPORT, RESPONSE_CODE, SIGNATURE_VALID, STATUS, PAYLOAD_HASH
             FROM redsys_notifications WHERE DS_ORDER = ?
               AND BINARY DS_ORDER = BINARY ? LIMIT 1'
        );
        $notification->execute([$order, $order]);
        $actual = $notification->fetch(\PDO::FETCH_ASSOC);
        if (!is_array($actual)
            || (int) $actual['SIGNATURE_VALID'] !== 1
            || (string) $actual['STATUS'] !== 'VALIDATED'
            || (string) $actual['IMPORT'] !== (string) $rows[0]['IMPORT']
            || (string) $actual['RESPONSE_CODE'] !== (string) $rows[0]['RESPONSE_CODE']
            || !is_string($actual['PAYLOAD_HASH'])
            || !hash_equals((string) $rows[0]['PAYLOAD_HASH'], $actual['PAYLOAD_HASH'])
        ) {
            throw \Prisma\Sif\Exception\SifException::conflict(
                'Redsys validated notification differs from signed custody'
            );
        }
    }

    public function isReviewRequired(\PDO $db, string $order, string $hash): bool
    {
        $stmt = $db->prepare(
            'SELECT STATUS FROM redsys_signed_callback_evidence
             WHERE DS_ORDER = ? AND PAYLOAD_HASH = ? LIMIT 1'
        );
        $stmt->execute([$order, $hash]);
        $status = $stmt->fetchColumn();
        if (!is_string($status)) {
            throw new \RuntimeException('REDSYS_SIGNED_EVIDENCE_MISSING');
        }
        return $status === 'REVIEW_REQUIRED';
    }

    private function sameSnapshot(string $stored,array $expected): bool
    {
        $decoded=json_decode($stored,true);
        if (!is_array($decoded)) return false;
        // MySQL JSON reorders object keys. Every scalar, including the raw
        // signed envelope and its MAC, must still match byte for byte.
        ksort($decoded,SORT_STRING); ksort($expected,SORT_STRING);
        return $decoded === $expected;
    }

}
