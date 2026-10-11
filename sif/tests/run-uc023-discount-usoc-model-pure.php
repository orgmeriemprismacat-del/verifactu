<?php

declare(strict_types=1);

require_once __DIR__ . '/../src/autoload.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\InvoiceDiscountLineSplitter;
use Prisma\Sif\Service\InvoicePayloadValidator;
use Prisma\Sif\Service\LegacyUsocInvoicePayloadBuilder;
use Prisma\Sif\Service\UsocCheckoutModelPolicy;

$passes = 0;
$eq = static function (mixed $expected, mixed $actual): void {
    if ($expected !== $actual) {
        throw new RuntimeException('Expected ' . var_export($expected, true) . ', found ' . var_export($actual, true));
    }
};
$test = static function (string $title, callable $fn) use (&$passes): void {
    $fn();
    ++$passes;
    echo "PASS {$title}\n";
};
$reject = static function (callable $fn): void {
    try {
        $fn();
    } catch (SifException) {
        return;
    }
    throw new RuntimeException('Expected invalid USOC classification or discount breakdown to be rejected');
};

$policy = new UsocCheckoutModelPolicy();
$affiliation = [
    'inscription' => [
        'TIPUS_DESC' => 4,
        'VALID_DESC' => 1,
        'USOC_PAYMENT_MODEL' => 'AFFILIATE_DISCOUNT',
        'IMPORT_BASE' => '150.00',
        'DESC_IMPORT' => '60.00',
        'A_PAGAR' => '90.00',
    ],
    'course' => [],
];
$test('approved USOC affiliation creates an ordinary 60 EUR discount, never entity debt', static function () use ($policy, $affiliation, $eq): void {
    $eq(UsocCheckoutModelPolicy::AFFILIATE_DISCOUNT, $policy->resolve($affiliation));
    $discount = $policy->affiliateDiscount($affiliation);
    $eq('150.00', $discount['base']);
    $eq('60.00', $discount['amount']);
    $eq('AFILIACIO_USOC', $discount['origin']);
});
$test('contractually financed USOC is different from an affiliate', static function () use ($policy, $affiliation, $eq, $reject): void {
    $financing = $affiliation;
    $financing['inscription']['USOC_PAYMENT_MODEL'] = 'ENTITY_FINANCING';
    $eq(UsocCheckoutModelPolicy::ENTITY_FINANCING, $policy->resolve($financing));
    $reject(static fn () => $policy->affiliateDiscount($financing));
});
$test('ambiguous TYPE=4 is not interpreted as an entity contract', static function () use ($policy, $affiliation, $reject): void {
    $ambiguous = $affiliation;
    unset($ambiguous['inscription']['USOC_PAYMENT_MODEL']);
    $reject(static fn () => $policy->resolve($ambiguous));
    $ambiguous['inscription']['DESC_ORIGEN'] = 'USOC';
    $reject(static fn () => $policy->resolve($ambiguous));
});
$test('browser flags cannot override trusted checkout classification', static function () use ($policy, $affiliation, $eq): void {
    $payload = $affiliation + ['payment_model' => 'ENTITY_FINANCING'];
    $eq(UsocCheckoutModelPolicy::AFFILIATE_DISCOUNT, $policy->resolve($payload));
});

