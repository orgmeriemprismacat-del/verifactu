<?php

declare(strict_types=1);

namespace Prisma\Sif\Domain;

/**
 * Transitional #2178: pure queue projection, not an authorization or writer.
 * Inputs must originate from server-verified durable case and settlement data.
 * A reservation is not a payment, refund, credit or fiscal document.
 */
final class PendingRefundCasePolicy
{
    private const MAX_CENTS = 999999999999;
    private const STATES = [
        'REQUESTED', 'DECISION_REQUIRED', 'AUTHORIZED', 'IN_PROGRESS',
        'PARTIAL', 'REVIEW', 'COMPLETED', 'CANCELLED', 'FISCAL_REVIEW',
    ];

    /** @return array{pending_cents:int,reserved_cents:int,confirmed_cents:int,unresolved:bool} */
    public static function project(string $state, int $requested, int $authorized,
        int $confirmed, int $reserved): array
    {
        if (!in_array($state, self::STATES, true)) {
            throw new \DomainException('Unknown pending refund state');
        }
        foreach ([$requested, $authorized, $confirmed, $reserved] as $amount) {
            if ($amount < 0 || $amount > self::MAX_CENTS) {
                throw new \DomainException('Pending refund amount out of range');
            }
        }
        if ($authorized > $requested || $confirmed > $authorized) {
            throw new \DomainException('Invalid refund authorization or confirmed amount');
        }
        $pending = $authorized - $confirmed;
        $valid = match ($state) {
            'REQUESTED' => $requested > 0 && $authorized === 0 && $confirmed === 0 && $reserved === 0,
            // Review may freeze more than the authorized amount while ownership
            // or the obligation is unresolved. It never authorizes payment.
            'DECISION_REQUIRED' => $authorized === 0 && $confirmed === 0 && $reserved > 0,
            'FISCAL_REVIEW' => $requested === 0 && $authorized === 0 && $confirmed === 0 && $reserved === 0,
            'AUTHORIZED', 'IN_PROGRESS' => $authorized > 0 && $confirmed === 0 && $reserved === $pending,
            'PARTIAL' => $confirmed > 0 && $pending > 0 && $reserved === $pending,
            'REVIEW' => $reserved >= $pending && ($requested > 0 || $reserved > 0),
            'COMPLETED' => $authorized > 0 && $pending === 0 && $reserved === 0,
            // Cancellation is not silently allowed to extinguish an obligation.
            // Any prior authorized obligation must first be reconciled outside
            // this projection; do not relabel an unpaid or partially paid case.
            'CANCELLED' => $authorized === 0 && $confirmed === 0 && $reserved === 0,
        };
        if (!$valid) {
            throw new \DomainException('Inconsistent pending refund case');
        }
        return [
            'pending_cents' => $pending,
            'reserved_cents' => $reserved,
            'confirmed_cents' => $confirmed,
            'unresolved' => !in_array($state, ['COMPLETED', 'CANCELLED'], true),
        ];
    }

    /** Sum each case exactly once. No inferred balances, no floating point. */
    public static function totals(array $cases): array
    {
        $totals = ['pending_cents' => 0, 'reserved_cents' => 0,
            'confirmed_cents' => 0, 'unresolved_cases' => 0];
        $seen = [];
        foreach ($cases as $case) {
            $id = $case['case_id'] ?? null;
            if (!is_string($id) || !preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/D', $id)
                || isset($seen[$id])) {
                throw new \DomainException('Missing or duplicated pending refund case');
            }
            $seen[$id] = true;
            foreach (['requested_cents','authorized_cents','confirmed_cents','reserved_cents'] as $key) {
                if (!is_int($case[$key] ?? null)) {
                    throw new \DomainException('Invalid case amount');
                }
            }
            if (!is_string($case['state'] ?? null)) {
                throw new \DomainException('Invalid case state');
            }
            $view = self::project($case['state'], $case['requested_cents'],
                $case['authorized_cents'], $case['confirmed_cents'], $case['reserved_cents']);
            foreach (['pending_cents','reserved_cents','confirmed_cents'] as $key) {
                if ($totals[$key] > PHP_INT_MAX - $view[$key]) {
                    throw new \OverflowException('Pending refund aggregate exceeds integer range');
                }
                $totals[$key] += $view[$key];
            }
            $totals['unresolved_cases'] += (int) $view['unresolved'];
        }
        return $totals;
    }
}
