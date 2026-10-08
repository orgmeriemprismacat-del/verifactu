<?php

declare(strict_types=1);

$root = dirname(__DIR__);

$search = readFileOrFail($root . '/ajax/alumnes/buscarInfomacioPagament.php');
$payment = readFileOrFail($root . '/ajax/alumnes/efectuarPagament.php');
$workspace = readFileOrFail($root . '/SifPaymentWorkspace.php');
$js = readFileOrFail($root . '/js/alumnes-pagaments.js');

foreach ([
    "'billing_nif' => \$dni",
    "'source_type' => 'INSCRIPCIO'",
    "'source_ids' => \$legacyContext['enrollment_ids']",
    "'num_visible' => \$invoiceNumber",
    "'must_use_sif_for_mutation' => true",
    "'legacy_payment_mutation_allowed' => false",
] as $required) {
    assertTrue(
        str_contains($search, $required),
        "UC-004 payment search must resolve SIF invoices without a legacy shadow: {$required}"
    );
}

foreach ([
    'uuid_factura',
    'viewInvoice',
    'SifPaymentWorkspace::projectInvoiceView',
    'SifPaymentWorkspace::buildPaymentPayload',
    'registerPayment',
] as $required) {
    assertTrue(
        str_contains($payment, $required),
        "UC-004 payment mutation must use existing SIF UUID: {$required}"
    );
}

foreach ([
    'invoice_before_payment',
    'REGISTER_PAYMENT',
    'uuid_factura',
    'INSCRIPCIO',
    'ORIGIN',
] as $required) {
    assertTrue(
        str_contains($workspace, $required),
        "UC-004 payment workspace contract is incomplete: {$required}"
    );
}

foreach ([
    'Factura SIF existent: SÍ',
    'Emesa abans del cobrament',
    'No s’emetrà cap factura nova',
    'uuid_factura',
] as $required) {
    assertTrue(
        str_contains($js, $required),
        "UC-004 payment UI must keep the existing SIF invoice: {$required}"
    );
}

assertFalse(
    str_contains($payment, 'generarFacturaElectronica_Alumnes')
        || str_contains($payment, 'INSERT INTO factures')
        || str_contains($payment, 'UPDATE factures'),
    'UC-004 payment endpoint must not mutate legacy fiscal invoices'
);

assertFalse(
    str_contains($js, 'generaFacturaElectronica_Factures.php'),
    'UC-004 payment UI must not route back to the legacy invoice mutator'
);

echo "PASS: UC-004 can be found and paid by SIF UUID/origin without a legacy shadow invoice.\n";

function readFileOrFail(string $path): string
{
    $content = file_get_contents($path);
    if ($content === false) {
        throw new RuntimeException("Could not read {$path}");
    }

    return $content;
}

function assertTrue(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function assertFalse(bool $condition, string $message): void
{
    assertTrue(!$condition, $message);
}
