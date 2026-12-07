<?php
declare(strict_types=1);

/**
 * UC-116: read-model contract regression suite; synthetic data only.
 * Intentionally not executed in the post-merge validation deferral.
 * Run later: php intranet/tests/uc116-discount-summary-pure.php
 */
require_once dirname(__DIR__) . '/app/UC116DiscountSummary.php';

$pass = 0;
$fail = 0;
$check = static function (bool $ok, string $label) use (&$pass, &$fail): void {
    if ($ok) {
        ++$pass;
        echo "PASS $label\n";
    } else {
        ++$fail;
        echo "FAIL $label\n";
    }
};
$expectFailure = static function (array $row, string $label) use ($check): void {
    try {
        UC116DiscountSummary::present($row);
        $check(false, $label);
    } catch (RuntimeException $error) {
        $check(true, $label);
    }
};
$base = [
    'ID' => 123,
    'IDPAG' => null,
    'CURS' => 'Curs de prova',
    'ANY' => '2025',
    'MES' => '10',
    'TIPUS_DESC' => '5',
    'VALID_DESC' => '0',
    'A_PAGAR' => '120.00',
    'PAGAMENT' => '0.00',
];

foreach ([
    5 => 'Discapacitat superior al 33%',
    6 => 'Família nombrosa',
    7 => 'Família monoparental',
    8 => 'Víctima de violència de gènere',
] as $type => $label) {
    $row = $base;
    $row['TIPUS_DESC'] = (string) $type;
    $actual = UC116DiscountSummary::present($row);
    $check($actual['discount_type'] === $type, "TIPUS_DESC $type preserved");
    $check($actual['discount_label'] === $label, "TIPUS_DESC $type exact label");
    $check($actual['validation_status'] === 0, "TIPUS_DESC $type does not confer approval");
    $check($actual['sif_documentary_provenance'] === 'NOT_VERIFIED_BY_THIS_READ'
        && $actual['may_pay'] === false && $actual['may_decide'] === false,
        "TIPUS_DESC $type is metadata only");
    $check($actual['source'] === 'WEB_INSCRIPCIONS', "TIPUS_DESC $type retains source");
}
$old = $base;
$old['VALID_DESC'] = '1';
$old['IDPAG'] = null;
$validated = UC116DiscountSummary::present($old);
$check($validated['validation_label'] === 'Validat al WEB'
    && $validated['may_pay'] === false, 'Historical WEB validation cannot unlock payment');
$check($validated['payable_recorded'] === '120.00', 'Recorded WEB payable amount is not repriced');

$unknown = $base;
$unknown['VALID_DESC'] = null;
$unknown['TIPUS_DESC'] = null;
$unknown['A_PAGAR'] = '-10.00';
$unknown['PAGAMENT'] = 'not-an-amount';
$unknownView = UC116DiscountSummary::present($unknown);
$check($unknownView['discount_type'] === null
    && $unknownView['validation_status'] === null,
    'Unknown historical values are not invented');
$check($unknownView['payable_recorded'] === null
    && $unknownView['paid_recorded'] === null, 'Invalid money is not exposed as an amount');

$unsafe = $base;
$unsafe['ID'] = 0;
$expectFailure($unsafe, 'Invalid enrollment ID rejected');
$unsafe = $base;
$unsafe['CURS'] = str_repeat('X', 81);
$expectFailure($unsafe, 'Oversized course description rejected');
$actual = UC116DiscountSummary::present($base);
$check(!isset($actual['dni']) && !isset($actual['name'])
    && !isset($actual['evidence_url']) && !isset($actual['document_hash']),
    'No direct personal identity or documentary evidence keys');

echo "UC116 metadata view: $pass PASS / $fail FAIL\n";
exit($fail === 0 ? 0 : 1);
