<?php
// Pàgina privada: ruta fixa i autorització de lectura abans de renderitzar.
declare(strict_types=1);
$sectionBufferLevel = ob_get_level();
$sectionPhase = 'DEPENDENCIES';
ob_start();
try {
    require_once dirname(__DIR__) . '/IntranetSectionLoadDiagnostic.php';
    $sectionPhase = 'METHOD';
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
        header('Allow: GET');
        throw new RuntimeException('METHOD_NOT_ALLOWED', 405);
    }
    $sectionPhase = 'DEPENDENCIES';
    require_once dirname(__DIR__) . '/Intranet.php';
    require_once dirname(__DIR__) . '/Date.php';
    require_once dirname(__DIR__) . '/IntranetSectionAccess.php';
    require_once dirname(__DIR__) . '/IntranetMutationCsrf.php';
    $sectionPhase = 'SESSION';
    require dirname(__DIR__) . '/inc/comprovarSessio.php';
    if (($configOk ?? false) !== true) {
        throw new RuntimeException('INTRANET_SESSION_REVALIDATION', ($intraSessionFailureStatus ?? 503) === 401 ? 401 : 503);
    }
    $route = '/alumnes/genera-entitat/';
    $sectionPhase = 'ACL';
    $user = IntranetSectionAccess::authorize((bool) ($configOk ?? false), $route);
     $canEdit = false;
    try { IntranetSectionAccess::authorize((bool) ($configOk ?? false), $route, IntranetSectionAccess::WRITE); $canEdit = true; } catch (RuntimeException $e) { if ($e->getCode() !== 403) throw $e; }
    require_once dirname(__DIR__) . '/IntranetRuntimeEnvironment.php';
    IntranetRuntimeEnvironment::load();
    $saveEnabled = $canEdit && (getenv('SIF_ENV') === 'development' && getenv('INTRA_MANUAL_ENTITY_WRITE_DEV_ENABLED') === '1' && getenv('INTRA_INDEPENDENT_ENTITY_WRITE_DEV_ENABLED') === '1');
    $csrf = IntranetMutationCsrf::token('entitats_independent');
    $sectionPhase = 'RENDER';
    $intranet = new Intranet(serialize($user));
    $intranet->setUrl($route);
    $fragment = str_replace('https://intranet.prisma.cat/', '/', $intranet->mostrarPage($user));
    require_once dirname(__DIR__) . '/IntranetDevSectionLayout.php';
    $sectionShell = IntranetDevSectionLayout::render($user, $route, '<p class="alert alert-info m-3">Consulta i validació disponibles. Desament temporalment desactivat.</p>' . $fragment);
    $sectionCanEdit = false;
    if ($sectionShell !== null) {
        try {
            IntranetSectionAccess::authorize((bool) ($configOk ?? false), $route, IntranetSectionAccess::WRITE);
            $sectionCanEdit = true;
        } catch (Throwable $editError) {
            if ($editError->getCode() !== 403) error_log('INTRA_SECTION_EDIT_POLICY_UNAVAILABLE class=' . get_class($editError));
        }
    }
    $pageContent = '<div class="p-3"><button type="button" class="btn-menu btn btn-primary" aria-label="Obre/tanca el menú">☰</button></div><div id="content-page" class="px-3 py-2">' . $fragment . '</div>';
    $_SESSION['intranet'] = serialize($intranet);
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
<!DOCTYPE HTML PUBLIC "-//W3C//DTD HTML 4.01//EN" "http://www.w3.org/TR/html4/strict.dtd">
<html lang="ca" prefix="og: http://ogp.me/ns# fb: http://ogp.me/ns/fb# video: http://ogp.me/ns/video#">
	<head>
		<meta charset="utf-8">
        <meta name="entitats-save" content="<?php echo $saveEnabled ? '1' : '0'; ?>">
        <meta name="entitats-edit" content="<?php echo $canEdit ? '1' : '0'; ?>">
        <meta name="entitats-csrf" content="<?php echo htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8'); ?>">
		<meta http-equiv="X-UA-Compatible" content="IE=edge">
		<meta name="viewport" content="width=device-width, initial-scale=1">
        <?php if ($sectionShell !== null): ?><meta name="prisma-student-edit" content="<?= $sectionCanEdit ? '1' : '0' ?>"><?php endif; ?>

		<title>Genera/edita entitats | Intranet</title>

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
	</head>
	<body<?= $sectionShell !== null ? ' class="portal-page intra-theme--dev"' : '' ?>>
		<?php if ($sectionShell !== null): echo $sectionShell; else: ?>
        <div class="contingut">
			<div class="sidebar h-100 position-fixed bg-white"></div>
			<div class="mainpanel h-100 position-relative float-end ps"><p class="alert alert-info m-3">Consulta i validació disponibles. Desament temporalment desactivat.</p><?php echo $pageContent; ?></div>
		</div>
        <?php endif; ?>
		<link rel="stylesheet" href="/css/forms.min.css?ver=1.0"/>
		<link rel="stylesheet" href="/css/table.css?ver=1.0"/>
		<link rel="stylesheet" href="/css/table-responsive.css?ver=1.0"/>
		<link rel="stylesheet" href="/css/alerts.min.css?ver=1.0"/>
		<link rel="stylesheet" href="/css/modals.min.css?ver=1.0"/>
		<link rel="stylesheet" href="/css/alumnes-genera-entitat.css?ver=1.0"/>
		<script src="/js/general_v5.js?ver=1.0"></script>
		<script src="/js/alumnes-genera-entitat.js?ver=1.2"></script>

	</body>
</html>
