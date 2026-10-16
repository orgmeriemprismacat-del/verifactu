<?php

declare(strict_types=1);

require dirname(__DIR__) . '/src/autoload.php';
require dirname(__DIR__, 2) . '/web/inc/CourseBillingConfirmation.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\CourseBillingConfirmationPolicy;
use Prisma\Sif\Service\FiscalRecipientIdentificationBoundary;
use Prisma\Sif\Service\InvoicePayloadValidator;

$passes = 0;

function uc087Case(string $title, callable $test): void
{
    global $passes;
    $test();
    $passes++;
    echo 'PASS UC087: ' . $title . PHP_EOL;
}

function uc087Reject(callable $action, ?int $status = null): void
{
    try {
        $action();
    } catch (\Throwable $error) {
        if ($status !== null && $error->getCode() !== $status) {
            throw new \RuntimeException('Unexpected rejection status: ' . $error->getCode());
        }
        return;
    }
    throw new \RuntimeException('Expected UC087 rejection did not happen');
}

$billing = [
    'name' => 'Destinatari Fiscal', 'nif' => '12345678Z',
    'address' => 'Carrer Exemple 1', 'cp' => '08001',
    'city' => 'Barcelona', 'province' => 'Barcelona',
    'country' => 'ES', 'email' => 'prova@example.org',
];
$confirmation = [
    'billing' => $billing,
    'payer' => [
        'name' => 'Pagador Exemple', 'document' => '00000000T',
        'source' => 'PAY_CHECKOUT_DECLARED',
    ],
    'confirmed_at' => gmdate('Y-m-d\TH:i:s\Z'),
];
$invoice = [
    'idempotency_key' => 'UC087|F1|NORMAL',
    'series' => 'A', 'type' => 'F1', 'source_channel' => 'REDSYS',
    'billing' => $billing,
    'totals' => [
        'import_base' => '100.00', 'discount' => '0.00',
        'taxable_base' => '100.00', 'iva_regim' => 'EXEMPT',
        'exemption_reason' => 'E1', 'iva_pct' => '0.00',
        'iva_import' => '0.00', 'total' => '100.00',
    ],
    'lines' => [[
        'concept' => 'Curs', 'quantity' => '1.00',
        'unit_price' => '100.00', 'base' => '100.00',
        'iva_regim' => 'EXEMPT', 'exemption_reason' => 'E1',
        'iva_pct' => '0.00', 'iva_import' => '0.00', 'total' => '100.00',
        'source_type' => 'INSCRIPCIO', 'source_id' => 10,
    ]],
];

uc087Case('ES default preserves supported NIF mapping', static function () use ($billing): void {
    FiscalRecipientIdentificationBoundary::assertRepresentableAsNif($billing);
    $noCountry = $billing;
    unset($noCountry['country']);
    FiscalRecipientIdentificationBoundary::assertRepresentableAsNif($noCountry);
    FiscalRecipientIdentificationBoundary::assertRepresentableAsNif(
        array_replace($billing, ['country' => ' es '])
    );
});
uc087Case('foreign declared country with 9-character document is not mislabeled NIF', static function () use ($billing): void {
    uc087Reject(static fn () => FiscalRecipientIdentificationBoundary::assertRepresentableAsNif(
        array_replace($billing, ['country' => 'FR', 'nif' => '123456789'])
    ), 422);
});
uc087Case('foreign passport length cannot bypass AEAT identifier classification', static function () use ($billing): void {
    uc087Reject(static fn () => FiscalRecipientIdentificationBoundary::assertRepresentableAsNif(
        array_replace($billing, ['country' => 'PT', 'nif' => 'A123456789'])
    ), 422);
});
uc087Case('country blank, invalid or non-string rejected', static function () use ($billing): void {
    foreach (['', 'F1', 'ZZZ', 34, null] as $country) {
        uc087Reject(static fn () => FiscalRecipientIdentificationBoundary::assertRepresentableAsNif(
            array_replace($billing, ['country' => $country])
        ), 422);
    }
});
uc087Case('unrepresentable Spanish NIF lengths and punctuation rejected', static function () use ($billing): void {
    foreach (['12345678', '1234567890', '123 45678Z', '1234567-Z', '', null] as $document) {
        uc087Reject(static fn () => FiscalRecipientIdentificationBoundary::assertRepresentableAsNif(
            array_replace($billing, ['nif' => $document])
        ), 422);
    }
});
uc087Case('WEB confirmation still accepts default ES without changing submitted country', static function () use ($billing): void {
    $normalized = \CourseBillingConfirmation::normalize($billing);
    if ($normalized['country'] !== 'ES' || $normalized['nif'] !== $billing['nif']) {
        throw new \RuntimeException('WEB normalization changed the approved default');
    }
});
uc087Case('WEB confirmation blocks foreign document before pending Redsys intent', static function () use ($billing): void {
    uc087Reject(static fn () => \CourseBillingConfirmation::normalize(
        array_replace($billing, ['country' => 'FR'])
    ));
});
uc087Case('WEB confirmation blocks ES document incompatible with AEAT NIF', static function () use ($billing): void {
    uc087Reject(static fn () => \CourseBillingConfirmation::normalize(
        array_replace($billing, ['nif' => '1234567890'])
    ));
});
uc087Case('SIF confirmation accepts independent payer and supported recipient', static function () use ($confirmation): void {
    $normalized = CourseBillingConfirmationPolicy::normalize($confirmation);
    if ($normalized['billing']['country'] !== 'ES' || $normalized['payer']['document'] !== '00000000T') {
        throw new \RuntimeException('SIF confirmation changed receiver or payer');
    }
});
uc087Case('SIF confirmation blocks foreign recipient before new Redsys intent', static function () use ($confirmation): void {
    $changed = $confirmation;
    $changed['billing']['country'] = 'FR';
    uc087Reject(static fn () => CourseBillingConfirmationPolicy::normalize($changed), 422);
});
uc087Case('SIF confirmation blocks unsupported ES NIF before new Redsys intent', static function () use ($confirmation): void {
    $changed = $confirmation;
    $changed['billing']['nif'] = '1234567890';
    uc087Reject(static fn () => CourseBillingConfirmationPolicy::normalize($changed), 422);
});
uc087Case('SIF confirmation still protects frozen recipient from replay mutation', static function () use ($confirmation): void {
    $frozen = CourseBillingConfirmationPolicy::normalize($confirmation);
    $changed = $frozen;
    $changed['billing']['city'] = 'Paris';
    uc087Reject(static fn () => CourseBillingConfirmationPolicy::assertSameFrozen([
        'confirmed_billing' => $frozen['billing'], 'declared_payer' => $frozen['payer'],
    ], $changed), 409);
});
uc087Case('invoice validator accepts ordinary ES invoice', static function () use ($invoice): void {
    (new InvoicePayloadValidator())->validate($invoice);
});
uc087Case('invoice validator rejects foreign receiver before fiscal graph', static function () use ($invoice): void {
    $changed = $invoice;
    $changed['billing']['country'] = 'FR';
    uc087Reject(static fn () => (new InvoicePayloadValidator())->validate($changed), 422);
});
uc087Case('invoice validator rejects 10-char NIF before fiscal graph', static function () use ($invoice): void {
    $changed = $invoice;
    $changed['billing']['nif'] = '1234567890';
    uc087Reject(static fn () => (new InvoicePayloadValidator())->validate($changed), 422);
});

echo 'UC087 no-DB cases: ' . $passes . ' PASS' . PHP_EOL;
