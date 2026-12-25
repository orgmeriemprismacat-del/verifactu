<?php
header('Cache-Control: private, no-store, max-age=0');
header('Referrer-Policy: no-referrer');
header('X-Content-Type-Options: nosniff');

require dirname(__DIR__) . '/inc/comprovarSessio.php';

if (!$configOk) {
	?>
	<script>window.location.href = "/"</script>
	<?php
}
else {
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
?>
<!DOCTYPE HTML PUBLIC "-//W3C//DTD HTML 4.01//EN" "http://www.w3.org/TR/html4/strict.dtd">
<html lang="ca" prefix="og: http://ogp.me/ns# fb: http://ogp.me/ns/fb# video: http://ogp.me/ns/video#">
	<head>
		<meta charset="utf-8">
		<meta http-equiv="X-UA-Compatible" content="IE=edge">
		<meta name="viewport" content="width=device-width, initial-scale=1">
		<meta name="csrf-token-alumnes-lifecycle" content="<?php echo htmlspecialchars($csrfAlumnesLifecycle, ENT_QUOTES, 'UTF-8'); ?>">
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
		<link rel="stylesheet" href="/css/general.min.css?ver=1.0"/>
		<link rel="stylesheet" href="/assets/css/general_v5.min.css?ver=1.0"/>

		<!-- jQuery-->
		<script src="https://cdnjs.cloudflare.com/ajax/libs/jquery/3.7.1/jquery.min.js"></script>
		<!-- Popper JS -->
		<script src="https://cdnjs.cloudflare.com/ajax/libs/popper.js/1.12.9/umd/popper.min.js"></script>
		<!-- Bootstrap JS -->
		<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js" integrity="sha384-YvpcrYf0tY3lHB60NNkmXc5s9fDVZLESaAA55NDzOxhy9GkcIdslK1eN7N6jIeHz" crossorigin="anonymous"></script>
		<!-- Fontawesome -->
		<script src="https://kit.fontawesome.com/4c5c8acff3.js" crossorigin="anonymous"></script>
	</head>
	<body>
<?php
        // UC007 is an independent read entry. It does not depend on the
        // UC116 discount capability or the unpromoted legacy student bundle.
        require_once dirname(__DIR__, 2) . '/app/Uc007InvoiceEntryPageTag.php';
        echo Uc007InvoiceEntryPageTag::render();
?>
<?php if ($uc116DiscountSummaryAuthorized): ?>
        <section id="uc116-discount-direct" class="mx-auto my-3 p-3 border rounded" style="max-width:56rem" aria-labelledby="uc116-discount-direct-title">
            <h2 id="uc116-discount-direct-title" class="h5">Consulta del descompte d'una inscripció</h2>
            <form id="uc1120-discount-document-form" autocomplete="off" class="mb-3">
                <label for="uc1120-discount-document">Cerca de matrícules pel document identificatiu exacte</label>
                <div class="d-flex flex-wrap gap-2">
                    <input id="uc1120-discount-document" type="text" minlength="3" maxlength="30"
                           pattern="[A-Za-z0-9 .\/\-]{3,30}" class="form-control" style="max-width:20rem"
                           autocomplete="off" spellcheck="false" required>
                    <button class="btn btn-outline-primary" type="submit">Cercar matrícules</button>
                </div>
                <p class="small text-muted">Resultats limitats a 20 matrícules; cap dada d'identitat ni document es mostra en aquesta llista.</p>
            </form>
            <output id="uc1120-discount-search-status" role="status" aria-live="polite"></output>
            <ul id="uc1120-discount-search-list" aria-label="Matrícules trobades" class="mb-3"></ul>
            <form id="uc116-discount-direct-form" class="d-flex flex-wrap align-items-end gap-2">
                <label for="uc116-discount-direct-id">ID de matrícula WEB
                    <input id="uc116-discount-direct-id" class="form-control" type="number" min="1" max="2147483647" step="1" required inputmode="numeric">
                </label>
                <button class="btn btn-outline-primary" type="submit">Consultar descompte</button>
            </form>
            <?php if (getenv('SIF_UC002_LEGACY_MODAL_READ_ENABLED') === '1'): ?>
            <div class="d-flex flex-wrap align-items-center gap-2 mt-2">
                <button id="uc002-open-from-existing-search" type="button" class="btn btn-outline-primary">
                    Consultar pagaments SIF de la matrícula seleccionada
                </button>
                <a href="/alumnes/pagaments/" rel="nofollow">Obrir workspace de pagaments</a>
            </div>
            <output id="uc002-existing-search-status" role="status" aria-live="polite"></output>
            <?php endif; ?>
            <output id="uc116-discount-direct-result" role="status" aria-live="polite"></output>
            <p class="small text-muted mt-2">Inclou matrícules antigues sense UC116_DOC. La consulta no modifica cap descompte ni permet consultar documents privats.</p>
        </section>
        <!-- A read-only UC116 detail is deliberately NOT modalConsultaInformacio:
             that legacy modal invokes UC002 payment and UC106 link handlers. -->
        <dialog id="uc116-discount-readonly-dialog" aria-labelledby="uc116-discount-readonly-title"
                style="width:min(94vw,38rem);max-height:85vh;border:1px solid #777;border-radius:.6rem;padding:1.25rem">
            <h2 id="uc116-discount-readonly-title" class="h5">Fitxa del descompte de la matrícula · només lectura</h2>
            <div id="uc116-discount-readonly-detail" aria-live="polite"></div>
            <p class="small">Dades històriques del WEB. No autoritzen decisions, lectura del justificant, cobrament ni cap modificació.</p>
            <form method="dialog"><button type="submit" class="btn btn-secondary">Tancar fitxa</button></form>
        </dialog>
<?php endif; ?>
		<div class="contingut">
			<div class="sidebar h-100 position-fixed bg-white"></div>
			<div class="mainpanel h-100 position-relative float-end ps"></div>
		</div>
        <!-- Separate read-only modal: no legacy UC002/UC106 payment hooks. -->
        <div class="modal modal-info" id="prisma-modal-academic-enrollment" tabindex="-1"
             aria-labelledby="prisma-academic-title" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable modal-lg">
                <div class="modal-content p-3">
                    <div class="modal-header border-0">
                        <h2 class="modal-title h5" id="prisma-academic-title">Informació de la matrícula</h2>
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
		<link rel="stylesheet" href="/css/alumnes-mostrar-alumne.css?ver=qa-20261220-11"/>
		<script src="/js/general_v5.js?ver=1.0"></script>
		<link rel="stylesheet" href="/css/baixa-curs.css?v=2008-1">
        <script src="/js/baixa-curs.js?v=2008-4"></script>
		<link rel="stylesheet" href="/css/alumnes-canvi-curs.css?ver=9"/>
        <script src="/js/alumnes-canvi-curs.js?ver=9.5"></script>
        <script src="/js/consulta-pagament-v3.js?ver=qa-20261220-11"></script>
        <script src="/js/gestio-pagador-v2.js?ver=qa-20261220-11"></script>
        <script src="/js/alumnes-mostrar-alumne.js?ver=qa-20261225-course-link"></script>

<?php if (getenv('SIF_UC042_ECONOMIC_UI_ENABLED') === '1') { ?>
		<script src="/js/alumnes-mostrar-alumne-economica-sif.js?ver=qa-20261220-11"></script>
<?php } ?>
<!-- La revisió del canvi de curs no activa cap escriptura. -->
<?php if (getenv('SIF_USOC_UI_ENABLED') === '1') { ?>
		<script src="/js/alumnes-mostrar-alumne-usoc.js?ver=1.0"></script>
<?php } ?>

<?php if (getenv('SIF_NOVICE_PROMOTION_UI_ENABLED') === '1') { ?>
		<script src="/js/alumnes-mostrar-alumne-uc111.js?ver=1.1"></script>
<?php } ?>
<?php if (getenv('SIF_PAYMENT_ACCESS_OTP_ENABLED') === '1'): ?>
        <nav aria-label="Pagador autoritzat de la inscripció" style="margin:1rem 2rem">
            <a href="/alumnes-autoritzar-pagador.php" rel="nofollow">Canviar la persona que paga · Nom i correu autoritzats</a>
        </nav>
<?php endif; ?>
        <!-- The retired legacy modal must not recreate a non-versioned PAY invitation. The scoped payment reader exposes the existing authorized OTP entry. -->
<?php if ($uc116DiscountSummaryAuthorized): ?>
        <script defer src="/js/uc116-descompte-consulta.js?ver=uc116-4-uc087"></script>
<?php endif; ?>
<?php if ($uc116DiscountSummaryAuthorized): ?>
        <nav aria-label="Consulta de descomptes" style="position:absolute;right:1rem;top:.25rem;z-index:2">
            <a href="/alumnes-descomptes-historics.php" rel="nofollow">Històric de descomptes</a>
        </nav>
<?php endif; ?>
	</body>
</html>
<?php } ?>

