<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Exception\SifException;

/** Server-only producer of the pre-REFUND baseline for #1986.
 * The orchestrator must own a separate WEB transaction and the all-channel
 * CURS fence for the entire operation, including the settlement/intent gap.
 * No runtime construction, WEB writer, or new projection ledger here.
 */
final class RefundRegistrationProjectionBaseline
{
    public function __construct(private PDO $web, private \Closure $allChannelFence) {}

    /** Exact #1986 baseline format; never accept an aggregate/shared IDPAG. */
    public static function normalize(array $rows, array $parts): array
    {
        $totals = [];
        foreach ($parts as $part) {
            $id = $part['source_enrollment_id'] ?? null;
            if (!self::id($id)) throw SifException::conflict('Invalid refund baseline enrollment');
            $n = RefundRegistrationSourceResolver::cents($part['amount'] ?? null);
            if ($n < 1 || ($part['uuid_credit'] ?? null) !== null) {
                throw SifException::conflict('Refund baseline requires direct monetary effects');
            }
            $totals[$id] = ($totals[$id] ?? 0) + $n;
        }
        if ($totals === [] || count($totals) > 50
            || array_diff_key($totals, $rows) !== [] || array_diff_key($rows, $totals) !== []) {
            throw SifException::conflict('Refund baseline scope differs from the attested plan');
        }
        ksort($totals, SORT_NUMERIC);
        $seen = []; $result = [];
        foreach ($totals as $id => $n) {
            $row = $rows[$id];
            if (!is_array($row) || count($row) !== 2 || !self::id($row['idpag'] ?? null)
                || !is_int($row['before_cents'] ?? null) || $row['before_cents'] < $n
                || $row['before_cents'] > 999999999999 || isset($seen[$row['idpag']])) {
                throw SifException::conflict('Invalid, insufficient or shared WEB refund baseline');
            }
            $seen[$row['idpag']] = true;
            $result[$id] = ['idpag' => $row['idpag'], 'before_cents' => $row['before_cents']];
        }
        return $result;
    }

    /** Called under UC028 reservation/flow locks, before registerPayment. */
    public function capture(PDO $sif, array $parts): array
    {
        if ($sif === $this->web || !$sif->inTransaction() || !$this->web->inTransaction()
            || $sif->getAttribute(PDO::ATTR_ERRMODE) !== PDO::ERRMODE_EXCEPTION
            || $this->web->getAttribute(PDO::ATTR_ERRMODE) !== PDO::ERRMODE_EXCEPTION) {
            throw new \LogicException('Separate locked SIF and WEB transactions required');
        }
        if (!class_exists(TransitionalEnrollmentPaymentProjection::class)
            || !class_exists(TransitionalEnrollmentCommercialEvidence::class)) {
            throw SifException::unavailable('Missing shared refund projection dependency');
        }
        $ids = array_values(array_unique(array_column($parts, 'source_enrollment_id')));
        sort($ids, SORT_NUMERIC);
        foreach ($ids as $id) if (!self::id($id)) throw SifException::conflict('Invalid refund baseline enrollment');
        $projector = new TransitionalEnrollmentPaymentProjection();
        $projector->assertNoPending($sif, $ids);
        $rows = [];
        foreach ($ids as $id) {
            $row = TransitionalEnrollmentCommercialEvidence::lockedIndividual($this->web, $id);
            $rows[$id] = ['idpag' => $row['idpag'], 'before_cents' => $row['payment_cents']];
        }
        $rows = self::normalize($rows, $parts);
        if (($this->allChannelFence)($sif, $this->web, $rows) !== true
            || !$sif->inTransaction() || !$this->web->inTransaction()) {
            throw SifException::conflict('All-channel pre-refund projection fence unavailable');
        }
        // Re-read after the fence: a provider must not mutate the proof.
        foreach ($rows as $id => $row) {
            $actual = TransitionalEnrollmentCommercialEvidence::lockedIndividual($this->web, $id);
            if ($actual['idpag'] !== $row['idpag'] || $actual['payment_cents'] !== $row['before_cents']) {
                throw SifException::conflict('WEB refund baseline changed during capture');
            }
        }
        $projector->assertBaselineLedger($sif, $rows);
        return $rows;
    }

    private static function id(mixed $id): bool
    {
        return is_int($id) && $id > 0 && $id <= 2147483647;
    }
}
