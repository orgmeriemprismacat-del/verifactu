<?php
declare(strict_types=1);
header('Cache-Control: private, no-store, max-age=0');
header('Referrer-Policy: no-referrer');
header('X-Content-Type-Options: nosniff');
header("Content-Security-Policy: default-src 'none'; script-src 'self'; connect-src 'self'; base-uri 'none'; form-action 'none'; frame-ancestors 'none'");
try {
    // Reject unsupported requests before any private dependency or Moodle
    // bootstrap can run. This page is read-only.
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
        header('Allow: GET');
        throw new RuntimeException('COURSE_ACCESS_UNAVAILABLE', 405);
    }
    $sessionHelper = __DIR__ . '/inc/CampusPaymentSession.php';
    if (!is_file($sessionHelper) || !is_readable($sessionHelper)) {
        throw new RuntimeException('COURSE_ACCESS_UNAVAILABLE', 503);
    }
    require_once $sessionHelper;
    $configuredRoot = getenv('PRISMA_COURSE_ACCESS_CODE_ROOT');
    $codeRoot = is_string($configuredRoot) ? realpath($configuredRoot) : false;
    $portalRoot = realpath(__DIR__);
    $configuredPublicRoot = $_SERVER['DOCUMENT_ROOT'] ?? null;
    $publicRoot = is_string($configuredPublicRoot) && $configuredPublicRoot !== ''
        ? realpath($configuredPublicRoot) : false;
    if (($configuredPublicRoot !== null && $configuredPublicRoot !== ''
            && $publicRoot === false)
        || $codeRoot === false || !str_starts_with($codeRoot, '/')
        || $portalRoot === false || $codeRoot === $portalRoot
        || str_starts_with($codeRoot, $portalRoot . '/')
        || ($publicRoot !== false && ($codeRoot === $publicRoot
            || str_starts_with($codeRoot, rtrim($publicRoot, '/') . '/')))) {
        // realpath also resolves symlinks pointing into the public portal.
        throw new RuntimeException('COURSE_ACCESS_UNAVAILABLE', 503);
    }
    $privateFiles = [];
    foreach (['CourseCheckoutToken.php', 'inc/ExistingCoursePaymentAccess.php',
        'inc/Uc106VerifiedCampusAccess.php', 'inc/PrismaPayUrls.php',
        'inc/WebDatabaseConfig.php'] as $dependency) {
        // A codeRoot outside DocumentRoot is insufficient if one required
        // file resolves through a symlink into the public student portal.
        $target = realpath($codeRoot . '/' . $dependency);
        if ($target === false || !is_file($target) || !is_readable($target)
            || $target === $portalRoot
            || str_starts_with($target, $portalRoot . '/')
            || ($publicRoot !== false && ($target === $publicRoot
                || str_starts_with($target, rtrim($publicRoot, '/') . '/')))) {
            throw new RuntimeException('COURSE_ACCESS_UNAVAILABLE', 503);
        }
        $privateFiles[$dependency] = $target;
    }
    require_once $privateFiles['inc/Uc106VerifiedCampusAccess.php'];
    $principal = CampusPaymentSession::principal();
    // Moodle CSRF is required only for the new recovery action. If unavailable,
    // retain the existing payment page without offering an unsafe fallback.
    $recoveryEnabled = getenv('UC107_CONFIRMATION_RECOVERY_ENABLED') === '1'
        && function_exists('sesskey');
    $recoverySesskey = $recoveryEnabled ? (string)sesskey() : '';
    if ($recoverySesskey === '') $recoveryEnabled = false;
    $db = ExistingCoursePaymentAccess::connect();
    try { $courses = Uc106VerifiedCampusAccess::courses($db, $principal); }
    finally { $db->close(); }
    $payOrigin = PrismaPayUrls::base();
} catch (Throwable $error) {
    $code = $error->getCode();
    http_response_code(in_array($code, [401, 403, 405], true) ? $code : 503);
    header('Content-Type: text/plain; charset=utf-8');
    exit('No es poden consultar els cursos. Accedeix al campus o contacta amb secretaria.');
}
$html = static fn (mixed $value): string => htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
header('Content-Type: text/html; charset=utf-8');
?>
<!doctype html>
<html lang="ca">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Pagaments dels meus cursos · PrisMa</title><script defer src="js/course-payment.js"></script><?php if ($recoveryEnabled): ?><script defer src="js/course-confirmation.js"></script><?php endif; ?></head>
<body data-pay-origin="<?= $html($payOrigin) ?>" data-uc107-sesskey="<?= $html($recoverySesskey) ?>">
<main><h1>Pagaments dels meus cursos</h1>
<?php if ($recoveryEnabled): ?>
<p>Pots continuar el pagament o recuperar el comprovant segur d’una matrícula existent, encara que ja estigui pagada. Si necessites ajuda, contacta amb secretaria.</p>
<?php else: ?>
<p>Pots continuar el pagament d’una matrícula existent. Per recuperar un comprovant segur, contacta amb secretaria.</p>
<?php endif; ?>
<p id="course-payment-message" role="status" aria-live="polite"></p>
<?php if ($courses === []): ?><p>No hi ha matrícules associades al teu compte del campus. Si ja tens una inscripció, comprova les dades del teu compte.</p><?php else: ?>
<table><thead><tr><th>Curs</th><th>Edició</th><th>Inscripció</th><th>Pagament</th><th>Confirmació</th></tr></thead><tbody>
<?php foreach ($courses as $course):
    $canPay = true;
    try { ExistingCoursePaymentAccess::assertPayable($course); ExistingCoursePaymentAccess::idpag((string) $course['IDPAG']); }
    catch (Throwable $error) { $canPay = false; }
    // Display only; obtainUrlConfirmacio.php rechecks session, owner, state,
    // product, IDPAG uniqueness and the configured recovery gate on each request.
    // UC107 uses a signed live Moodle principal. Its WEB issuer rechecks
    // the original Moodle username = inscripcions.USUARI under lock.
    // Moodle user.id remains an audit key, never the WEB account owner.
    // This UI check is only advisory; POST, binding and issuer reauthorize.
    $canConfirm = $recoveryEnabled
        && in_array((string)($course['INSC CURS'] ?? ''), ['0','1'], true)
        && (string)($course['IDPAG_UNIQUE'] ?? '') === '1'
        && in_array($course['TIPUS_INSC'] ?? null, [null,'','I','R','T'], true);
?>
<tr><td><?= $html($course['CURS']) ?></td><td><?= $html($course['MES']) ?>/<?= $html($course['ANY']) ?></td><td><?= $html($course['ID']) ?></td><td>
<?php if ($canPay): ?><button type="button" class="payInsc" data-idpag="<?= $html($course['IDPAG']) ?>">Continuar el pagament</button>
<?php elseif (ExistingCoursePaymentAccess::balanceState($course) === 'NO_PENDING_AMOUNT'): ?>Sense import pendent.
<?php else: ?>Consulta el pagament amb secretaria.<?php endif; ?>
</td><td>
<?php if ($canConfirm): ?><button type="button" data-uc107-confirmation="1" data-id-insc="<?= $html($course['ID']) ?>">Obtenir confirmació segura</button>
<?php else: ?>Consulta secretaria.<?php endif; ?>
</td></tr>
<?php endforeach; ?></tbody></table><?php endif; ?>
</main></body></html>
