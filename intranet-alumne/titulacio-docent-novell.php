<?php
declare(strict_types=1);
header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
header('Referrer-Policy: no-referrer');
header('X-Content-Type-Options: nosniff');
header('X-Robots-Tag: noindex, nofollow, noarchive');
header("Content-Security-Policy: default-src 'none'; script-src 'self'; connect-src 'self'; style-src 'self'; base-uri 'none'; form-action 'self'; frame-ancestors 'none'");
if (getenv('UC111_PORTAL_EVIDENCE_ENABLED')!=='1') {
    http_response_code(404); echo 'No disponible.'; return;
}
try {
    if (($_SERVER['REQUEST_METHOD']??'')!=='GET') {
        header('Allow: GET'); throw new RuntimeException('UC111_PORTAL_METHOD_NOT_ALLOWED',405);
    }
    $codeRootRaw=getenv('PRISMA_COURSE_ACCESS_CODE_ROOT');
    $root=is_string($codeRootRaw)?realpath($codeRootRaw):false;
    $portalRoot=realpath(__DIR__);
    $documentRootRaw=$_SERVER['DOCUMENT_ROOT']??'';
    $documentRoot=is_string($documentRootRaw)&&$documentRootRaw!=='' ? realpath($documentRootRaw) : null;
    if ($root===false || !str_starts_with($root,'/') || $portalRoot===false
        || $documentRoot===false
        || $root===$portalRoot || str_starts_with($root,$portalRoot.'/')) {
        throw new RuntimeException('UC111_PORTAL_UNAVAILABLE',503);
    }
    // Reuse the same private WEB resolver for the physical app/ layout and
    // PAY's existing private flat projection; never load a public PHP alias.
    $privateRoot=realpath(is_file($root.'/app/PrismaWebLayout.php') ? $root.'/app' : $root);
    $layout=$privateRoot===false ? false : realpath($privateRoot.'/PrismaWebLayout.php');
    if ($privateRoot===false || $layout===false || !is_file($layout) || !is_readable($layout)
        || !str_starts_with($layout,$privateRoot.'/')
        || $privateRoot===$portalRoot || str_starts_with($privateRoot,$portalRoot.'/')
        || str_starts_with($layout,$portalRoot.'/')
        || (is_string($documentRoot) && ($privateRoot===$documentRoot
            || str_starts_with($privateRoot,$documentRoot.'/')))) {
        throw new RuntimeException('UC111_PORTAL_UNAVAILABLE',503);
    }
    require_once $layout;
    $paths=[];
    foreach (['inc/Uc106VerifiedCampusAccess.php','inc/ExistingCoursePaymentAccess.php',
              'inc/WebDatabaseConfig.php','inc/PrismaPayUrls.php','CourseCheckoutToken.php'] as $file) {
        $target=realpath(PrismaWebLayout::path($file));
        if ($target===false || !is_file($target) || !is_readable($target)
            || !str_starts_with($target,$privateRoot.'/')
            || str_starts_with($target,$portalRoot.'/')) {
            throw new RuntimeException('UC111_PORTAL_UNAVAILABLE',503);
        }
        $paths[$file]=$target;
    }
    require_once $paths['inc/Uc106VerifiedCampusAccess.php'];
    require_once __DIR__ . '/inc/CampusPaymentSession.php';
    $principal=CampusPaymentSession::principal();
    if (!function_exists('sesskey')) throw new RuntimeException('UC111_PORTAL_UNAVAILABLE',503);
    $csrf=(string)sesskey();
    if ($csrf==='') throw new RuntimeException('UC111_PORTAL_UNAVAILABLE',503);
    $db=ExistingCoursePaymentAccess::connect();
    try { $courses=Uc106VerifiedCampusAccess::courses($db,$principal); }
    finally { $db->close(); }
    $jasom=array_values(array_filter($courses,static fn(array $c):bool =>
        ($c['CURS']??null)==='JASOM'
        && in_array((string)($c['INSC CURS']??''),['0','1'],true)
        && in_array($c['TIPUS_INSC']??null,[null,'','I','R'],true)
        && (string)($c['IDPAG_UNIQUE']??'')==='1'
    ));
} catch (Throwable $ignored) {
    http_response_code(503);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'No es pot consultar la sol·licitud. Contacta amb secretaria.';
    return;
}
$e=static fn(mixed $v):string=>htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
header('Content-Type: text/html; charset=utf-8');
?>
<!doctype html>
<html lang="ca"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Justificant de docent novell · PrisMa</title>
<script defer src="js/uc111-novice-evidence.js"></script></head>
<body><main><h1>Justificant de titulació de docent novell</h1>
<p>Només pots aportar un document per a una matrícula JASOM associada automàticament al teu usuari autenticat del campus mentre la revisió de secretaria sigui pendent. L'enviament no aprova cap descompte ni acredita cap pagament.</p>
<p id="uc111-status" role="status" aria-live="polite"></p>
<?php if ($jasom===[]): ?><p>No hi ha cap matrícula JASOM associada al teu usuari autenticat disponible per aquesta via. Contacta amb secretaria.</p><?php else: ?>
<?php foreach ($jasom as $course): ?>
<form method="post" enctype="multipart/form-data" data-uc111-evidence-form="1">
<fieldset><legend>JASOM · <?= $e($course['MES']) ?>/<?= $e($course['ANY']) ?> · Matrícula <?= $e($course['ID']) ?></legend>
<input type="hidden" name="idInsc" value="<?= $e($course['ID']) ?>">
<input type="hidden" name="sesskey" value="<?= $e($csrf) ?>">
<label>Justificant de titulació (PDF, JPG o PNG; màxim 5 MiB)
<input type="file" name="file" accept="application/pdf,image/jpeg,image/png" required></label>
<button type="submit">Enviar de manera privada</button></fieldset>
</form>
<?php endforeach; ?><?php endif; ?>
</main></body></html>
