<?php

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

final class CourseChangeEconomicPlanner
{
    public function plan(array $preview, array $selection = [], bool $forConfirmation = false): array
    {
        $impact = is_array($preview['impact'] ?? null) ? $preview['impact'] : [];
        $paid = $this->cents($impact['paid_amount'] ?? '0.00');
        $target = $this->cents($impact['target_total'] ?? '0.00');
        $balance = $this->cents($preview['balance']['available'] ?? '0.00');

        $funds = min($paid, $target);
        $due = max(0, $target - $paid);
        $excess = max(0, $paid - $target);
        $compensation = $this->cents($selection['compensation_amount'] ?? '0.00');

        if ($compensation > 0) {
            if (($preview['invoice_resolution'] ?? 'NONE') !== 'ONE') {
                throw SifException::conflict(
                    'Course-change credit compensation requires one SIF invoice context'
                );
            }
            if ($due <= 0 || $compensation > $due || $compensation > $balance) {
                throw SifException::validation(
                    'Invalid course-change credit compensation amount'
                );
            }

            $uuidCredit = strtolower(trim((string) ($selection['uuid_credit'] ?? '')));
            if ($uuidCredit === '') {
                throw SifException::validation(
                    'Course-change compensation requires a selected credit'
                );
            }

            $selectedCredit = null;
            foreach ((array) ($preview['balance']['credits'] ?? []) as $credit) {
                if (!is_array($credit)) {
                    continue;
                }
                if (strtolower(trim((string) ($credit['UUID_CREDIT'] ?? ''))) === $uuidCredit) {
                    $selectedCredit = $credit;
                    break;
                }
            }
            if ($selectedCredit === null) {
                throw SifException::conflict(
                    'Selected course-change credit is not part of the current holder balance'
                );
            }

            $creditAvailable = $this->cents(
                $selectedCredit['IMPORT_DISPONIBLE'] ?? '0.00'
            );
            if ($compensation > $creditAvailable) {
                throw SifException::validation(
                    'Course-change compensation exceeds selected credit balance'
                );
            }
        }

        $remainingDue = max(0, $due - $compensation);
        $resolution = strtoupper(trim((string) ($selection['excess_resolution'] ?? '')));
        if ($excess > 0 && !in_array($resolution, ['REFUND', 'CREDIT'], true)) {
            if ($forConfirmation) {
                throw SifException::validation(
                    'Course change excess requires REFUND or CREDIT resolution'
                );
            }
            $resolution = 'DECISION_REQUIRED';
        }

        $movements = [];
        if ($funds > 0) {
            $movements[] = [
                'type' => 'REALLOCATE_COLLECTED_FUNDS',
                'amount' => $this->amount($funds),
                'source_enrollment_id' => $preview['source_enrollment_id'] ?? null,
                'target_course' => $preview['target_course'] ?? null,
            ];
        }
        if ($compensation > 0) {
            $movements[] = [
                'type' => 'APPLY_CREDIT',
                'amount' => $this->amount($compensation),
                'uuid_credit' => $selection['uuid_credit'] ?? null,
            ];
        }
        if ($remainingDue > 0) {
            $movements[] = [
                'type' => 'RECEIVABLE',
                'amount' => $this->amount($remainingDue),
            ];
        }
        if ($excess > 0 && $resolution === 'REFUND') {
            if (($preview['invoice_resolution'] ?? 'NONE') !== 'ONE') {
                throw SifException::conflict(
                    'Course-change refund requires one SIF invoice context'
                );
            }
            $movements[] = ['type' => 'REFUND_EXCESS', 'amount' => $this->amount($excess)];
        }
        if ($excess > 0 && $resolution === 'CREDIT') {
            $invoice = is_array($preview['invoice'] ?? null)
                ? $preview['invoice']
                : [];
            $holder = is_array($preview['holder'] ?? null)
                ? $preview['holder']
                : [];
            $holderName = trim((string) (
                $invoice['billing_name']
                ?? $holder['name']
                ?? ''
            ));
            $holderNif = trim((string) (
                $invoice['billing_nif']
                ?? $holder['nif_cif']
                ?? ''
            ));
            if ($holderName === '' || $holderNif === '') {
                throw SifException::conflict(
                    'Course-change credit excess requires an authoritative holder name and fiscal identifier'
                );
            }

            $movements[] = [
                'type' => 'CREATE_CREDIT_EXCESS',
                'amount' => $this->amount($excess),
            ];
        }
        if ($movements === []) {
            $movements[] = ['type' => 'NO_MOVEMENT', 'amount' => '0.00'];
        }

        $action = 'REALLOCATE_ONLY';
        if ($excess > 0) {
            $action = $resolution === 'REFUND'
                ? 'REALLOCATE_AND_REFUND_EXCESS'
                : ($resolution === 'CREDIT'
                    ? 'REALLOCATE_AND_CREATE_CREDIT'
                    : 'EXCESS_REQUIRES_DECISION');
        } elseif ($compensation > 0 && $remainingDue > 0) {
            $action = 'REALLOCATE_COMPENSATE_AND_COLLECT_DIFFERENCE';
        } elseif ($compensation > 0) {
            $action = 'REALLOCATE_AND_COMPENSATE_DIFFERENCE';
        } elseif ($remainingDue > 0 && $funds > 0) {
            $action = 'REALLOCATE_PARTIAL_AND_COLLECT_DIFFERENCE';
        } elseif ($remainingDue > 0) {
            $action = 'COLLECT_DIFFERENCE';
        } elseif ($funds === 0) {
            $action = 'NO_ECONOMIC_MOVEMENT';
        }

        return [
            'action' => $action,
            'funds_to_reallocate' => $this->amount($funds),
            'compensation_amount' => $this->amount($compensation),
            'amount_due' => $this->amount($remainingDue),
            'excess_amount' => $this->amount($excess),
            'excess_resolution' => $resolution === '' ? null : $resolution,
            'movements' => $movements,
        ];
    }

    private function cents(mixed $value): int
    {
        $text = str_replace(',', '.', trim((string) $value));
        if (preg_match('/^\d+(?:\.\d{1,2})?$/D', $text) !== 1) {
            throw SifException::validation('Invalid monetary value in course-change plan');
        }
        [$whole, $decimals] = array_pad(explode('.', $text, 2), 2, '');
        $decimals = str_pad($decimals, 2, '0');
        return ((int) $whole * 100) + (int) substr($decimals, 0, 2);
    }

    private function amount(int $cents): string
    {
        return number_format($cents / 100, 2, '.', '');
    }
}
