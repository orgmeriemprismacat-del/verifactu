<?php
declare(strict_types=1);

/** Lectura i validació estructural. No consulta ni modifica cap BD. */
final class IntranetTpvCsvReader
{
    private const MAX_BYTES = 10000000;
    private const MAX_ROWS = 50000;
    private const HEADER = ['Fecha','Hora','Nº de terminal','Tipo operación','Número de pedido','Resultado operación y código','Importe','Moneda','Importe Euros','Titular','Descripción','Importe devuelto'];

    public static function read(string $path): array
    {
        $size = is_file($path) ? filesize($path) : false;
        if ($size === false || $size === 0 || $size > self::MAX_BYTES) {
            throw new InvalidArgumentException('Mida del CSV no vàlida.');
        }
        $raw = file_get_contents($path);
        if ($raw === false || strpos($raw, "\0") !== false) {
            throw new InvalidArgumentException('CSV no vàlid.');
        }
        if (substr($raw, 0, 3) === "\xEF\xBB\xBF") $raw = substr($raw, 3);
        if (!preg_match('//u', $raw)) {
            $raw = iconv('Windows-1252', 'UTF-8', $raw);
            if ($raw === false) throw new InvalidArgumentException('Codificació no vàlida.');
        }
        $stream = fopen('php://temp', 'w+b');
        if ($stream === false) throw new RuntimeException('No es pot llegir el CSV.');
        try {
            fwrite($stream, $raw);
            rewind($stream);
            $header = fgetcsv($stream, 0, ';', '"', '');
            if (!is_array($header) || !self::widthValid($header) || array_map(static fn($v): string => trim((string)$v), array_slice($header, 0, 12)) !== self::HEADER) {
                throw new InvalidArgumentException('Capçalera CSV inesperada.');
            }
            $rows = []; $number = 1;
            while (($fields = fgetcsv($stream, 0, ';', '"', '')) !== false) {
                ++$number;
                if ($number > self::MAX_ROWS + 1) throw new InvalidArgumentException('Massa registres.');
                if ($fields === [null]) continue;
                $rows[] = self::parse($fields, $number);
            }
            return ['header' => $header, 'rows' => $rows];
        } finally { fclose($stream); }
    }

    private static function widthValid(array $fields): bool
    {
        return count($fields) === 12 || (count($fields) === 13 && trim((string)$fields[12]) === '');
    }

    private static function cents(string $value): ?int
    {
        $value = trim($value);
        // Sense separadors de milers: els formats ambigus requereixen revisió.
        if (!preg_match('/^(-?)([0-9]{1,9})(?:[,.]([0-9]{1,2}))?$/D', $value, $m)) return null;
        $cents = (int)$m[2] * 100 + (int)str_pad($m[3] ?? '', 2, '0');
        return $m[1] === '-' ? -$cents : $cents;
    }

    private static function parse(array $f, int $number): array
    {
        if (!self::widthValid($f)) return ['record' => $number, 'status' => 'REVIEW', 'reasons' => ['COLUMN_COUNT']];
        $f = array_map(static fn($v): string => trim((string)$v), $f);
        $reasons = [];
        $kind = ['Autorización'=>'AUTHORIZATION', 'Autorizaci?n'=>'AUTHORIZATION', 'Devolución'=>'REFUND', 'Devoluci?n'=>'REFUND'][$f[3]] ?? null;
        if ($kind === null) $reasons[] = 'UNKNOWN_TYPE';
        // Redsys exporta l’estat seguit del codi de resultat.
        $state = strtolower($f[5]);
        $state = preg_replace('/\s+[0-9]+$/D', '', $state);
        $ignored = in_array($state, ['denegada','cancelada','sin finalizar'], true);
        if ($state !== 'autorizada') $reasons[] = $ignored ? 'NOT_AUTHORIZED' : 'UNKNOWN_STATUS';
        if (!preg_match('/^[0-9A-Za-z]{1,32}$/D', $f[4]) || preg_match('/^0+$/D', $f[4])) $reasons[] = 'INVALID_ORDER';
        $amount = self::cents($f[6]); $eur = self::cents($f[8]); $returned = $f[11] === '' ? null : self::cents($f[11]);
        if ($amount === null || $amount === 0) $reasons[] = 'INVALID_AMOUNT';
        if ($eur === null || $eur <= 0) $reasons[] = 'INVALID_EUR';
        if ($f[11] !== '' && ($returned === null || $returned < 0)) $reasons[] = 'INVALID_RETURNED';
        $date = DateTimeImmutable::createFromFormat('!d/m/Y', $f[0]);
        if (!$date || $date->format('d/m/Y') !== $f[0]) { $reasons[] = 'INVALID_DATE'; $date = null; }
        if (!preg_match('/^(?:[01][0-9]|2[0-3]):[0-5][0-9]:[0-5][0-9]$/D', $f[1])) $reasons[] = 'INVALID_TIME';
        if ($f[9] === '') $reasons[] = 'MISSING_HOLDER';
        return ['record'=>$number, 'status'=>$ignored ? 'IGNORED' : ($reasons ? 'REVIEW' : 'PARSED'), 'reasons'=>$reasons,
            'date'=>$date?->format('Y-m-d'), 'time'=>in_array('INVALID_TIME', $reasons, true) ? null : $f[1], 'type'=>$kind, 'order'=>$f[4], 'source_status'=>$f[5],
            'terminal'=>$f[2], 'currency'=>$f[7], 'source_date'=>$f[0], 'source_time'=>$f[1], 'source_type'=>$f[3],
            'amount_cents'=>$amount, 'eur_cents'=>$eur, 'returned_cents'=>$returned, 'holder'=>$f[9], 'concept'=>$f[10]];
    }
}
