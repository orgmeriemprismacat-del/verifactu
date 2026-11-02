<?php
declare(strict_types=1);
/** Actual renderer/resource checks; no database, HTTP or mail transport. */
require_once dirname(__DIR__) . '/app/InfoTaller.php';
require_once dirname(__DIR__) . '/app/Text.php';
require_once dirname(__DIR__) . '/app/Numero.php';

$checks = [];
$check = static function (string $name, bool $ok) use (&$checks): void { $checks[$name] = $ok; };
$web = dirname(__DIR__);
$fonts = json_decode(file_get_contents(dirname($web) . '/documentacio/05-proves-i-evidencies/WEB-DEV-2026-10-30/recovered-fonts.json'), true, 512, JSON_THROW_ON_ERROR);
foreach ($fonts['fonts'] as $font) {
    $target = dirname($web) . '/' . $font['target'];
    $source = dirname($web) . '/' . $font['source'];
    $bytes = file_get_contents($target);
    $check('font-exact-original-' . basename($target), hash_file('sha256', $target) === $font['sha256']
        && hash_file('sha256', $source) === $font['sha256'] && substr($bytes, 0, 4) === "\0\1\0\0"
        && str_contains(basename($source), md5($font['originalPublicUrl'])));
}
foreach (['regal.min.css', 'regal_targetes.min.css'] as $file) {
    $css = file_get_contents($web . '/public/css1619773569/' . $file);
    preg_match_all('~url\([\'"]?(/fonts/[^\s\)\'";]+)~', $css, $matches);
    $check('css-fonts-stay-on-current-origin-' . $file, count($matches[1]) >= 3
        && !str_contains($css, 'https://www.prisma.cat/fonts/') && !str_contains($css, '.otf'));
    foreach ($matches[1] as $asset) $check($file . '-has-' . $asset, is_file($web . '/public' . $asset));
}

final class ResourceOriginWorkshopFixture extends InfoTaller
{
    public function __construct() {}
    public function __exProxEdicio() { return 1; } // No DB lookup in the presentation fixture.
}
$workshop = new ResourceOriginWorkshopFixture();
foreach (['codi' => new Text('SYNTHETIC'), 'titol' => new Text('Synthetic workshop'),
    'hores' => new Numero(4), 'nivells' => [],
    'url' => new class { public function obtenirLink() { return '/tallers/synthetic'; } },
    'seu' => new Text('Synthetic location'),
    'mesInfo' => [['clock', 'Hores'], ['level', 'Nivell'], ['mode', 'Modalitat'], ['place', 'Lloc']]] as $key => $value) {
    (new ReflectionProperty(InfoTaller::class, $key))->setValue($workshop, $value);
}
// Rendering the real view must not emit a PHP warning in any environment.
set_error_handler(static function (int $severity, string $message): bool {
    throw new ErrorException($message, 0, $severity);
});
try {
    foreach (['development' => 'https://web-dev.prisma.cat', 'preproduction' => 'https://web-pre.prisma.cat', 'production' => 'https://www.prisma.cat'] as $environment => $origin) {
        putenv('SIF_ENV=' . $environment);
        $html = $workshop->mostrarMesInformacio() . $workshop->mostrarPeuFix();
        foreach (['facebook', 'twitter', 'whatsapp'] as $name) {
            $check($environment . '-workshop-' . $name . '-image', str_contains($html, $origin . '/img/social/share_' . $name . '.png'));
        }
        $check($environment . '-workshop-registration', str_contains($html, $origin . '/inscripcions/tallers/synthetic'));
        $check($environment . '-workshop-share-target', str_contains($html, rawurlencode($origin . '/cursos/synthetic')));
        $check($environment . '-workshop-copy-target', str_contains($html, $origin . '/tallers/synthetic'));
        if ($environment !== 'production') $check($environment . '-no-production-workshop-origin', !str_contains(rawurldecode($html), 'https://www.prisma.cat'));
    }
} finally { restore_error_handler(); }

$temp = sys_get_temp_dir() . '/prisma-resource-origin-' . bin2hex(random_bytes(8));
mkdir($temp . '/app/inc', 0700, true); mkdir($temp . '/logsWeb', 0700);
foreach (['PrismaWebLayout.php', 'inc/PrismaPayUrls.php', 'inc/missatgesError.php'] as $source) copy($web . '/app/' . $source, $temp . '/app/' . $source);
file_put_contents($temp . '/app/Mail.php', '<?php class Mail { public function __call($method, $args) { if ($method === "sendMessage") $GLOBALS["stubMailCalls"]++; } }');
$runner = <<<'PHP'
<?php
error_reporting(E_ALL & ~E_DEPRECATED);
require __DIR__ . '/app/inc/missatgesError.php';
$_SERVER['REQUEST_URI'] = '/synthetic-error?private=discarded';
$results = []; $GLOBALS['stubMailCalls'] = 0;
foreach (['development'=>'https://web-dev.prisma.cat','preproduction'=>'https://web-pre.prisma.cat','production'=>'https://www.prisma.cat'] as $environment => $origin) {
    putenv('SIF_ENV=' . $environment); $_SERVER['HTTP_HOST'] = parse_url($origin, PHP_URL_HOST);
    ob_start(); missatgeError(9999); missatgeErrorCursNoDisponbile(); missatgeErrorTallerNoDisponbile(); missatgeErrorTutorNoDisponbile(); $html = ob_get_clean();
    $html .= missatgeErrorPagament('Synthetic error');
    $results[$environment] = str_contains($html, $origin . '/img/error_404.png')
        && str_contains($html, $origin . '/contacte') && str_contains($html, $origin . '/cursos')
        && str_contains($html, $origin . '/docents')
        && ($environment === 'production' || !str_contains($html, 'https://www.prisma.cat'));
}
echo json_encode(['origins'=>$results,'stubMailCalls'=>$GLOBALS['stubMailCalls'],'logIsPrivate'=>is_file(__DIR__ . '/logsWeb/error-log-web.txt')]);
PHP;
file_put_contents($temp . '/runner.php', $runner);
try {
    $process = proc_open([PHP_BINARY, $temp . '/runner.php'], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $temp);
    if (!is_resource($process)) throw new RuntimeException('Subprocess unavailable');
    $out = stream_get_contents($pipes[1]); $err = stream_get_contents($pipes[2]); fclose($pipes[1]); fclose($pipes[2]);
    $status = proc_close($process); $data = json_decode($out, true);
    $check('real-error-renderers-with-mail-stub', $status === 0 && $err === '' && ($data['stubMailCalls'] ?? 0) === 3 && ($data['logIsPrivate'] ?? false));
    foreach (['development', 'preproduction', 'production'] as $environment) $check($environment . '-error-image-and-navigation', ($data['origins'][$environment] ?? false) === true);
} finally {
    $paths = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($temp, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($paths as $path) $path->isDir() ? rmdir($path->getPathname()) : unlink($path->getPathname());
    rmdir($temp);
}
$failed = array_keys(array_filter($checks, static fn (bool $ok): bool => !$ok));
echo json_encode(['scope'=>'REAL_RESOURCE_RENDERERS_AND_EXACT_FONTS_NO_DB','php'=>PHP_VERSION,'passed'=>count($checks)-count($failed),'total'=>count($checks),'failed'=>$failed,'runtimeWarnings'=>0,'actualMailTransportCalled'=>false], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . PHP_EOL;
exit($failed === [] ? 0 : 1);