$gross = [
    'idempotency_key' => 'USOC_TEST_SPLIT',
    'series' => 'A',
    'year' => 2026,
    'type' => 'F1',
    'source_channel' => 'REDSYS',
    'billing' => ['name' => 'Persona Exemple', 'nif' => '12345678Z'],
    'totals' => [
        'import_base' => '150.00',
        'discount' => '60.00',
        'taxable_base' => '90.00',
        'iva_regim' => 'EXEMPT',
        'exemption_reason' => 'E1',
        'iva_pct' => '0.00',
        'iva_import' => '0.00',
        'total' => '90.00',
    ],
    'lines' => [[
        'concept' => 'Curs de formacio',
        'quantity' => '1.00',
        'unit_price' => '150.00',
        'base' => '150.00',
        'import_base' => '150.00',
        'discount_amount' => '60.00',
        'discount_origin' => 'ALUMNE_PRISMA',
        'discount_text' => 'Descompte Alumne PrisMa',
        'taxable_base' => '90.00',
        'iva_regim' => 'EXEMPT',
        'exemption_reason' => 'E1',
        'iva_pct' => '0.00',
        'iva_import' => '0.00',
        'total' => '90.00',
        'source_type' => 'INSCRIPCIO',
        'source_id' => 101,
    ]],
];
$test('gross course and discount are separate lines with net fiscal coverage', static function () use ($gross, $eq): void {
    $payload = (new InvoiceDiscountLineSplitter())->split($gross);
    (new InvoicePayloadValidator())->validate($payload);
    $eq(2, count($payload['lines']));
    $eq('150.00', $payload['lines'][0]['total']);
    $eq('0.00', $payload['lines'][0]['discount_amount']);
    $eq('-60.00', $payload['lines'][1]['total']);
    $eq('60.00', $payload['lines'][1]['discount_amount']);
    $eq('ALUMNE_PRISMA', $payload['lines'][1]['discount_origin']);
    $eq(false, isset($payload['lines'][1]['source_id']));
    $eq('90.00', $payload['totals']['total']);
});
$test('multiple approved discount components appear as separate negative lines', static function () use ($gross, $eq): void {
    $payload = (new InvoiceDiscountLineSplitter())->split($gross, [
        ['amount' => '35.00', 'origin' => 'AFILIACIO_USOC', 'text' => 'Afiliacio'],
        ['amount' => '25.00', 'origin' => 'CODI_PROMO', 'text' => 'Codi acumulatiu', 'code' => 'PROMO'],
    ]);
    (new InvoicePayloadValidator())->validate($payload);
    $eq(3, count($payload['lines']));
    $eq('-35.00', $payload['lines'][1]['total']);
    $eq('-25.00', $payload['lines'][2]['total']);
    $eq('PROMO', $payload['lines'][2]['discount_code']);
});
$test('unapproved or inconsistent components are rejected', static function () use ($gross, $reject): void {
    $reject(static fn () => (new InvoiceDiscountLineSplitter())->split($gross, [
        ['amount' => '30.00', 'origin' => 'CODI_PROMO', 'text' => 'Promo'],
    ]));
});

$usoc = [
    'inscription' => [
        'ID' => 101,
        'IDPAG' => 201,
        'TIPUS_DESC' => 4,
        'VALID_DESC' => 1,
        'NOM' => 'Anna',
        'COGNOMS' => 'Exemple',
        'DNI' => '12345678Z',
        'ANY' => 2026,
        'MES' => '10',
        'CURS' => 'EX',
        'A_PAGAR' => '10.00',
        'IMPORT_BASE' => '150.00',
        'DESC_IMPORT' => '140.00', // legacy value must not become fiscal discount
    ],
    'course' => ['NOM_CURS' => 'Curs personalitzat'],
    'usoc' => ['student_amount' => '10.00', 'entity_amount' => '140.00', 'base_amount' => '150.00'],
    'payment' => ['amount' => '10.00', 'idpag' => 201],
];
$test('funded course student invoice covers exactly 10 EUR with no fictitious 140 discount', static function () use ($usoc, $eq): void {
    $p = (new LegacyUsocInvoicePayloadBuilder())->buildStudentPayload($usoc);
    (new InvoicePayloadValidator())->validate($p);
    $eq('10.00', $p['totals']['import_base']);
    $eq('0.00', $p['totals']['discount']);
    $eq('10.00', $p['totals']['total']);
    $eq('10.00', $p['lines'][0]['total']);
});
$test('funded USOC entity invoice holds other 140 EUR and no student discount', static function () use ($usoc, $eq): void {
    $p = (new LegacyUsocInvoicePayloadBuilder())->buildEntityPayload($usoc, [
        'idpag' => 201,
        'id_insc' => 101,
        'amount' => '140.00',
        'student_invoice_uuid' => '11111111-2222-4333-8444-555555555555',
        'billing' => ['name' => 'USOC', 'nif' => 'G00000000'],
    ]);
    (new InvoicePayloadValidator())->validate($p);
    $eq('140.00', $p['totals']['total']);
    $eq('0.00', $p['totals']['discount']);
    $eq('140.00', $p['lines'][0]['total']);
});

echo "UC023 invoice lines and USOC model: {$passes} PASS\n";

