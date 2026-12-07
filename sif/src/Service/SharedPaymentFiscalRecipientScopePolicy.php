<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/**
 * UC-088: one fiscal recipient per CHARGE, even when IDPAG covers N purchases.
 *
 * PURE, fail-closed preflight on COMPLETE SIF-locked commercial lines. The
 * controller must authenticate the checkout, load every line under transaction
 * locks, verify the confirmed billing and bind the result to a fresh payment
 * intent. This class does not authorize Redsys, issue invoices or persist funds.
 *
 * Selecting other recipients requires separate payment intents/DS_ORDER values,
 * not a second fiscal recipient inside one payment.
 */
final class SharedPaymentFiscalRecipientScopePolicy
{
    /**
     * @param list<int> $selectedInscriptionIds Explicitly chosen for this payment
     * @param list<array{id_insc:int,uuid_line:string,recipient_key:string,pending_amount:string}> $lockedLines
     * @return array{idpag:int,recipient_key:string,receipt_amount:string,selected_inscription_ids:list<int>,selected_line_uuids:list<string>,line_allocations:list<array{uuid_line:string,id_insc:int,amount:string}>,available_amount:string,remaining_selected_after:string}
     */
    public static function plan(
        int $idpag,
        string $recipientKey,
        mixed $receiptAmount,
        array $selectedInscriptionIds,
        array $lockedLines
    ): array {
        if ($idpag <= 0 || !self::recipient($recipientKey)
            || $selectedInscriptionIds === [] || count($selectedInscriptionIds) > 2000
            || $lockedLines === [] || count($lockedLines) > 2000) {
            throw SifException::validation('UC-088 requires a bounded confirmed single-recipient payment scope');
        }
        $receiptCents = self::cents($receiptAmount);
        if ($receiptCents <= 0) {
            throw SifException::validation('UC-088 payment amount must be positive');
        }

        $selected = [];
        foreach ($selectedInscriptionIds as $id) {
            if (!is_int($id) || $id <= 0 || isset($selected[$id])) {
                throw SifException::validation('UC-088 selected enrollment IDs must be positive and unique');
            }
            $selected[$id] = true;
        }

        $recipientById = [];
        $pendingById = [];
        $lineUuids = [];
        $selectedLines = [];
        foreach ($lockedLines as $line) {
            if (!is_array($line)) {
                throw SifException::validation('UC-088 has malformed locked commercial lines');
            }
            $id = $line['id_insc'] ?? null;
            $uuid = $line['uuid_line'] ?? null;
            $owner = $line['recipient_key'] ?? null;
            if (!is_int($id) || $id <= 0 || !is_string($uuid)
                || preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/iD', $uuid) !== 1
                || !is_string($owner) || !self::recipient($owner)) {
                throw SifException::validation('UC-088 locked enrollment fiscal identity is invalid');
            }
            $uuid = strtolower($uuid);
            if (isset($lineUuids[$uuid])) {
                throw SifException::conflict('UC-088 immutable commercial line is duplicated');
            }
            $lineUuids[$uuid] = true;
            if (isset($recipientById[$id]) && $recipientById[$id] !== $owner) {
                throw SifException::conflict('UC-088 one enrollment cannot have contradictory frozen recipients');
            }
            $recipientById[$id] = $owner;
            $pending = self::cents($line['pending_amount'] ?? null);
            $pendingById[$id] = ($pendingById[$id] ?? 0) + $pending;
            if (isset($selected[$id]) && $pending > 0) {
                $selectedLines[$uuid] = ['uuid_line' => $uuid, 'id_insc' => $id, 'pending_cents' => $pending];
            }
        }

        $available = 0;
        foreach ($selected as $id => $_) {
            if (!isset($recipientById[$id])
                || $recipientById[$id] !== $recipientKey) {
                throw SifException::conflict(
                    'UC-088 different fiscal recipients require separate payment fractions'
                );
            }
            $available += $pendingById[$id];
        }
        if ($available <= 0 || $receiptCents > $available) {
            throw SifException::conflict('UC-088 payment exceeds selected recipient pending balance');
        }
        $ids = array_keys($selected);
        sort($ids, SORT_NUMERIC);
        $uuids = array_keys($selectedLines);
        sort($uuids, SORT_STRING);
        // Deterministic oldest-enrollment/UUID order: never use browser or
        // unordered SQL rows to decide how a partial receipt is allocated.
        $ordered = array_values($selectedLines);
        usort($ordered, static fn (array $a, array $b): int =>
            ($a['id_insc'] <=> $b['id_insc']) ?: strcmp($a['uuid_line'], $b['uuid_line']));
        $unassigned = $receiptCents;
        $lineAllocations = [];
        foreach ($ordered as $line) {
            if ($unassigned === 0) break;
            $take = min($line['pending_cents'], $unassigned);
            if ($take === 0) continue;
            $lineAllocations[] = [
                'uuid_line' => $line['uuid_line'],
                'id_insc' => $line['id_insc'],
                'amount' => self::money($take),
            ];
            $unassigned -= $take;
        }
        if ($unassigned !== 0) {
            throw SifException::conflict('UC-088 selected fiscal lines do not cover exact receipt');
        }
        return [
            'idpag' => $idpag,
            'recipient_key' => $recipientKey,
            'receipt_amount' => self::money($receiptCents),
            'selected_inscription_ids' => $ids,
            'selected_line_uuids' => $uuids,
            'line_allocations' => $lineAllocations,
            'available_amount' => self::money($available),
            'remaining_selected_after' => self::money($available - $receiptCents),
        ];
    }

