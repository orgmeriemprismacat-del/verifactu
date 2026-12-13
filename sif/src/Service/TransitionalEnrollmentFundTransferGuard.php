<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Repository\EnrollmentFundMovementRepository;

/**
 * Candidate internal adapter for #1986. No route, no fiscal operation.
 * Caller owns the SIF transaction, CURS/WEB locks, independent commercial
 * evidence and fiscal decision. FAC044 is the sole pending-reservation owner.
 * Pass the exact verified plan to the existing writer and recheck persisted links.
 */
final class TransitionalEnrollmentFundTransferGuard
{
    public function __construct(
        private EnrollmentFundTransferService $writer,
        private TransitionalEnrollmentFundSnapshot $snapshot
    ) {}

    public function transferInTransaction(PDO $db, array $input, array $parts, callable $commercialEvidence): array
    {
        if (!$db->inTransaction() || $db->getAttribute(PDO::ATTR_ERRMODE) !== PDO::ERRMODE_EXCEPTION
            || !class_exists(PendingRefundCases::class)) {
            throw new \LogicException('Transitional transfer dependencies unavailable');
        }
        // Current payload builder does not carry invoice scopes. Do not silently
        // discard them; scoped fiscal transfers need the verified shared contract.
        if (array_key_exists('source_invoice', $input) || array_key_exists('destination_invoice', $input)) {
            throw new \DomainException('REVIEW: invoice scoped transfer not supported here');
        }
        $payload = (new EnrollmentFundTransferPayloadBuilder())->build($input);
        $expected = self::normalizeParts($parts);
        if (self::total($expected) !== self::cents($payload['amount'])) {
            throw new \DomainException('REVIEW: transfer differs from approved lot plan');
        }
        $origin = $payload['id_insc_origin'];
        $destination = $payload['id_insc_destination'];
        SensitiveDiscountPaymentFence::lockAndAssertIds($db, [$origin, $destination]);
        $repo = new EnrollmentFundMovementRepository(new UuidGenerator());
        $existing = $repo->findByIdempotencyKey($db, $payload['idempotency_key'], true);

        if ($existing !== null) {
            // Validate the persisted lot plan before any legacy replay can try to
            // reconstruct provenance. An already committed result is not a new debit.
            $this->assertPersistedPlan($db, (string)$existing['UUID_MOVEMENT'], $expected);
        } else {
            (new PendingRefundCases($db))->assertAvailableDebit($origin, $expected,
                function (PDO $lockedDb, int $id) use ($commercialEvidence,$destination,$expected): array {
                    $view = $this->snapshot->read($lockedDb, $id, $commercialEvidence, $destination);
                    self::assertSingleRootPlan($expected, $view['receipt_roots_by_lot'] ?? []);
                    return $view;
                }
            );
        }

        // If the existing writer cannot persist the exact approved plan, undo its
        // candidate write even if the outer caller catches our exception.
        // Savepoint is local to this operation, not a second transaction.
        $savepoint = 'fund1986_'.bin2hex(random_bytes(8));
        self::sql($db, 'SAVEPOINT '.$savepoint);
        try {
            $result = $this->writer->transferInTransaction($db, $input, $expected);
            $this->assertPersistedPlan($db, (string)$result['uuid_movement'], $expected);
            if (($result['idempotency_reused'] ?? null) === true) {
                // Replay is a read of an existing result, not a chance to backfill
                // other legacy provenance rows during this transition.
                self::sql($db, 'ROLLBACK TO SAVEPOINT '.$savepoint);
            }
            self::sql($db, 'RELEASE SAVEPOINT '.$savepoint);
            return $result;
        } catch (\Throwable $e) {
            if ($db->inTransaction()) {
                self::sql($db, 'ROLLBACK TO SAVEPOINT '.$savepoint);
                self::sql($db, 'RELEASE SAVEPOINT '.$savepoint);
            }
            throw $e;
        }
    }

