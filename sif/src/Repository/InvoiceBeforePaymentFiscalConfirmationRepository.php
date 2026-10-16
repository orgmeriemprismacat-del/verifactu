<?php

declare(strict_types=1);

namespace Prisma\Sif\Repository;

use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\PayloadIdempotencyValidator;

/** Atomic UC-069 evidence bound to the *actual* invoice, not a detached preview. */
final class InvoiceBeforePaymentFiscalConfirmationRepository
{
    /**
     * UC-069 commit postcondition. Verify that a supplied callback actually
     * persisted the immutable invoice-bound acceptance and matching audit.
     * A no-op callback must not authorize fiscal issuance.
     */
    public function assertRecorded(\PDO $db, array $invoice, string $expectedHash): void
    {
        $uuidInvoice = $invoice['uuid_factura'] ?? null;
        if (($invoice['ok'] ?? null) !== true
            || !is_string($uuidInvoice)
            || preg_match('/^[0-9a-f]{8}-(?:[0-9a-f]{4}-){3}[0-9a-f]{12}$/Di', $uuidInvoice) !== 1
            || preg_match('/^[a-f0-9]{64}$/D', $expectedHash) !== 1) {
            throw SifException::conflict('UC069 cannot verify untrusted invoice acceptance evidence');
        }

        $stmt = $db->prepare(
            'SELECT SNAPSHOT_HASH, BILLING_SNAPSHOT_JSON, VERSION_NO
               FROM billing_profile_history
              WHERE SUBJECT_TYPE = ? AND SUBJECT_ID = ?
              ORDER BY VERSION_NO DESC LIMIT 1 FOR UPDATE'
        );
        $stmt->execute(['FACTURA', $uuidInvoice]);
        $profile = $stmt->fetch(\PDO::FETCH_ASSOC);
        $canonical = new PayloadIdempotencyValidator();
        if (!is_array($profile)
            || (int) ($profile['VERSION_NO'] ?? 0) !== 1
            || !hash_equals((string) ($profile['SNAPSHOT_HASH'] ?? ''), $expectedHash)) {
            throw SifException::conflict('UC069 fiscal profile evidence missing or changed');
        }
        $snapshot = json_decode((string) ($profile['BILLING_SNAPSHOT_JSON'] ?? ''), true);
        if (!is_array($snapshot)
            || !hash_equals($expectedHash, $canonical->calculateHash($snapshot))) {
            throw SifException::conflict('UC069 fiscal profile snapshot mismatch');
        }

        $audit = $db->prepare(
            'SELECT COUNT(*) FROM sif_audit_event
             WHERE RESOURCE_TYPE = ? AND RESOURCE_ID = ?
               AND ACTION = ? AND RESULT = ? AND AFTER_HASH = ?'
        );
        $audit->execute([
            'FACTURA', $uuidInvoice, 'CONFIRM_FISCAL_SNAPSHOT', 'SUCCEEDED', $expectedHash,
        ]);
        if ((int) $audit->fetchColumn() !== 1) {
            throw SifException::conflict('UC069 fiscal confirmation audit missing or duplicated');
        }
    }

