<?php
declare(strict_types=1);
// Vista administrativa independent, encara no integrada al menú general.
if (!filter_var(getenv('INTRA_NOTIFICACIONS_ENABLED') ?: '0', FILTER_VALIDATE_BOOLEAN)) {
    http_response_code(404);
    exit;
}
$root = dirname(__DIR__, 2);
chdir($root);
ob_start();
require_once $root . '/app/inc/comprovarSessio.php';
ob_end_clean();
if (!isset($configOk) || !$configOk || !isset($_SESSION['usuari'])) {
    http_response_code(401);
    exit('Sessió no autoritzada');
}
header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: private, no-store');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
?>
<!doctype html>
<html lang="ca">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Notificacions · Intranet PrisMa</title>
</head>
<body>
<main data-intra-notificacions>
  <h1>Notificacions</h1>
  <p>No llegides: <strong data-notificacions-count>—</strong></p>
  <button type="button" data-notificacions-refresh>Actualitzar</button>
  <p data-notificacions-message role="status" aria-live="polite"></p>
  <section data-notificacions-list aria-label="Avisos interns"></section>
</main>
<script src="/intranet-dev/js/notificacions.js" defer></script>
</body>
</html>
