<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/**
 * UC-116 non-destructive purge eligibility preflight. Does NOT calculate
 * a legal retention deadline, read files, delete bytes, or mutate metadata.
 * The expected due date MUST come from a separately approved policy version.
 */
final class DiscountEvidenceRetentionGate
{
    /** @var array<string,true> */
    private array $terminalStatuses = [];

    /** @param list<string> $terminalStatuses Explicit reviewed decision states. */
    public function __construct(private string $policyCode, array $terminalStatuses)
    {
        if (trim($policyCode) === '' || strlen($policyCode) > 60 || $terminalStatuses === []) {
            throw SifException::validation('UC-116 retention policy is not configured.');
        }
        foreach ($terminalStatuses as $status) {
            if (!is_string($status) || trim($status) === '' || strtoupper(trim($status)) === 'PENDING') {
                throw SifException::validation('UC-116 terminal status configuration is invalid.');
            }
            $this->terminalStatuses[trim($status)] = true;
        }
    }

    /**
     * @param array<string,mixed> $validation Authoritative DB row, not HTTP data.
     * @param array<string,mixed> $evidence Authoritative DB row, not HTTP data.
     * @return array{uuid_evidence:string,delete_after_utc:string}
     */
    public function assertEligible(
        array $validation,
        array $evidence,
        \DateTimeImmutable $approvedDueAt,
        \DateTimeImmutable $now,
        bool $retentionHold
    ): array {
        // -03: retention is mandatory; an optional hold does not prolong it.
        // Keep the argument for compatible callers, without authorizing storage
        // beyond the owner-approved deadline.
        if (!isset($this->terminalStatuses[(string) ($validation['STATUS'] ?? '')])
            || trim((string) ($validation['VALIDATED_BY'] ?? '')) === ''
            || (string) ($validation['UUID_VALIDATION'] ?? '') === ''
            || (string) ($evidence['UUID_VALIDATION'] ?? '') !== (string) $validation['UUID_VALIDATION']
            || (string) ($evidence['STORAGE_STATUS'] ?? '') !== 'READY'
            || (string) ($evidence['ACCESS_CLASSIFICATION'] ?? '') !== 'RESTRICTED'
            || (string) ($evidence['PURPOSE_CODE'] ?? '') !== 'DISCOUNT_VALIDATION'
            || (string) ($evidence['RETENTION_POLICY_CODE'] ?? '') !== $this->policyCode
            || empty($evidence['STORED_AT'])
            || ($evidence['DELETED_AT'] ?? null) !== null
            || ($evidence['DELETION_PROOF_HASH'] ?? null) !== null) {
            throw SifException::conflict('UC-116 evidence does not have a valid manually resolved retention state.');
        }
        $resolved = $this->utcTimestamp($validation['VALIDATED_AT'] ?? null);
        $storedDue = $this->utcTimestamp($evidence['DELETE_AFTER'] ?? null);
        $utc = new \DateTimeZone('UTC');
        $due = $approvedDueAt->setTimezone($utc);
        $today = $now->setTimezone($utc);
        $anniversary = self::dueAfterManualResolution($resolved);
        if ($due != $anniversary) {
            throw SifException::conflict('UC-116 three-month anniversary is inconsistent.');
        }
        if ($due <= $resolved || $storedDue != $due || $today < $due) {
            throw SifException::conflict('UC-116 retention deadline is unapproved, inconsistent or not reached.');
        }
        $uuid = (string) ($evidence['UUID_EVIDENCE'] ?? '');
        if ($uuid === '') {
            throw SifException::conflict('UC-116 evidence identifier is missing.');
        }
        return ['uuid_evidence' => $uuid, 'delete_after_utc' => $due->format('Y-m-d H:i:s')];
    }

    /** Owner-approved -03: same day, clamped to the last day of the third month. */
    public static function dueAfterManualResolution(\DateTimeImmutable $resolved): \DateTimeImmutable
    {
        $resolved = $resolved->setTimezone(new \DateTimeZone('UTC'));
        $target = $resolved->setDate((int)$resolved->format('Y'), (int)$resolved->format('m'), 1)
            ->add(new \DateInterval('P3M'));
        return $target->setDate((int)$target->format('Y'), (int)$target->format('m'),
            min((int)$resolved->format('d'), (int)$target->format('t')));
    }

    private function utcTimestamp(mixed $value): \DateTimeImmutable
    {
        if (!is_string($value) || preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/D', $value) !== 1) {
            throw SifException::conflict('UC-116 retention timestamp is missing or malformed.');
        }
        $valueAsDate = \DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $value, new \DateTimeZone('UTC'));
        if ($valueAsDate === false || $valueAsDate->format('Y-m-d H:i:s') !== $value) {
            throw SifException::conflict('UC-116 retention timestamp is not a valid UTC instant.');
        }
        return $valueAsDate;
    }
}