    public function record(\PDO $db, array $confirmation, array $invoice): void
    {
        $uuidInvoice = $invoice['uuid_factura'] ?? null;
        if (($invoice['ok'] ?? null) !== true
            || !is_string($uuidInvoice)
            || preg_match('/^[0-9a-f]{8}-(?:[0-9a-f]{4}-){3}[0-9a-f]{12}$/Di', $uuidInvoice) !== 1) {
            throw SifException::conflict('UC069 cannot confirm an uncommitted or unidentified invoice');
        }

        $digest = $confirmation['snapshot_hash'];
        $canonical = new PayloadIdempotencyValidator();
        if (!hash_equals($digest, $canonical->calculateHash($confirmation['snapshot']))) {
            throw SifException::conflict('UC069 server fiscal snapshot hash changed');
        }

        $query = $db->prepare(
            'SELECT SNAPSHOT_HASH, BILLING_SNAPSHOT_JSON, VERSION_NO
               FROM billing_profile_history
              WHERE SUBJECT_TYPE = ? AND SUBJECT_ID = ?
              ORDER BY VERSION_NO DESC LIMIT 1 FOR UPDATE'
        );
        $query->execute(['FACTURA', $uuidInvoice]);
        $existing = $query->fetch(\PDO::FETCH_ASSOC);
        $reused = ($invoice['idempotency_reused'] ?? null) === true;

        if (is_array($existing)) {
            $decoded = json_decode((string) $existing['BILLING_SNAPSHOT_JSON'], true);
            if (!$reused || (int) $existing['VERSION_NO'] !== 1
                || !is_array($decoded)
                || !hash_equals((string) $existing['SNAPSHOT_HASH'], $digest)
                || !hash_equals($digest, $canonical->calculateHash($decoded))) {
                throw SifException::conflict('UC069 existing invoice has a different fiscal acceptance');
            }
            // Both evidences must be present. An isolated profile row is not
            // enough to claim that an authorized actor confirmed this invoice.
            $audit = $db->prepare(
                'SELECT COUNT(*) FROM sif_audit_event
                 WHERE RESOURCE_TYPE = ? AND RESOURCE_ID = ?
                   AND ACTION = ? AND RESULT = ? AND AFTER_HASH = ?'
            );
            $audit->execute([
                'FACTURA', $uuidInvoice, 'CONFIRM_FISCAL_SNAPSHOT', 'SUCCEEDED', $digest,
            ]);
            if ((int) $audit->fetchColumn() !== 1) {
                throw SifException::conflict('UC069 fiscal acceptance audit is missing or duplicated');
            }
            return; // Exact retry: no new confirmation/version or audit.
        }

        if ($reused) {
            // A pre-existing invoice without confirmed evidence requires review,
            // never manufacture a retrospective acceptance on replay.
            throw SifException::conflict('UC069 previous invoice has no fiscal confirmation evidence');
        }

        $profileUuid = (new UuidGenerator())->generate();
        $json = json_encode(
            $confirmation['snapshot'],
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION | JSON_THROW_ON_ERROR
        );
        $db->prepare(
            'INSERT INTO billing_profile_history
                (UUID_PROFILE_VERSION, SUBJECT_TYPE, SUBJECT_ID, VERSION_NO,
                 BILLING_SNAPSHOT_JSON, SNAPSHOT_HASH, VALID_FROM,
                 CHANGE_REASON, ACTOR_ID, CORRELATION_ID)
             VALUES (?, ?, ?, ?, ?, ?, NOW(6), ?, ?, ?)'
        )->execute([
            $profileUuid, 'FACTURA', $uuidInvoice, 1, $json, $digest,
            'UC069_CONFIRMED_BEFORE_ISSUE', $confirmation['actor_id'],
            $confirmation['correlation_id'],
        ]);

        (new SifAuditEventRepository(new UuidGenerator()))->append($db, [
            'request_id' => $confirmation['request_id'],
            'correlation_id' => $confirmation['correlation_id'],
            'action' => 'CONFIRM_FISCAL_SNAPSHOT',
            'result' => 'SUCCEEDED',
            'resource_type' => 'FACTURA',
            'resource_id' => $uuidInvoice,
            'source_environment' => strtoupper(trim((string) (getenv('SIF_ENV') ?: 'LOCAL'))),
            'source_channel' => 'INTRANET',
            'actor_type' => 'HUMAN',
            'actor_id' => $confirmation['actor_id'],
            'actor_role' => $confirmation['actor_role'],
            'reason_code' => 'UC069_FISCAL_CONFIRMED',
            'after_hash' => $digest,
            'changeset' => [
                'uuid_profile_version' => $profileUuid,
                'version_no' => 1,
                'entity_id' => $confirmation['entity_id'],
                'inscription_ids' => $confirmation['inscription_ids'],
                'idempotency_key_sha256' => hash('sha256', $confirmation['idempotency_key']),
                'confirmation_kind' => 'AUTHORIZED_INTRANET_OPERATOR',
            ],
        ]);
    }
}
