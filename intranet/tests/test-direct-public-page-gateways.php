<?php
declare(strict_types=1);
/**
 * Read-only static regression gate for the 60 direct public page gateways.
 * This does not verify sessions, hosting, Apache or HTTP functionality.
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit(2); }
$root = dirname(__DIR__);
$pages = glob($root . '/app/pages/*.php') ?: [];
sort($pages, SORT_STRING);
$public = glob($root . '/public/*.php') ?: [];
sort($public, SORT_STRING);
$excluded = ['index.php', 'preparar-acces-dev.php', 'comprovar-entorn-dev.php', 'foto-perfil.php'];
$gateways = array_values(array_filter($public, static fn (string $path): bool =>
    !in_array(basename($path), $excluded, true)
));
$bad = [];
if (count($pages) !== 60 || count($gateways) !== 60) {
    $bad[] = 'UNEXPECTED_PUBLIC_OR_PRIVATE_PAGE_COUNT';
}
$privateNames = array_map('basename', $pages);
$publicNames = array_map('basename', $gateways);
if ($privateNames !== $publicNames) {
    $bad[] = 'PUBLIC_AND_PRIVATE_PAGE_NAMES_DIFFER';
}
$checked = 0;
foreach ($gateways as $gateway) {
    $name = basename($gateway);
    $code = file_get_contents($gateway);
    $target = $root . '/app/pages/' . $name;
    $fixedPath = "\$privateFile = \$intranetRoot . '/app/pages/{$name}';";
    $fixedRequire = "require \$intranetRoot . '/app/pages/{$name}';";
    if (is_link($gateway) || !is_file($target) || is_link($target) || !is_string($code)
        || !str_contains($code, $fixedPath) || !str_contains($code, $fixedRequire)
        || !str_contains($code, 'is_file($privateFile)')
        || !str_contains($code, 'is_link($privateFile)')
        || !str_contains($code, "require_once \$intranetRoot . '/app/IntranetPublicBoundary.php';")
        || !str_contains($code, 'IntranetPublicBoundary::enforce(__FILE__);')
        || !str_contains($code, '!@chdir($intranetRoot)')
        || !str_contains($code, 'dirname(__DIR__)')
        || str_contains($code, "require \$intranetRoot . '/{$name}';")
        || str_contains($code, '$_GET') || str_contains($code, '$_POST')
    ) {
        $bad[] = $name;
    } else {
        ++$checked;
    }
}
if ($bad !== []) {
    fwrite(STDERR, "NO_GO_PAGE_GATEWAYS " . json_encode($bad) . "\n");
    exit(2);
}
echo "PASS {$checked} direct public page gateways -> app/pages\n";
echo "NOT VERIFIED: PHP HTTP execution, session login, RBAC, CSRF, private manifest, hosting\n";
