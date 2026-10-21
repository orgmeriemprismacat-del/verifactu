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
            $after = $this->idpagIdentifier($input['after_idpag'] ?? 0, true);
            $limit = $this->integer($input['limit'] ?? 25, 1, 50);
            $rows = $this->repository->candidates($web, $after, $limit);
            $hasMore = count($rows) > $limit;
            $rows = array_slice($rows, 0, $limit);
            // Browser JSON numbers above 2^53-1 are rounded. Normalize
            // every returned candidate identity as well as the cursor.
            foreach ($rows as &$candidate) {
                $candidate['IDPAG'] = $this->idpagIdentifier($candidate['IDPAG'] ?? null, false);
            }
            unset($candidate);
            return [
                'ok' => true, 'diagnostic_only' => true, 'candidates' => $rows,
                'next_after_idpag' => $hasMore
                    ? $this->idpagIdentifier(end($rows)['IDPAG'] ?? null, false) : null,
                'classification' => 'REPEATED_ENROLLMENT_IDENTITY_NOT_DUPLICATE_PAYMENT',
                'creates_payments' => false, 'creates_invoices' => false,
            ];
        }
        if ($action !== 'inspect_idpag') throw SifException::validation('Unknown IDPAG inspection action');
        $idpag = $this->idpagIdentifier($input['idpag'] ?? null, false);
        $snapshot = $this->repository->snapshot($web, $sif, $idpag);
        // The inspected identity also travels in WEB enrollment rows;
        // never emit a lossy JSON number for the same IDPAG.
        foreach ($snapshot['enrollments'] as &$enrollment) {
            $enrollment['IDPAG'] = $this->idpagIdentifier($enrollment['IDPAG'] ?? null, false);
        }
        unset($enrollment);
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

    /**
     * WEB.idpag_sequence uses BIGINT UNSIGNED. Keep exact decimal identifiers
     * and cursors above JavaScript MAX_SAFE_INTEGER or PHP_INT_MAX as strings,
     * never floats or truncated JSON numbers.
     */
    private function idpagIdentifier(mixed $value, bool $allowZero): int|string
    {
        if (!is_string($value) && !is_int($value)) {
            throw SifException::validation('Invalid IDPAG inspection identifier or page');
        }
        $text = (string) $value;
        $max = '18446744073709551615';
        if (preg_match('/^(0|[1-9][0-9]{0,19})$/D', $text) !== 1
            || (!$allowZero && $text === '0')
            || strlen($text) > strlen($max)
            || (strlen($text) === strlen($max) && strcmp($text, $max) > 0)) {
            throw SifException::validation('Invalid IDPAG inspection identifier or page');
        }
        $phpMax = (string) PHP_INT_MAX;
        $jsSafeMax = '9007199254740991';
        $safeMax = strlen($phpMax) < strlen($jsSafeMax)
            || (strlen($phpMax) === strlen($jsSafeMax)
                && strcmp($phpMax, $jsSafeMax) < 0)
            ? $phpMax : $jsSafeMax;
        return strlen($text) < strlen($safeMax)
            || (strlen($text) === strlen($safeMax)
                && strcmp($text, $safeMax) <= 0)
            ? (int) $text
            : $text;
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
