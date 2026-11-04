<?php

declare(strict_types=1);

// Shared entry for /perfil/mostra-perfil/ and the original perfil-info.php rewrite.
// Deliberately independent of ajax/mostrarMain.php (UC-001 fiscal reader).
header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: SAMEORIGIN');
header('Referrer-Policy: same-origin');

if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')) !== 'GET') {
    header('Allow: GET');
    http_response_code(405);
    exit('Mètode no permès.');
}

// This is a DEV/TEST implementation, not an implicit PRE/PROD cutover.
if (!in_array(getenv('SIF_ENV'), ['development', 'test'], true)) {
    http_response_code(503);
    exit('El perfil no està habilitat en aquest entorn.');
}

require_once __DIR__ . '/inc/comprovarSessio.php';
if (($configOk ?? false) !== true) {
    header('Location: /', true, 302);
    exit;
}

require_once __DIR__ . '/IntranetProfileReadPage.php';

try {
    $user = IntranetProfileReadPage::sessionUser();
    $profile = IntranetProfileReadPage::load($user);
    $profileHtml = IntranetProfileReadPage::render($profile);
} catch (Throwable $error) {
    // Do not expose identifiers, credentials, SQL or internal paths in HTTP.
    http_response_code(503);
    exit('No s’ha pogut carregar el perfil. Torna-ho a provar més tard.');
}

header('Content-Type: text/html; charset=utf-8');
?>
<!doctype html>
<html lang="ca">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="robots" content="noindex,nofollow,noarchive">
  <title>El meu perfil | Intranet PrisMa</title>
  <link rel="stylesheet" href="/css/general.min.css?ver=1.1">
  <link rel="stylesheet" href="/css/perfil-info.css?ver=1.0">
</head>
<body class="prisma-profile-body">
<?= $profileHtml ?>
</body>
</html>
