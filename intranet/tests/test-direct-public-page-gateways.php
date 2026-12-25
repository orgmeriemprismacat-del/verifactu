<?php
declare(strict_types=1);
/** Static pairing and actual boundary checks; no authentication or HTTP server. */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit(2); }
$root = dirname(__DIR__);
require_once $root.'/app/IntranetPublicBoundary.php';
$pages = glob($root . '/app/pages/*.php') ?: [];
$public = glob($root . '/public/*.php') ?: [];
$excluded = ['index.php', 'preparar-acces-dev.php', 'comprovar-entorn-dev.php', 'foto-perfil.php'];
$gateways = array_values(array_filter($public, static fn (string $path): bool =>
    !in_array(basename($path), $excluded, true)));
$privateNames = array_map('basename', $pages);
$publicNames = array_map('basename', $gateways);
sort($privateNames); sort($publicNames);
$bad = []; $checked = 0; $routes = 0;
if ($privateNames !== $publicNames || !$publicNames) $bad[] = 'PUBLIC_AND_PRIVATE_PAGE_NAMES_DIFFER';
foreach ($gateways as $gateway) {
    $name = basename($gateway);
    $code = file_get_contents($gateway);
    $code = preg_replace('/\s*=\s*/', ' = ', $code);
    $code = preg_replace('/\s*\.\s*(?=\x27\/)/', ' . ', $code);
    $target = $root . '/app/pages/' . $name;
    // Notificacions' existing intentional redirect uses index's auth dispatcher.
    $redirect = $name === 'notificacions.php' && str_contains($code, "header('Location: /notificacions/', true, 308)");
    $fixed = false;
    foreach (['$root','$intranetRoot'] as $rootVar) {
        foreach (['$privateFile','$target','$private','$file','$page'] as $targetVar) {
            if (str_contains($code, $targetVar . ' = ' . $rootVar . " . '/app/pages/{$name}';")
                && str_contains($code, 'is_file(' . $targetVar . ')')
                && str_contains($code, 'is_link(' . $targetVar . ')')
                && (str_contains($code, 'require '.$targetVar.';')
                    || str_contains($code, 'require '.$rootVar." . '/app/pages/{$name}';"))) $fixed=true;
        }
    }
    if (is_link($gateway) || !is_file($target) || is_link($target) || !is_string($code)
        || !($fixed || $redirect)
        || !str_contains($code, 'IntranetPublicBoundary::enforce(__FILE__);')
        || !str_contains($code, '/app/IntranetPublicBoundary.php')
        || str_contains($code, '$_GET') || str_contains($code, '$_POST')) {
        $bad[]=$name;
    } else ++$checked;
}
$rules=file($root.'/public/.htaccess', FILE_IGNORE_NEW_LINES);
foreach ($rules as $rule) {
    if (!preg_match('~^RewriteRule \\^([a-z0-9/-]+)/\\?\\$ ([a-z0-9-]+\\.php) \\[END,QSA\\]$~D',$rule,$m)) continue;
    if ($m[2]==='index.php') continue; // home/profile dispatcher has independent checks
    $gateway=$root.'/public/'.$m[2];
    foreach (['','/'] as $suffix) {
        $request=['HTTP_HOST'=>'intranet-dev.prisma.cat','HTTPS'=>'on','DOCUMENT_ROOT'=>$root.'/public',
            'SCRIPT_FILENAME'=>$gateway,'REQUEST_URI'=>'/'.$m[1].$suffix];
        if (IntranetPublicBoundary::inspect($request,$gateway)!==null) $bad[]='ROUTE_BOUNDARY '.$m[1].$suffix;
        else ++$routes;
    }
}
if ($routes===0) $bad[]='NO_CLEAN_ROUTES_CHECKED';
if ($bad) { fwrite(STDERR,"NO_GO_PAGE_GATEWAYS ".json_encode($bad)."\n"); exit(2); }
echo "PASS $checked direct public page gateways; $routes clean route variants accepted by boundary\n";
echo "NOT VERIFIED: PHP HTTP execution, auth, database, hosting or deployed INI\n";
