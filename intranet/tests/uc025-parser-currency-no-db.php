<?php

declare(strict_types=1);

// Test-only mbstring substitutes for synthetic UTF-8 fixtures when the local
// PHP CLI lacks mbstring. Production parser/runtime is never shimmed.
if (!function_exists('mb_check_encoding')) {
    function mb_check_encoding(string $value, ?string $encoding = null): bool {
        return preg_match('//u', $value) === 1;
    }
}
if (!function_exists('mb_convert_encoding')) {
    function mb_convert_encoding(string $value, string $to, string|array|null $from = null): string {
        $converted = iconv((string) ($from ?? 'UTF-8'), $to, $value);
        if ($converted === false) throw new RuntimeException('Test-only conversion failed');
        return $converted;
    }
}

require dirname(__DIR__) . '/TpvStatementParser.php';
$parser = new TpvStatementParser();
$header = ['Fecha', 'Hora', 'Terminal', 'Tipo', 'Pedido', 'Estado', 'Importe',
    'Moneda', 'Euros', 'Titular', 'Concepto', 'Devuelto', 'Extra'];
$base = ['16/10/2026', '12:00', '0001', 'Autorización', '000123AB',
    'Autorizada', '23,40', 'EUR', '23,40', 'PRIVATE', 'Test', '0', ''];

$csv = static function (array $overrides) use ($header, $base): string {
    $stream = fopen('php://temp', 'w+b');
    fputcsv($stream, $header, ';', '"', '');
    fputcsv($stream, array_replace($base, $overrides), ';', '"', '');
    rewind($stream);
    $bytes = stream_get_contents($stream);
    fclose($stream);
    return $bytes;
};

$passed = $failed = 0;
$success = static function (array $fields, string $amount) use ($parser, $csv, &$passed, &$failed): void {
    try {
        $data = $parser->parse($csv($fields));
        if ($data['rows'][0]['amount'] !== $amount
            || $data['parser_version'] !== 'REDSYS13-EXACT-V3') {
            throw new RuntimeException('Unexpected normalized amount or version');
        }
        ++$passed;
        echo "[PASS] EUR amount {$amount}\n";
    } catch (Throwable $error) {
        ++$failed;
        echo "[FAIL] valid EUR: {$error->getMessage()}\n";
    }
};
$reject = static function (array $fields) use ($parser, $csv, &$passed, &$failed): void {
    try {
        $parser->parse($csv($fields));
        ++$failed;
        echo "[FAIL] invalid currency/amount accepted\n";
    } catch (InvalidArgumentException $error) {
        if ($error->getCode() === 422) {
            ++$passed;
            echo "[PASS] unsupported currency or money mismatch rejected\n";
        } else {
            ++$failed;
        }
    }
};

$success([], '23.40');
$success([6 => '1.234,56', 8 => '1234.56'], '1234.56');
$success([6 => '9999999999.99', 8 => '9999999999.99'], '9999999999.99');
foreach ([
    [7 => 'USD'], [7 => 'GBP'], [7 => '978'], [7 => ''],
    [6 => '23,41'], [8 => '23,41'], [6 => '0'], [8 => '0'],
    [6 => '-23,40'], [8 => '1e4'],
] as $bad) $reject($bad);
echo "UC025 TPV currency profile: {$passed} PASS / {$failed} FAIL (no DB)\n";
exit($failed === 0 ? 0 : 1);
