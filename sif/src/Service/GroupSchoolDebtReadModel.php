<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/**
 * Pure display-only projection of a trusted, locked SIF GROUP family.
 *
 * No browser-defined debt, school identity, approval or fund ownership.
 * Do not turn this result into a bearer payment authority.
 */
final class GroupSchoolDebtReadModel
{
    public function project(array $locked): array
    {
        if (($locked['scope_locked'] ?? null) !== true
            || ($locked['full_family_reconciled'] ?? null) !== true
            || ($locked['link_intents_locked'] ?? null) !== true
            || ($locked['source_type'] ?? null) !== 'GRUP'
            || ($locked['currency'] ?? null) !== 'EUR'
            || ($locked['pending_callback_count'] ?? null) !== 0
            || ($locked['review_item_count'] ?? null) !== 0
            || !is_string($locked['family_identity_hash'] ?? null)
            || preg_match('/^[a-f0-9]{64}$/D', $locked['family_identity_hash']) !== 1
            || !is_int($locked['idpag'] ?? null)
            || $locked['idpag'] <= 0
            || !is_string($locked['uuid_operation'] ?? null)
            || preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/D',
                $locked['uuid_operation']) !== 1) {
            throw SifException::conflict('Financial GROUP preview requires a complete frozen SIF family');
        }
        $items = $locked['enrollments'] ?? null;
        if (!is_array($items) || $items === [] || count($items) > 2000
            || array_keys($items) !== range(0, count($items) - 1)) {
            throw SifException::conflict('Financial GROUP preview has an invalid enrollment scope');
        }
        $obligation = 0;
        $funded = 0;
        $history = 0;
        $seen = [];
        $parts = [];
        foreach ($items as $row) {
            $id = is_array($row) ? ($row['id_insc'] ?? null) : null;
            if (!is_int($id) || $id < 1 || isset($seen[$id])
                || ($row['lifecycle_state'] ?? null) !== 'RECONCILED'
                || ($row['fund_ownership_state'] ?? null) !== 'RECONCILED'
                || ($row['fiscal_state'] ?? null) !== 'ISSUED_EXISTING'
                || ($row['link_state'] ?? null) !== 'REVOCABLE_LOCKED') {
                throw SifException::conflict('Financial GROUP enrollment history is incomplete');
            }
            $seen[$id] = true;
            $original = $this->cents($row['effective_obligation'] ?? null);
            $covered = $this->cents($row['effective_funding'] ?? null);
            $collected = $this->cents($row['historic_confirmed_charges'] ?? null);
            if ($original <= 0 || $covered > $original || $collected !== $covered) {
                throw SifException::conflict('Financial GROUP preview has inconsistent immutable fund amounts');
            }
            $obligation += $original;
            $funded += $covered;
            $history += $collected;
            $parts[] = [
                'id_insc' => $id,
                'obligation' => $this->money($original),
                'historic_confirmed' => $this->money($collected),
                'outstanding' => $this->money($original - $covered),
                'fiscal_state' => 'ISSUED_EXISTING',
            ];
        }
        usort($parts, static fn (array $a, array $b): int =>
            $a['id_insc'] <=> $b['id_insc']
        );
        return [
            'idpag' => $locked['idpag'],
            'uuid_operation' => (string) ($locked['uuid_operation'] ?? ''),
            'currency' => 'EUR',
            'obligation' => $this->money($obligation),
            'historic_confirmed' => $this->money($history),
            'outstanding' => $this->money($obligation - $funded),
            'enrollments' => $parts,
            'family_identity_hash' => $locked['family_identity_hash'],
            'state' => 'READ_ONLY_FISCAL_REVIEW_REQUIRED',
            'read_only' => true,
            'can_commit_takeover' => false,
            'can_start_redsys' => false,
            'can_issue_invoice' => false,
            'can_issue_payment_link' => false,
        ];
    }

    private function cents(mixed $value): int
    {
        if (!is_string($value)
            || preg_match('/^(?:0|[1-9][0-9]{0,8})(?:\.[0-9]{1,2})?$/D', $value) !== 1) {
            throw SifException::conflict('Financial GROUP preview needs exact cents');
        }
        [$euros, $cents] = array_pad(explode('.', $value, 2), 2, '');
        return (int) $euros * 100 + (int) str_pad($cents, 2, '0', STR_PAD_RIGHT);
    }

    private function money(int $value): string
    {
        return intdiv($value, 100) . '.'
            . str_pad((string) ($value % 100), 2, '0', STR_PAD_LEFT);
    }
}
