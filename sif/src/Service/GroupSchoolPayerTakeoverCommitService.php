<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/**
 * Stage a real responsibility transfer for an UNMODIFIED fully invoiced GRUP.
 *
 * This is an internal-only transaction primitive. It does not authorize the
 * caller: an authenticated Intranet adapter must verify actor and school
 * decision BEFORE invoking it. No new checkout/CHARGE/F1 is created here.
 *
 * Existing Redsys/individual PAY permissions are revoked in the SAME SIF
 * transaction as the new payer-assumption ledger. Callback races without a
 * previously committed CHARGE are reconciled as REVIEW by the worker guard.
 */
final class GroupSchoolPayerTakeoverCommitService
{
    public function commit(
        \PDO $db,
        string $uuidOperation,
        int $idpag,
        array $trustedAuthorization,
        string $expectedSnapshotSha256
    ): array {
        $this->assertEnabled($db);
        if ($db->inTransaction()) {
            throw new \LogicException('School takeover owns the entire SIF transaction');
        }
        if (!preg_match('/^[0-9a-f]{8}-(?:[0-9a-f]{4}-){3}[0-9a-f]{12}$/D', $uuidOperation)
            || $idpag <= 0
            || preg_match('/^[0-9a-f]{64}$/D', $expectedSnapshotSha256) !== 1
        ) {
            throw SifException::validation('Invalid school assumption scope and preview fingerprint');
        }
        if (($trustedAuthorization['tax_recipient_resolution'] ?? null) !== 'PRESERVE_ORIGINAL') {
            // Changing recipient of already-issued F1 is a separate fiscal
            // correction; never silently transform the existing invoice.
            throw SifException::conflict('School invoice recipient needs fiscal review before takeover');
        }

        $record = $trustedAuthorization['administrative_record'] ?? null;
        if (!is_array($record)) {
            throw SifException::validation('School takeover requires a recorded administrative decision');
        }
        $rebuilt = (new GroupSchoolAdministrativeDecision())->fromRequest(
            $record, (string) ($trustedAuthorization['authorized_actor'] ?? '')
        );
        foreach ($rebuilt as $key => $value) {
            if (($trustedAuthorization[$key] ?? null) !== $value) {
                throw SifException::conflict('Administrative evidence does not match school authority');
            }
        }

        $db->beginTransaction();
        try {
            // Durable replay: committed result describes ORIGINAL snapshot,
            // not a recalculation of old payment lots after settlement.
            $existing = $this->stored($db, $uuidOperation, $idpag);
            if ($existing !== null) {
                if ((string) $existing['UUID_OPERATION'] !== $uuidOperation
                    || (int) $existing['IDPAG'] !== $idpag) {
                    throw SifException::conflict('School payer replay belongs to a different group identity');
                }
                $this->assertSameReplay($existing, $trustedAuthorization, $expectedSnapshotSha256);
                $db->commit();
                return $this->result($existing, true);
            }

            $locked = (new GroupSchoolTakeoverLockedSnapshotReader())->read(
                $db, $uuidOperation, $idpag, true
            );
            $proposal = (new GroupSchoolPayerTakeoverPolicy())->prepare(
                $locked, $trustedAuthorization
            );
            if ($proposal['status'] !== 'PENDING_ATOMIC_EXECUTION'
                || !hash_equals($expectedSnapshotSha256, $proposal['snapshot_sha256'])
            ) {
                throw SifException::conflict(
                    'School payer assumption preview is stale or still needs fiscal review'
                );
            }

            // Full scope locked by the reader. Existing blockers from any
            // source are not silently overwritten by a payer transfer.
            $ids = array_column($proposal['participants'], 'id_insc');
            $placeholders = implode(',', array_fill(0, count($ids), '?'));
            $oldBlocks = $db->prepare(
                "SELECT ID, SOURCE_TYPE, SOURCE_ID, REASON_CODE
                 FROM payment_link_source_block
                 WHERE IDPAG = ? AND SOURCE_TYPE IN ('CURS','USOC_ALUMNE')
                   AND SOURCE_ID IN (" . $placeholders . ")
                 FOR UPDATE"
            );
            $oldBlocks->execute(array_merge([$idpag], array_map('strval', $ids)));
            if ($oldBlocks->fetchColumn() !== false) {
                throw SifException::conflict('Group source already has a different revocation history');
            }

            // The read-only phase proved there are no bank callbacks or
            // charges for pending intents; recheck under the same locks.
            $intentQuery = $db->prepare(
                "SELECT UUID_INTENT, DS_ORDER, SOURCE_TYPE, SOURCE_ID, STATUS
                 FROM redsys_payment_intent
                 WHERE IDPAG = ? ORDER BY UUID_INTENT FOR UPDATE"
            );
            $intentQuery->execute([$idpag]);
            $intents = $intentQuery->fetchAll(\PDO::FETCH_ASSOC);
            $cancelled = 0;
            $seenIds = array_fill_keys($ids, true);
            foreach ($intents as $intent) {
                $type = (string) $intent['SOURCE_TYPE'];
                $source = (string) ($intent['SOURCE_ID'] ?? '');
                $status = (string) $intent['STATUS'];
                if ($type === 'GRUP') {
                    $prefix = 'IDPAG:' . $idpag . '|PAID_BEFORE:';
                    if (!str_starts_with($source, $prefix)) {
                        throw SifException::conflict('Foreign GRUP Redsys intent requires review');
                    }
                } elseif (!in_array($type, ['CURS', 'USOC_ALUMNE'], true)
                    || preg_match('/^[1-9][0-9]*$/D', $source) !== 1
                    || !isset($seenIds[(int) $source])) {
                    throw SifException::conflict('Unrelated Redsys intent cannot be revoked for school');
                }
                if ($status !== 'PENDING') {
                    continue;
                }
                $notified = $db->prepare(
                    'SELECT ID FROM redsys_notifications WHERE DS_ORDER = ? LIMIT 1 FOR UPDATE'
                );
                $notified->execute([$intent['DS_ORDER']]);
                $payment = $db->prepare(
                    'SELECT UUID_PAYMENT FROM payment_transaction WHERE DS_ORDER = ? LIMIT 1 FOR UPDATE'
                );
                $payment->execute([$intent['DS_ORDER']]);
                if ($notified->fetchColumn() !== false
                    || $payment->fetchColumn() !== false) {
                    throw SifException::conflict('Redsys outcome received during school takeover');
                }
                $update = $db->prepare(
                    "UPDATE redsys_payment_intent
                     SET STATUS = 'CANCELLED' WHERE UUID_INTENT = ? AND STATUS = 'PENDING'"
                );
                $update->execute([$intent['UUID_INTENT']]);
                if ($update->rowCount() !== 1) {
                    throw SifException::conflict('Concurrent Redsys intent cancellation');
                }
                $audit = $db->prepare(
                    'INSERT INTO redsys_payment_intent_revocation
                       (UUID_INTENT, DS_ORDER, IDPAG, SOURCE_TYPE, SOURCE_ID, REASON_CODE, ACTOR_ID)
                     VALUES (?, ?, ?, ?, ?, ?, ?)'
                );
                $audit->execute([
                    $intent['UUID_INTENT'], $intent['DS_ORDER'], $idpag,
                    $type, $source, 'PAYER_TRANSFER', $proposal['authorized_actor'],
                ]);
                ++$cancelled;
            }

            // Revoke also the generic SIF bearer links in this SAME COMMIT.
            // The locked reader included each token's original state in the
            // preview hash; a new link created concurrently requires the
            // commercial-operation lock and cannot bypass this decision.
            $activeLinks = $db->prepare(
                "SELECT UUID_PAYMENT_LINK FROM payment_link
                 WHERE UUID_OPERATION = ? AND STATUS = 'ACTIVE'
                 ORDER BY UUID_PAYMENT_LINK FOR UPDATE"
            );
            $activeLinks->execute([$uuidOperation]);
            $linkIds = $activeLinks->fetchAll(\PDO::FETCH_COLUMN);
            $revokeLink = $db->prepare(
                "UPDATE payment_link SET STATUS = 'REVOKED',
                    REVOKED_AT = CURRENT_TIMESTAMP(6), REVOKED_BY = ?,
                    REVOKE_REASON = 'PAYER_TRANSFER'
                 WHERE UUID_PAYMENT_LINK = ? AND STATUS = 'ACTIVE'"
            );
            foreach ($linkIds as $linkUuid) {
                $revokeLink->execute([$proposal['authorized_actor'], $linkUuid]);
                if ($revokeLink->rowCount() !== 1) {
                    throw SifException::conflict('Generic GRUP bearer link changed during school assumption');
                }
            }

            $sourceBlock = $db->prepare(
                "INSERT INTO payment_link_source_block
                    (SOURCE_TYPE, SOURCE_ID, IDPAG, REASON_CODE, ACTOR_ID)
                 VALUES (?, ?, ?, 'PAYER_TRANSFER', ?)"
            );
            foreach ($ids as $idInsc) {
                // Both existing individual checkout paths stay revoked,
                // even when the old link had not produced any bank intent.
                foreach (['CURS', 'USOC_ALUMNE'] as $type) {
                    $sourceBlock->execute([
                        $type, (string) $idInsc, $idpag, $proposal['authorized_actor'],
                    ]);
                }
            }

            $json = json_encode(
                $proposal['participants'],
                JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR
            );
            $save = $db->prepare(
                "INSERT INTO group_school_payer_assumption
                   (UUID_OPERATION, IDPAG, SCHOOL_PARTY_REF, AUTHORIZATION_REF,
                    AUTHORIZED_ACTOR, EVIDENCE_SHA256, DECISION_VERSION,
                    FISCAL_RECIPIENT_MODE, ORIGINAL_SNAPSHOT_SHA256,
                    ORIGINAL_FAMILY_SHA256, ASSUMED_OUTSTANDING,
                    HISTORIC_CONFIRMED_CHARGES, PARTICIPANTS_JSON,
                    ADMINISTRATIVE_DECISION_JSON, STATUS)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'COMMITTED')"
            );
            $save->execute([
                $proposal['uuid_operation'], $proposal['idpag'],
                $proposal['school_party_ref'], $proposal['authorization_ref'],
                $proposal['authorized_actor'], $proposal['evidence_sha256'],
                $proposal['decision_version'], $proposal['tax_recipient_resolution'],
                $proposal['snapshot_sha256'], $proposal['family_identity_hash'],
                $proposal['total_outstanding'],
                $proposal['historic_confirmed_charges'], $json,
                json_encode($record, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR),
            ]);
            $db->commit();
            return [
                'ok' => true, 'status' => 'COMMITTED', 'idempotency_reused' => false,
                'uuid_operation' => $uuidOperation,
                'idpag' => $idpag,
                'school_party_ref' => $proposal['school_party_ref'],
                'assumed_outstanding' => $proposal['total_outstanding'],
                'original_snapshot_sha256' => $proposal['snapshot_sha256'],
                'intents_cancelled' => $cancelled,
                'generic_links_revoked' => count($linkIds),
                'enrollment_links_blocked' => count($ids) * 2,
                'can_start_redsys' => false,
                'can_issue_new_school_invoice' => false,
            ];
        } catch (\Throwable $error) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $error;
        }
    }

    private function stored(\PDO $db, string $uuidOperation, int $idpag): ?array
    {
        $stmt = $db->prepare(
            'SELECT UUID_OPERATION, IDPAG, SCHOOL_PARTY_REF, AUTHORIZATION_REF,
                    AUTHORIZED_ACTOR, EVIDENCE_SHA256, DECISION_VERSION,
                    FISCAL_RECIPIENT_MODE, ORIGINAL_SNAPSHOT_SHA256,
                    ASSUMED_OUTSTANDING, STATUS
             FROM group_school_payer_assumption
             WHERE UUID_OPERATION = ? OR IDPAG = ? FOR UPDATE'
        );
        $stmt->execute([$uuidOperation, $idpag]);
        $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);
        if (count($rows) > 1) {
            throw SifException::conflict('Conflicting school payer assumption identities');
        }
        return $rows[0] ?? null;
    }

    private function assertSameReplay(
        array $row, array $decision, string $expectedSnapshotSha256
    ): void {
        if ((string) $row['STATUS'] !== 'COMMITTED'
            || ($decision['scope'] ?? null) !== 'ALL_UNPAID'
            || ($decision['tax_recipient_resolution'] ?? null) !== 'PRESERVE_ORIGINAL'
            || (string) $row['ORIGINAL_SNAPSHOT_SHA256'] !== $expectedSnapshotSha256
            || (string) $row['SCHOOL_PARTY_REF'] !== ($decision['school_party_ref'] ?? null)
            || (string) $row['AUTHORIZATION_REF'] !== ($decision['authorization_ref'] ?? null)
            || (string) $row['AUTHORIZED_ACTOR'] !== ($decision['authorized_actor'] ?? null)
            || (string) $row['EVIDENCE_SHA256'] !== ($decision['evidence_sha256'] ?? null)
            || (int) $row['DECISION_VERSION'] !== ($decision['decision_version'] ?? null)
            || (string) $row['FISCAL_RECIPIENT_MODE'] !== 'PRESERVE_ORIGINAL'
        ) {
            throw SifException::conflict('School transfer replay has changed immutable identity');
        }
    }

    private function result(array $row, bool $reused): array
    {
        return [
            'ok' => true, 'status' => 'COMMITTED', 'idempotency_reused' => $reused,
            'uuid_operation' => (string) $row['UUID_OPERATION'],
            'idpag' => (int) $row['IDPAG'],
            'school_party_ref' => (string) $row['SCHOOL_PARTY_REF'],
            'assumed_outstanding' => (string) $row['ASSUMED_OUTSTANDING'],
            'original_snapshot_sha256' => (string) $row['ORIGINAL_SNAPSHOT_SHA256'],
            'can_start_redsys' => false,
            'can_issue_new_school_invoice' => false,
        ];
    }

    private function assertEnabled(\PDO $db): void
    {
        if (getenv('SIF_GROUP_SCHOOL_TAKEOVER_COMMIT_ENABLED') !== '1'
            || !in_array(strtolower((string) getenv('SIF_ENV')), ['dev', 'development', 'test'], true)) {
            throw SifException::conflict('School payer responsibility transfer is not enabled');
        }
        // The original CURS/USOC links may still be served by the WEB
        // legacy checkout when its SIF cutover is disabled. Do not commit a
        // school assumption while that external entry can bypass our ledger.
        if (getenv('SIF_PAYMENT_LINK_REVOCATION_ENABLED') !== '1'
            || getenv('SIF_REDSYS_COURSE_CUTOVER_ENABLED') !== '1'
            || getenv('SIF_REDSYS_COURSE_LEGACY_DRAIN_CONFIRMED') !== '1') {
            throw SifException::conflict(
                'School assumption requires active source-link guards and completed WEB course cutover'
            );
        }
        (new SharedReceiptRuntimePolicy())->assertDevelopmentDatabase($db);
    }
}
