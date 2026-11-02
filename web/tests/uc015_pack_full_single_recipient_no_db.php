<?php
declare(strict_types=1);

/**
 * UC-015, single fiscal recipient, one full charge. No DB, bank or mail.
 * This is the settled legacy one-recipient subset, not split payments.
 */
require dirname(__DIR__) . '/app/inc/PackPaymentGate.php';

$flags = [
    'SIF_REDSYS_PACK_FRACTION_CHECKOUT_ENABLED',
    'SIF_SHARED_RECEIPT_ATOMIC_ENABLED',
    'SIF_REDSYS_PACK_BILLING_CONFIRM_ENABLED',
    'SIF_ENV',
];
$original = [];
foreach ($flags as $flag) {
    $original[$flag] = getenv($flag);
}
$checks = 0;
$verify = static function (bool $valid, string $label) use (&$checks): void {
    if (!$valid) {
        throw new RuntimeException('FAIL UC015 full PACK: ' . $label);
    }
    ++$checks;
};
$reject = static function (array $rows, string $amount, string $expected) use ($verify): void {
    try {
        PackPaymentGate::authorizeRows($rows, [
            'dni' => '12345678Z',
            'importPagare' => $amount,
        ], 701);
    } catch (RuntimeException $e) {
        $verify($e->getMessage() === $expected, 'expected denial: ' . $expected);
        return;
    }
    throw new RuntimeException('FAIL UC015 full PACK: missing denial ' . $expected);
};
$row = static function (int $id, int $ordinal, string $discount, string $pct,
    string $total, string $paid = '0.00'): array {
    return [
        'ID' => $id, 'IDPAG' => 701, 'ANY' => 2026,
        'MES' => '10', 'CURS' => 'C' . $ordinal,
        'NOM' => 'Receptor', 'COGNOMS' => 'Fiscal',
        'DNI' => '12345678Z', 'CORREU' => 'billing@example.test',
        'ADRECA' => 'Carrer de Prova 1', 'Codi_Postal' => '08001',
        'Poblacio' => 'Barcelona', 'A_PAGAR' => $total,
        'PAGAMENT' => $paid, 'FRACCIONAT' => 0,
        'OBSERVACIONS' => implode(' ', [
            'PACK|21', 'PACK_ORDINAL|' . $ordinal,
            'PACK_BASE|1000.00', 'PACK_DISCOUNT|' . $discount,
            'PACK_DISCOUNT_PCT|' . $pct, 'PACK_TOTAL|' . $total,
        ]),
        'NOM_CURS' => 'Curs ' . $ordinal,
    ];
};
try {
    foreach (array_slice($flags, 0, 3) as $flag) {
        putenv($flag . '=0');
    }
    putenv('SIF_ENV=production');
    $rows = [
        $row(801, 1, '0.00', '0.00', '1000.00'),
        $row(802, 2, '0.02', '0.00', '999.98'),
    ];
    $checkout = PackPaymentGate::authorizeRows($rows, [
        'dni' => '12345678Z', 'importPagare' => '1999.98',
    ], 701);
    $verify($checkout['payment_amount'] === '1999.98', 'exact full receipt');
    $verify($checkout['total_amount'] === '1999.98', 'exact total');
    $verify($checkout['already_paid_amount'] === '0.00', 'no historical charge');
    $verify($checkout['pending_amount'] === '1999.98', 'full pending amount');
    $verify($checkout['fraccionat'] === false, 'single payment is not installment');
    $verify(count($checkout['snapshot']['items']) === 2, 'all participants included');
    $verify($checkout['snapshot']['items'][1]['inscription']['DESC_IMPORT'] === '0.02',
        'two-cent discount preserved when percent displays zero');

    $reject($rows, '1999.97', 'PACK_PAYMENT_NOT_AVAILABLE');
    $reject($rows, '1999.99', 'PACK_PAYMENT_NOT_AVAILABLE');
    $reject($rows, '1999.981', 'PACK_PAYMENT_NOT_AVAILABLE');

    $paid = $rows;
    $paid[0]['PAGAMENT'] = '0.01';
    $reject($paid, '1999.97', 'PACK_PARTIAL_REQUIRES_RECONCILIATION');

    $otherRecipient = $rows;
    $otherRecipient[1]['DNI'] = '87654321X';
    $reject($otherRecipient, '1999.98', 'PACK_PAYMENT_NOT_AVAILABLE');

    $duplicate = $rows;
    $duplicate[1]['ID'] = $duplicate[0]['ID'];
    $reject($duplicate, '1999.98', 'PACK_PAYMENT_NOT_AVAILABLE');

    $alteredPercent = $rows;
    $alteredPercent[1]['OBSERVACIONS'] = str_replace(
        'PACK_DISCOUNT_PCT|0.00', 'PACK_DISCOUNT_PCT|0.01',
        $alteredPercent[1]['OBSERVACIONS']
    );
    $reject($alteredPercent, '1999.98', 'PACK_PAYMENT_NOT_AVAILABLE');

    $alteredNet = $rows;
    $alteredNet[1]['A_PAGAR'] = '999.99';
    $reject($alteredNet, '1999.98', 'PACK_PAYMENT_NOT_AVAILABLE');

    echo "UC-015 full single recipient offline: $checks PASS, 0 FAIL\n";
} finally {
    foreach ($original as $key => $value) {
        if ($value === false) {
            putenv($key);
        } else {
            putenv($key . '=' . $value);
        }
    }
}
