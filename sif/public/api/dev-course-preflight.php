<?php
declare(strict_types=1);
require_once dirname(__DIR__, 2)
    . '/config/load-runtime-secrets.php';

/**
 * Temporary DEV-only read-only dashboard; no shell, no writes.
 * A strong private token is supplied via HTTP POST, never a query string.
 * Delete the published endpoint after acceptance testing.
 */
header('Cache-Control: no-store, private, max-age=0');
header('Pragma: no-cache');
header('X-Robots-Tag: noindex, nofollow, noarchive');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header("Content-Security-Policy: default-src 'none'; form-action 'self'; frame-ancestors 'none'; base-uri 'none'; style-src 'unsafe-inline'");
// The private DEV token and SIF_ENV may exist only in the host-local runtime INI.
// Load them before applying the existing DEV-only host/environment/token guards.
require_once dirname(__DIR__, 2) . '/config/load-runtime-secrets.php';
$host = strtolower(trim((string) ($_SERVER['HTTP_HOST'] ?? '')));
if (($pos = strpos($host, ':')) !== false) $host = substr($host, 0, $pos);
if (getenv('SIF_ENV') !== 'development' || $host !== 'pay-dev.prisma.cat') {
    http_response_code(404);
    exit('Not found');
}
$expected = getenv('SIF_DEV_PREFLIGHT_TOKEN');
if (!is_string($expected) || strlen($expected) < 32) {
    http_response_code(503);
    exit('DEV PREFLIGHT TOKEN NOT CONFIGURED');
}
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'GET') {
    header('Content-Type: text/html; charset=utf-8');
    echo '<!doctype html><html lang="ca"><head><meta charset="utf-8"><title>PrisMa · preflight DEV</title></head>'
        . '<body style="font:16px system-ui;max-width:46rem;margin:3rem auto;padding:1rem">'
        . '<h1>Comprovació DEV — PAY/SIF</h1><p>Versió diagnòstic: HIST-FRAC-DEV-20261230-R2</p>'
        . '<p>Només lectura. No envia correus, no crea cobraments ni factures i no modifica cap taula.</p>'
        . '<form method="post" autocomplete="off">'
        . '<label>Token temporal de preflight (configuració privada): '
        . '<input type="password" name="token" minlength="32" required autocomplete="off"></label>'
        . '<p><label>Comprovació <select name="check"><option value="uc014">UC014 · pagament</option><option value="fac044">FAC044 · disponibilitat i escriptors</option><option value="fiscal_chain">Cadena fiscal · hashes, cues i intents AEAT</option><option value="historical_fraction">Fraccionament històric · IDPAG (només lectura)</option></select></label></p>'
        . '<p><label>IDPAG (només per al fraccionament històric): <input name="idpag" inputmode="numeric" pattern="[1-9][0-9]{0,9}" maxlength="10"></label></p>'
        . '<button type="submit">Executar comprovacions</button></form>'
        . '<p>El token no ha d\'anar mai a la URL ni al repositori; retira aquest endpoint en acabar.</p>'
        . '</body></html>';
    exit;
}
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: GET, POST');
    http_response_code(405);
    exit;
}
$provided = $_POST['token'] ?? null;
if (!is_string($provided) || strlen($provided) > 256
    || !hash_equals($expected, $provided)) {
    http_response_code(403);
    header('Content-Type: application/json; charset=utf-8');
    echo '{"ok":false,"error":"UNAUTHORIZED"}';
    exit;
}
unset($expected, $provided, $_POST['token']);
header('Content-Type: application/json; charset=utf-8');
define('PRISMA_DEV_PREFLIGHT_HTTP_VALIDATED', true);
$check = $_POST['check'] ?? 'uc014';
$script = match ($check) {
    'uc014' => 'preflight-uc014-dev.php',
    'fac044' => 'preflight-fac044-dev.php',
    'fiscal_chain' => 'preflight-fiscal-chain-dev.php',
    'historical_fraction' => 'preflight-historical-fraction-dev.php',
    default => null,
};
if ($script === null) {
    http_response_code(422);
    echo '{"ok":false,"error":"UNKNOWN_CHECK"}';
    exit;
}
$scriptPath = dirname(__DIR__, 2) . '/scripts/'.$script;
if (!is_file($scriptPath) || !is_readable($scriptPath)) {
    http_response_code(503);
    echo '{"ok":false,"error":"PREFLIGHT_SCRIPT_NOT_DEPLOYED"}';
    exit;
}
require $scriptPath;
