<?php

declare(strict_types=1);
namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\CreditBalanceRepository;
use Prisma\Sif\Repository\SifAuditEventRepository;

/** DEC-USOC-JASOM §4: spend an existing monetary right without consuming its enrollment twice. */
final class RefundRegistrationCreditConsumer
{
    public function inspect(PDO $db, array $part, RefundRegistrationSourceResolver $sources, bool $spending = true, ?string $ignoreRefundPayment = null): array
    {
        if (!$db->inTransaction()) throw new \LogicException('Refund credit consumption requires a transaction');
        $credit = (new CreditBalanceRepository(new UuidGenerator()))->findByUuid($db, $part['uuid_credit'], true);
        if ($credit === null) throw SifException::conflict('Refund monetary credit does not exist');
        $holder = $credit['HOLDER_ID'] ?? null;
        if ($holder === null || $holder === '') $holder = $credit['HOLDER_NIF_CIF'] ?? null;
        $binding = null;
        if (($credit['HOLDER_TYPE'] ?? null) === 'BILLING_PARTY') {
            $source = match ($credit['SOURCE_TYPE'] ?? null) {
                'COURSE_CHANGE' => new RefundRegistrationCourseChangeBinding($db),
                'CANCELLATION' => new RefundRegistrationCancellationBinding($db),
                default => throw SifException::conflict('Legacy credit has no supported authoritative producer binding'),
            };
            $binding = $source->resolveCredit($credit, $part);
            $ownerMatches = $binding['owner_type'] === $part['owner_type'] && $binding['owner_ref'] === $part['owner_ref']
                && $binding['source_invoice'] === $part['uuid_factura'] && $binding['source_enrollment_id'] === $part['source_enrollment_id'];
        } else {
            $ownerMatches = $credit['HOLDER_TYPE'] === $part['owner_type'] && $holder !== null && (string) $holder === $part['owner_ref'];
        }
        if ($credit['UUID_FACTURA_ORIGEN'] !== $part['uuid_factura'] || !$ownerMatches
            || ($spending && $credit['ESTAT'] !== 'ACTIVE')) {
            throw SifException::conflict('Refund monetary credit owner, origin or state does not match the attestation');
        }
        $available = RefundRegistrationSourceResolver::cents($credit['IMPORT_DISPONIBLE']);
        $original = RefundRegistrationSourceResolver::cents($credit['IMPORT_ORIGINAL']);
        if ($available > $original || ($spending && $available < RefundRegistrationSourceResolver::cents($part['amount']))) {
            throw SifException::conflict('Refund exceeds the available monetary credit');
        }
        $backing = RefundRegistrationSql::rows($db, "SELECT * FROM enrollment_fund_movement
            WHERE UUID_CREDIT=? AND MOVEMENT_TYPE='CREDIT_CREATE' ORDER BY ID FOR UPDATE", [$part['uuid_credit']]);
        $sum = 0;
        foreach ($backing as $row) {
            if ($row['UUID_FACTURA'] !== $part['uuid_factura'] || (int) $row['ID_INSC_ORIGEN'] !== $part['source_enrollment_id']
                || $row['CURRENCY'] !== 'EUR') throw SifException::conflict('Refund credit is not backed by the attested original money');
            $sum += RefundRegistrationSourceResolver::cents($row['IMPORT']);
        }
        if ($sum !== $original || $sum < 1) throw SifException::conflict('Promotional or unproven credit cannot fund a cash refund');
        $proof = (new RefundRegistrationMonetaryLineage($db, $part, $ignoreRefundPayment))->verifyCredit($credit, $spending);
        return ['credit' => $credit, 'backing' => $backing, 'provenance' => $proof,
            'course_change_binding' => ($credit['SOURCE_TYPE'] ?? null) === 'COURSE_CHANGE' ? $binding : null,
            'cancellation_binding' => ($credit['SOURCE_TYPE'] ?? null) === 'CANCELLATION' ? $binding : null];
    }

    public function consume(PDO $db, string $caseId, string $uuidPayment, array $part, array $context): array
    {
        $sources = new RefundRegistrationSourceResolver();
        $old = $this->record($db, $caseId, $part['uuid_credit']);
        if ($old !== null) return $this->verifyRecorded($db, $caseId, $uuidPayment, $part, $sources);
        $snapshot = $this->inspect($db, $part, $sources, true, $uuidPayment);
        $credit = $snapshot['credit'];
        $remaining = RefundRegistrationSourceResolver::cents($credit['IMPORT_DISPONIBLE'])
            - RefundRegistrationSourceResolver::cents($part['amount']);
        $available = RefundRegistrationSourceResolver::amount($remaining);
        $status = $remaining === 0 ? 'USED' : 'ACTIVE';
        $statement = RefundRegistrationSql::execute($db, 'UPDATE credit_balance SET IMPORT_DISPONIBLE=?, ESTAT=?
            WHERE UUID_CREDIT=? AND IMPORT_DISPONIBLE=? AND ESTAT=\'ACTIVE\'',
            [$available, $status, $part['uuid_credit'], $credit['IMPORT_DISPONIBLE']]);
        if ($statement->rowCount() !== 1) throw SifException::conflict('Refund monetary credit changed before consumption');
        $stored = RefundRegistrationSql::one($db, 'SELECT IMPORT_DISPONIBLE, ESTAT FROM credit_balance WHERE UUID_CREDIT=? FOR UPDATE', [$part['uuid_credit']]);
        if ($stored === null || $stored['IMPORT_DISPONIBLE'] !== $available || $stored['ESTAT'] !== $status) {
            throw SifException::unavailable('Refund monetary credit consumption could not be verified');
        }
        $record = ['case_id' => $caseId, 'uuid_payment' => $uuidPayment, 'uuid_credit' => $part['uuid_credit'],
            'uuid_factura' => $part['uuid_factura'], 'source_enrollment_id' => $part['source_enrollment_id'],
            'amount' => $part['amount'], 'before_available' => $credit['IMPORT_DISPONIBLE'], 'after_available' => $available,
            'owner_type' => $part['owner_type'], 'owner_ref' => $part['owner_ref']];
        (new SifAuditEventRepository())->append($db, array_replace($context, [
            'action' => 'REFUND_MONETARY_CREDIT_CONSUMED', 'result' => 'SUCCEEDED',
            'resource_type' => 'REFUND_CREDIT_CONSUMPTION', 'resource_id' => $this->key($caseId, $part['uuid_credit']),
            'correlation_id' => $caseId, 'before_snapshot' => ['available' => $credit['IMPORT_DISPONIBLE']],
            'after_snapshot' => ['available' => $available],
            'changeset' => ['schema_version' => 1, 'consumption' => $record, 'sha256' => (new RefundRegistrationJournal())->hash($record)],
        ]));
        return $record;
    }

    public function verifyRecorded(PDO $db, string $caseId, string $uuidPayment, array $part, RefundRegistrationSourceResolver $sources): array
    {
        $record = $this->record($db, $caseId, $part['uuid_credit']);
        if ($record === null || $record['case_id'] !== $caseId || $record['uuid_payment'] !== $uuidPayment
            || $record['uuid_credit'] !== $part['uuid_credit'] || $record['uuid_factura'] !== $part['uuid_factura']
            || $record['source_enrollment_id'] !== $part['source_enrollment_id'] || $record['amount'] !== $part['amount']
            || $record['owner_type'] !== $part['owner_type'] || $record['owner_ref'] !== $part['owner_ref']
            || RefundRegistrationSourceResolver::cents($record['before_available'])
                - RefundRegistrationSourceResolver::cents($record['after_available']) !== RefundRegistrationSourceResolver::cents($part['amount'])) {
            throw SifException::conflict('Refund monetary credit consumption proof is missing or inconsistent');
        }
        // Later legitimate spends can change availability; the immutable consumption proves this refund.
        $snapshot = $this->inspect($db, $part, $sources, false);
        return $record + ['current_credit_state' => $snapshot['credit']['ESTAT'],
            'current_credit_state_review_required' => !in_array($snapshot['credit']['ESTAT'], ['ACTIVE', 'USED'], true),
            'source_binding_hashes' => $snapshot['provenance']['binding_hashes']];
    }

    private function record(PDO $db, string $caseId, string $uuidCredit): ?array
    {
        $rows = RefundRegistrationSql::rows($db, "SELECT CHANGESET_JSON FROM sif_audit_event
            WHERE RESOURCE_TYPE='REFUND_CREDIT_CONSUMPTION' AND RESOURCE_ID=? ORDER BY ID FOR UPDATE", [$this->key($caseId, $uuidCredit)]);
        if ($rows === []) return null;
        if (count($rows) !== 1) throw SifException::conflict('Refund monetary credit consumption is ambiguous');
        try { $stored = json_decode($rows[0]['CHANGESET_JSON'], true, 32, JSON_THROW_ON_ERROR); }
        catch (\Throwable) { throw SifException::conflict('Refund monetary credit proof is malformed'); }
        $record = $stored['consumption'] ?? null;
        if (($stored['schema_version'] ?? null) !== 1 || !is_array($record) || !is_string($stored['sha256'] ?? null)
            || !hash_equals($stored['sha256'], (new RefundRegistrationJournal())->hash($record))) {
            throw SifException::conflict('Refund monetary credit proof failed its integrity check');
        }
        return $record;
    }

    private function key(string $caseId, string $uuidCredit): string
    {
        return hash('sha256', 'UC028|CREDIT|' . $caseId . '|' . $uuidCredit);
    }
}
