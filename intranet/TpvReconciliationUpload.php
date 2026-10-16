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
        unset($response['_http_status']);
        return $response + [
            'input_hash' => $hash, 'parser_version' => TpvStatementParser::VERSION,
            'ignored_rows' => $parsed['ignored_rows'], 'evidence_custodied' => true,
            'bank_settlement_verified' => false,
        ];
    }
}
