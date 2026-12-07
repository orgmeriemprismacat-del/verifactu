<?php
header('Cache-Control: private, no-store, max-age=0');
header('Referrer-Policy: no-referrer');
header('X-Content-Type-Options: nosniff');
// PROD retains the original Moodle/serialized-session shell. DEV/PRE/TEST
// do not need the old session object or its unpromoted AJAX dependencies;
// they only expose the authenticated same-origin UC106 payment navigation.
$uc106ShellEnv = getenv('SIF_ENV');
$configOk = false;
$uc106ModernStatus = null;
if (in_array($uc106ShellEnv, ['development', 'test', 'preproduction'], true)) {
    // The standalone course shell is read-only. A POST/PUT must not bootstrap
    // Moodle or fall through to the historical serialized-session handler.
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
        http_response_code(405);
        header('Allow: GET');
    } else {
        // A partial channel upload may lack this PHP helper. In that case
        // deny with the same generic 503 as other configuration failures
        // rather than executing a missing require_once (fatal PHP error).
        $uc106AuthHelper = __DIR__ . '/inc/Uc106StudentShellAuth.php';
        if (is_file($uc106AuthHelper) && is_readable($uc106AuthHelper)) {
            try {
                require_once $uc106AuthHelper;
                $configOk = Uc106StudentShellAuth::authenticated($uc106ModernStatus);
            } catch (Throwable $error) {
                // A damaged PHP helper must not disclose parser/runtime errors
                // or turn a broken deployment into a login loop.
                $configOk = false;
                $uc106ModernStatus = 503;
            }
        } else {
            $uc106ModernStatus = 503;
        }
    }
} elseif ($uc106ShellEnv === 'production' || $uc106ShellEnv === false || $uc106ShellEnv === '') {
    require __DIR__ . '/../config.php';

    session_start();
    include __DIR__ . '/inc/comprovarSessio.php';
}
// Unknown, padded or mis-cased environments fail closed without Moodle boot.
// A method violation on the standalone shell is not a login failure: return
// the original 405 and do not redirect to Moodle as though authentication
// could repair an unsupported request.
if (in_array($uc106ShellEnv, ['development', 'test', 'preproduction'], true)
    && http_response_code() === 405) {
    header('Content-Type: text/plain; charset=utf-8');
    exit('Mètode no permès.');
}

if (!$configOk) {
    // A missing private code root, wrong campus origin, disabled service or
    // unknown SIF_ENV is not an authentication problem. Do not trap an
    // enrolled student in repeated login attempts.
    if ($uc106ShellEnv !== false && $uc106ShellEnv !== ''
        && $uc106ShellEnv !== 'production' && $uc106ModernStatus !== 401) {
        http_response_code(503);
        header('Content-Type: text/plain; charset=utf-8');
        exit('No es poden consultar els cursos. Contacta amb secretaria.');
    }
    if ($uc106ModernStatus === 401) {
        http_response_code(401);
    }
	?>
	<script>window.location.href = "/login"</script>
	<?php
}
else {
// UC106: legacy JS has hard-coded campus.prisma.cat requests. Do not load
// it on unknown DEV/PRE campus hosts: keep the new authenticated payment link
// available, but never cross from a test campus to production AJAX.
// Preserve the old production site if SIF_ENV was not supplied historically,
// but never load PROD-only JS when the channel explicitly says DEV/TEST/PRE.
$uc106RuntimeEnv = getenv('SIF_ENV');
$uc106RuntimeCanLoadLegacy = $uc106RuntimeEnv === false
    || $uc106RuntimeEnv === ''
    || $uc106RuntimeEnv === 'production';
$uc106LegacyCampusScriptsAllowed = $uc106RuntimeCanLoadLegacy
    && isset($CFG) && is_object($CFG)
    && ($CFG->wwwroot ?? null) === 'https://campus.prisma.cat'
    && ($_SERVER['HTTP_HOST'] ?? null) === 'campus.prisma.cat';
?>
<!DOCTYPE HTML PUBLIC "-//W3C//DTD HTML 4.01//EN" "http://www.w3.org/TR/html4/strict.dtd">
<html lang="ca" prefix="og: http://ogp.me/ns# fb: http://ogp.me/ns/fb# video: http://ogp.me/ns/video#">
	<head>
		<meta charset="utf-8">
		<meta http-equiv="X-UA-Compatible" content="IE=edge">
		<meta name="viewport" content="width=device-width, initial-scale=1">

		<title>Els meus cursos | Intranet</title>

		<!-- Bootstrap CSS -->
		<link rel="stylesheet" href="https://stackpath.bootstrapcdn.com/bootstrap/4.5.0/css/bootstrap.min.css"/>
		<!-- CSS General -->
		<link rel="stylesheet" href="/intranet-alumnes/css/general.css?ver=6.0"/>

		<!-- jQuery-->
		<script src="https://cdnjs.cloudflare.com/ajax/libs/jquery/3.5.1/jquery.min.js"></script>
		<!-- Bootstrap JS -->
		<script src="https://stackpath.bootstrapcdn.com/bootstrap/4.5.0/js/bootstrap.min.js"></script>
		<!-- Fontawesome -->
		<script src="https://kit.fontawesome.com/65815b6a64.js"></script>

		<link rel="preconnect" href="https://fonts.googleapis.com">
		<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
		<link href="https://fonts.googleapis.com/css2?family=Roboto:ital,wght@0,400;0,500;0,700;1,400;1,500;1,700&display=swap" rel="stylesheet">

	</head>
	<body>
		<div class="contingut">
			<div class="sidebar active h-100 position-fixed bg-white active"></div>
			<div class="mainpanel h-100 position-relative float-right ps active">
				<nav data-uc106-navigation="1" aria-label="Pagaments dels cursos">
					<a href="/intranet-alumnes/pagaments-cursos.php">Pagaments dels meus cursos</a>
                    <?php if (getenv('SIF_UC080_EXTERNAL_ENABLED') === '1'): ?>
                    <a href="/intranet-alumnes/meus-documents.php">Documents fiscals</a>
                    <?php endif; ?>
				</nav>
			</div>
		</div>
		<link rel="stylesheet" href="/intranet-alumnes/css/forms.css?ver=6.0"/>
		<link rel="stylesheet" href="/intranet-alumnes/css/table.css?ver=6.0"/>
		<link rel="stylesheet" href="/intranet-alumnes/css/table-responsive.css?ver=6.0"/>
		<link rel="stylesheet" href="/intranet-alumnes/css/alerts.css?ver=6.0"/>
		<link rel="stylesheet" href="/intranet-alumnes/css/modals.css?ver=6.0"/>
		<link rel="stylesheet" href="/intranet-alumnes/css/meus-cursos.css?ver=6.1"/>
		<?php if ($uc106LegacyCampusScriptsAllowed): ?>
		<script src="/intranet-alumnes/js/general.js?ver=7.0"></script>
		<script src="/intranet-alumnes/js/meus-cursos.js?ver=5.2"></script>
		<?php endif; ?>
		<script defer src="/intranet-alumnes/js/course-payment.js?ver=uc106-2"></script>
		<?php if (getenv('UC107_CONFIRMATION_RECOVERY_ENABLED') === '1'): ?>
		<script defer src="/intranet-alumnes/js/course-confirmation.js?ver=uc107-1"></script>
		<?php endif; ?>
	</body>
</html>
<?php } ?>
