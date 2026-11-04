<?php
declare(strict_types=1);
/** CLI static verification of explicit, non-wildcard DEV rewrites. Hosting not tested. */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit(2); }
$root = dirname(__DIR__);
$file = $root . '/public/.htaccess';
$controller = $root . '/app/IntranetDevAccess.php';
$rules = is_file($file) ? file_get_contents($file) : false;
$login = is_file($controller) ? file_get_contents($controller) : false;
$required = [
    'RewriteBase /intranet-dev/',
    'RewriteRule ^(?:app|inc|templates|config|private|database|cli|tests|tools|scripts|integration|legacy-idpag|prototypes|uc130)(?:/|$) - [R=404,END,NC]',
    'RewriteRule ^(?:assets|css|js|img)(?:/|$).*\\.php(?:/|$) - [R=404,END,NC]',
    'RewriteRule ^home/?$ index.php [END,QSA]',
    'RewriteRule ^perfil/mostra-perfil/?$ index.php?vista=perfil [END,QSA]',
    'RewriteRule ^alumnes/mostrar-alumne/?$ alumnes-mostrar-alumne.php [END,QSA]',
    'RewriteRule ^alumnes/factura/?$ alumnes-factura.php [END,QSA]',
    'RewriteRule ^alumnes/pagaments/?$ alumnes-pagaments.php [END,QSA]',
];
$bad = [];
foreach ($required as $line) {
    if (!is_string($rules) || !str_contains($rules, $line)) $bad[] = $line;
}
foreach (['alumnes-mostrar-alumne.php', 'alumnes-factura.php', 'alumnes-pagaments.php'] as $path) {
    if (!is_file($root . '/public/' . $path)
        || !is_file($root . '/app/pages/' . $path)) $bad[] = 'MISSING_TARGET_' . $path;
}
if (!is_string($login) || !str_contains($login, "self::BASE_PATH . 'home/'")
    || !str_contains($login, "self::BASE_PATH . 'home',")
    || !str_contains($login, "self::BASE_PATH . 'perfil/mostra-perfil',")
    || !str_contains($login, "self::BASE_PATH . 'perfil/mostra-perfil/'")) {
    $bad[] = 'LOGIN_REWRITE_PATH_NOT_WHITELISTED';
}
if (is_string($rules) && preg_match('~^RewriteRule\s+\^\.\*~m', $rules)) {
    $bad[] = 'BROAD_LEGACY_CATCH_ALL';
}
echo json_encode(['audit'=>'INTRA_DEV_EXPLICIT_REWRITE_V1',
    'status'=>$bad===[]?'STATIC_ROUTES_PASS_HOSTING_PENDING':'NO_GO_REWRITES',
    'problems'=>$bad,'safe_to_deploy'=>false],
    JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR), "\n";
exit($bad === [] ? 0 : 2);
