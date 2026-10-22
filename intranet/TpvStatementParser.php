<?php

declare(strict_types=1);

/**
 * Promoted/adapted from codi-drive/intranet-actual/ajax/alumnes/analitzarFitxerTPV.php
 * (eb105544b12a77c7d52750dc07b5c8d64a77b3e0). No SQL, floats or personal fields.
 * Positional 13-column historical Redsys export; NOT proof of bank settlement.
 */
final class TpvStatementParser
{
    public const VERSION = 'REDSYS13-EXACT-V3';
    // Strict positional profile from the documented 13-column fixture.
    // Unknown bank-export variants must be revalidated, never guessed.
    private const HEADER = [
        'FECHA', 'HORA', 'TERMINAL', 'TIPO', 'PEDIDO', 'ESTADO',
        'IMPORTE', 'MONEDA', 'EUROS', 'TITULAR', 'CONCEPTO', 'DEVUELTO', 'EXTRA',
    ];
    public const MAX_BYTES = 5242880;
    public const MAX_ROWS = 5000;

    public function parse(string $bytes): array
    {
        if ($bytes === '' || strlen($bytes) > self::MAX_BYTES || str_contains($bytes, "\0")) {
            throw new InvalidArgumentException('CSV TPV buit, massa gran o binari', 422);
        }
        if (!mb_check_encoding($bytes, 'UTF-8')) {
            $bytesUtf8 = mb_convert_encoding($bytes, 'UTF-8', 'Windows-1252');
        } else {
            $bytesUtf8 = $bytes;
        }
        $stream = fopen('php://temp', 'w+b');
        if ($stream === false) throw new RuntimeException('No es pot llegir el CSV', 503);
        fwrite($stream, preg_replace('/^\xEF\xBB\xBF/', '', $bytesUtf8));
        rewind($stream);
        $rows = [];
        $ignored = [];
        $record = 0;
        try {
            while (($fields = fgetcsv($stream, 0, ';', '"', '')) !== false) {
                ++$record;
                if ($fields === [null]) continue;
                if ($record > self::MAX_ROWS + 1) {
                    throw new InvalidArgumentException('Màxim 5.000 registres TPV', 422);
                }
                // A trailing separator is the 13th column in the source export.
                if (count($fields) !== 13) {
                    throw new InvalidArgumentException('El CSV TPV ha de tenir 13 columnes a cada registre', 422);
                }
                if ($record === 1) {
                    // Names and order matter: otherwise positional fields could be misread as money.
                    $header = array_map(fn ($field): string => $this->ascii(trim((string) $field)), $fields);
                    if ($header !== self::HEADER) {
                        throw new InvalidArgumentException('Capçalera TPV incompatible amb REDSYS13-EXACT-V3', 422);
                    }
                    continue;
                }
                $status = $this->ascii(trim($fields[5]));
                if (in_array($status, ['DENEGADA', 'CANCELADA', 'SIN FINALIZAR', 'NO AUTORIZADA'], true)) {
                    $ignored[] = ['source_line' => $record, 'reason' => 'NOT_AUTHORIZED'];
                    continue;
                }
                if ($status !== 'AUTORIZADA') {
                    throw new InvalidArgumentException('Estat TPV no reconegut al registre ' . $record, 422);
                }
                $type = match ($this->ascii(trim($fields[3]))) {
                    'AUTORIZACION' => 'CHARGE',
                    'DEVOLUCION' => 'REFUND',
                    default => throw new InvalidArgumentException('Tipus TPV no reconegut al registre ' . $record, 422),
                };
                $order = trim($fields[4]);
                if (!preg_match('/^[A-Za-z0-9]{1,40}$/D', $order)) {
                    throw new InvalidArgumentException('Comanda TPV no vàlida al registre ' . $record, 422);
                }
                $dateText = trim($fields[0]);
                $date = DateTimeImmutable::createFromFormat('!d/m/Y', $dateText);
                if ($date === false || $date->format('d/m/Y') !== $dateText) {
                    throw new InvalidArgumentException('Data TPV no vàlida al registre ' . $record, 422);
                }
                // This positional profile may be reconciled only in EUR.
                // Comparing converted "Euros" without validating original
                // currency and amount could manufacture a false MATCHED.
                $currency = $this->ascii(trim((string) $fields[7]));
                if ($currency !== 'EUR') {
                    throw new InvalidArgumentException('Moneda TPV fora del perfil EUR al registre ' . $record, 422);
                }
                $originalAmount = $this->money($fields[6]);
                $euroAmount = $this->money($fields[8]);
                if ($originalAmount !== $euroAmount) {
                    throw new InvalidArgumentException('Imports TPV incoherents al registre ' . $record, 422);
                }
                $rows[] = [
                    'source_line' => $record, 'ds_order' => $order,
                    'movement_type' => $type, 'amount' => $euroAmount,
                    'movement_date' => $date->format('Y-m-d'),
                ];
            }
        } finally {
            fclose($stream);
        }
        if ($record < 2 || $rows === []) {
            throw new InvalidArgumentException('No hi ha moviments autoritzats conciliables', 422);
        }
        return [
            'parser_version' => self::VERSION, 'input_hash' => hash('sha256', $bytes),
            'rows' => $rows, 'ignored_rows' => $ignored,
            'source_records' => $record - 1,
        ];
    }

    private function ascii(string $text): string
    {
        $normalized = iconv('UTF-8', 'ASCII//TRANSLIT', $text);
        if ($normalized === false) throw new InvalidArgumentException('Text TPV no vàlid', 422);
        return strtoupper($normalized);
    }

    private function money(string $text): string
    {
        $raw = trim($text);
        // Reject ambiguous/malformed grouping rather than guessing at a total.
        if (preg_match('/^(?:0|[1-9][0-9]{0,9})(?:[.,][0-9]{1,2})?$/D', $raw)) {
            $raw = str_replace(',', '.', $raw);
        } elseif (preg_match('/^[1-9][0-9]{0,2}(?:\.[0-9]{3})+,[0-9]{2}$/D', $raw)) {
            $raw = str_replace(',', '.', str_replace('.', '', $raw));
        } else {
            throw new InvalidArgumentException('Import TPV no vàlid; calen cèntims exactes', 422);
        }
        [$whole, $fraction] = array_pad(explode('.', $raw), 2, '');
        if (strlen($whole) > 10 || ($whole === '0' && (int) str_pad($fraction, 2, '0') === 0)) {
            throw new InvalidArgumentException('Import TPV fora de rang', 422);
        }
        return $whole . '.' . str_pad($fraction, 2, '0');
    }
}
