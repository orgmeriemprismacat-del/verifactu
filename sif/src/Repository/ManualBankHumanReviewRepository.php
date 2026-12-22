<?php

declare(strict_types=1);

namespace Prisma\Sif\Repository;

use PDO;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\ManualHumanBankReceiptReviewPolicy;
use Prisma\Sif\Repository\SifAuditEventRepository;

/**
 * Persist one immutable human bank-review statement per original reference.
 * It is not a payment/fiscal writer and never promotes this review to a
 * bank-signed attestation or SIF_CONFIRMED. Caller owns BEGIN/COMMIT.
 */
final class ManualBankHumanReviewRepository
{
    public function insertOrReuse(PDO $db, array $prepared): array
    {
        if (!$db->inTransaction()) {
            throw SifException::conflict('Human bank review must be recorded in an owned transaction');
        }
        $environment = strtolower(trim((string) (getenv('SIF_ENV') ?: '')));
        $schemas = ['development' => 'sif_dev', 'test' => 'sif_test', 'preproduction' => 'sif_pre'];
        if (getenv('SIF_UC023_HUMAN_BANK_REVIEW_ENABLED') !== '1'
            || !isset($schemas[$environment])) {
            throw SifException::unavailable('UC023 human bank review writer is disabled');
        }
        try {
            if ($db->getAttribute(PDO::ATTR_DRIVER_NAME) !== 'mysql'
                || ($stmt = $db->query('SELECT DATABASE()')) === false
                || $stmt->fetchColumn() !== $schemas[$environment]) {
                throw SifException::unavailable('UC023 review database target is not authorized');
            }
        } catch (SifException $e) {
            throw $e;
        } catch (\Throwable) {
            throw SifException::unavailable('UC023 could not verify review database');
        }

        $key = $prepared['review_key'] ?? null;
        $facts = $prepared['facts'] ?? null;
        $digest = $prepared['facts_sha256'] ?? null;
        if (!is_string($key) || strlen($key) > 100
            || !str_starts_with($key, 'HUMAN_BANK_REVIEW|')
            || !is_array($facts)
            || ($facts['version'] ?? null) !== 'UC023-HUMAN-BANK-REVIEW-v1'
            || ($facts['source'] ?? null) !== 'OPERATOR_BANK_VIEWED'
            || ($prepared['bank_provider_signed'] ?? null) !== false
            || ($prepared['creates_payment'] ?? null) !== false
            || ($prepared['creates_invoice'] ?? null) !== false
            || !is_string($digest) || preg_match('/^[a-f0-9]{64}$/D', $digest) !== 1) {
            throw SifException::validation('UC023 human bank review content is invalid');
        }
        // A durable claim derives from the bank/account/reference, never
        // from an arbitrary idempotency key provided by a caller.
        $expectedKey = 'HUMAN_BANK_REVIEW|' . hash('sha256',
            (string) ($facts['bank'] ?? '') . "\n"
            . (string) ($facts['bank_account_code'] ?? '') . "\n"
            . (string) ($facts['reference'] ?? '')
        );
        if (!hash_equals($expectedKey, $key)
            || !in_array($facts['bank'] ?? null, ['BBVA', 'CAIXA'], true)
            || !is_string($facts['reference'] ?? null)
            || trim($facts['reference']) === ''
            || !is_string($facts['command_id'] ?? null)
            || preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[1-5][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/Di', $facts['command_id']) !== 1) {
            throw SifException::conflict('UC023 bank-review receipt identity was forged');
        }
        $rawJson = json_encode($facts, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if (!hash_equals($digest, ManualHumanBankReceiptReviewPolicy::digestFacts($facts))) {
            throw SifException::conflict('UC023 immutable bank review hash does not match its facts');
        }

        $stmt = $db->prepare('SELECT UUID_REVIEW, REVIEW_KEY, COMMAND_ID, FACTS_SHA256
            FROM manual_bank_human_review
            WHERE REVIEW_KEY = ? OR COMMAND_ID = ? FOR UPDATE');
        if (!$stmt || !$stmt->execute([$key, $facts['command_id'] ?? null])) {
            throw SifException::unavailable('UC023 cannot read original human-review claim');
        }
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        if (!is_array($rows)) {
            throw SifException::unavailable('UC023 cannot read human-review rows');
        }
        if ($rows !== []) {
            if (count($rows) !== 1
                || ($rows[0]['REVIEW_KEY'] ?? null) !== $key
                || ($rows[0]['COMMAND_ID'] ?? null) !== ($facts['command_id'] ?? null)
                || !hash_equals((string) ($rows[0]['FACTS_SHA256'] ?? ''), $digest)) {
                throw SifException::conflict('UC023 bank review conflicts with existing movement or command');
            }
            return [
                'ok' => true, 'idempotency_reused' => true,
                'uuid_review' => $rows[0]['UUID_REVIEW'],
                'bank_receipt_verified_by_provider' => false,
                'creates_payment' => false,
                'creates_invoice' => false,
            ];
        }
        $reviewUuid = (new UuidGenerator())->generate();
        try {
            $insert = $db->prepare('INSERT INTO manual_bank_human_review (
                UUID_REVIEW, REVIEW_KEY, COMMAND_ID, BANK_NAME,
                BANK_ACCOUNT_CODE, BANK_REFERENCE, AMOUNT, MOVEMENT_DATE,
                UUID_OPERATION, ID_INSC, IDPAG, ACTOR_ID, ACTOR_ROLE,
                REVIEW_KIND, DOCUMENT_SHA256, FACTS_SHA256, FACTS_JSON, REVIEWED_AT
             ) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)');
            if (!$insert || !$insert->execute([
                $reviewUuid, $key, $facts['command_id'], $facts['bank'],
                $facts['bank_account_code'], $facts['reference'],
                $facts['amount'], $facts['movement_date'],
                $facts['uuid_operation'], $facts['inscription_id'],
                $facts['idpag'], $facts['actor_id'], $facts['actor_role'],
                $facts['source'], $facts['document_sha256'], $digest,
                $rawJson, $prepared['reviewed_at'],
            ])) {
                throw SifException::unavailable('UC023 could not persist human bank review');
            }
        } catch (\PDOException) {
            // A duplicate-key race is not proof that the same movement was
            // safely recorded. The owner must rollback and reconcile the
            // immutable receipt key; never blindly insert again.
            throw SifException::conflict('UC023 bank-review insert conflict; reconcile original reference');
        }
        (new SifAuditEventRepository())->append($db, [
            'request_id' => $facts['command_id'],
            'correlation_id' => $facts['command_id'],
            'action' => 'VERIFY_MANUAL_BANK_RECEIPT',
            'result' => 'SUCCEEDED',
            'resource_type' => 'MANUAL_BANK_REVIEW',
            'resource_id' => $reviewUuid,
            'source_environment' => strtoupper($environment),
            'source_channel' => 'INTRANET',
            'actor_type' => 'HUMAN',
            'actor_id' => $facts['actor_id'],
            'actor_role' => $facts['actor_role'],
            'reason_code' => 'UC023_OPERATOR_BANK_REVIEW',
            'after_hash' => $digest,
            'changeset' => [
                'review_key' => $key,
                'bank' => $facts['bank'],
                'command_id' => $facts['command_id'],
                'bank_provider_signed' => false,
            ],
        ]);
        return [
            'ok' => true, 'idempotency_reused' => false,
            'uuid_review' => $reviewUuid,
            'bank_receipt_verified_by_provider' => false,
            'creates_payment' => false,
            'creates_invoice' => false,
        ];
    }
}