    /**
     * Safety boundary for legacy N-recipient/one-CHARGE partition previews.
     * Keep historical planners auditable, but never expose their mixed-receiver
     * output as an executable single bank receipt after DEC-UC088 20/10/2026.
     */
    public static function assertOneRecipientSettlementPlan(array $plan): void
    {
        if (($plan['required_charge_count'] ?? null) !== 1) {
            throw SifException::validation('UC-088 payment plan must have exactly one CHARGE');
        }
        $sections = [
            $plan['existing_invoice_allocations'] ?? null,
            $plan['new_invoice_partitions'] ?? null,
            $plan['enrollment_allocations'] ?? null,
        ];
        foreach ($sections as $section) {
            if (!is_array($section)) {
                throw SifException::validation('UC-088 payment plan lacks complete fiscal partitions');
            }
        }
        $single = null;
        $count = 0;
        foreach ($sections as $section) {
            foreach ($section as $part) {
                if (!is_array($part) || !is_string($part['recipient_key'] ?? null)
                    || !self::recipient($part['recipient_key'])) {
                    throw SifException::validation('UC-088 fiscal payment partition has no canonical recipient');
                }
                if ($single !== null && $single !== $part['recipient_key']) {
                    throw SifException::conflict(
                        'UC-088 mixed fiscal recipients must be paid as separate bank receipts'
                    );
                }
                $single = $part['recipient_key'];
                ++$count;
            }
        }
        if ($single === null || $count === 0) {
            throw SifException::validation('UC-088 payment plan has no fiscal recipient');
        }
    }

    private static function recipient(string $value): bool
    {
        return preg_match('/^NIF:[A-Z0-9]{9}$/D', $value) === 1;
    }

    private static function cents(mixed $raw): int
    {
        if (!is_string($raw)
            || preg_match('/^(?:0|[1-9][0-9]{0,9})(?:\.[0-9]{1,2})?$/D', $raw) !== 1) {
            throw SifException::validation('UC-088 requires exact decimal EUR cents, never a float');
        }
        [$whole, $fraction] = array_pad(explode('.', $raw, 2), 2, '');
        return (int) $whole * 100 + (int) str_pad($fraction, 2, '0');
    }

    private static function money(int $cents): string
    {
        return intdiv($cents, 100) . '.'
            . str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }
}
