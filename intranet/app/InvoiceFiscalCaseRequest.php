<?php
declare(strict_types=1);

/** Browser DTO only. Fiscal facts and treatment are revalidated by canonical SIF. */
final class InvoiceFiscalCaseRequest
{
    public const MAX_BODY_BYTES = 65536;
    private const CAUSES = ['RECIPIENT_CORRECTION', 'RECTIFICATION', 'REGISTRATION_CANCELLATION',
        'REGISTRATION_SUBSANATION', 'NO_CHANGE_REVIEW', 'NEW_ORDINARY', 'BEFORE_PAYMENT', 'OTHER'];

    public static function normalize(stdClass $object): array
    {
        $input = get_object_vars($object);
        $action = $input['action'] ?? null;
        if (!is_string($action)) throw new InvalidArgumentException('Invalid fiscal action', 422);
        $fields = match ($action) {
            'propose_case' => ['action', 'operation_request_id', 'uuid_factura', 'cause', 'business_facts', 'legal_basis', 'details'],
            'confirm_case' => ['action', 'case_uuid', 'proposal_fingerprint', 'confirmed'],
            'case_status' => ['action', 'case_uuid'],
            default => throw new InvalidArgumentException('Unknown fiscal action', 422),
        };
        if (array_diff(array_keys($input), $fields) !== [] || array_diff($fields, array_keys($input)) !== []) {
            throw new InvalidArgumentException('Invalid fiscal request fields', 422);
        }
        if ($action === 'propose_case') {
            $invoice = self::uuid($input['uuid_factura']);
            if (!is_string($input['cause']) || !in_array($input['cause'], self::CAUSES, true)
                || !$input['details'] instanceof stdClass) {
                throw new InvalidArgumentException('Invalid fiscal case facts', 422);
            }
            return ['action' => $action, 'operation_request_id' => self::uuid($input['operation_request_id']),
                'uuid_factura' => $invoice, 'cause' => $input['cause'],
                'business_facts' => self::narrative($input['business_facts'], 4000),
                'legal_basis' => self::narrative($input['legal_basis'], 2000), 'details' => $input['details'],
                // These bindings belong to this adapter, never to browser JSON.
                'source_type' => 'INVOICE_REVIEW', 'source_id' => $invoice];
        }
        $result = ['action' => $action, 'case_uuid' => self::uuid($input['case_uuid'])];
        if ($action === 'confirm_case') {
            if (($input['confirmed'] ?? null) !== true || !is_string($input['proposal_fingerprint'])
                || preg_match('/^[a-f0-9]{64}$/D', $input['proposal_fingerprint']) !== 1) {
                throw new InvalidArgumentException('Explicit fiscal confirmation required', 422);
            }
            $result['proposal_fingerprint'] = $input['proposal_fingerprint'];
            $result['confirmed'] = true;
        }
        return $result;
    }

    private static function uuid(mixed $value): string
    {
        if (!is_string($value) || preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-[1-5][a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/Di', $value) !== 1) {
            throw new InvalidArgumentException('Invalid fiscal case identity', 422);
        }
        return strtolower($value);
    }

    private static function narrative(mixed $value, int $maximum): string
    {
        if (!is_string($value) || preg_match('//u', $value) !== 1
            || preg_match('/[\x{0000}-\x{0008}\x{000B}\x{000C}\x{000E}-\x{001F}\x{007F}-\x{009F}]/u', $value) === 1) {
            throw new InvalidArgumentException('Invalid fiscal narrative', 422);
        }
        $text = trim($value);
        $length = mb_strlen($text, 'UTF-8');
        if ($length < 12 || $length > $maximum) throw new InvalidArgumentException('Invalid fiscal narrative length', 422);
        return $text;
    }
}
