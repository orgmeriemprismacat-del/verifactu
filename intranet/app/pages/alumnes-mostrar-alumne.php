<?php
declare(strict_types=1);
header('Cache-Control: private, no-store, max-age=0');
header('Referrer-Policy: no-referrer');
header('X-Content-Type-Options: nosniff');

$app = dirname(__DIR__);
$stage = 'SESSION';
$level = ob_get_level();
try {
    require_once $app . '/IntranetRuntimeEnvironment.php';
    IntranetRuntimeEnvironment::load();
    require_once $app . '/IntranetStudentConsultationAccess.php';
    require_once $app . '/IntranetDevHome.php';
    require $app . '/inc/comprovarSessio.php';
    if (!$configOk) {
        $stage = $intraSessionStage ?? 'SESSION_BOOTSTRAP';
        throw new RuntimeException('Sessió no disponible', ($intraSessionFailureStatus ?? 503) === 401 ? 401 : 503);
    }
    $host=IntranetStudentConsultationAccess::host();
    if (!in_array($_SERVER['HTTP_HOST']??'',[$host,$host.':443'],true)) throw new RuntimeException('Canal no disponible',404);
    $stage = 'ACL';
    require_once $app . '/SifAuthenticatedActor.php';
    $user = SifAuthenticatedActor::fromSerializedSession($_SESSION['usuari'] ?? null);
    [$actor] = SifAuthenticatedActor::fromUser($user);
    $technicalNotices=IntranetStudentConsultationAccess::technicalNotices($actor);
    LegacyInvoiceReadAuthorization::assertCanView($user, IntranetStudentConsultationAccess::ROUTE);
    if (getenv('SIF_ENV')==='preproduction' && empty($_SESSION['dev_csrf'])) $_SESSION['dev_csrf']=bin2hex(random_bytes(32));
    $logoutCsrf = $_SESSION['dev_csrf'] ?? '';
    if (!is_string($logoutCsrf) || $logoutCsrf === '') throw new RuntimeException('Sessió incompleta',401);
    $csrfLogoutField = '<input type="hidden" name="csrf" value="' . htmlspecialchars($logoutCsrf, ENT_QUOTES, 'UTF-8') . '">';
    $canEditPage = false;
    try {
        IntranetStudentConsultationAccess::requireEditPermission($user);
        $canEditPage = true;
    } catch (Throwable $error) {
        // A missing WRITE policy must not prevent the independently authorized READ.
        if ($error->getCode() !== 403) error_log('INTRA_DEV_STUDENT_EDIT_POLICY_UNAVAILABLE class='.get_class($error));
    }
	if (empty($_SESSION['csrf_alumnes_lifecycle'])) {
		$_SESSION['csrf_alumnes_lifecycle'] = bin2hex(random_bytes(32));
	}
	$csrfAlumnesLifecycle = $_SESSION['csrf_alumnes_lifecycle'];
	// Scoped token for non-fiscal contact and general-observation edits only.
	require_once dirname(__DIR__) . '/IntranetMutationCsrf.php';
	$csrfConsultaAlumne = IntranetMutationCsrf::token('alumne_consulta');
    require_once dirname(__DIR__, 2) . '/app/UC116DiscountSummaryAccess.php';
    $uc116DiscountSummaryAuthorized = false;
    $csrfUc116DiscountSummary = '';
    try {
        UC116DiscountSummaryAccess::actor((bool) ($configOk ?? false));
        $csrfUc116DiscountSummary = UC116DiscountSummaryAccess::csrfToken();
        $uc116DiscountSummaryAuthorized = true;
    } catch (Throwable $ignored) {
        // An unrelated reader of Consulta alumne must not inherit the
        // sensitive discount-metadata capability from a page permission.
    }
    $stage = 'SHELL_RENDER';
    ob_start();
?>
<section class="consulta-alumne-v12">
    <p id="consulta-alumne-status" role="status" aria-live="polite" class="small mt-3"></p>
    <p id="consulta-alumne-search-warning" role="status" class="alert alert-warning" hidden></p>
    <div id="consulta-alumne-content"><p role="status">Carregant el cercador d’alumnes…</p></div>
</section>
<?php
    $content = (string) ob_get_clean();
    $reader = new ConnexioIntranet();
    try {
        $reader->connectarBD();
        $shell = IntranetDevHome::render($reader, $user, '', $csrfLogoutField, null,
            ['route'=>IntranetStudentConsultationAccess::ROUTE,'content'=>$content]);
    } finally { $reader->desconectarBD(); }
    $stage = 'DOCUMENT';
?>
<!doctype html>
<html lang="ca" prefix="og: http://ogp.me/ns# fb: http://ogp.me/ns/fb# video: http://ogp.me/ns/video#">
	<head>
		<meta charset="utf-8">
		<meta http-equiv="X-UA-Compatible" content="IE=edge">
		<meta name="viewport" content="width=device-width, initial-scale=1">
		<meta name="csrf-token-alumnes-lifecycle" content="<?php echo htmlspecialchars($csrfAlumnesLifecycle, ENT_QUOTES, 'UTF-8'); ?>">
		<meta name="prisma-student-edit" content="<?= $canEditPage ? '1' : '0' ?>">
        <?php foreach (['general','enrollment','payment'] as $scope): ?>
        <?php if (!IntranetStudentConsultationAccess::editorAvailable($scope)): ?>
        <meta name="prisma-editor-disabled" content="<?= $scope ?>">
        <?php endif; endforeach; ?>
        <?php if ($technicalNotices): ?><meta name="prisma-student-technical" content="1"><?php endif; ?>
		<meta name="csrf-token-alumne-consulta" content="<?php echo htmlspecialchars($csrfConsultaAlumne, ENT_QUOTES, 'UTF-8'); ?>">
<?php if (getenv('SIF_ENV')==='development' && getenv('INTRA_ACADEMIC_IDENTITY_PROJECTION_READ_ENABLED')==='1'): ?>
        <meta name="prisma-identity-projection-read" content="1">
<?php if (getenv('INTRA_ACADEMIC_IDENTITY_PROJECTION_WRITE_ENABLED')==='1'): ?>
        <meta name="prisma-identity-projection" content="1">
<?php endif; ?>
<?php elseif (getenv('SIF_ENV')==='development' && getenv('INTRA_ACADEMIC_IDENTITY_PREVIEW_ENABLED')==='1'): ?>
        <meta name="prisma-identity-preview" content="1">
<?php endif; ?>
<?php if (getenv('SIF_UC042_ECONOMIC_UI_ENABLED')==='1' && getenv('SIF_STUDENT_ECONOMIC_READ_ENABLED')==='1'): ?>
        <meta name="prisma-economic-history" content="1">
<?php endif; ?>
<?php if (getenv('INTRA_PENDING_REFUNDS_DEV') === '1' && is_file(dirname(__DIR__).'/PendingRefundInbox.php')): ?>
        <meta name="prisma-refund-summary" content="1">
<?php if ($canEditPage && getenv('SIF_ENV')==='development' && getenv('INTRA_PENDING_REFUNDS_WRITE_DEV')==='1'): ?>
        <meta name="prisma-wallet-case" content="1">
<?php endif; ?>
<?php if ($canEditPage && getenv('SIF_ENV')==='development' && getenv('INTRA_PENDING_REFUNDS_WRITE_DEV')==='1'
    && getenv('SIF_UC042_ECONOMIC_UI_ENABLED')==='1' && getenv('SIF_STUDENT_ECONOMIC_READ_ENABLED')==='1'): ?>
        <meta name="prisma-wallet-transfer" content="1">
<?php endif; ?>
<?php if ($canEditPage && getenv('SIF_ENV')==='development' && getenv('INTRA_PENDING_REFUNDS_RETENTION_DEV')==='1'
    && getenv('INTRA_PENDING_REFUNDS_WRITE_DEV')==='1' && getenv('SIF_UC042_ECONOMIC_UI_ENABLED')==='1'
    && getenv('SIF_STUDENT_ECONOMIC_READ_ENABLED')==='1'): ?>
        <meta name="prisma-wallet-retention" content="1">
<?php endif; ?>
<?php if ($canEditPage && getenv('INTRA_PENDING_REFUNDS_DIRECT_INTAKE_DEV')==='1'
    && getenv('INTRA_PENDING_REFUNDS_WRITE_DEV')==='1'): ?>
        <meta name="prisma-wallet-intake" content="1">
<?php endif; ?>
<?php endif; ?>
<?php require_once dirname(__DIR__, 2) . '/app/Uc007InvoiceEntryPageTag.php'; ?>
<?php
    // Do not advertise a page or a PDF action that needs the separate
    // Factures READ permission to a reader of Consulta alumne alone.
    $invoiceHistoryReady = getenv('SIF_ENV')==='development' && getenv('SIF_UC042_ECONOMIC_UI_ENABLED')==='1' && getenv('SIF_STUDENT_ECONOMIC_READ_ENABLED')==='1';
    $invoiceQueryReady = Uc007InvoiceEntryPageTag::queryReady();
    $invoicePageReady = Uc007InvoiceEntryPageTag::pageReady() && $invoiceQueryReady;
    $invoiceDocumentStatus = Uc007InvoiceEntryPageTag::documentReadiness();
    $invoiceDocumentReady = $invoiceDocumentStatus === 'READY';
    $legacyInvoiceReady = getenv('SIF_ENV')==='development';
    if ($legacyInvoiceReady || $invoiceHistoryReady || $invoiceQueryReady || $invoicePageReady || $invoiceDocumentReady) {
        try {
            LegacyInvoiceReadAuthorization::assertCanView($user, '/alumnes/factura/');
        } catch (Throwable $error) {
            $legacyInvoiceReady = $invoiceHistoryReady = $invoiceQueryReady = $invoicePageReady = $invoiceDocumentReady = false;
            $invoiceDocumentStatus = 'UNAVAILABLE';
        }
    }
?>
<?php if ($legacyInvoiceReady): ?>
        <meta name="prisma-legacy-enrollment-invoices" content="1">
<?php endif; ?>
<?php if ($invoiceHistoryReady): ?>
        <meta name="prisma-enrollment-invoices" content="1">
<?php endif; ?>
<?php if ($invoiceQueryReady): ?>
        <meta name="prisma-uc007-query" content="1">
<?php endif; ?>
<?php if ($invoicePageReady): ?>
        <meta name="prisma-uc007-invoice-entry" content="1">
<?php endif; ?>
<?php if ($invoiceHistoryReady || $invoiceQueryReady): ?>
        <meta name="prisma-uc080-fiscal-pdf-status" content="<?php echo htmlspecialchars($invoiceDocumentStatus, ENT_QUOTES, 'UTF-8'); ?>">
<?php endif; ?>
<?php if ($invoiceDocumentReady): ?>
        <meta name="prisma-uc080-fiscal-pdf" content="1">
<?php endif; ?>
<?php if ($uc116DiscountSummaryAuthorized): ?>
        <meta name="csrf-token-uc116-discount-summary" content="<?php echo htmlspecialchars($csrfUc116DiscountSummary, ENT_QUOTES, 'UTF-8'); ?>">
<?php endif; ?>

        <!-- UC002: hard block of legacy economic click/submit GET handlers. -->
        <script defer src="/js/uc002-legacy-modal-guard.js?ver=uc002-safe-20261023"></script>
        <?php
        // Optional read-only UI from #903; backend remains 503 until E2E.
        require_once dirname(__DIR__, 2) . '/app/Uc002LegacyModalPageTag.php';
        echo Uc002LegacyModalPageTag::render();
        ?>

		<title>Consulta alumne | Intranet</title>

		<!-- Bootstrap CSS -->
		<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet" integrity="sha384-QWTKZyjpPEjISv5WaRU9OFeRpok6YctnYmDr5pNlyT2bRjXh0JMhjY6hW+ALEwIH" crossorigin="anonymous">
		<!-- CSS General -->
		<link rel="stylesheet" href="/assets/css/general.min.css"/>
		<link rel="stylesheet" href="/assets/css/general_v5.min.css?ver=1.0"/>
        <link rel="stylesheet" href="/assets/css/inici.min.css"/>
        <link rel="stylesheet" href="/css/intra-dev-access.css"/>
        <link rel="stylesheet" href="/css/intra-environments.css"/>
        <script defer src="/js/intra-dev-shell.js"></script>
<?php if (filter_var(getenv('INTRA_NOTIFICACIONS_ENABLED') ?: '0', FILTER_VALIDATE_BOOLEAN)): ?>
        <link rel="stylesheet" href="/css/notificacions.css">
        <script defer src="/js/notificacions.js"></script>
<?php endif; ?>

		<!-- jQuery-->
		<script src="https://cdnjs.cloudflare.com/ajax/libs/jquery/3.7.1/jquery.min.js"></script>
		<!-- Popper JS -->
		<script src="https://cdnjs.cloudflare.com/ajax/libs/popper.js/1.12.9/umd/popper.min.js"></script>
		<!-- Bootstrap JS -->
		<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js" integrity="sha384-YvpcrYf0tY3lHB60NNkmXc5s9fDVZLESaAA55NDzOxhy9GkcIdslK1eN7N6jIeHz" crossorigin="anonymous"></script>
		<!-- Fontawesome -->
		<script src="https://kit.fontawesome.com/4c5c8acff3.js" crossorigin="anonymous"></script>
	</head>
	<body class="portal-page intra-theme--dev" data-consulta-alumne-shell="1">
        <?= $shell ?>
        <!-- Separate read-only modal: no legacy UC002/UC106 payment hooks. -->
        <div class="modal modal-info" id="prisma-modal-academic-enrollment" tabindex="-1"
             aria-labelledby="prisma-academic-title" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable modal-lg">
                <div class="modal-content">
                    <div class="modal-header border-0">
                        <div class="v12-dialog-title"><p id="prisma-academic-context" class="mb-1"></p>
                        <h2 class="modal-title h5" id="prisma-academic-title">Consulta informació</h2></div>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tanca"></button>
                    </div>
                    <div class="modal-body" aria-live="polite"></div>
                    <div class="modal-footer border-0 justify-content-center">
                        <button type="button" class="btn btn-info" data-bs-dismiss="modal">Tanca</button>
                    </div>
                </div>
            </div>
        </div>
		<link rel="stylesheet" href="/css/forms.min.css?ver=1.0"/>
		<link rel="stylesheet" href="/css/table.css?ver=1.0"/>
		<link rel="stylesheet" href="/css/table-responsive.css?ver=1.0"/>
		<link rel="stylesheet" href="/css/alerts.min.css?ver=1.0"/>
		<link rel="stylesheet" href="/css/modals.min.css?ver=1.0"/>
		<script src="/js/general_v5.js?ver=qa-20261225-shell"></script>
		<link rel="stylesheet" href="/css/baixa-curs.css?v=20261230-v4-review-actions">
        <script src="/js/baixa-curs.js?v=2008-9-v40-al012-estat-avisos"></script>
		<link rel="stylesheet" href="/css/alumnes-canvi-curs.css?ver=20261228-v9-review"/>
        <link rel="stylesheet" href="/css/alumnes-mostrar-alumne.css?ver=qa-20261227-certificates-v12-invoice-viewer-diners-main-screen-scope-payer-fiscal-read-recovery-panels-profile-notes-dev-visual-badges-panel-status-outline-row-wallet-acl-20261228-balances-campus-fragment-wallet-scope-read-info-identity-invoice-context-pdf-20261228-wallet-v3-flow-retention-fields-source-cert-viewer-20261228-info-v3-design-info-edit-tab-mini-acl-20261228-compact-badges-cert-download-20261228-info-v3-parity-20261228-full-parity-20261228-invoice-pdf-diagnostics-20261228-scope-parity-20261228-cert-modal-polish-20261228-dev-observed-20261228-info-clean-20261228-invoice-preview-web-20261228-final-dev-20261228-invoice-corporate-sif-recheck-20261228-four-blockers-20261228-invoice-multi-evidence-20261229-usoc-wallet-grid-20261230-info-payment-recovery-20261230-modal-save-review-20261230-wallet-header-20261230-info-modal-anchor-20261230-paritat-20261230-info-date-tab-20261231-info-short-20270101-info-payer-20270101"/>
        <script src="/js/alumnes-canvi-curs.js?ver=9.34-uc071-native"></script>
        <script src="/js/consulta-pagament-v3.js?ver=qa-20261220-11-paritat-20261230-info-mail-31-info-reminder-20270101"></script>
        <script src="/js/prisma-fiscal-province.js?v=20261230b"></script>
        <script src="/js/gestio-pagador-v2.js?ver=qa-20261230-v13-native-payer-fiscal-info-payer-20270101"></script>
        <script src="/js/alumnes-mostrar-alumne.js?ver=info-storage-20270101-qa-20261227-certificates-v12-invoice-viewer-diners-main-screen-scope-read-recovery-baixa-v4b-profile-notes-dev-visual-info-refresh-cert-edition-modes-20261228-badges-uc071-info-web-retry-outline-row-wallet-acl-20261228-balances-baixa-expedient-wallet-refresh-proof-wallet-scope-read-info-read-recovery-invoice-context-pdf-20261228-wallet-v3-flow-retention-fields-source-split-case-web-cert-viewer-20261228-info-v3-design-info-edit-tab-uc071-retry-pdf-mini-acl-20261228-compact-badges-cert-download-20261228-info-v3-parity-20261228-full-parity-20261228-invoice-pdf-diagnostics-20261228-scope-parity-20261228-invoice-row-scope-20261228-cert-modal-polish-20261228-legacy-invoice-copy-20261228-dev-observed-20261228-baixa-reserves-info-clean-20261228-invoice-preview-web-20261228-final-dev-20261228-invoice-corporate-sif-recheck-20261228-four-blockers-20261228-invoice-web-pdf-integrity-20261229-wallet-resume-20261229-projection-only-29-invoice-multi-evidence-20261229-wallet-form-29-invoice-dev-diagnostics-20261229-wallet-review-29-baixa-owner-context-29-invoice-empty-channel-diagnostic-20261230-gift-resume-20261230-usoc-mail-recovery-20261230-info-payment-recovery-20261230-modal-save-review-20261230-wallet-native-review-20261230-wallet-usoc-multi-resume-20261230-invoice-informative-preview-20261230-info-modal-anchor-20261230-invoice-modal-anchor-20261230-baixa-invoice-anchor-fix-20261230-wallet-multi-fiscal-split-20261230-wallet-shared-v2-20261230-wallet-joint-r-20261230-wallet-joint-v3-20261230-usoc-student-bank-20261230-paritat-20261230-info-date-tab-20261231-wallet-usoc-31-info-lock-usoc-31b-info-mail-31-info-native-balance-20261231-wallet-cap31-info-reminder-20270101-info-terms-20270101-info-payer-20270101-info-recovery-20270101"></script>

<!-- V12: la disponibilitat de cada matrícula és al llistat; el detall SIF es consulta a Pagament/Gestió de diners. -->
<!-- La revisió del canvi de curs no activa cap escriptura. -->
<?php if (getenv('SIF_USOC_UI_ENABLED') === '1') { ?>
		<script src="/js/alumnes-mostrar-alumne-usoc.js?ver=1.0"></script>
<?php } ?>

<?php if (getenv('SIF_NOVICE_PROMOTION_UI_ENABLED') === '1') { ?>
		<script src="/js/alumnes-mostrar-alumne-uc111.js?ver=qa-20261228-read-panels-intranet-acl-status-dev-observed-20261228"></script>
<?php } ?>
        <!-- The retired legacy modal must not recreate a non-versioned PAY invitation. The scoped payment reader exposes the existing authorized OTP entry. -->
<?php if ($uc116DiscountSummaryAuthorized): ?>
        <script defer src="/js/uc116-descompte-consulta.js?ver=uc116-v12-context-clean-20261228-final-dev"></script>
<?php endif; ?>
	</body>
</html>
<?php
} catch (Throwable $error) {
    while (ob_get_level() > $level) ob_end_clean();
    $status = in_array($error->getCode(), [401,403,404], true) ? $error->getCode() : 503;
    $reference = bin2hex(random_bytes(8));
    error_log('INTRA_DEV_STUDENT_CONSULTATION_PAGE stage='.$stage.' ref='.$reference.' status='.$status.' class='.get_class($error));
    require_once $app . '/IntranetErrorPage.php';
    IntranetErrorPage::render($status, 'consulta-alumne', $reference);
}
?>
