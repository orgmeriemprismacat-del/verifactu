<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$repo = dirname($root, 2);

$js = readFileOrFail($root . '/js/alumnes-genera-factura-abans-pagar.js');
$proxy = readFileOrFail($root . '/ajax/alumnes/sifFacturaAbansPagar.php');
$documentProxy = readFileOrFail($root . '/ajax/alumnes/sifFacturaAbansPagarDocument.php');
$access = readFileOrFail($root . '/SifInvoiceBeforePaymentAccess.php');
$client = readFileOrFail($root . '/SifInternalApiClient.php');
$documentClient = readFileOrFail($root . '/SifInternalDocumentClient.php');
$sifEndpoint = readFileOrFail($repo . '/sif/public/api/factures/before-payment.php');
$sifDocumentEndpoint = readFileOrFail($repo . '/sif/public/api/factures/before-payment-document.php');
$crossChannelClassifier = readFileOrFail($repo . '/sif/src/Service/CrossChannelCoverageClassifier.php');
$crossChannelRepository = readFileOrFail($repo . '/sif/src/Repository/CrossChannelCoverageRepository.php');
$coverageMigration = readFileOrFail(
    $repo . '/sif/database/migrations/2026_09_29_000009_guard_uc004_inscription_coverage.sql'
);
$legacyMutator = readFileOrFail($root . '/ajax/alumnes/generaFacturaElectronica_Factures.php');

foreach ([
    'generaFacturaElectronica_Factures.php',
    'calcularTextData.php',
    'mostraDadesFacturaElectronica_Factures.php',
    'mostraInscripcionsFacturaElectronica_Factures.php',
    'mostraPrevFactura_Factures.php',
    'descarregaFactura.php',
    'eliminarArxiu.php',
] as $forbidden) {
    assertFalse(
        str_contains($js, $forbidden),
        "UC-004 JS must not call legacy fiscal/document endpoint: {$forbidden}"
    );
}

foreach ([
    'sifFacturaAbansPagarToken.php',
    'sifFacturaAbansPagarEntitats.php',
    'sifFacturaAbansPagar.php',
    'expected_fingerprint',
    'X-CSRF-Token',
    'document_status',
    'sifFacturaAbansPagarDocument.php',
    'startUc004DocumentTracking',
    "action: 'status'",
    "action: 'download'",
    'download_available',
] as $required) {
    assertTrue(str_contains($js, $required), "Missing secure UC-004 JS token: {$required}");
}

foreach ([
    'SifInvoiceBeforePaymentAccess::resolve',
    'SifInvoiceBeforePaymentAccess::assertCsrf',
    'previewInvoiceBeforePayment',
    'confirmInvoiceBeforePayment',
    'SIF_INTERNAL_UC004_SIGNED_PATH',
] as $required) {
    assertTrue(str_contains($proxy, $required), "Missing UC-004 proxy control: {$required}");
}

foreach ([
    'SifInvoiceBeforePaymentAccess::resolve',
    'SifInvoiceBeforePaymentAccess::assertCsrf',
    'SifInternalDocumentClient',
    'beforePaymentStatus',
    'downloadBeforePayment',
    'SIF_INTERNAL_UC004_DOCUMENT_SIGNED_PATH',
    "action === 'status'",
    "action === 'download'",
    'x-sif-invoice-uuid',
] as $required) {
    assertTrue(
        str_contains($documentProxy, $required),
        "Missing UC-004 document proxy control: {$required}"
    );
}

foreach ([
    'consultaRolsUsuari',
    'consultaRolsEdiicio',
    'replaceRols',
    'random_bytes(32)',
    'hash_equals',
] as $required) {
    assertTrue(str_contains($access, $required), "Missing UC-004 access control: {$required}");
}

foreach ([
    'beforePaymentStatus',
    'downloadBeforePayment',
    'requestPayload',
    'hash_hmac',
    'X-SIF-Request-Id',
    'X-SIF-Actor-Id',
    'X-SIF-Actor-Roles',
] as $required) {
    assertTrue(
        str_contains($documentClient, $required),
        "Missing internal UC-004 document client control: {$required}"
    );
}