    private function assertPersistedPlan(PDO $db, string $movement, array $expected): void
    {
        $q = $db->prepare("SELECT m.MOVEMENT_TYPE,m.SOURCE_UUID_FACTURA,m.DESTINATION_UUID_FACTURA
            FROM enrollment_fund_movement m WHERE m.UUID_MOVEMENT=?
            AND NOT EXISTS (SELECT 1 FROM enrollment_fund_movement r
                WHERE r.MOVEMENT_TYPE='REVERSAL' AND r.REVERSES_UUID_MOVEMENT=m.UUID_MOVEMENT)
            FOR UPDATE");
        if (!$q || !$q->execute([$movement])) throw new \RuntimeException('Transfer identity unavailable');
        $rows = $q->fetchAll(PDO::FETCH_ASSOC);
        if (count($rows)!==1 || $rows[0]['MOVEMENT_TYPE']!=='INTERNAL_TRANSFER'
            || $rows[0]['SOURCE_UUID_FACTURA']!==null || $rows[0]['DESTINATION_UUID_FACTURA']!==null) {
            throw new \DomainException('REVIEW: transfer reversed, scoped or missing');
        }
        $q = $db->prepare("SELECT UUID_SOURCE_MOVEMENT,IMPORT FROM enrollment_fund_movement_provenance
            WHERE UUID_MOVEMENT=? AND RELATION_TYPE='CONSUMES' ORDER BY ID FOR UPDATE");
        if (!$q || !$q->execute([$movement])) throw new \RuntimeException('Transfer provenance unavailable');
        $actual = [];
        foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $id = (string)$row['UUID_SOURCE_MOVEMENT'];
            if (isset($actual[$id])) throw new \DomainException('REVIEW: duplicate consumed lot');
            $actual[$id] = self::cents($row['IMPORT']);
        }
        self::assertSamePlan($expected, $actual);
    }

    /** Separate movements are required for different physical receipt roots. */
    public static function assertSingleRootPlan(array $parts, array $rootsByLot): void
    {
        $root = null;
        foreach (self::normalizeParts($parts) as $lot => $cents) {
            $candidate = $rootsByLot[$lot] ?? null;
            if (!is_string($candidate)
                || preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/D',$candidate)!==1
                || ($root !== null && $root !== $candidate)) {
                throw new \DomainException('REVIEW: split transfer by verified receipt root');
            }
            $root = $candidate;
        }
    }

    public static function assertSamePlan(array $expected, array $actual): void
    {
        if (self::normalizeParts($expected) !== self::normalizeParts($actual)) {
            throw new \DomainException('REVIEW: writer consumed a different lot plan');
        }
    }

    private static function normalizeParts(array $parts): array
    {
        if ($parts === []) throw new \DomainException('REVIEW: empty transfer plan');
        foreach ($parts as $id=>$amount) {
            if (!is_string($id) || preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/D',$id)!==1
                || !is_int($amount) || $amount<=0) {
                throw new \DomainException('REVIEW: invalid transfer lot');
            }
        }
        ksort($parts,SORT_STRING);
        self::total($parts);
        return $parts;
    }

    private static function total(array $parts): int
    {
        $sum=0;
        foreach ($parts as $amount) {
            if ($amount > PHP_INT_MAX-$sum) throw new \DomainException('REVIEW: transfer amount overflow');
            $sum += $amount;
        }
        return $sum;
    }

    private static function cents(mixed $value): int
    {
        if ((!is_string($value) && !is_int($value))
            || preg_match('/^([0-9]{1,10})(?:\.([0-9]{1,2}))?$/D',(string)$value,$m)!==1) {
            throw new \DomainException('REVIEW: invalid transfer amount');
        }
        return (int)$m[1]*100+(int)str_pad($m[2]??'',2,'0');
    }

    private static function sql(PDO $db,string $sql): void
    {
        if (!$db->inTransaction() || $db->exec($sql)===false) {
            throw new \RuntimeException('Transfer savepoint unavailable; rollback owning transaction');
        }
    }
}
