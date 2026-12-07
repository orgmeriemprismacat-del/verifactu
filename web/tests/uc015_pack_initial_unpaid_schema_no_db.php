<?php
declare(strict_types=1);

// UC-015: compare only versioned WEB schema candidates with the PACK writer.
// No MySQL connection, DDL execution, Redsys, SMTP, AEAT or fiscal mutation.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(2);
}

require dirname(__DIR__) . '/app/inc/PackPaymentGate.php';

$root = dirname(__DIR__, 2);
$schemas = [
    'web/database/bootstrap/web_dev_2026-10-10.sql',
    'web/database/bootstrap/web_pre_2026-10-10.sql',
    'web/database/schema-next/web_dev_greenfield_2026-10-10.sql',
    'web/database/schema-next/web_pre_greenfield_2026-10-10.sql',
    'web/database/schema-candidates/web_dev_separated_candidate_2026-10-11.sql',
    'web/database/schema-candidates/web_pre_separated_candidate_2026-10-11.sql',
];
$checks = 0;
$check = static function (bool $ok, string $label) use (&$checks): void {
    if (!$ok) {
        throw new RuntimeException('UC015 unpaid PACK schema: ' . $label);
    }
    ++$checks;
};

foreach ($schemas as $schemaPath) {
    $sql = file_get_contents($root . '/' . $schemaPath);
    $check(is_string($sql)
        && preg_match('~CREATE TABLE\\s+`inscripcions`\\s*\\(([\\s\\S]*?)\\)\\s*ENGINE=~i', $sql, $match) === 1,
        'inscripcions schema must be present in ' . $schemaPath);
    $block = $match[1];
    $check(preg_match("~^\\s*`PAGAMENT`\\s+decimal\\(10,2\\)\\s+DEFAULT\\s+'0\\.00'~mi", $block) === 1,
        'versioned PAGAMENT default must be 0.00 in ' . $schemaPath);
    $check(preg_match('~^\\s*`A_PAGAR`\\s+decimal\\(10,2\\)\\s+NOT\\s+NULL~mi', $block) === 1,
        'commercial price must be mandatory in ' . $schemaPath);
}

$writer = file_get_contents($root . '/web/ajax/enviarInscripcioPack.php');
$check(is_string($writer)
    && preg_match('~INSERT INTO inscripcions\\s*\\(([^)]*)\\)~i', $writer, $insert) === 1,
    'PACK writer inscription INSERT present');
$check(preg_match('~\\bPAGAMENT\\b~i', $insert[1]) === 0,
    'new PACK registration relies on the schema default, not a claimed payment');

// This is commercial-state compatibility, NOT proof of a fiscal payment.
// The authoritative SIF charge must still come from a verified bank callback.
$oldEnv = [];
foreach (['SIF_ENV', 'SIF_REDSYS_PACK_FRACTION_CHECKOUT_ENABLED',
    'SIF_SHARED_RECEIPT_ATOMIC_ENABLED', 'SIF_REDSYS_PACK_BILLING_CONFIRM_ENABLED'] as $flag) {
    $oldEnv[$flag] = getenv($flag);
    putenv($flag . '=' . ($flag === 'SIF_ENV' ? 'production' : '0'));
}
try {
    $row = static function (int $id, int $ordinal): array {
        return [
            'ID' => $id, 'IDPAG' => 701, 'ANY' => 2026, 'MES' => '10',
            'CURS' => 'C' . $ordinal, 'NOM' => 'Receptor',
            'COGNOMS' => 'Fiscal', 'DNI' => '12345678Z',
            'CORREU' => 'billing@example.test', 'ADRECA' => 'Carrer 1',
            'Codi_Postal' => '08001', 'Poblacio' => 'Barcelona',
            'A_PAGAR' => '10.00', 'FRACCIONAT' => 0,
            'OBSERVACIONS' => implode(' ', [
                'PACK|21', 'PACK_ORDINAL|' . $ordinal,
                'PACK_BASE|10.00', 'PACK_DISCOUNT|0.00',
                'PACK_DISCOUNT_PCT|0.00', 'PACK_TOTAL|10.00',
            ]),
            'NOM_CURS' => 'Curs ' . $ordinal,
        ];
    };
    $rows = [$row(801, 1), $row(802, 2)];
    $rows[1]['PAGAMENT'] = null; // legacy nullable case
    $checkout = PackPaymentGate::authorizeRows($rows, [
        'dni' => '12345678Z', 'importPagare' => '20.00',
    ], 701);
    $check($checkout['already_paid_amount'] === '0.00',
        'missing and null commercial PAGAMENT both mean no recorded receipt');
    $check($checkout['pending_amount'] === '20.00',
        'whole amount remains unpaid before verified bank settlement');
    $check($checkout['payment_amount'] === '20.00'
        && count($checkout['snapshot']['items']) === 2,
        'one unpaid PACK with two inscriptions is not truncated');
} finally {
    foreach ($oldEnv as $flag => $value) {
        if ($value === false) {
            putenv($flag);
        } else {
            putenv($flag . '=' . $value);
        }
    }
}

echo "UC015 unpaid PACK versioned schema and commercial gate: {$checks} PASS (no DB)" . PHP_EOL;
exit($checks === 23 ? 0 : 1);
