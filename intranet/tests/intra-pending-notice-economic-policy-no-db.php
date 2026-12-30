<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/app/IntranetNoticeEconomicPolicy.php';

function enrollment(array $change = []): array
{
    return array_replace([
        'ID'=>123, 'A_PAGAR'=>'100.00', 'PAGAMENT'=>'40.00',
        'IDPAG'=>'123123', 'TIPUS_INSC'=>null, 'INSC CURS'=>'1',
        'idpag_shared'=>false,
    ], $change);
}

$cases = [
    ['entity payer', enrollment(['ENTITAT'=>'Empresa']), 'REVIEW', 'REVIEW', null, false, false],
    ['partial payment', enrollment(), 'PENDING', 'PARTIAL', '60.00', true, true],
    ['unpaid', enrollment(['PAGAMENT'=>'0']), 'PENDING', 'UNPAID', '100.00', true, true],
    ['not paid NULL', enrollment(['PAGAMENT'=>null]), 'PENDING', 'UNPAID', '100.00', true, true],
    ['not paid empty', enrollment(['PAGAMENT'=>'']), 'PENDING', 'UNPAID', '100.00', true, true],
    ['complete', enrollment(['PAGAMENT'=>'100.00']), 'COVERED', 'PAID', '0.00', false, false],
    ['free', enrollment(['A_PAGAR'=>'0', 'PAGAMENT'=>'0']), 'COVERED', 'NO_PAYMENT_REQUIRED', '0.00', false, false],
    ['no invoice requirement', enrollment(['A_PAGAR'=>'100.00','PAGAMENT'=>'0.00']), 'PENDING', 'UNPAID', '100.00', true, true],
    ['without IDPAG', enrollment(['IDPAG'=>0]), 'PENDING', 'PARTIAL', '60.00', true, false],
    ['no IDPAG field value', enrollment(['IDPAG'=>null]), 'PENDING', 'PARTIAL', '60.00', true, false],
    ['in progress academic', enrollment(['INSC CURS'=>'M']), 'PENDING', 'PARTIAL', '60.00', true, true],
    ['zero fractional decimals', enrollment(['A_PAGAR'=>'4.3','PAGAMENT'=>'0.09']), 'PENDING', 'PARTIAL', '4.21', true, true],
    ['overpayment', enrollment(['PAGAMENT'=>'101.00']), 'REVIEW', 'REVIEW', null, false, false],
    ['negative payment', enrollment(['PAGAMENT'=>'-1']), 'REVIEW', 'REVIEW', null, false, false],
    ['unknown owed', enrollment(['A_PAGAR'=>null]), 'REVIEW', 'REVIEW', null, false, false],
    ['too many decimals', enrollment(['PAGAMENT'=>'40.001']), 'REVIEW', 'REVIEW', null, false, false],
    ['shared IDPAG', enrollment(['idpag_shared'=>true]), 'REVIEW', 'REVIEW', null, false, false],
    ['shared IDPAG unresolved', enrollment(['idpag_shared'=>null]), 'REVIEW', 'REVIEW', null, false, false],
    ['ordinary individual I', enrollment(['TIPUS_INSC'=>'I']), 'PENDING', 'PARTIAL', '60.00', true, true],
    ['pack', enrollment(['TIPUS_INSC'=>'PACK']), 'REVIEW', 'REVIEW', null, false, false],
    ['group', enrollment(['TIPUS_INSC'=>'GRUP']), 'REVIEW', 'REVIEW', null, false, false],
    ['withdrawn', enrollment(['INSC CURS'=>'D']), 'REVIEW', 'REVIEW', null, false, false],
    ['foreign enrollment', enrollment(['ID'=>999]), 'REVIEW', 'REVIEW', null, false, false],
    ['invalid IDPAG', enrollment(['IDPAG'=>'abc']), 'REVIEW', 'REVIEW', null, false, false],
    ['no course', enrollment(['INSC CURS'=>'']), 'REVIEW', 'REVIEW', null, false, false],
    ['zero invoice unrelated', enrollment(['PAGAMENT'=>'100.00','IDPAG'=>0]), 'COVERED', 'PAID', '0.00', false, false],
];

foreach ($cases as [$title, $row, $status, $state, $amount, $instructions, $link]) {
    $actual = IntranetNoticeEconomicPolicy::assess(123, $row);
    if ($actual['status'] !== $status || $actual['payment_state'] !== $state
        || $actual['amount_due'] !== $amount
        || $actual['payment_instructions_allowed'] !== $instructions
        || $actual['staff_payment_link_available'] !== $link) {
        fwrite(STDERR, 'FAIL: ' . $title . ': ' . json_encode($actual) . PHP_EOL);
        exit(1);
    }
    echo 'PASS: ' . $title . PHP_EOL;
}
echo count($cases) . ' checks PASS (WEB commercial read policy, no DB/SMTP/SIF)' . PHP_EOL;
