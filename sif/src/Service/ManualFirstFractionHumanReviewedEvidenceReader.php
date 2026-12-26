<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Exception\SifException;

/**
 * UC023 alternate source for a BANK TRANSFER checked by a privileged human.
 *
 * This is an authenticated, durable OPERATOR observation, NOT a bank/provider
 * signature. The read path cannot create, upgrade or amend the observation.
 * No browser-supplied paid=true, actor or SHA is trusted.
 */
final class ManualFirstFractionHumanReviewedEvidenceReader
{
    public function __construct(private readonly string $expectedOperation)
    {
        if (!self::uuid($expectedOperation)) {
            throw SifException::validation('UC023 human-review source requires exact frozen operation');
        }
    }

    public function readLocked(PDO $db, int $inscriptionId, string $reference): array
    {
        if (!$db->inTransaction()
            || getenv('SIF_UC023_HUMAN_BANK_REVIEW_SETTLEMENT_ENABLED') !== '1'
            || getenv('SIF_UC023_HUMAN_BANK_REVIEW_ENABLED') !== '1'
            || (!in_array(getenv('SIF_ENV'), ['development', 'test', 'preproduction'], true)&&!(ManualLinkedRuntime::active('UC023',true)||ManualLinkedRuntime::active('LATER',true)))
            || $inscriptionId < 1 || !self::safeText($reference, 120)) {
            throw SifException::unavailable('UC023 verified human bank source is disabled or invalid');
        }
        $s = $db->prepare(
            'SELECT UUID_REVIEW, REVIEW_KEY, COMMAND_ID, BANK_NAME,
                    BANK_ACCOUNT_CODE, BANK_REFERENCE, AMOUNT, MOVEMENT_DATE,
                    UUID_OPERATION, ID_INSC, IDPAG, ACTOR_ID, ACTOR_ROLE,
                    REVIEW_KIND, DOCUMENT_SHA256, FACTS_SHA256, FACTS_JSON, REVIEWED_AT
             FROM manual_bank_human_review
             WHERE BANK_REFERENCE = ? LIMIT 2 FOR UPDATE'
        );
        if (!$s || !$s->execute([$reference])) {
            throw SifException::unavailable('UC023 human source cannot be read');
        }
        $rows = $s->fetchAll(PDO::FETCH_ASSOC);
        if (!is_array($rows) || count($rows) !== 1) {
            // A non-globally-unique bank reference is ambiguous. Do not
            // weaken the canonical BANK_REFERENCE receipt claim.
            throw SifException::conflict('UC023 bank reference is missing or ambiguous across bank accounts');
        }
        $row = $rows[0];
        try {
            $facts = json_decode((string) ($row['FACTS_JSON'] ?? ''), true, 64, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw SifException::conflict('UC023 reviewed bank facts are not valid JSON');
        }
        if (!is_array($facts)
            || !is_string($row['FACTS_SHA256'] ?? null)
            || preg_match('/^[a-f0-9]{64}$/D', $row['FACTS_SHA256']) !== 1
            || !hash_equals($row['FACTS_SHA256'], ManualHumanBankReceiptReviewPolicy::digestFacts($facts))
            || ($facts['version'] ?? null) !== 'UC023-HUMAN-BANK-REVIEW-v1'
            || ($facts['source'] ?? null) !== 'OPERATOR_BANK_VIEWED'
            || ($row['REVIEW_KIND'] ?? null) !== 'OPERATOR_BANK_VIEWED'
            || ($row['BANK_NAME'] ?? null) !== ($facts['bank'] ?? null)
            || !in_array($row['BANK_NAME'], ['BBVA', 'CAIXA'], true)
            || ($row['BANK_ACCOUNT_CODE'] ?? null) !== ($facts['bank_account_code'] ?? null)
            || ($row['BANK_REFERENCE'] ?? null) !== $reference
            || ($facts['reference'] ?? null) !== $reference
            || (string) ($row['AMOUNT'] ?? '') !== ($facts['amount'] ?? null)
            || (string) ($row['MOVEMENT_DATE'] ?? '') !== ($facts['movement_date'] ?? null)
            || ($row['UUID_OPERATION'] ?? null) !== $this->expectedOperation
            || ($facts['uuid_operation'] ?? null) !== $this->expectedOperation
            || (string) ($row['ID_INSC'] ?? '') !== (string) $inscriptionId
            || ($facts['inscription_id'] ?? null) !== $inscriptionId
            || (string) ($row['IDPAG'] ?? '') !== (string) ($facts['idpag'] ?? '')
            || ($row['COMMAND_ID'] ?? null) !== ($facts['command_id'] ?? null)
            || ($row['ACTOR_ID'] ?? null) !== ($facts['actor_id'] ?? null)
            || ($row['ACTOR_ROLE'] ?? null) !== ($facts['actor_role'] ?? null)
            || ($row['DOCUMENT_SHA256'] ?? null) !== ($facts['document_sha256'] ?? null)
            || !self::safeText($row['ACTOR_ID'] ?? null, 120)
            || !self::safeText($row['ACTOR_ROLE'] ?? null, 80)
            || !self::uuid($row['UUID_REVIEW'] ?? null)
            || !self::uuid($row['COMMAND_ID'] ?? null)
            || !self::date((string) ($row['MOVEMENT_DATE'] ?? ''))
            || ($row['REVIEW_KEY'] ?? null) !== 'HUMAN_BANK_REVIEW|' . hash('sha256',
                $row['BANK_NAME'] . "\n" . ($row['BANK_ACCOUNT_CODE'] ?? '') . "\n" . $reference
            )
        ) {
            throw SifException::conflict('UC023 persisted human bank evidence differs from authorized review');
        }

        // A claim in the review table is insufficient without the canonical
        // SIF audit performed when its authenticated human-review action ran.
        $audit = $db->prepare(
            "SELECT UUID_EVENT, AFTER_HASH, ACTOR_ID, ACTOR_ROLE, CHANGESET_JSON,
                    REQUEST_ID, SOURCE_ENVIRONMENT, SOURCE_CHANNEL, ACTOR_TYPE
             FROM sif_audit_event
             WHERE RESOURCE_TYPE='MANUAL_BANK_REVIEW'
               AND RESOURCE_ID=?
               AND ACTION='VERIFY_MANUAL_BANK_RECEIPT'
               AND REASON_CODE='UC023_OPERATOR_BANK_REVIEW'
               AND RESULT='SUCCEEDED'
             LIMIT 2 FOR UPDATE"
        );
        if (!$audit || !$audit->execute([$row['UUID_REVIEW']])) {
            throw SifException::unavailable('UC023 operator review audit cannot be read');
        }
        $auditRows = $audit->fetchAll(PDO::FETCH_ASSOC);
        if (!is_array($auditRows) || count($auditRows) !== 1
            || ($auditRows[0]['AFTER_HASH'] ?? null) !== $row['FACTS_SHA256']
            || ($auditRows[0]['ACTOR_ID'] ?? null) !== $row['ACTOR_ID']
            || ($auditRows[0]['ACTOR_ROLE'] ?? null) !== $row['ACTOR_ROLE']
            || ($auditRows[0]['REQUEST_ID'] ?? null) !== $row['COMMAND_ID']
            || ($auditRows[0]['SOURCE_ENVIRONMENT'] ?? null)
                !== strtoupper((string) getenv('SIF_ENV'))
            || ($auditRows[0]['SOURCE_CHANNEL'] ?? null) !== 'INTRANET'
            || ($auditRows[0]['ACTOR_TYPE'] ?? null) !== 'HUMAN') {
            throw SifException::conflict('UC023 bank review is not independently traceable to authenticated SIF audit');
        }
        try {
            $auditData = json_decode((string) ($auditRows[0]['CHANGESET_JSON'] ?? ''), true, 64, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw SifException::conflict('UC023 review audit changeset invalid');
        }
        if (!is_array($auditData)
            || ($auditData['review_key'] ?? null) !== $row['REVIEW_KEY']
            || ($auditData['bank'] ?? null) !== $row['BANK_NAME']
            || ($auditData['command_id'] ?? null) !== $row['COMMAND_ID']
            || ($auditData['bank_provider_signed'] ?? null) !== false) {
            throw SifException::conflict('UC023 review audit does not match the bank transfer');
        }

        return [
            'status' => 'CONFIRMED',
            'provenance' => 'HUMAN_BANK_REVIEW_CONFIRMED',
            'bank_provider_signed' => false,
            'uuid_operation' => $row['UUID_OPERATION'],
            'inscription_id' => $inscriptionId,
            'idpag' => (int) $row['IDPAG'],
            'reference' => $row['BANK_REFERENCE'],
            'method' => 'TRANSFERENCIA',
            'source_channel' => 'INTRANET',
            'amount' => (string) $row['AMOUNT'],
            'movement_date' => (string) $row['MOVEMENT_DATE'],
            'bank' => $row['BANK_NAME'],
            'evidence_id' => strtolower((string) $row['UUID_REVIEW']),
            'evidence_sha256' => $row['FACTS_SHA256'],
        ];
    }

    private static function uuid(mixed $v): bool
    {
        return is_string($v) && preg_match(
            '/^[0-9a-f]{8}-[0-9a-f]{4}-[1-5][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/Di', $v
        ) === 1;
    }

    private static function safeText(mixed $v, int $max): bool
    {
        return is_string($v) && $v !== '' && $v === trim($v)
            && strlen($v) <= $max && preg_match('/[\x00-\x1F\x7F]/', $v) !== 1;
    }

    private static function date(string $v): bool
    {
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $v, new \DateTimeZone('Europe/Madrid'));
        return $date instanceof \DateTimeImmutable && $date->format('Y-m-d') === $v;
    }
}

