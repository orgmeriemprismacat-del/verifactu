<?php
declare(strict_types=1);

header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
header('Referrer-Policy: no-referrer');
header('X-Content-Type-Options: nosniff');
if (getenv('SIF_UC080_EXTERNAL_ENABLED') !== '1') {
    http_response_code(503);
    exit('La consulta de documents fiscals encara no està disponible.');
}
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
    header('Allow: GET');
    http_response_code(405);
    exit('Mètode no permès');
}
try {
    $configured = getenv('PRISMA_COURSE_ACCESS_CODE_ROOT');
    $private = is_string($configured) ? realpath($configured . '/inc/PrismaPayUrls.php') : false;
    $portal = realpath(__DIR__);
    if ($private === false || $portal === false
        || $private === $portal || str_starts_with($private, $portal . '/')
        || !is_file($private) || !is_readable($private)) {
        throw new RuntimeException('Campus configuration unavailable', 503);
    }
    require_once $private;
    require_once __DIR__ . '/inc/CampusPaymentSession.php';
    CampusPaymentSession::principal();
    if (!function_exists('sesskey')) {
        throw new RuntimeException('Moodle sesskey unavailable', 503);
    }
    $csrf = (string) sesskey();
    if ($csrf === '') {
        throw new RuntimeException('Moodle sesskey unavailable', 503);
    }
} catch (\Throwable $error) {
    http_response_code((int) $error->getCode() === 401 ? 401 : 503);
    exit('Cal iniciar sessió al campus per consultar els documents.');
}
header('Content-Type: text/html; charset=utf-8');
?>
<!DOCTYPE html>
<html lang="ca">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Els meus documents fiscals</title>
</head>
<body>
<main>
<h1>Els meus documents fiscals</h1>
<p>Introdueix el número de document i el codi d'accés personal proporcionat per Secretaria. El codi només es pot usar amb el teu compte verificat; per a factures d'empresa cal representació acreditada i vigent.</p>
<form id="uc080-document-form" autocomplete="off">
<label>Identificador del document
<input id="uc080-document-id" name="document_id" type="number" min="1" max="2147483647" step="1" required></label>
<label>Codi privat de 64 caràcters
<input id="uc080-token" name="token" type="password" minlength="64" maxlength="64" autocomplete="off" required></label>
<button type="submit">Descarrega el PDF</button>
</form>
<p id="uc080-result" role="status" aria-live="polite"></p>
</main>
<script>
'use strict';
(() => {
  const form = document.getElementById('uc080-document-form');
  const result = document.getElementById('uc080-result');
  const csrf = <?php echo json_encode($csrf, JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_THROW_ON_ERROR); ?>;
  form.addEventListener('submit', async event => {
    event.preventDefault();
    const id = Number(document.getElementById('uc080-document-id').value);
    const token = document.getElementById('uc080-token').value;
    document.getElementById('uc080-token').value = '';
    if (!Number.isSafeInteger(id) || id < 1 || id > 2147483647 || !/^[a-f0-9]{64}$/.test(token)) {
      result.textContent = 'Codi o document invàlid.';
      return;
    }
    result.textContent = 'Consultant el document…';
    try {
      const response = await fetch('/intranet-alumnes/ajax/documents/download.php', {
        method: 'POST',
        mode: 'same-origin',
        cache: 'no-store',
        credentials: 'same-origin',
        headers: {
          'Content-Type': 'application/json',
          'X-Requested-With': 'XMLHttpRequest',
          'X-Moodle-Sesskey': csrf
        },
        body: JSON.stringify({document_id: id, token})
      });
      if (!response.ok || (response.headers.get('Content-Type') || '').toLowerCase() !== 'application/pdf') {
        result.textContent = 'No es pot descarregar el PDF. Consulta Secretaria.';
        return;
      }
      const bytes = await response.blob();
      if (bytes.size === 0 || bytes.size > 20971520) {
        result.textContent = 'El PDF no és vàlid.';
        return;
      }
      const url = URL.createObjectURL(bytes);
      const a = document.createElement('a');
      a.href = url;
      a.download = 'factura-' + id + '.pdf';
      document.body.appendChild(a);
      a.click();
      a.remove();
      setTimeout(() => URL.revokeObjectURL(url), 30000);
      result.textContent = 'Descàrrega iniciada.';
    } catch (_) {
      result.textContent = 'No es pot descarregar el PDF. Consulta Secretaria.';
    }
  });
})();
</script>
</body>
</html>
