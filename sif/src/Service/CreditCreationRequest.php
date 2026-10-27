<?php

declare(strict_types=1);
namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/** Only the proposal carries economic data; confirmation can only name its stored hash. */
final class CreditCreationRequest
{
    public static function normalize(array $input): array
    {
        $action = self::text($input, 'action', 30);
        $fields = match ($action) {
            'preview_credit' => ['uuid_factura_origen', 'uuid_factura_rectificativa', 'source_enrollment_id',
                'amount', 'holder_type', 'holder_name', 'holder_nif_cif', 'ownership_basis',
                'ownership_evidence_ref', 'consent_evidence_ref', 'reason', 'ownership_confirmed', 'consent_confirmed'],
            'confirm_credit' => ['case_id', 'preview_hash'],
            'credit_status' => ['case_id'],
            'review_credits' => [],
            'review_credit' => ['uuid_credit', 'review_after', 'review_evidence_ref'],
            default => throw SifException::validation('Unknown credit creation action'),
        };
        if (array_diff(array_keys($input), array_merge(['action'], $fields)) !== []) {
            throw SifException::validation('Unsupported credit creation field');
        }
        $out = ['action' => $action];
        foreach ($fields as $field) {
            if (in_array($field, ['ownership_confirmed', 'consent_confirmed'], true)) {
                if (($input[$field] ?? null) !== true) throw SifException::validation('Ownership and consent must be explicitly confirmed');
                $out[$field] = true;
            } elseif ($field === 'source_enrollment_id') {
                $value = $input[$field] ?? null;
                if ((!is_int($value) && !is_string($value)) || preg_match('/^[1-9][0-9]*$/D', (string) $value) !== 1
                    || filter_var($value, FILTER_VALIDATE_INT) === false) throw SifException::validation('Invalid credit source enrollment');
                $out[$field] = (int) $value;
            } elseif ($field === 'amount') {
                $out[$field] = ManualCliMoneyAmount::normalize($input[$field] ?? null);
            } else {
                $out[$field] = self::text($input, $field, $field === 'holder_name' ? 180 : ($field === 'reason' ? 500 : 120));
                if (str_starts_with($field, 'uuid_')) {
                    $out[$field] = strtolower($out[$field]);
                    if (preg_match('/^[0-9a-f]{8}-(?:[0-9a-f]{4}-){3}[0-9a-f]{12}$/D', $out[$field]) !== 1) throw SifException::validation('Invalid source UUID');
                }
                if (in_array($field, ['case_id', 'preview_hash'], true) && preg_match('/^[a-f0-9]{64}$/D', $out[$field]) !== 1) {
                    throw SifException::validation('Invalid credit proposal identity');
                }
                if (str_ends_with($field, '_evidence_ref') && (preg_match('/^[a-zA-Z0-9][a-zA-Z0-9._:\/|\-]{0,119}$/D', $out[$field]) !== 1
                    || str_contains($out[$field], '://') || str_contains($out[$field], '..'))) throw SifException::validation('Use a private evidence reference, not a URL or document contents');
            }
        }
        if ($action === 'preview_credit') {
            if (!in_array($out['holder_type'], ['PERSON', 'ENTITY'], true)
                || !in_array($out['ownership_basis'], ['DIRECT', 'THIRD_PARTY', 'ASSIGNMENT'], true)) throw SifException::validation('Invalid economic holder classification');
            $out['holder_nif_cif'] = strtoupper($out['holder_nif_cif']);
            if (mb_strlen($out['holder_nif_cif'], 'UTF-8') > 20) throw SifException::validation('Economic holder identifier is too long');
        }
        if ($action === 'review_credit') {
            $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $out['review_after']);
            if (!$date || $date->format('Y-m-d') !== $out['review_after'] || $out['review_after'] <= date('Y-m-d')) {
                throw SifException::validation('Next manual review must be a future date');
            }
        }
        return $out;
    }

    private static function text(array $data, string $key, int $max): string
    {
        $value = $data[$key] ?? null;
        if (!is_string($value) || trim($value) === '' || preg_match('//u', $value) !== 1
            || mb_strlen(trim($value), 'UTF-8') > $max || preg_match('/[\x00-\x1f\x7f]/', $value)) throw SifException::validation('Invalid credit field: ' . $key);
        return trim($value);
    }
}
