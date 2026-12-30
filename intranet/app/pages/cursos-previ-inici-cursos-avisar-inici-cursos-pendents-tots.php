<?php
// Pàgina privada: ruta fixa i autorització de lectura abans de renderitzar.
declare(strict_types=1);
$sectionBufferLevel = ob_get_level();
$sectionPhase = 'DEPENDENCIES';
ob_start();
try {
    require_once dirname(__DIR__) . '/IntranetSectionLoadDiagnostic.php';
    $sectionPhase = 'METHOD';
    $method = $_SERVER['REQUEST_METHOD'] ?? '';
    if (!in_array($method, ['GET','POST'], true)) {
        header('Allow: GET, POST');
        throw new RuntimeException('METHOD_NOT_ALLOWED', 405);
    }
    $sectionPhase = 'DEPENDENCIES';
    require_once dirname(__DIR__) . '/ConnexioWeb.php';
    require_once dirname(__DIR__) . '/IntranetSectionAccess.php';
    require_once dirname(__DIR__) . '/IntranetMutationCsrf.php';
    $sectionPhase = 'SESSION';
    require dirname(__DIR__) . '/inc/comprovarSessio.php';
    if (($configOk ?? false) !== true) {
        throw new RuntimeException('INTRANET_SESSION_REVALIDATION', ($intraSessionFailureStatus ?? 503) === 401 ? 401 : 503);
    }
    $route = '/cursos/previ-inici-cursos/avisar-inici-cursos-pendents-tots/';
    $sectionPhase = 'ACL';
    $user = IntranetSectionAccess::authorize((bool) ($configOk ?? false), $route);
    header('Cache-Control: private, no-store');
    require_once dirname(__DIR__) . '/PendingCourseNotices.php';
    require_once dirname(__DIR__) . '/PendingCourseDelivery.php';
    require_once dirname(__DIR__) . '/MailConfig.php';
    if ($method === 'POST') {
        IntranetSectionAccess::authorize(true,$route,IntranetSectionAccess::WRITE);
        IntranetMutationCsrf::assertValid('avis_inici_tots', $_SERVER);
        $host = $_SERVER['HTTP_HOST'] ?? '';
        if (($_SERVER['HTTP_ORIGIN'] ?? '') !== 'https://'.preg_replace('/:443$/D','',$host)
            || empty($_SESSION['cur013_key'])) throw new RuntimeException('CUR013_ORIGIN',403);
        $sectionPhase = 'DELIVERY';
        try {
            if (array_key_exists('qa_variant',$_POST)) {
                // Explicit isolated action: never fall through to delivery of actual enrolments.
                $case=$_POST['qa_variant'];
                $result=is_string($case) && ($_POST['channel']??null)==='qa'
                    ? PendingCourseDelivery::runQaVariant($case,IntranetPendingCourseMailComposer::signatureFor($user)) : 'blocked';
            } else {
                $result = PendingCourseDelivery::dispatch($_POST,$_SESSION['cur013_key'],IntranetPendingCourseMailComposer::signatureFor($user));
            }
        } catch (InvalidArgumentException $invalid) {
            $result = $invalid->getCode() === 422 ? 'deadline' : 'blocked';
        }
        while (ob_get_level() > $sectionBufferLevel) ob_end_clean();
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['status'=>$result], JSON_THROW_ON_ERROR);
        exit;
    }
    $csrf = IntranetMutationCsrf::token('avis_inici_tots');
    $sectionCanEdit = false;
    try {
        IntranetSectionAccess::authorize(true,$route,IntranetSectionAccess::WRITE);
        $sectionCanEdit = true;
    } catch (Throwable $editError) {
        if ($editError->getCode() !== 403) error_log('INTRA_SECTION_EDIT_POLICY_UNAVAILABLE class=' . get_class($editError));
    }
    $sectionPhase = 'NOTICE_CHANNEL';
    $channel = $sectionCanEdit ? PendingCourseDelivery::channel() : '';
    $reason = !$sectionCanEdit ? 'Cal permís d’edició per enviar correus.' :
        (!$channel && getenv('SIF_ENV')==='development' ? PendingCourseDelivery::unavailableReason() : '');
    if ($channel && !PendingCourseDelivery::storageAvailable()) {
        $channel = '';
        $reason = 'El registre privat d’avisos no està disponible. Pots consultar els cursos, però no enviar correus.';
    }
    $_SESSION['cur013_key'] ??= bin2hex(random_bytes(32));
    try {
        $sectionPhase = 'NOTICE_READ';
        $groups = PendingCourseNotices::read(new ConnexioWeb(),null,getenv('SIF_ENV') === 'development');
        $sectionPhase = 'NOTICE_RENDER';
        $fragment = PendingCourseNotices::render($groups,$channel,$_SESSION['cur013_key'],$reason);
        if ($channel === 'qa') {
            $fragment .= '<section class="cur013" data-qa-variant-suite>'
                .'<h2>Prova de correus amb dades fictícies</h2>'
                .'<p>Només a la bústia de proves: un avís i un resguard per cas. No modifica cap matrícula ni observació.</p>'
                .'<div class="notice-actions"><button type="button" data-qa-variant="entity">Prova pagament d’entitat</button>'
                .'<output role="status" data-qa-result="entity" aria-live="polite"></output></div>'
                .'<div class="notice-actions"><button type="button" data-qa-variant="response">Prova resposta prèvia</button>'
                .'<output role="status" data-qa-result="response" aria-live="polite"></output></div></section>'
                .'<script defer src="/js/cur013-qa-variants.js?v=20261230b"></script>';
        }
    } catch (Throwable $readError) {
        while (ob_get_level() > $sectionBufferLevel + 1) ob_end_clean();
        $diagnostic = IntranetSectionLoadDiagnostic::describe(__FILE__,$sectionPhase,$readError);
        http_response_code($diagnostic['status']);
        $ref = htmlspecialchars($diagnostic['reference'],ENT_QUOTES,'UTF-8');
        $fragment = '<section class="cur013"><div class="notice-warning" role="alert">'
            .'No s’ha pogut recuperar el llistat de cursos pendents. No es pot enviar cap avís.'
            .' <span>Referència '.$ref.'</span> <a href="">Torna-ho a provar</a></div></section>';
    }
    $sectionPhase = 'NOTICE_PORTAL';
    require_once dirname(__DIR__) . '/IntranetDevSectionLayout.php';
    $sectionShell = IntranetDevSectionLayout::render($user, $route, $fragment);
    if (getenv('SIF_ENV') === 'development') {
        if ($sectionShell === null) throw new RuntimeException('CUR013_PORTAL_REQUIRED', 403);
        require_once dirname(__DIR__) . '/IntranetDevAccess.php';
        while (ob_get_level() > $sectionBufferLevel) ob_end_clean();
        IntranetDevAccess::renderNoticePortal($sectionShell, $csrf);
    }
    $pageContent = '<div class="p-3"><button type="button" class="btn-menu btn btn-primary" aria-label="Obre/tanca el menú">☰</button></div><div id="content-page" class="px-3 py-2">' . $fragment . '</div>';

    while (ob_get_level() > $sectionBufferLevel) ob_end_flush();
} catch (Throwable $error) {
    while (ob_get_level() > $sectionBufferLevel) ob_end_clean();
    if (class_exists(IntranetSectionLoadDiagnostic::class, false)) {
        IntranetSectionLoadDiagnostic::respond(IntranetSectionLoadDiagnostic::describe(
            __FILE__, $sectionPhase, $error, $intraSessionFailureStatus ?? null,
            $intraSessionStage ?? null, $intraSessionError ?? null));
    }
    http_response_code(503);
    exit('No s’ha pogut carregar l’apartat.');
}
?>
<!doctype html>
<html lang="ca">
	<head>
		<meta charset="utf-8">
        <meta name="avis-csrf" content="<?php echo htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8'); ?>">
		<meta http-equiv="X-UA-Compatible" content="IE=edge">
		<meta name="viewport" content="width=device-width, initial-scale=1">
        <?php if ($sectionShell !== null): ?><meta name="prisma-student-edit" content="<?= $sectionCanEdit ? '1' : '0' ?>"><?php endif; ?>

		<title>Avís cursos pendents (tots) | Intranet</title>

		<!-- Bootstrap CSS -->
		<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet" integrity="sha384-QWTKZyjpPEjISv5WaRU9OFeRpok6YctnYmDr5pNlyT2bRjXh0JMhjY6hW+ALEwIH" crossorigin="anonymous">
		<!-- CSS General -->
		<?php if ($sectionShell !== null): ?>
        <?= IntranetDevSectionLayout::assets() ?>
        <?php else: ?>
        <link rel="stylesheet" href="/css/general.min.css?ver=1.0"/>
        <?php endif; ?>
		<link rel="stylesheet" href="/assets/css/general_v5.min.css?ver=1.0"/>

		<!-- jQuery-->
		<script src="https://cdnjs.cloudflare.com/ajax/libs/jquery/3.7.1/jquery.min.js"></script>
		<!-- Popper JS -->
		<script src="https://cdnjs.cloudflare.com/ajax/libs/popper.js/1.12.9/umd/popper.min.js"></script>
		<!-- Bootstrap JS -->
		<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js" integrity="sha384-YvpcrYf0tY3lHB60NNkmXc5s9fDVZLESaAA55NDzOxhy9GkcIdslK1eN7N6jIeHz" crossorigin="anonymous"></script>
		<!-- Fontawesome -->
		<script src="https://kit.fontawesome.com/efc6febcf3.js" crossorigin="anonymous"></script>
	<link rel="stylesheet" href="/css/cursos-previ-inici-cursos-avisar-inici-cursos-pendents-tots.css?ver=4.1"/>
	</head>
	<body<?= $sectionShell !== null ? ' class="portal-page intra-theme--dev"' : '' ?>>
		<?php if ($sectionShell !== null): echo $sectionShell; else: ?>
        <div class="contingut">
			<div class="sidebar h-100 position-fixed bg-white"></div>
			<div class="mainpanel h-100 position-relative float-end ps"><?php echo $pageContent; ?></div>
		</div>
        <?php endif; ?>
		
        <?php if ($sectionShell === null): ?><script src="/js/general_v5.js?ver=1.0"></script><?php endif; ?>
        <script src="/js/cursos-previ-inici-cursos-avisar-inici-cursos-pendents-tots.js?ver=4.3"></script>
    </body>
</html>
