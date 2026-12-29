<?php

declare(strict_types=1);

// UC-001 staged invoice page. Disabled by default and fail-closed unless
// the UC-007 runtime, both 410 endpoints and pinned JS are installed.
// UC-005 remains an independently authorized optional capability.
// This is NOT a deploy authorization; see UC-001 dossier and E2E gates.
header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');

require_once dirname(__DIR__, 2) . '/app/Uc001InvoicePageCutoverGate.php';

$preflight = Uc001InvoicePageCutoverGate::inspect(
    dirname(__DIR__, 2),
    Uc001InvoicePageCutoverGate::environment()
);

if (!$preflight['ready_for_authenticated_runtime']) {
    // Report only code-owned names and booleans. Never print configured
    // values, filesystem roots, observed hashes or user/session details.
    $disabled = array_keys(array_filter($preflight['flags_enabled'], static fn ($value) => $value !== true));
    $disabled = array_values(array_diff($disabled, ['SIF_UC005_RECTIFICATION_UI_ENABLED']));
    error_log('INTRA_UC001_PAGE_PREFLIGHT '.json_encode([
        'disabled_flags'=>$disabled,
        'rectification_flag_valid'=>$preflight['rectification_flag_valid'],
        'approved_js_blob'=>$preflight['approved_js_blob'],
        'missing_files'=>$preflight['missing_files'],
        'mismatched_blobs'=>$preflight['mismatched_blobs'],
        'unapproved_security_files'=>$preflight['unapproved_security_files'],
    ], JSON_UNESCAPED_SLASHES));
    if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')) === 'GET') {
        require_once dirname(__DIR__) . '/IntranetErrorPage.php';
        IntranetErrorPage::render(503, 'consulta-factures');
        return;
    }
    http_response_code(503);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode([
        'ok' => false,
        'error_code' => 'UC001_INVOICE_PAGE_CUTOVER_NOT_READY',
        'error' => 'La consulta de factures està pendent de la integració SIF autoritzada.',
        'mutation_performed' => false,
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    return;
}

// A rendered invoice page is a GET-only resource. Reject write-method
// attempts before opening the session or producing a UC-005 CSRF token.
if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')) !== 'GET') {
    http_response_code(405);
    header('Content-Type: application/json; charset=utf-8');
    header('Allow: GET');
    echo json_encode([
        'ok' => false,
        'error_code' => 'UC001_INVOICE_PAGE_GET_ONLY',
        'mutation_performed' => false,
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    return;
}

$user = null;
$intranet = null;
$browserConfig = ['enabled' => false, 'csrf' => ''];
$paymentLinkConfig = ['enabled' => false, 'csrf' => ''];
$invoiceMailConfig = ['enabled' => false, 'qa_enabled' => false, 'development' => false,
    'csrf' => '', 'storage_scope' => ''];

try {
    require_once dirname(__DIR__, 2) . '/app/LegacyInvoiceReadContext.php';
    require_once dirname(__DIR__, 2) . '/app/LegacyInvoiceReadAuthorization.php';
    require_once dirname(__DIR__, 2) . '/app/LegacyInvoiceMutationAuthorization.php';
    require_once dirname(__DIR__, 2) . '/app/SifAuthenticatedActor.php';
    // UC-007 reading requires session and read permission but NEVER UC-005.
    [$user, $intranet] = LegacyInvoiceReadContext::open('/alumnes/factura/');

    if ($preflight['rectification_enabled'] === true) {
        // Only the explicitly enabled UC-005 capability gets rectification
        // presentation. The invoice mail action below independently reuses the
        // access/CSRF service and never enables invoice rectifications.
        require_once dirname(__DIR__, 2) . '/app/SifRectificationAccess.php';
        require_once dirname(__DIR__, 2) . '/app/Uc001InvoicePageActorMode.php';
        $browserConfig = Uc001InvoicePageActorMode::forAuthorizedReader(
            static fn (): array => SifRectificationAccess::resolve($user, $intranet),
            static fn (): string => SifRectificationAccess::csrfToken()
        );
    }

    // Invoice mail is independent of the optional UC005 rectification UI.
    // SIF rechecks FULL scope, fiscal contact confirmation and transport on
    // every command. DEV also offers the distinct QA-only scope and redirects
    // its transport according to DEC-DEV-MAIL-REDIRECT-2026-10-26-01.
    if (in_array(strtolower(trim((string) getenv('SIF_ENV'))),
        ['development', 'test', 'preproduction', 'production'], true)) {
        require_once dirname(__DIR__, 2) . '/app/SifRectificationAccess.php';
        require_once dirname(__DIR__, 2) . '/app/Uc049InvoiceMailPageConfig.php';
        $invoiceMailConfig = Uc049InvoiceMailPageConfig::forAuthorizedReader(
            (string) getenv('SIF_ENV'),
            static fn (): array => SifRectificationAccess::resolve($user, $intranet),
            static fn (): string => SifRectificationAccess::csrfToken(),
            $_SESSION
        );
    }

    if (getenv('SIF_ENV') === 'development' && getenv('SIF_INVOICE_PAYMENT_LINK_DEV_ENABLED') === '1') {
        require_once dirname(__DIR__, 2) . '/app/SifRectificationAccess.php';
        try {
            SifRectificationAccess::resolve($user, $intranet);
            $paymentLinkConfig = ['enabled' => true, 'csrf' => SifRectificationAccess::csrfToken()];
        } catch (Throwable $e) { /* Read-only consultation remains available. */ }
    }

    // UC-005/UC-049 resolve may refresh roles, and read access can be revoked.
    // Revalidate even in read-only mode, independently of the edit right.
    LegacyInvoiceReadAuthorization::assertCanView($user, '/alumnes/factura/');
} catch (Throwable $exception) {
    $status = (int) $exception->getCode();
    $status = $status === 401 || $status === 403 ? $status : 503;
    if ($status === 503) error_log('INTRA_UC001_PAGE_RUNTIME kind='.get_class($exception)
        .' source='.basename($exception->getFile()).':'.$exception->getLine());
    require_once dirname(__DIR__) . '/IntranetErrorPage.php';
    IntranetErrorPage::render($status, 'consulta-factures');
    return;
} finally {
    // Mirror the read context's session persistence convention.
    if (class_exists('LegacyInvoiceReadContext', false)) {
        LegacyInvoiceReadContext::persist($user, $intranet);
    }
}

header('Content-Type: text/html; charset=utf-8');
?>
<!DOCTYPE html>
<html lang="ca">
<head>
    <meta charset="utf-8">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Consulta de factures SIF</title>
    <link rel="stylesheet" href="https://stackpath.bootstrapcdn.com/bootstrap/4.5.0/css/bootstrap.min.css">
    <link rel="stylesheet" href="/css/general.min.css?ver=1.0">
    <link rel="stylesheet" href="/css/forms.min.css?ver=1.0">
    <link rel="stylesheet" href="/css/table.css?ver=1.0">
    <link rel="stylesheet" href="/css/alerts.min.css?ver=1.0">
    <link rel="stylesheet" href="/css/modals.min.css?ver=1.0">
    <link rel="stylesheet" href="/css/alumnes-factura.css?ver=1.0">
    <?php if ($invoiceMailConfig['enabled'] === true): ?>
    <link rel="stylesheet" href="/css/uc049-invoice-mail.css?v=1">
    <?php endif; ?>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/jquery/3.5.1/jquery.min.js"></script>
    <script src="https://stackpath.bootstrapcdn.com/bootstrap/4.5.0/js/bootstrap.min.js"></script>
    <script src="https://kit.fontawesome.com/4c5c8acff3.js"></script>
</head>
<body>
    <div class="contingut">
        <div class="sidebar h-100 position-fixed bg-white"></div>
        <div class="mainpanel h-100 position-relative float-right ps"></div>
    </div>
    <!-- Local modals use synchronous Bootstrap transitions: a fast query or
         related-invoice response must not lose show/hide while transitioning. -->
    <div class="modal" id="modalLoading" tabindex="-1" role="dialog" aria-hidden="true">
      <div class="modal-dialog modal-dialog-centered" role="document">
        <div class="modal-content"><div class="modal-body text-center" role="status">Carregant la consulta…</div></div>
      </div>
    </div>
    <div class="modal" id="modalErrors" tabindex="-1" role="alertdialog" aria-labelledby="uc001-error-title" aria-modal="true">
      <div class="modal-dialog" role="document"><div class="modal-content">
        <div class="modal-header"><h5 class="modal-title" id="uc001-error-title">Consulta no disponible</h5>
          <button type="button" class="close" data-dismiss="modal" aria-label="Tanca"><span aria-hidden="true">&times;</span></button></div>
        <div class="modal-body" role="alert"></div>
      </div></div>
    </div>
    <div class="modal" id="modalSuccess" tabindex="-1" role="dialog" aria-labelledby="uc001-success-title" aria-modal="true">
      <div class="modal-dialog" role="document"><div class="modal-content">
        <div class="modal-header"><h5 class="modal-title" id="uc001-success-title">Operació completada</h5>
          <button type="button" class="close" data-dismiss="modal" aria-label="Tanca"><span aria-hidden="true">&times;</span></button></div>
        <div class="modal-body"></div>
      </div></div>
    </div>
    <div class="modal" id="modalConsultaInformacio" tabindex="-1" role="dialog" aria-labelledby="uc001-detail-title" aria-modal="true">
      <div class="modal-dialog modal-lg" role="document"><div class="modal-content">
        <div class="modal-header"><h5 class="modal-title" id="uc001-detail-title">Consulta de factura</h5>
          <button type="button" class="close" data-dismiss="modal" aria-label="Tanca"><span aria-hidden="true">&times;</span></button></div>
        <div class="modal-body"></div>
      </div></div>
    </div>
    <div class="modal" id="modalPrevisualizaFactura" tabindex="-1" role="dialog" aria-labelledby="uc001-preview-title" aria-modal="true">
      <div class="modal-dialog modal-lg" role="document"><div class="modal-content">
        <div class="modal-header"><h5 class="modal-title" id="uc001-preview-title">Resum de factura històrica</h5>
          <button type="button" class="close" data-dismiss="modal" aria-label="Tanca"><span aria-hidden="true">&times;</span></button></div>
        <div class="modal-body"></div>
      </div></div>
    </div>
    <script src="/js/uc001-read-ui.js?ver=1.0"></script>
    <script>
        window.sifUc005RectificationConfig = <?php
            echo json_encode(
                $browserConfig,
                JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
                | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR
            );
        ?>;
    </script>
    <script>window.sifInvoicePaymentLinkConfig = <?= json_encode($paymentLinkConfig, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_THROW_ON_ERROR) ?>;</script>
    <script src="/js/alumnes-factura.js?v=invoice-payment-link-20261228-partial"></script>
    <?php if ($invoiceMailConfig['enabled'] === true): ?>
    <script>
        window.sifUc049InvoiceMailConfig = <?php
            echo json_encode(
                $invoiceMailConfig,
                JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
                | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR
            );
        ?>;
    </script>
    <script src="/js/uc049-invoice-mail.js?v=1"></script>
    <?php endif; ?>
</body>
</html>

