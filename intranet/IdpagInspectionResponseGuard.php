<?php

declare(strict_types=1);

/**
 * Read-only UC-025a channel receipt: a 200/ok marker is not a complete diagnosis.
 * Reject partial, contradictory or accidentally sensitive SIF responses before
 * they are sent to the INTRANET browser. Never mutates a SIF response.
 */
final class IdpagInspectionResponseGuard
{
    private const SOURCES = [
        'enrollments', 'intents', 'jobs', 'payments', 'notifications',
        'signed_evidence', 'relations', 'allocations', 'receipt_claims',
    ];
    private const FORBIDDEN_FIELDS = [
        'SNAPSHOT_JSON', 'LAST_ERROR', 'RESULT_JSON', 'RECEIPT_KEY',
        'PAYLOAD', 'PAYLOAD_JSON', 'RAW_PAYLOAD', 'RAW_BODY',
    ];

    public static function validate(array $response, array $request): void
    {
        self::check(
            ($response['ok'] ?? null) === true
            && ($response['diagnostic_only'] ?? null) === true
            && ($response['creates_payments'] ?? null) === false
            && ($response['creates_invoices'] ?? null) === false
        );

        $action = $request['action'] ?? null;
        if ($action === 'search_idpag_candidates') {
            self::validateCandidates($response, $request);
        } elseif ($action === 'inspect_idpag') {
            self::validateSnapshot($response, $request);
        } else {
            self::fail();
        }
    }

    private static function validateCandidates(array $response, array $request): void
    {
        $rows = $response['candidates'] ?? null;
        $limit = $request['limit'] ?? null;
        $cursor = self::idpag($request['after_idpag'] ?? 0, true);
        self::check(is_int($limit) && $limit >= 1 && $limit <= 50);
        self::check(is_array($rows) && array_is_list($rows) && count($rows) <= $limit);
        self::check(($response['classification'] ?? null)
            === 'REPEATED_ENROLLMENT_IDENTITY_NOT_DUPLICATE_PAYMENT');
        self::check(!isset($response['snapshot']));

        foreach ($rows as $row) {
            self::check(is_array($row));
            $current = self::idpag($row['IDPAG'] ?? null);
            self::check(self::compare($current, $cursor) > 0);
            $count = $row['ENROLLMENT_COUNT'] ?? null;
            self::check((is_string($count) || is_int($count))
                && preg_match('/^[1-9][0-9]*$/D', (string) $count) === 1
                && self::compare((string) $count, '2') >= 0);
            $cursor = $current;
        }

        $next = $response['next_after_idpag'] ?? null;
        if ($next !== null) {
            self::check($rows !== [] && self::idpag($next) === $cursor);
        }
    }

    private static function validateSnapshot(array $response, array $request): void
    {
        $requested = self::idpag($request['idpag'] ?? null);
        self::check(self::idpag($response['idpag'] ?? null) === $requested);
        self::check(($response['bank_settlement_verified'] ?? null) === false
            && ($response['sources_atomic_together'] ?? null) === false);
        $snapshot = $response['snapshot'] ?? null;
        $findings = $response['findings'] ?? null;
        $truncated = $response['truncated_sources'] ?? null;
        self::check(is_array($snapshot) && is_array($findings) && array_is_list($findings)
            && is_array($truncated) && array_is_list($truncated));
        foreach ($findings as $finding) {
            self::check(is_string($finding) && $finding !== '');
        }
        foreach ($truncated as $source) {
            self::check(is_string($source) && in_array($source, self::SOURCES, true));
        }
        self::check(count($truncated) === count(array_unique($truncated)));
        self::check(($response['classification'] ?? null)
            === ($truncated === [] ? 'REVIEW_REQUIRED' : 'INCOMPLETE_SCOPE'));

        foreach (self::SOURCES as $source) {
            $rows = $snapshot[$source] ?? null;
            self::check(is_array($rows) && array_is_list($rows) && count($rows) <= 200);
            foreach ($rows as $row) {
                self::check(is_array($row));
                foreach (self::FORBIDDEN_FIELDS as $field) {
                    self::check(!array_key_exists($field, $row));
                }
                if ($source === 'enrollments') {
                    self::check(self::idpag($row['IDPAG'] ?? null) === $requested);
                }
            }
        }
    }

    private static function idpag(mixed $value, bool $allowZero = false): string
    {
        self::check(is_string($value) || is_int($value));
        $text = (string) $value;
        $max = '18446744073709551615';
        self::check(preg_match('/^(0|[1-9][0-9]{0,19})$/D', $text) === 1
            && ($allowZero || $text !== '0')
            && self::compare($text, $max) <= 0);
        return $text;
    }

    private static function compare(string $left, string $right): int
    {
        return strlen($left) <=> strlen($right) ?: strcmp($left, $right);
    }

    private static function check(bool $condition): void
    {
        if (!$condition) {
            self::fail();
        }
    }

    private static function fail(): never
    {
        throw new RuntimeException('Resposta de diagnòstic IDPAG incompleta', 502);
    }
}
