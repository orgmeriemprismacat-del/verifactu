<?php
declare(strict_types=1);

/** CUR-010: optional read-only cancellation preview, not a required UI step. No mutation port. */
final class CourseCancellationPreview
{
    private const BLOCKERS = [
        'COURSE_TRANSITION_FENCE_AND_OWNER_TRACE',
        'TRANSITIONAL_CANCELLATION_2113',
        'SHARED_FUND_RESERVATION_2181_2182',
        'PAY_REVOCATION_AND_LATE_CALLBACK',
        'FISCAL_REVIEW_2177',
        'PAYER_ATTRIBUTION_2179',
        'NOTIFICATION_OUTBOX_AND_RECOVERY',
        'HTTP_ACL_CSRF_AND_RUNTIME_VALIDATION',
    ];

    /** Only server-derived read model; never hydrate from request JSON. */
    public static function build(array $source): array
    {
        $edition = $source['edition'] ?? null;
        if (!is_array($edition) || !is_string($edition['key'] ?? null) || $edition['key'] === ''
            || !is_string($edition['state'] ?? null)) {
            throw new InvalidArgumentException('Edició absent o ambigua', 409);
        }
        foreach (['rooms', 'legacy_rooms', 'tutors', 'future_editions', 'enrollments'] as $name) {
            if (!isset($source[$name]) || !is_array($source[$name])) {
                throw new InvalidArgumentException('Inventari incomplet: ' . $name, 409);
            }
        }
        $rows = [];
        foreach ($source['enrollments'] as $row) {
            // Legacy deleted/discarded enrollment: no census, money hints or fingerprint.
            if (is_array($row) && is_string($row['state']??null) && strtoupper($row['state'])==='D') continue;
            if (!is_array($row) || !is_int($row['id'] ?? null) || $row['id'] < 1
                || isset($rows[$row['id']]) || !is_string($row['state'] ?? null)
                || !is_int($row['web_paid_cents'] ?? null) || $row['web_paid_cents'] < 0
                || !is_int($row['web_due_cents'] ?? null) || $row['web_due_cents'] < 0
                || !is_bool($row['invoice_hint'] ?? null) || !is_bool($row['payment_link_hint'] ?? null)) {
                throw new InvalidArgumentException('Matrícula duplicada o evidència WEB inconsistent', 409);
            }
            // Preserve the original pre-start selection. Other open states are review only.
            $active = $row['state'] === '0';
            $closed = in_array($row['state'], ['X','C'], true);
            $rows[$row['id']] = [
                'id' => $row['id'], 'state' => $row['state'],
                'academic_action' => $active ? 'CANCEL_VIA_CANONICAL_SERVICE' : ($closed ? 'PRESERVE_CLOSED' : 'REVIEW'),
                'web_paid_cents' => $row['web_paid_cents'], 'web_due_cents' => $row['web_due_cents'],
                'invoice_hint' => $row['invoice_hint'], 'payment_link_hint' => $row['payment_link_hint'],
                // WEB hints cannot prove available money, ownership or absence of invoices.
                'economic_action' => 'READ_SIF_AND_REVIEW',
                'fiscal_action' => 'CHECK_COVERAGE',
                'available_cents' => null,
            ];
            if (array_key_exists('commercial_owner',$row)) {
                if (!in_array($row['commercial_owner'],['ORDINARY','PACK','GRUP','USOC','REGAL','AMBIGUOUS_COMMERCIAL_OWNER',
                    'SHARED_RECEIPT_REVIEW','CERTIFICATE_REVIEW','UNVERIFIED_COMMERCIAL_OWNER'],true))
                    throw new InvalidArgumentException('CUR010 owner classification unavailable',409);
                $rows[$row['id']]['commercial_owner']=$row['commercial_owner'];
            }
        }
        ksort($rows, SORT_NUMERIC);
        $items = array_values($rows);
        $counts = ['enrollments' => count($items), 'academic_cancellations' => 0, 'closed' => 0,
            'review' => 0, 'web_paid_hints' => 0, 'invoice_hints' => 0, 'payment_link_hints' => 0];
        foreach ($items as $item) {
            $counts[match ($item['academic_action']) {
                'CANCEL_VIA_CANONICAL_SERVICE' => 'academic_cancellations',
                'PRESERVE_CLOSED' => 'closed', default => 'review'
            }]++;
            $counts['web_paid_hints'] += (int) ($item['web_paid_cents'] > 0);
            $counts['invoice_hints'] += (int) $item['invoice_hint'];
            $counts['payment_link_hints'] += (int) $item['payment_link_hint'];
        }
        // Keep only display-safe structured source (no email addresses, DNI or bank data).
        $snapshot = ['edition' => $edition, 'rooms' => $source['rooms'], 'legacy_rooms' => $source['legacy_rooms'],
            'tutors' => $source['tutors'], 'future_editions' => $source['future_editions'],
            'future_editions_status' => $source['future_editions_status'] ?? 'UNVERIFIED',
            'enrollments' => $items, 'counts' => $counts, 'blockers' => self::BLOCKERS];
        if (isset($source['notice_tutors'])) $snapshot['notice_scope_hash']=hash('sha256',json_encode($source['notice_tutors'],JSON_THROW_ON_ERROR));
        return $snapshot + ['fingerprint' => hash('sha256', json_encode($snapshot, JSON_THROW_ON_ERROR)),
            'execution_allowed' => false, 'status' => 'PREVIEW_ONLY'];
    }

    /** Caller MUST enforce POST, session ACL WRITE, origin and CSRF before invoking.
     * Always re-read server source. Explicit confirmation is NOT an execution authorization. */
    public static function confirm(array $freshSource, ?string $fingerprint, bool $explicit): array
    {
        if (!$explicit) { throw new RuntimeException('Cal confirmació expressa', 422); }
        $fresh = self::build($freshSource);
        if ($fingerprint !== null && !hash_equals($fresh['fingerprint'], $fingerprint)) {
            throw new RuntimeException('Impacte modificat; cal revisar una nova vista prèvia', 409);
        }
        return ['status' => 'BLOCKED_DEPENDENCIES', 'http_status' => 503,
            'execution_allowed' => false, 'blockers' => self::BLOCKERS,
            'fingerprint' => $fresh['fingerprint']];
    }

    /** Stable per-enrollment correlation key; canonical owner must persist root operation id BEFORE any effect. */
    public static function childKey(string $operationId, int $enrollmentId): string
    {
        if (!preg_match('/^[A-Za-z0-9._:-]{1,80}$/D', $operationId) || $enrollmentId < 1) {
            throw new InvalidArgumentException('Identitat de recuperació no vàlida', 422);
        }
        return 'CUR010-' . hash('sha256', $operationId . ':' . $enrollmentId);
    }
}
