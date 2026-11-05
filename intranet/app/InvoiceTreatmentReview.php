<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/InvoiceTreatmentContextProjection.php';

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

    public static function number(mixed $value): string
    {
        if (!is_string($value) || preg_match('//u', $value) !== 1
            || preg_match('/\p{Cc}/u', $value) === 1) {
            throw new InvalidArgumentException('Invalid invoice number', 422);
        }
        $number = strtoupper(trim($value));
        if ($number === '' || mb_strlen($number, 'UTF-8') > 40) {
            throw new InvalidArgumentException('Invalid invoice number', 422);
        }
        return $number;
    }

    public static function lookup(array $payload, callable $view, ?callable $search = null): array
    {
        // No action, role, monetary value, facts or approval from the browser.
        $keys = array_keys($payload);
        if ($keys !== ['uuid_factura'] && $keys !== ['num_visible']) {
            throw new InvalidArgumentException('Exactly one invoice criterion is required', 422);
        }
        $number = null;
        if ($keys === ['num_visible']) {
            $number = self::number($payload['num_visible']);
            if ($search === null) throw new RuntimeException('Invoice number lookup unavailable', 503);
            $uuid = self::findByNumber($number, $search);
        } else {
            $uuid = self::uuid($payload['uuid_factura']);
        }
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
        // A search summary is not authority to show a different or renamed view.
        // The second read also repeats the SIF per-invoice permission check.
        if ($number !== null && ($invoice['num_visible'] ?? null) !== $number) {
            throw new RuntimeException('Invoice number changed during lookup', 409);
        }
        $billing = is_array($invoice['billing'] ?? null) ? $invoice['billing'] : [];
        $totals = is_array($invoice['totals'] ?? null) ? $invoice['totals'] : [];
        $lines = self::lines($response['lines'] ?? null, $uuid);
        $record = self::fiscalRecord($response['fiscal_record'] ?? null, $uuid);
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
                'executed' => is_bool($decision['executed'] ?? null) ? $decision['executed'] : null,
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
                'payment_state' => self::text($invoice['estat_cobrament'] ?? null),
                // MINIMAL exposes the compatibility alias, not the full record.
                // Explicit null in the canonical field must remain unknown.
                'aeat_state' => self::text(array_key_exists('estat_aeat_factura', $invoice)
                    ? $invoice['estat_aeat_factura'] : ($invoice['estat_aeat'] ?? null)),
                'aeat_record_state' => self::text($invoice['estat_aeat_registre'] ?? null),
                // Preserve the canonical signal; no local comparison/classifier.
                'aeat_divergent' => is_bool($invoice['estat_aeat_divergent'] ?? null)
                    ? $invoice['estat_aeat_divergent'] : null,
                'type' => self::text($invoice['tipus_factura'] ?? null),
                // Job lifecycle exposed by UC-007, not a custody/ACL guarantee.
                'pdf_status' => is_string($invoice['pdf_status'] ?? null) ? $invoice['pdf_status'] : null,
                'billing' => ['name' => self::text($billing['name'] ?? null), 'nif' => self::text($billing['nif'] ?? null)],
                'total' => self::text($totals['total'] ?? null), 'currency' => null],
            'lines' => $lines,
            'fiscal_record' => $record,
            'decision' => $history,
            ...InvoiceTreatmentContextProjection::project($response, $uuid),
            'review_state' => 'CLASSIFICATION_NOT_AVAILABLE',
            'capabilities' => ['request_proposal' => false, 'confirm_classification' => false],
        ];
    }

    private static function lines(mixed $value, string $uuid): array
    {
        if ($value === null) return [];
        if (!is_array($value) || !array_is_list($value)) {
            throw new RuntimeException('Invalid invoice lines collection', 502);
        }
        $lines = [];
        foreach ($value as $line) {
            if (!is_array($line)) throw new RuntimeException('Invalid invoice line', 502);
            self::assertOwner($line['UUID_FACTURA'] ?? null, $uuid);
            $lines[] = ['description' => self::text($line['CONCEPTE'] ?? null),
                'total' => self::text($line['TOTAL'] ?? null)];
        }
        return $lines;
    }

    private static function fiscalRecord(mixed $value, string $uuid): array
    {
        if ($value === null) return ['availability' => 'NOT_EXPOSED',
            'state' => null, 'type' => null, 'created_at' => null, 'sent_at' => null];
        if (!is_array($value) || array_is_list($value)) {
            throw new RuntimeException('Invalid invoice fiscal record', 502);
        }
        self::assertOwner($value['UUID_FACTURA'] ?? null, $uuid);
        return ['availability' => 'ROW_EXPOSED',
            'state' => self::text($value['ESTAT_AEAT'] ?? null),
            'type' => self::text($value['TIPUS_REGISTRE'] ?? null),
            'created_at' => self::text($value['DATE_CREATED'] ?? null),
            'sent_at' => self::text($value['DATE_SENT'] ?? null)];
    }

    private static function assertOwner(mixed $value, string $uuid): void
    {
        try { $owner = self::uuid($value); }
        catch (InvalidArgumentException $error) {
            throw new RuntimeException('Invalid invoice detail owner', 502, $error);
        }
        if ($owner !== $uuid) throw new RuntimeException('Invoice detail belongs to another invoice', 502);
    }

    private static function findByNumber(string $number, callable $search): string
    {
        $matches = $search($number);
        if (!is_array($matches)) throw new RuntimeException('Invalid invoice search response', 502);
        $status = $matches['_http_status'] ?? null;
        if ($status !== 200 || ($matches['ok'] ?? null) !== true) {
            throw new RuntimeException('Invoice search failed', in_array($status, [401, 403, 404, 409], true) ? $status : 502);
        }
        $results = $matches['results'] ?? null;
        if (!is_array($results) || !array_is_list($results)
            || !is_int($matches['count'] ?? null) || $matches['count'] !== count($results)
            || !is_bool($matches['has_more'] ?? null)) {
            throw new RuntimeException('Incomplete invoice search response', 502);
        }
        if ($matches['has_more'] || $matches['count'] > 1) {
            throw new RuntimeException('Invoice number requires disambiguation', 409);
        }
        if ($matches['count'] === 0) throw new RuntimeException('Invoice not found', 404);
        $candidate = $results[0];
        if (!is_array($candidate)) throw new RuntimeException('Invalid invoice search candidate', 502);
        try {
            $uuid = self::uuid($candidate['uuid_factura'] ?? null);
        } catch (InvalidArgumentException $error) {
            throw new RuntimeException('Invalid invoice search identity', 502, $error);
        }
        if (($candidate['num_visible'] ?? null) !== $number) {
            throw new RuntimeException('Invoice search number does not match request', 409);
        }
        return $uuid;
    }

    private static function text(mixed $value): ?string
    {
        // Missing/redacted values stay unknown, never inferred from payment data.
        return is_string($value) || is_int($value) ? (string) $value : null;
    }
}
