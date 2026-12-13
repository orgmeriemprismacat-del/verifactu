<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Repository\EnrollmentFundMovementRepository;

/**
 * #1986 trusted server-side snapshot for FAC044 lockedAvailability/reserve.
 * No ledger writes, inferred historical receipts, fiscal writes or commercial credit.
 * Initial scope: direct confirmed CHARGE lots, including several paid fractions.
 * Incoming transfers/compensation require a separate verified ancestry reader.
 */
final class TransitionalEnrollmentFundSnapshot
{
    /**
     * The owner/protection reader must use authoritative evidence in the owning
     * transaction, never browser fields or DNI/fiscal recipient alone. It returns
     * web_cents, protected_cents (null when unknown), and verified_lots (map of
     * exact movement UUID => true only with proven economic ownership/consent).
     * For a transfer, the reader receives the destination enrollment as fourth
     * argument and must return verified_destination_enrollment_id bound to it.
     * Each verified_lots entry then attests both source ownership and destination consent.
     * Caller must maintain the established CURS/WEB lock order and transaction.
     */
    public function read(PDO $db, int $enrollment, callable $commercialEvidence, ?int $destination = null): array
    {
        if (!$db->inTransaction() || $enrollment <= 0
            || ($destination !== null && ($destination <= 0 || $destination === $enrollment))
            || $db->getAttribute(PDO::ATTR_ERRMODE) !== PDO::ERRMODE_EXCEPTION) {
            throw new \LogicException('Locked enrollment snapshot required');
        }
        SensitiveDiscountPaymentFence::lockAndAssertIds($db, [$enrollment]);
        $repo = new EnrollmentFundMovementRepository(new UuidGenerator());
        $ledger = self::cents($repo->availableAmountForInscription($db, $enrollment, true));
        $rows = self::rows($db, "SELECT m.* FROM enrollment_fund_movement m
            WHERE (m.ID_INSC_ORIGEN=? OR m.ID_INSC_DESTI=?)
            AND m.MOVEMENT_TYPE<>'REVERSAL'
            AND NOT EXISTS (SELECT 1 FROM enrollment_fund_movement r
                WHERE r.MOVEMENT_TYPE='REVERSAL' AND r.REVERSES_UUID_MOVEMENT=m.UUID_MOVEMENT)
            ORDER BY m.ID FOR UPDATE", [$enrollment, $enrollment]);
        $credits = $debits = $links = $roots = [];
        foreach ($rows as $row) {
            $id = (string)$row['UUID_MOVEMENT'];
            $amount = self::cents($row['IMPORT']);
            $origin = (int)($row['ID_INSC_ORIGEN'] ?? 0);
            $dest = (int)($row['ID_INSC_DESTI'] ?? 0);
            if ($amount <= 0 || !self::uuid($id) || $row['CURRENCY'] !== 'EUR'
                || isset($credits[$id]) || isset($debits[$id])) {
                throw new \DomainException('REVIEW: invalid active fund movement');
            }
            if ($row['MOVEMENT_TYPE'] === 'EXTERNAL_ALLOCATION' && $dest === $enrollment && $origin === 0) {
                $payment = (string)$row['UUID_PAYMENT'];
                $invoice = (string)$row['UUID_FACTURA'];
                $line = (int)$row['ID_FACTURA_LINIA'];
                if (!self::uuid($payment) || !self::uuid($invoice) || $line <= 0) {
                    throw new \DomainException('REVIEW: missing receipt attribution');
                }
                $p = $repo->lockPayment($db, $payment);
                if ($p['TIPUS_MOVIMENT'] !== 'CHARGE' || $p['ESTAT'] !== 'CONFIRMED') {
                    throw new \DomainException('REVIEW: receipt not confirmed');
                }
                // The existing attribution reconciler includes historical rows.
                // Until reversal attribution is independently verified, a reversed
                // allocation anywhere on this physical receipt is not a safe root.
                if (self::rows($db, "SELECT r.ID FROM enrollment_fund_movement r
                    JOIN enrollment_fund_movement m ON m.UUID_MOVEMENT=r.REVERSES_UUID_MOVEMENT
                    WHERE m.UUID_PAYMENT=? AND m.MOVEMENT_TYPE='EXTERNAL_ALLOCATION'
                    AND r.MOVEMENT_TYPE='REVERSAL' ORDER BY r.ID FOR UPDATE", [$payment]) !== []) {
                    throw new \DomainException('REVIEW: reversed receipt attribution');
                }
                $allocation = 0;
                foreach (self::rows($db, 'SELECT IMPORT_ASSIGNAT FROM payment_allocation
                    WHERE UUID_PAYMENT=? AND UUID_FACTURA=? ORDER BY ID FOR UPDATE', [$payment, $invoice]) as $a) {
                    $allocation = self::add($allocation, self::cents($a['IMPORT_ASSIGNAT']));
                }
                $check = $repo->reconcileExistingPaymentAttributions(
                    $db, $payment, $invoice, 'CHARGE', $line, $enrollment, self::money($allocation)
                );
                $matching = array_values(array_filter($check['movements'], static fn(array $m): bool =>
                    $m['uuid_movement'] === $id && self::cents($m['amount']) === $amount));
                $lines = self::rows($db, 'SELECT UUID_FACTURA,SOURCE_TYPE,SOURCE_ID FROM factura_linia
                    WHERE ID=? FOR UPDATE', [$line]);
                if ($check['covered'] !== true || count($matching) !== 1 || count($lines) !== 1
                    || $lines[0]['UUID_FACTURA'] !== $invoice || $lines[0]['SOURCE_TYPE'] !== 'INSCRIPCIO'
                    || (string)$lines[0]['SOURCE_ID'] !== (string)$enrollment) {
                    throw new \DomainException('REVIEW: receipt or invoice line not attributed');
                }
                $credits[$id] = $amount;
                $roots[$id] = ['uuid_payment'=>$payment, 'uuid_factura'=>$invoice, 'line_id'=>$line];
            } elseif ($origin === $enrollment && $dest !== $enrollment && in_array($row['MOVEMENT_TYPE'],
                ['INTERNAL_TRANSFER','REFUND_EXIT','CREDIT_CREATE','NON_RETURN_EXIT'], true)) {
                $debits[$id] = $amount;
            } else {
                // In particular never treat COMPENSATION or an incoming transfer as
                // a new physical receipt. Do not silently drop unsupported money.
                throw new \DomainException('REVIEW: unsupported fund ancestry');
            }
        }
        foreach ($credits as $id => $amount) {
            foreach (self::rows($db, "SELECT p.UUID_MOVEMENT,p.IMPORT
                FROM enrollment_fund_movement_provenance p
                JOIN enrollment_fund_movement c ON c.UUID_MOVEMENT=p.UUID_MOVEMENT
                WHERE p.UUID_SOURCE_MOVEMENT=? AND p.RELATION_TYPE='CONSUMES'
                AND NOT EXISTS (SELECT 1 FROM enrollment_fund_movement r
                    WHERE r.MOVEMENT_TYPE='REVERSAL' AND r.REVERSES_UUID_MOVEMENT=c.UUID_MOVEMENT)
                ORDER BY p.ID FOR UPDATE", [$id]) as $p) {
                $links[] = ['source'=>$id, 'debit'=>(string)$p['UUID_MOVEMENT'], 'cents'=>self::cents($p['IMPORT'])];
            }
        }
        $lots = self::residualLots($credits, $debits, $links, $ledger);
        foreach ($lots as $id => $amount) {
            if (LateDiscountFamilyReservedLotFence::isReserved($db, $id)) {
                throw new \DomainException('REVIEW: UC090 frozen receipt');
            }
            $roots[$id]['remaining_cents'] = $amount;
        }
        $proof = $commercialEvidence($db, $enrollment, array_intersect_key($roots, $lots), $destination);
        if (!$db->inTransaction() || !is_array($proof) || !is_int($proof['web_cents'] ?? null)
            || $proof['web_cents'] < 0 || (isset($proof['protected_cents'])
                && (!is_int($proof['protected_cents']) || $proof['protected_cents'] < 0))) {
            throw new \DomainException('REVIEW: commercial evidence missing');
        }
        $ownerVerified = self::ownerEvidenceMatches($lots, $proof, $destination);
        return [
            'ledger_cents'=>$ledger, 'web_cents'=>$proof['web_cents'],
            'protected_cents'=>$proof['protected_cents'] ?? null,
            'receipts_verified'=>true, 'owner_verified'=>$ownerVerified,
            'eligible_lots'=>$lots,
        ];
    }

    /** Exact lot evidence, optionally bound to the intended destination. */
    public static function ownerEvidenceMatches(array $lots, array $proof, ?int $destination): bool
    {
        if ($destination !== null && ($proof['verified_destination_enrollment_id'] ?? null) !== $destination) {
            return false;
        }
        $verified = is_array($proof['verified_lots'] ?? null) ? $proof['verified_lots'] : [];
        foreach ($lots as $id => $amount) {
            if (($verified[$id] ?? null) !== true) return false;
        }
        return true;
    }

    /** Reconcile exact active provenance; no inference or new movements. */
    public static function residualLots(array $credits, array $debits, array $links, int $ledger): array
    {
        $remaining = $credits;
        $uncovered = $debits;
        foreach ([$credits, $debits] as $set) {
            foreach ($set as $id => $cents) {
                if (!is_string($id) || !is_int($cents) || $cents <= 0) {
                    throw new \DomainException('REVIEW: invalid lot amount');
                }
            }
        }
        if (array_intersect_key($credits, $debits) !== []) {
            throw new \DomainException('REVIEW: conflicting lot identity');
        }
        $seen = [];
        foreach ($links as $link) {
            $source = $link['source'] ?? '';
            $debit = $link['debit'] ?? '';
            $cents = $link['cents'] ?? null;
            if (!is_string($source) || !is_string($debit) || !is_int($cents) || $cents <= 0
                || !isset($remaining[$source], $uncovered[$debit])
                || isset($seen[$source][$debit])
                || $cents > $remaining[$source] || $cents > $uncovered[$debit]) {
                throw new \DomainException('REVIEW: invalid or overdrawn provenance');
            }
            $seen[$source][$debit] = true;
            $remaining[$source] -= $cents;
            $uncovered[$debit] -= $cents;
        }
        foreach ($uncovered as $cents) {
            if ($cents !== 0) throw new \DomainException('REVIEW: debit without complete provenance');
        }
        $total = 0;
        foreach ($remaining as $cents) $total = self::add($total, $cents);
        if ($total !== $ledger) throw new \DomainException('REVIEW: ledger and lot totals differ');
        return array_filter($remaining, static fn(int $cents): bool => $cents > 0);
    }

    private static function uuid(string $id): bool
    {
        return preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/D', $id) === 1;
    }

    private static function cents(mixed $value): int
    {
        if ((!is_string($value) && !is_int($value))
            || preg_match('/^([0-9]{1,10})(?:\.([0-9]{1,2}))?$/D', (string)$value, $m) !== 1) {
            throw new \DomainException('REVIEW: invalid money precision');
        }
        return (int)$m[1]*100 + (int)str_pad($m[2] ?? '', 2, '0');
    }

    private static function money(int $cents): string
    {
        return intdiv($cents, 100).'.'.str_pad((string)($cents % 100), 2, '0', STR_PAD_LEFT);
    }

    private static function add(int $a, int $b): int
    {
        if ($b < 0 || $a < 0 || $b > PHP_INT_MAX - $a) {
            throw new \DomainException('REVIEW: money overflow');
        }
        return $a + $b;
    }

    private static function rows(PDO $db, string $sql, array $params): array
    {
        $q = $db->prepare($sql);
        if (!$q || !$q->execute($params)) throw new \RuntimeException('Fund evidence unavailable');
        return $q->fetchAll(PDO::FETCH_ASSOC);
    }
}