foreach ([
    'InternalApiAuthenticator',
    'InternalInvoiceBeforePaymentScopeResolver',
    'InvoiceDocumentAccessService',
    'ResolvedDocumentAuthorizationPolicy',
    'EMESA_ABANS_COBRAMENT',
    'FACTURA_DOCUMENT_ID',
    "'COMPLETED'",
    'current completed UC-004 PDF representation',
    "action === 'status'",
    "action === 'download'",
    'hash_equals',
] as $required) {
    assertTrue(
        str_contains($sifDocumentEndpoint, $required),
        "Missing SIF UC-004 document endpoint control: {$required}"
    );
}

foreach ([
    'hash_hmac',
    'X-SIF-Request-Id',
    'X-SIF-Actor-Id',
    'X-SIF-Actor-Roles',
    'previewInvoiceBeforePayment',
    'confirmInvoiceBeforePayment',
    'UC004-V1',
    'contract_version',
] as $required) {
    assertTrue(str_contains($client, $required), "Missing internal API client control: {$required}");
}

foreach ([
    'InternalApiAuthenticator',
    'InternalInvoiceBeforePaymentScopeResolver',
    'InvoiceBeforePaymentCommandService',
    'InvoiceBeforePaymentCoverageRepository',
    'CrossChannelCoverageClassifier',
    'CrossChannelCoverageRepository',
    'InvoiceBeforePaymentDocumentQueueService',
    'DocumentJobRepository',
    'UC004-V1',
    'contract_version',
] as $required) {
    assertTrue(str_contains($sifEndpoint, $required), "Missing SIF UC-004 endpoint control: {$required}");
}

foreach ([
    'NEEDS_REVIEW',
    'EXISTING_CROSS_CHANNEL_FISCAL_COVERAGE',
    'SAME_OPERATION',
    'assertCompatibleOrReview',
    "source_channel'] === 'INTRANET'",
    "before_payment'] === true",
    'uc004_claimed',
    'existing_total',
    'sumTotals',
    'UC004_COVERAGE_KEY',
] as $required) {
    assertTrue(
        str_contains($crossChannelClassifier, $required),
        "Missing cross-channel coverage classifier control: {$required}"
    );
}

foreach ([
    "fr.SOURCE_TYPE = 'INSCRIPCIO'",
    "fr.RELATION_TYPE = 'ORIGIN'",
    'JOIN factura',
    'IDEMPOTENCY_KEY',
    'SOURCE_CHANNEL',
    'f.TOTAL',
    'EMESA_ABANS_COBRAMENT',
    'invoice_before_payment_coverage',
    'UC004_COVERAGE_KEY',
] as $required) {
    assertTrue(
        str_contains($crossChannelRepository, $required),
        "Missing cross-channel coverage repository control: {$required}"
    );
}

foreach ([
    'SELECT DISTINCT',
    "fr.SOURCE_TYPE = 'INSCRIPCIO'",
    "fr.RELATION_TYPE = 'ORIGIN'",
    'uq_invoice_before_payment_source',
] as $required) {
    assertTrue(
        str_contains($coverageMigration, $required),
        "Missing UC-004 coverage migration guard: {$required}"
    );
}

assertFalse(
    str_contains($sifEndpoint, "payload['created_by']"),
    'SIF UC-004 endpoint must derive created_by from the signed actor'
);

foreach ([
    'http_response_code(410)',
    'UC004_LEGACY_MUTATION_RETIRED',
    'Flux llegat de factura abans de pagar retirat',
] as $required) {
    assertTrue(
        str_contains($legacyMutator, $required),
        "Legacy UC-004 mutator must fail closed: {$required}"
    );
}

assertFalse(
    str_contains($legacyMutator, '->generarFacturaElectronica_Alumnes('),
    'Retired legacy UC-004 endpoint must not call the legacy invoice writer'
);
assertFalse(
    str_contains($legacyMutator, 'include (')
        || str_contains($legacyMutator, 'include(')
        || str_contains($legacyMutator, 'require ')
        || str_contains($legacyMutator, 'require('),
    'Retired legacy UC-004 endpoint must reject before loading mutation dependencies'
);

echo "PASS: UC-004 uses session role + CSRF + HMAC + authoritative SIF flow.\n";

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
