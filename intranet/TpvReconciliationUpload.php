<?php

declare(strict_types=1);

require_once __DIR__ . '/TpvStatementParser.php';
require_once __DIR__ . '/TpvStatementEvidenceStore.php';

final class TpvReconciliationUpload
{
    public function __construct(private TpvStatementParser $parser, private TpvStatementEvidenceStore $store) {}

    public function process(string $bytes, string $reviewId, callable $send): array
    {
        if (!preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/D', $reviewId)) {
            throw new InvalidArgumentException('Identificador de revisió no vàlid', 422);
        }
        $parsed = $this->parser->parse($bytes);
        $hash = $this->store->put($bytes);
        if (!hash_equals($parsed['input_hash'], $hash)) throw new RuntimeException('Empremta TPV inconsistent', 503);
        $response = $send([
            'action' => 'reconcile_tpv_file', 'input_hash' => $hash,
            'idempotency_key' => 'TPV|' . TpvStatementParser::VERSION . '|' . $hash . '|' . $reviewId,
            'correlation_id' => 'TPV|' . substr(hash('sha256', $hash . $reviewId), 0, 48),
            'rows' => $parsed['rows'],
        ]);
        $status = is_array($response) ? ($response['_http_status'] ?? 0) : 0;
        if (!is_int($status) || $status < 200 || $status >= 300 || ($response['ok'] ?? false) !== true
            || ($response['status'] ?? '') !== 'COMPLETED'
            || ($response['creates_payments'] ?? null) !== false || ($response['creates_invoices'] ?? null) !== false) {
            $errorStatus = is_int($status) && in_array($status, [401, 403, 409, 422, 503], true) ? $status : 502;
            throw new RuntimeException('El SIF no ha confirmat la conciliació; conserveu la mateixa revisió per reintentar', $errorStatus);
        }
        // A HTTP 200 / COMPLETED marker alone is not an auditable diagnosis.
        // Verify the returned immutable run, per-row identity and full summary.
        // Never show a successful review for a partial or mismatched response.
        $this->assertDiagnosticCompletion($response, $parsed['rows']);
        unset($response['_http_status']);
        return $response + [
            'input_hash' => $hash, 'parser_version' => TpvStatementParser::VERSION,
            'ignored_rows' => $parsed['ignored_rows'], 'evidence_custodied' => true,
            'bank_settlement_verified' => false,
        ];
    }
    /** Client-side receipt validation; no payment, invoice or bank-side mutation. */
    private function assertDiagnosticCompletion(array $response, array $sourceRows): void
    {
        $fail = static function (): never {
            throw new RuntimeException(
                'El SIF ha retornat un diagnòstic incomplet; conserveu la mateixa revisió per recuperar-lo',
                502
            );
        };
        $run = $response['uuid_run'] ?? null;
        $summary = $response['summary'] ?? null;
        $items = $response['items'] ?? null;
        if (!is_string($run)
            || preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/D', $run) !== 1
            || !is_bool($response['idempotency_reused'] ?? null)
            || !is_array($summary) || !is_array($items) || !array_is_list($items)
            || count($items) !== count($sourceRows)) {
            $fail();
        }

        $counts = ['rows' => count($sourceRows), 'matched' => 0,
            'pending' => 0, 'conflicts' => 0, 'missing_source' => 0];
        foreach ($items as $index => $item) {
            $source = $sourceRows[$index];
            $difference = is_array($item) ? ($item['difference'] ?? null) : null;
            if (!is_array($item) || !is_array($difference)
                || !is_string($item['SOURCE_REFERENCE'] ?? null)
                || !hash_equals($source['ds_order'], $item['SOURCE_REFERENCE'])
                || !is_int($difference['source_line'] ?? null)
                || $difference['source_line'] !== $source['source_line']
                || ($difference['movement_type'] ?? null) !== $source['movement_type']
                || ($difference['amount'] ?? null) !== $source['amount']
                || ($difference['movement_date'] ?? null) !== $source['movement_date']) {
                $fail();
            }
            switch ($item['RESULT'] ?? null) {
                case 'MATCHED': ++$counts['matched']; break;
                case 'PENDING': ++$counts['pending']; break;
                case 'CONFLICT': ++$counts['conflicts']; break;
                case 'MISSING_SOURCE': ++$counts['missing_source']; break;
                default: $fail();
            }
        }
        foreach ($counts as $key => $value) {
            if (!is_int($summary[$key] ?? null) || $summary[$key] !== $value) {
                $fail();
            }
        }
    }
}
