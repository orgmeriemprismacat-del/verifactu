<?php
declare(strict_types=1);

/** Prepara el contracte UC-086 sense executar peticions ni escriptures. */
final class IntranetTpvReconciliationInput
{
    public static function build(array $parsed, string $attemptId): array
    {
        if (!preg_match('/^[a-f0-9]{32}$/D', $attemptId)) {
            throw new InvalidArgumentException('Identificador d’intent no vàlid.');
        }
        $rows = []; $seen = []; $excluded = [];
        foreach ($parsed['rows'] as $row) {
            if ($row['status'] !== 'PARSED') { $excluded[] = $row; continue; }
            $line = $row['record']; $cents = $row['eur_cents'];
            $type = ['AUTHORIZATION'=>'CHARGE', 'REFUND'=>'REFUND'][$row['type']] ?? null;
            if (!is_int($line) || $line < 1 || isset($seen[$line]) || !is_int($cents) || $cents <= 0 || $type === null) {
                throw new InvalidArgumentException('Moviment CSV no vàlid.');
            }
            $seen[$line] = true;
            $rows[] = ['source_line'=>$line, 'ds_order'=>$row['order'], 'movement_type'=>$type,
                'amount'=>sprintf('%d.%02d', intdiv($cents, 100), $cents % 100), 'movement_date'=>$row['date']];
        }
        // No dividir automàticament: cada petició SIF és una execució durable independent.
        if (count($rows) > 5000) throw new InvalidArgumentException('UC-086 admet fins a 5.000 moviments per execució.');
        if (!$rows) return ['payload'=>null, 'excluded'=>$excluded];
        $hash = hash('sha256', json_encode($rows, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
        return ['payload'=>['action'=>'reconcile_tpv_file', 'input_hash'=>$hash,
            'idempotency_key'=>'tpv-csv-v1-'.$attemptId.'-'.$hash, 'correlation_id'=>'tpv-csv-'.$attemptId, 'rows'=>$rows], 'excluded'=>$excluded];
    }
}
