<?php
declare(strict_types=1);

require_once __DIR__ . '/../app/inc/LegacyWebErrorLogger.php';
require_once __DIR__ . '/../app/Curs.php';
require_once __DIR__ . '/../app/Info.php';
require_once __DIR__ . '/../app/Edicio.php';
require_once __DIR__ . '/../app/EdicioPack.php';
require_once __DIR__ . '/../app/Pack.php';

function must(bool $value, string $label): void
{
    if (!$value) throw new RuntimeException('FAIL: ' . $label);
}

// Legacy PHP 7 treated count(null) as zero. PHP 8 must preserve the intended
// nullable/empty semantics without throwing a misleading code-0 TypeError.
$curs = (new ReflectionClass(Curs::class))->newInstanceWithoutConstructor();
must($curs->obtenirPerfil(0) === null, 'course without active profile');
must($curs->obtenirPerfilPendent(0) === null, 'course without pending profile');
must($curs->obtenirNivell(0) === null, 'course without level');

$edicio = (new ReflectionClass(Edicio::class))->newInstanceWithoutConstructor();
must($edicio->obtenirPerfils() === null, 'edition without profiles');
must($edicio->obtenirPerfil(0) === null, 'edition without profile at 0');

$edicioPack = (new ReflectionClass(EdicioPack::class))->newInstanceWithoutConstructor();
must($edicioPack->obtenirPerfils() === null, 'pack edition without profiles');
must($edicioPack->obtenirPerfil(0) === null, 'pack edition without profile at 0');

$pack = (new ReflectionClass(Pack::class))->newInstanceWithoutConstructor();
$obtenirHora = new ReflectionMethod(Pack::class, 'obtenirHora');
must($obtenirHora->invoke($pack, 0) === null, 'pack without hours');

$info = (new ReflectionClass(Info::class))->newInstanceWithoutConstructor();
foreach (['__mostrarPerfilEdicions', '__mostrarPerfilPendentsEdicions'] as $method) {
    $render = new ReflectionMethod(Info::class, $method);
    must($render->invoke($info, null, '2026/2027') === '',
        'no phantom profile content: ' . $method);
}

$dir = sys_get_temp_dir() . '/prisma-course-error-' . bin2hex(random_bytes(6));
must(mkdir($dir, 0700), 'temporary private diagnostic folder');
$log = $dir . '/error-log-web.txt';
try {
    $error = new TypeError('count(): argument must be array');
    LegacyWebErrorLogger::recordThrowable(
        'WEB_COURSE_RENDER_FAILED', $error,
        'https://web-dev.prisma.cat/cursos/example', $log
    );
    $message = (string) file_get_contents($log);
    must(str_contains($message, 'WEB_COURSE_RENDER_FAILED'), 'diagnostic tag');
    must(str_contains($message, 'class=TypeError'), 'PHP exception type');
    must(str_contains($message, 'code=0'), 'original code retained in log');
    must(str_contains($message, 'source='), 'PHP source position');
    must(str_contains($message, 'message=count():'), 'failure details private');

    $missing = $dir . '/missing/error-log-web.txt';
    $fallback = [];
    LegacyWebErrorLogger::recordThrowable(
        'WEB_COURSE_RENDER_FAILED', $error, '/cursos/example',
        $missing, static function (string $entry) use (&$fallback): void {
            $fallback[] = $entry;
        }
    );
    must(count($fallback) === 1, 'private-log failure does not mask Throwable');
} finally {
    if (is_file($log)) unlink($log);
    if (is_dir($dir)) rmdir($dir);
}

$ajax = (string) file_get_contents(__DIR__ . '/../public/ajax/mostrar_curs.php');
must(str_contains($ajax, "LegacyWebErrorLogger::recordThrowable("),
    'HTTP controller records original failure privately');
must(str_contains($ajax, "'WEB_COURSE_RUNTIME_ERROR'"),
    'HTTP controller never shows Error 0');

$infoSource = (string) file_get_contents(__DIR__ . '/../app/Info.php');
must(str_contains($infoSource, '$ordreDoc = [];'),
    'empty tutor collection does not cause count(null)');

echo "WEB course error zero diagnostic and PHP 8 nullable collections: OK\n";
