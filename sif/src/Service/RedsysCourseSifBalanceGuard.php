<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/**
 * UC-014: lock the enrollment while reconciling a new Redsys installment.
 *
 * The legacy PAGAMENT column is a projection, never proof of a subsequent
 * charge. Every SIF-confirmed charge must be attributed to this enrollment
 * before another intent can be issued. Historic, pre-cutover legacy payments
 * remain an explicitly frozen opening amount until migrated to the SIF.
 */
final class RedsysCourseSifBalanceGuard
{
    public function __construct(private bool $permitUnmigratedLegacyOpening = false)
    {
    }

    public function reconcile(
        \PDO $db,
        int $idInsc,
        int $idpag,
        int $legacyPaidCents,
        int $totalCents,
        ?array $uc130Context = null,
        bool $initializeLock = true
    ): array {
        if (!$db->inTransaction()) {
            throw new \LogicException('Course balance reconciliation requires a SIF transaction.');
        }
        if ($idInsc <= 0 || $idpag <= 0 || $legacyPaidCents < 0
            || $totalCents <= 0 || $legacyPaidCents > $totalCents
        ) {
            throw SifException::validation('Invalid course payment balance inputs.');
        }

        // An actual row lock is required: locking an empty intent result set
        // does not serialize two first checkouts for the same enrollment.
        if ($initializeLock) {
            $db->prepare(
                'INSERT IGNORE INTO redsys_course_balance_lock (ID_INSC, IDPAG, CONTRACT_TOTAL) VALUES (?, ?, ?)'
            )->execute([$idInsc, $idpag, $this->money($totalCents)]);
        }
        $lock = $db->prepare(
            'SELECT IDPAG, CONTRACT_TOTAL FROM redsys_course_balance_lock WHERE ID_INSC = ? FOR UPDATE'
        );
        $lock->execute([$idInsc]);
        $locked = $lock->fetch(\PDO::FETCH_ASSOC);
        if (!is_array($locked) || $this->cents($locked['CONTRACT_TOTAL']) !== $totalCents
            || ($uc130Context !== null && (string)($locked['IDPAG'] ?? '') !== (string)$idpag)
        ) {
            throw SifException::conflict(
                'Course payment total differs from the SIF frozen obligation; fiscal review required.'
            );
        }

        $stmt = $db->prepare(
            "SELECT SNAPSHOT_JSON, DS_ORDER
             FROM redsys_payment_intent
             WHERE SOURCE_TYPE = 'CURS' AND SOURCE_ID = ? AND IDPAG = ?
             ORDER BY CREATED_AT, DS_ORDER
             FOR UPDATE"
        );
        $stmt->execute([(string) $idInsc, $idpag]);
        $intents = $stmt->fetchAll(\PDO::FETCH_ASSOC);

        // A movement may be manually recorded, but only confirmed,
        // enrollment-attributed SIF movements enter the paid balance.
        $stmt = $db->prepare(
            "SELECT m.MOVEMENT_TYPE, m.IMPORT, m.UUID_PAYMENT,
                    p.TIPUS_MOVIMENT, p.ESTAT, p.IDPAG
             FROM enrollment_fund_movement m
             LEFT JOIN payment_transaction p ON p.UUID_PAYMENT = m.UUID_PAYMENT
             WHERE m.ID_INSC_DESTI = ? OR m.ID_INSC_ORIGEN = ?
             FOR UPDATE"
        );
        $stmt->execute([$idInsc, $idInsc]);
        $sifPaidCents = 0;
        foreach ($stmt->fetchAll(\PDO::FETCH_ASSOC) as $movement) {
            if (!in_array((string) $movement['MOVEMENT_TYPE'], [
                'EXTERNAL_ALLOCATION', 'COMPENSATION_ALLOCATION',
            ], true)) {
                throw SifException::conflict(
                    'Course has a transfer, refund or reversal requiring SIF balance reconciliation.'
                );
            }
            if ((string) $movement['ESTAT'] !== 'CONFIRMED'
                || !in_array((string) $movement['TIPUS_MOVIMENT'], [
                    'CHARGE', 'COMPENSATION',
                ], true)
            ) {
                throw SifException::conflict('Enrollment fund movement is not a confirmed SIF receipt.');
            }
            $sifPaidCents += $this->cents($movement['IMPORT']);
        }

        // A Redsys charge without its committed enrollment-fund attribution
        // cannot silently disappear from the available balance.
        $stmt = $db->prepare(
            "SELECT p.UUID_PAYMENT, p.DS_ORDER, p.IMPORT, p.IDPAG,
                    p.TIPUS_MOVIMENT, p.METODE, p.ESTAT,
                    i.SOURCE_TYPE, i.SOURCE_ID,
                    (SELECT COALESCE(SUM(m.IMPORT), 0)
                     FROM enrollment_fund_movement m
                     WHERE m.UUID_PAYMENT = p.UUID_PAYMENT
                       AND m.ID_INSC_DESTI = ?
                       AND m.MOVEMENT_TYPE IN ('EXTERNAL_ALLOCATION', 'COMPENSATION_ALLOCATION')
                    ) AS ALLOCATED
             FROM payment_transaction p
             LEFT JOIN redsys_payment_intent i ON i.DS_ORDER = p.DS_ORDER
             WHERE p.IDPAG = ? AND p.ESTAT = 'CONFIRMED'
             FOR UPDATE"
        );
        $stmt->execute([$idInsc, $idpag]);
        foreach ($stmt->fetchAll(\PDO::FETCH_ASSOC) as $payment) {
            if ($uc130Context !== null && Uc130CourseReceiptScope::belongsToSibling($db, $payment, $uc130Context, $idInsc, $idpag)) {
                continue;
            }
            if (!in_array((string) $payment['TIPUS_MOVIMENT'], ['CHARGE', 'COMPENSATION'], true)
                || $this->cents($payment['ALLOCATED']) !== $this->cents($payment['IMPORT'])
            ) {
                throw SifException::conflict(
                    'SIF payment has an unallocated amount or a reversal; reconcile before checkout.'
                );
            }
            if (strtoupper((string) $payment['METODE']) === 'REDSYS'
                && ((string) $payment['SOURCE_TYPE'] !== 'CURS'
                    || (string) $payment['SOURCE_ID'] !== (string) $idInsc)
            ) {
                throw SifException::conflict('Redsys payment is not attributable to this course enrollment.');
            }
        }

        $opening = 0;
        if ($intents !== []) {
            $snapshot = json_decode((string) $intents[0]['SNAPSHOT_JSON'], true);
            $payment = is_array($snapshot) ? ($snapshot['payment'] ?? null) : null;
            if (!is_array($payment) || !isset($payment['paid_before'])) {
                throw SifException::conflict('First Redsys intent has no reliable opening balance.');
            }

            if (isset($payment['opening_legacy_paid'])) {
                $opening = $this->cents($payment['opening_legacy_paid']);
            } else {
                // Backward compatibility with the previously issued frozen
                // snapshot (which only contained paid_before).
                // paid_before already contains SIF receipts, not only legacy
                // opening money. Never add it again to the current ledger.
                $opening = max(0, $legacyPaidCents - $sifPaidCents);
            }
        } else {
            if ($sifPaidCents > $legacyPaidCents) {
                throw SifException::conflict('SIF receipts exceed the legacy paid projection.');
            }
            // Pre-cutover payments must be reconciled/migrated separately.
            // Freeze any old amount: later browser changes cannot create
            // another checkout until the SIF ledger advances too.
            $opening = $legacyPaidCents - $sifPaidCents;
        }

        if ($opening > 0 && !$this->permitUnmigratedLegacyOpening) {
            throw SifException::conflict(
                'Pre-SIF course payments have not been reconciled into the SIF ledger.'
            );
        }

        $authoritativePaid = $opening + $sifPaidCents;
        if ($authoritativePaid !== $legacyPaidCents || $authoritativePaid > $totalCents) {
            throw SifException::conflict(
                'Legacy paid amount differs from confirmed SIF enrollment funds; reconcile before another Redsys order.'
            );
        }

        return [
            'paid_cents' => $authoritativePaid,
            'pending_cents' => $totalCents - $authoritativePaid,
            'sif_confirmed_before' => $this->money($sifPaidCents),
            'opening_legacy_paid' => $this->money($opening),
            'historical_opening_unmigrated' => $opening > 0,
        ];
    }

    private function cents(mixed $value): int
    {
        $raw = trim((string) $value);
        if (!preg_match('/^\d{1,10}(?:\.\d{1,2})?$/D', $raw)) {
            throw SifException::validation('Invalid SIF course balance amount.');
        }
        [$euros, $decimals] = array_pad(explode('.', $raw, 2), 2, '');
        return (int) $euros * 100 + (int) str_pad($decimals, 2, '0');
    }

    private function money(int $cents): string
    {
        return intdiv($cents, 100) . '.' . str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }
}

