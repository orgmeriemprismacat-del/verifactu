<?php
declare(strict_types=1);

// Read-only inventory. Never executes checkout handlers or connects to a DB.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit(2); }
require_once dirname(__DIR__) . '/src/Service/PayCheckoutIncludeAudit.php';

$runtime = realpath($argv[1] ?? dirname(__DIR__, 2) . '/web');
if ($runtime === false || !is_dir($runtime)) {
    fwrite(STDERR, "WEB runtime directory not found\n");
    exit(2);
}
$routes = require dirname(__DIR__) . '/config/pay-web-routes.php';
$dependencies = require dirname(__DIR__) . '/config/pay-web-dependencies.php';
$entrypoints = [];
foreach (['pages', 'post', 'callbacks', 'returns', 'ajax', 'scripts'] as $group) {
    foreach ($routes[$group] as $file) {
        $prefix = ['ajax' => 'ajax/', 'scripts' => 'js1619773569/'][$group] ?? '';
        $entrypoints[] = $prefix . $file;
    }
}
$missing = [];
foreach (array_unique(array_merge($entrypoints, $dependencies)) as $relative) {
    $file = realpath(\Prisma\Sif\Service\PayCheckoutIncludeAudit::sourcePath($runtime, $relative));
    if ($file === false || !is_file($file) || !str_starts_with($file, $runtime . DIRECTORY_SEPARATOR)) {
        $missing[] = $relative;
    }
}
sort($missing);
$deployment = json_decode(file_get_contents(dirname(__DIR__) . '/config/pay-domain-deployment.json'), true, 512, JSON_THROW_ON_ERROR);
$webFiles = array_merge($deployment['webFiles'], $deployment['webRuntimeFiles'] ?? []);
$source = static fn (string $file): string => \Prisma\Sif\Service\PayCheckoutIncludeAudit::sourcePath($runtime, $file);
$webAjax = [];
$webAjaxTargets = [];
$jsTokens = <<<'REGEX'
~"(?:[^"\\]++|\\.)*+"|'(?:[^'\\]++|\\.)*+'|`(?:[^`\\]++|\\.)*+`|//[^\r\n]*|/\*.*?\*/~s
REGEX;
foreach ($webFiles as $file) {
    if (pathinfo($file, PATHINFO_EXTENSION) !== 'js' || !is_file($source($file))) continue;
    $javascript = preg_replace_callback($jsTokens, static fn (array $token): string =>
        str_starts_with($token[0], '//') || str_starts_with($token[0], '/*') ? '' : $token[0],
        file_get_contents($source($file)));
    if ($javascript === null) {
        throw new RuntimeException('JavaScript token inspection failed for ' . $file . ': ' . preg_last_error_msg());
    }
    preg_match_all('~ajax/[A-Za-z0-9_-]+\.php~', $javascript, $matches);
    foreach ($matches[0] as $target) {
        $webAjaxTargets[$target] = true;
        if (!is_file($source($target))) $webAjax[$target] = true;
    }
}
$missingWebAjax = array_keys($webAjax);
sort($missingWebAjax);
$webPhp = array_filter($webFiles, static fn (string $file): bool =>
    preg_match('~^(?:pagina_[A-Za-z0-9_]+|index)\.php$|^ajax/[A-Za-z0-9_]+\.php$~D', $file) === 1);
$audit = \Prisma\Sif\Service\PayCheckoutIncludeAudit::inspect($runtime,
    array_merge($entrypoints, $webPhp, array_keys($webAjaxTargets), ['index.php']),
    json_decode(file_get_contents(dirname(__DIR__) . '/config/pay-web-dynamic-dependencies.json'), true, 512, JSON_THROW_ON_ERROR));
$syntaxErrors = [];
$syntaxFiles = 0;
foreach (array_unique($webFiles) as $file) {
    if (pathinfo($file, PATHINFO_EXTENSION) !== 'php' || !is_file($source($file))) continue;
    ++$syntaxFiles;
    try { token_get_all(file_get_contents($source($file)), TOKEN_PARSE); }
    catch (\ParseError $error) { $syntaxErrors[] = ['source' => $file, 'line' => $error->getLine()]; }
}
$complete = $missing === [] && $audit['ok'] && $audit['dynamic_includes_pending'] === 0
    && $syntaxErrors === [] && $missingWebAjax === [] && is_file($source('index.php'));
echo json_encode([
    'scope' => 'code_dependencies_only',
    'code_dependencies_complete' => $complete,
    'missing_required_files' => $missing,
    'missing_web_ajax_files' => $missingWebAjax,
    'web_index_present' => is_file($source('index.php')),
    'syntax_checked_php_files' => $syntaxFiles,
    'syntax_errors' => $syntaxErrors,
    'php_include_audit' => $audit,
    'ready_to_activate' => false,
    'production_authorized' => false,
    'pending' => ['WEB routes outside the principal course scope and binary assets', 'PHP extensions and DB configuration',
        'frontend dependency gates', 'server E2E, SMTP and Redsys sandbox'],
], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . PHP_EOL;
exit($complete ? 0 : 1);
