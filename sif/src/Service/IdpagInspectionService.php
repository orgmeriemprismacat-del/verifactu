<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\IdpagInspectionRepository;

final class IdpagInspectionService
{
    public function __construct(private IdpagInspectionRepository $repository) {}

    public function inspect(\PDO $web, \PDO $sif, array $input): array
    {
        $action = $input['action'] ?? null;
        if ($action === 'search_idpag_candidates') {
            $after = $this->integer($input['after_idpag'] ?? 0, 0, 2147483647);
            $limit = $this->integer($input['limit'] ?? 25, 1, 50);
            $rows = $this->repository->candidates($web, $after, $limit);
            $hasMore = count($rows) > $limit;
            $rows = array_slice($rows, 0, $limit);
            return [
                'ok' => true, 'diagnostic_only' => true, 'candidates' => $rows,
                'next_after_idpag' => $hasMore ? (int) end($rows)['IDPAG'] : null,
                'classification' => 'REPEATED_ENROLLMENT_IDENTITY_NOT_DUPLICATE_PAYMENT',
                'creates_payments' => false, 'creates_invoices' => false,
            ];
        }
        if ($action !== 'inspect_idpag') throw SifException::validation('Unknown IDPAG inspection action');
        $idpag = $this->integer($input['idpag'] ?? null, 1, 2147483647);
        $snapshot = $this->repository->snapshot($web, $sif, $idpag);
        $truncated = [];
        foreach ($snapshot as $source => &$rows) {
            if (count($rows) > 200) $truncated[] = $source;
            $rows = array_slice($rows, 0, 200);
        }
        unset($rows);
        $findings = $this->findings($snapshot);
        return [
            'ok' => true, 'idpag' => $idpag, 'diagnostic_only' => true,
            'classification' => $truncated !== [] ? 'INCOMPLETE_SCOPE' : 'REVIEW_REQUIRED',
            'truncated_sources' => $truncated, 'findings' => $findings,
            'snapshot' => $snapshot, 'bank_settlement_verified' => false,
            'sources_atomic_together' => false, 'observed_at' => gmdate('c'),
            'creates_payments' => false, 'creates_invoices' => false,
        ];
    }

    /** Evidence flags, never an assertion that a shared IDPAG is a double charge. */
    private function findings(array $snapshot): array
    {
        $findings = [];
        if (count($snapshot['enrollments']) > 1) $findings[] = 'MULTIPLE_ENROLLMENTS_FOR_IDPAG';
        if ($snapshot['enrollments'] === []) $findings[] = 'WEB_ENROLLMENT_MISSING';
        $orders = [];
        $confirmed = 0;
        foreach ($snapshot['payments'] as $payment) {
            if ($payment['TIPUS_MOVIMENT'] !== 'CHARGE' || $payment['ESTAT'] !== 'CONFIRMED') continue;
            ++$confirmed;
            $order = (string) ($payment['DS_ORDER'] ?? '');
            if ($order !== '' && isset($orders[$order])) $findings[] = 'MULTIPLE_CONFIRMED_CHARGES_SAME_ORDER';
            $orders[$order] = true;
        }
        if ($confirmed > 1) $findings[] = 'MULTIPLE_CHARGES_MAY_BE_INSTALLMENTS_OR_REQUIRE_REVIEW';
        if ($confirmed === 0) $findings[] = 'NO_CONFIRMED_SIF_CHARGE_IN_SCOPE';
        // An in-flight Redsys attempt is evidence of activity, not proof of
        // a duplicate charge or bank settlement. Keep it visible for review.
        if ($confirmed === 0 && ($snapshot['intents'] ?? []) !== []) {
            $findings[] = 'REDSYS_INTENT_WITHOUT_CONFIRMED_CHARGE';
        }
        if ($snapshot['relations'] === []) $findings[] = 'SIF_RELATION_MISSING';
        return array_values(array_unique($findings));
    }

    private function integer(mixed $value, int $min, int $max): int
    {
        if ((!is_string($value) && !is_int($value))
            || filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => $min, 'max_range' => $max]]) === false) {
            throw SifException::validation('Invalid IDPAG inspection identifier or page');
        }
        return (int) $value;
    }
}
