<?php
declare(strict_types=1);
// Exclusiu de PAY-DEV, formulari de diagnòstic només lectura.
// Copia aquest fitxer privat com htdocs/private/migration/lots/local.php.
// Conserva el valor de $clauDelPanell del local.php anterior (no versionar-lo).
// Si no hi ha un hash d'operador al runtime, posa entre cometes una clau
// exclusiva de 24 a 64 caràcters aleatoris (lletres, números, - i _).
// No utilitzis cap clau de BD, API, FTP ni signatura. No versionis aquest fitxer.
$clauDelPanell = '';

if (!defined('PRISMA_BATCH_PRIVATE')) exit(1);
if (PHP_SAPI === 'cli') throw new RuntimeException('CRON_DISABLED');
if (($_SERVER['HTTP_HOST'] ?? '') !== 'pay-dev.prisma.cat'
    || ($_SERVER['HTTPS'] ?? '') !== 'on' || !empty($_SERVER['QUERY_STRING'])) {
    http_response_code(404);
    exit;
}
$method = $_SERVER['REQUEST_METHOD'] ?? '';
if ($method !== 'GET' && ($method !== 'POST'
    || ($_SERVER['HTTP_ORIGIN'] ?? '') !== 'https://pay-dev.prisma.cat'
    || !in_array($_POST['action'] ?? null, ['login','logout'], true))) {
    header('Allow: GET, POST');
    http_response_code(405);
    exit;
}

return (static function (string $key): array {
    $root = dirname(__DIR__, 3);
    require_once $root . '/config/load-runtime-secrets.php';
    if (getenv('SIF_ENV') !== 'development') throw new RuntimeException('DEV_ONLY');

    $user = (string) (getenv('SIF_MIGRATION_PANEL_USER') ?: 'migracio');
    $hash = (string) getenv('SIF_MIGRATION_PANEL_PASSWORD_HASH');
    $binding = '';
    if ($hash === '') {
        if (!preg_match('/^[A-Za-z0-9_-]{24,64}$/D', $key)) {
            http_response_code(503);
            exit('Configuració privada pendent. Revisa la clau del panell a local.php.');
        }
        // Binding estable per invalidar la sessió si es canvia la clau privada.
        $binding = hash_hmac('sha256', 'prisma-migration-dev-readonly-v1', $key);
        // Verificar amb el mateix mecanisme password_verify; mai es desa la clau a la sessió.
        if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && ($_POST['action'] ?? '') === 'login'
            && is_string($_POST['password'] ?? null) && hash_equals($key,$_POST['password'])) {
            $hash = password_hash($key, PASSWORD_DEFAULT);
        }
    } else {
        $binding = hash('sha256', 'prisma-migration-dev-readonly-hash-v1|'.$hash);
    }
    $cfg = require __DIR__ . '/local.example.php';
    $engine = require dirname(__DIR__) . '/incremental-dev/panell/local.example.php';
    // El motor de SIF resol sif_dev mitjançant config/sif.php i ConnectionFactory.
    // Es conserven les connexions de lectura de PAY sense substituir usuaris.
    foreach (['web_dev'=>'SIF_LEGACY_DB_', 'gestio_dev'=>'SIF_LEGACY_HISTORY_DB_'] as $schema=>$prefix) {
        $dsn = (string) getenv($prefix.'DSN');
        $login = (string) getenv($prefix.'USER');
        $password = (string) getenv($prefix.'PASSWORD');
        $engine[$schema] = ['dsn'=>'','user'=>'','password'=>''];
        if (!str_starts_with($dsn, 'mysql:') || $login === '' || $password === '') continue;
        preg_match_all('/(?:^|;)\s*dbname\s*=\s*([^;]*)/i', substr($dsn,6), $matches);
        if ($matches[1] !== [$schema]) continue;
        $engine[$schema] = ['dsn'=>$dsn, 'user'=>$login, 'password'=>$password];
    }
    $engine['apply_digest'] = null;
    $engine['sha256'] = '';
    $cfg = array_replace($cfg, [
        'environment'=>'development', 'scope'=>'DEV', 'run'=>'pay-dev-consulta-20261230',
        'config'=>$engine, 'user'=>$user, 'password_hash'=>$hash,
        'cron_hash'=>'', 'permit'=>null, 'interval'=>0,
        'form_readonly'=>true, 'form_binding'=>$binding
    ]);
    return $cfg;
})($clauDelPanell);
