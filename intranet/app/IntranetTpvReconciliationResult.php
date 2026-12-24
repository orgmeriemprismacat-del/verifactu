<?php
declare(strict_types=1);
final class IntranetTpvReconciliationResult
{
    public static function project(array $reply, array $payload): array
    {
        if (($reply['_http_status'] ?? 0) !== 200 || ($reply['ok'] ?? false) !== true || ($reply['status'] ?? '') !== 'COMPLETED' || ($reply['creates_payments'] ?? null) !== false || ($reply['creates_invoices'] ?? null) !== false || !is_array($reply['items'] ?? null) || !is_string($reply['uuid_run'] ?? null)) {
            throw new RuntimeException('Resposta de conciliació no confirmada.', 502);
        }
        $expected = array_column($payload['rows'], 'ds_order', 'source_line');
        $items = [];
        foreach ($reply['items'] as $item) {
            $line = $item['difference']['source_line'] ?? null;
            $status = $item['RESULT'] ?? null;
            if (!is_int($line) || !isset($expected[$line]) || isset($items[$line]) || $expected[$line] !== ($item['SOURCE_REFERENCE'] ?? null) || !in_array($status, ['MATCHED','PENDING','MISSING_SOURCE','CONFLICT'], true)) {
                throw new RuntimeException('Resultat de conciliació inconsistent.', 502);
            }
            $items[$line] = ['record'=>$line, 'status'=>$status, 'difference_code'=>$item['DIFFERENCE_CODE'] ?? null, 'resolution_action'=>$item['RESOLUTION_ACTION'] ?? null];
        }
        if (count($items) !== count($expected)) throw new RuntimeException('Resultat de conciliació incomplet.', 502);
        return ['uuid_run'=>$reply['uuid_run'], 'items'=>array_values($items), 'idempotency_reused'=>($reply['idempotency_reused'] ?? false) === true];
    }
}
