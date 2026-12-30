<?php

declare(strict_types=1);
namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/** Commands name verified server evidence; the browser never supplies money or ownership. */
final class RefundRegistrationRequest
{
    public static function normalize(array $raw): array
    {
        $action = self::text($raw['action'] ?? null, 30, 'action');
        $fields = match ($action) {
            'preview_refund' => ['evidence_id', 'reason_code', 'reason', 'decision_ref'],
            'preview_pending_refund' => ['pending_case_id', 'source_sha256'],
            'confirm_refund' => ['case_id', 'preview_hash'],
            'refund_status', 'queue_refund_notice' => ['case_id'],
            default => throw SifException::validation('Unknown refund registration action'),
        };
        if (array_diff(array_keys($raw), ['action', ...$fields, ...($action==='preview_pending_refund'?['observation']:[])]) !== []) {
            throw SifException::validation('Unsupported refund registration field');
        }
        $out = ['action' => $action];
        foreach ($fields as $field) {
            $out[$field] = self::text($raw[$field] ?? null,
                $field === 'reason' ? 500 : ($field === 'decision_ref' ? 120 : 64), $field);
            if (in_array($field, ['evidence_id', 'case_id', 'preview_hash', 'source_sha256'], true)
                && !preg_match('/^[a-f0-9]{64}$/D', $out[$field])) {
                throw SifException::validation('Invalid refund registration identifier');
            }
        }
        if ($action === 'preview_pending_refund'
            && !preg_match('/^[0-9a-f]{8}-(?:[0-9a-f]{4}-){3}[0-9a-f]{12}$/D', $out['pending_case_id'])) {
            throw SifException::validation('Invalid pending refund case');
        }
        if($action==='preview_pending_refund'&&array_key_exists('observation',$raw))
            $out['observation']=PendingRefundCases::returnObservation($raw['observation']);
        if ($action === 'preview_refund') {
            if (!preg_match('/^[A-Z][A-Z0-9_]{1,63}$/D', $out['reason_code'])) {
                throw SifException::validation('Invalid refund registration reason code');
            }
            if (!preg_match('/^[A-Za-z0-9][A-Za-z0-9._:\/|\-]{0,119}$/D', $out['decision_ref'])
                || str_contains($out['decision_ref'], '://') || str_contains($out['decision_ref'], '..')) {
                throw SifException::validation('Use a private refund decision reference');
            }
        }
        return $out;
    }

    private static function text(mixed $value, int $limit, string $field): string
    {
        if (!is_string($value) || trim($value) === '' || !preg_match('//u', $value)
            || mb_strlen(trim($value), 'UTF-8') > $limit || preg_match('/[\x00-\x1f\x7f]/', $value)) {
            throw SifException::validation('Invalid refund registration field: ' . $field);
        }
        return trim($value);
    }
}
