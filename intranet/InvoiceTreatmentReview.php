<?php
declare(strict_types=1);

/** Read-only adapter of the authorized UC-007 view. No fiscal decision logic. */
final class InvoiceTreatmentReview
{
    public static function uuid(mixed $value): string
    {
        if (!is_string($value) || preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-[1-5][a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/Di', $value) !== 1) {
            throw new InvalidArgumentException('Invalid invoice UUID', 422);
        }
        return strtolower($value);
    }

    public static function lookup(array $payload, callable $view): array
    {
        // No action, role, monetary value, facts or approval from the browser.
        if (array_keys($payload) !== ['uuid_factura']) {
            throw new InvalidArgumentException('Only invoice UUID is accepted', 422);
        }
        $uuid = self::uuid($payload['uuid_factura']);
        $response = $view($uuid);
        if (!is_array($response)) throw new RuntimeException('Invalid SIF response', 502);
        $status = $response['_http_status'] ?? 200;
        if ($status !== 200 || ($response['ok'] ?? null) !== true) {
            throw new RuntimeException('Invoice read failed', in_array($status, [401, 403, 404, 409], true) ? $status : 502);
        }
        $invoice = $response['invoice'] ?? null;
        if (!is_array($invoice) || !is_string($invoice['uuid_factura'] ?? null)
            || strtolower($invoice['uuid_factura']) !== $uuid) {
            throw new RuntimeException('Invoice response does not match request', 502);
        }
        $billing = is_array($invoice['billing'] ?? null) ? $invoice['billing'] : [];
        $totals = is_array($invoice['totals'] ?? null) ? $invoice['totals'] : [];
        $lines = [];
        foreach (is_array($response['lines'] ?? null) ? $response['lines'] : [] as $line) {
            if (!is_array($line)) continue;
            $lines[] = ['description' => self::text($line['CONCEPTE'] ?? null),
                'total' => self::text($line['TOTAL'] ?? null)];
        }
        $record = is_array($response['fiscal_record'] ?? null) ? $response['fiscal_record'] : [];
        $decision = is_array($response['fiscal_correction_decision'] ?? null)
            ? $response['fiscal_correction_decision'] : null;
        // Absence means "not exposed by this read API", never NO_FISCAL_EFFECT.
        $history = null;
        if ($decision !== null) {
            $classification = is_array($decision['classification'] ?? null) ? $decision['classification'] : [];
            $execution = is_array($decision['execution'] ?? null) ? $decision['execution'] : [];
            $history = [
                'event_uuid' => self::text($decision['event_uuid'] ?? null),
                'policy_version' => self::text($classification['policy_version'] ?? null),
                'decision' => self::text($classification['decision'] ?? null),
                'reason_code' => self::text($classification['reason_code'] ?? null),
                'invoice_type' => self::text($classification['invoice_type'] ?? null),
                'mode' => self::text($classification['rectification_mode'] ?? null),
                'occurred_at' => self::text($decision['occurred_at'] ?? null),
                'executed' => ($decision['executed'] ?? null) === true,
                'execution' => $execution === [] ? null : [
                    'uuid_invoice' => self::text($execution['uuid_factura_rectificativa'] ?? null),
                    'result' => self::text($execution['result'] ?? null),
                ],
            ];
        }
        return [
            'ok' => true,
            'invoice' => ['uuid' => $uuid, 'number' => self::text($invoice['num_visible'] ?? null),
                'issued_at' => self::text($invoice['data_emissio'] ?? null),
                'state' => self::text($invoice['estat_factura'] ?? null),
                'type' => self::text($invoice['tipus_factura'] ?? null),
                'billing' => ['name' => self::text($billing['name'] ?? null), 'nif' => self::text($billing['nif'] ?? null)],
                'total' => self::text($totals['total'] ?? null), 'currency' => null],
            'lines' => $lines,
            'fiscal_record' => ['state' => self::text($record['ESTAT_AEAT'] ?? null)],
            'decision' => $history,
            'review_state' => 'CLASSIFICATION_NOT_AVAILABLE',
            'capabilities' => ['request_proposal' => false, 'confirm_classification' => false],
        ];
    }

    private static function text(mixed $value): ?string
    {
        // Missing/redacted values stay unknown, never inferred from payment data.
        return is_string($value) || is_int($value) ? (string) $value : null;
    }
}
