<?php

declare(strict_types=1);

/**
 * UC-111: independent read-only student promotion page for authorized staff.
 * No legacy mostrarMain dispatch; only the existing signed-off SIF read model.
 */
header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');

if (getenv('SIF_NOVICE_PROMOTION_UI_ENABLED') !== '1') {
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'No disponible';
    return;
}

if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) !== 'GET') {
    http_response_code(405);
    header('Allow: GET');
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Mètode no admès';
    return;
}

try {
    require_once __DIR__ . '/LegacyInvoiceReadContext.php';
    [$user, $intranet] = LegacyInvoiceReadContext::open('/alumnes/mostrar-alumne/');
    if (empty($_SESSION['csrf_alumnes_lifecycle'])
        || !is_string($_SESSION['csrf_alumnes_lifecycle'])
        || strlen($_SESSION['csrf_alumnes_lifecycle']) !== 64) {
        $_SESSION['csrf_alumnes_lifecycle'] = bin2hex(random_bytes(32));
    }
    $csrfToken = $_SESSION['csrf_alumnes_lifecycle'];
} catch (Throwable $error) {
    $code = (int) $error->getCode();
    http_response_code(in_array($code, [401, 403], true) ? $code : 503);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Consulta no disponible';
    return;
}

header('Content-Type: text/html; charset=utf-8');
header('Content-Security-Policy: default-src \'none\'; script-src \'self\' https://cdnjs.cloudflare.com; style-src \'self\' \'unsafe-inline\'; connect-src \'self\'; form-action \'self\'; base-uri \'none\'; frame-ancestors \'none\'');
?>
<!doctype html>
<html lang="ca">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="csrf-token-alumnes-lifecycle" content="<?= htmlspecialchars($csrfToken, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>">
  <title>Consulta de promoció docent novell · Intranet</title>
</head>
<body>
  <main>
    <h1>Consulta de promoció docent novell</h1>
    <p>Consulta de només lectura per al personal amb permisos sobre l'alumnat. No modifica saldos, decisions ni factures.</p>
    <form id="uc111-promotion-lookup" method="post" autocomplete="off">
      <label for="uc111-identity">Identificació de l'alumne (DNI o document)</label>
      <input id="uc111-identity" type="text" maxlength="30" required autocomplete="off" spellcheck="false">
      <button type="submit">Consultar</button>
    </form>
    <div id="resultats-cerca" role="region" aria-live="polite">
      <p>Introdueix el document de l'alumne per consultar el saldo promocional i l'historial.</p>
    </div>
  </main>
  <script src="https://cdnjs.cloudflare.com/ajax/libs/jquery/3.7.1/jquery.min.js" crossorigin="anonymous"></script>
  <script src="/js/alumnes-mostrar-alumne-uc111.js"></script>
</body>
</html>
