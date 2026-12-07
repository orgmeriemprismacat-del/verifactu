<?php

declare(strict_types=1);

/** Pure contractual check: never reads DB, creates PDF or calls AEAT. */
if (PHP_SAPI !== 'cli' || count($argv) !== 1) exit(2);
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Service\PrismaInvoiceExemptionLegalNotice as Law;

$payload = [
    'totals' => [
        'iva_regim' => 'EXEMPT', 'iva_import' => '0.00',
        'exemption_reason' => 'E1',
    ],
    'lines' => [
        ['concept' => 'Curs', 'iva_regim' => 'EXEMPT',
         'iva_import' => '0.00', 'exemption_reason' => 'E1'],
        ['concept' => 'Descompte', 'iva_regim' => 'EXEMPT',
         'iva_import' => '0.00', 'exemption_reason' => 'E1'],
    ],
    'aeat' => ['record' => ['Desglose' => ['DetalleDesglose' => [
        ['Impuesto' => '01', 'OperacionExenta' => 'E1',
         'BaseImponibleOimporteNoSujeto' => '180.00']
    ]]]],
];
$pass = 0;
$fail = 0;
$check = static function (string $label, bool $ok) use (&$pass, &$fail): void {
    echo ($ok ? 'PASS ' : 'FAIL ') . $label . PHP_EOL;
    if ($ok) ++$pass; else ++$fail;
};
$legal = Law::fromFrozenPayload($payload);
$check('E1 education exemption has the exact user-approved legal paragraph',
    $legal === Law::ARTICLE_20_UNO_9
    && str_contains($legal, "article 20.1.9 de la Llei 37/1992")
    && str_contains($legal, "formació i reciclatge professionals"));
$taxable = $payload;
$taxable['totals']['iva_regim'] = 'GENERAL';
$taxable['totals']['iva_import'] = '37.80';
$taxable['lines'][0]['iva_regim'] = 'GENERAL';
$check('Ordinary taxed invoice cannot show the exemption note',
    Law::fromFrozenPayload($taxable) === null);
$mixed = $payload;
$mixed['aeat']['record']['Desglose']['DetalleDesglose'][] = [
    'Impuesto' => '01', 'OperacionExenta' => 'E2',
    'BaseImponibleOimporteNoSujeto' => '20.00'
];
$check('Mixed E1/E2 invoice cannot carry a blanket educational E1 note',
    Law::fromFrozenPayload($mixed) === null);
$other = $payload;
$other['totals']['exemption_reason'] = 'E2';
$check('Header E2 disagrees with educational exemption',
    Law::fromFrozenPayload($other) === null);
$unknownLine = $payload;
$unknownLine['lines'][1]['exemption_reason'] = 'E3';
$check('Different line exemption reason blocks the note',
    Law::fromFrozenPayload($unknownLine) === null);
$float = $payload;
$float['totals']['iva_import'] = 0.0;
$check('Float zero is not accepted as exact fiscal proof',
    Law::fromFrozenPayload($float) === null);
$empty = $payload;
$empty['aeat']['record']['Desglose']['DetalleDesglose'] = [];
$check('No AEAT breakdown yields no legal note',
    Law::fromFrozenPayload($empty) === null);

echo "UC004 PrisMa IVA E1 legal note: {$pass} PASS, {$fail} FAIL\n";
exit($fail === 0 ? 0 : 1);
