<?php
declare(strict_types=1);

/** The real edition getters and Info empty-profile renderers, without DB. */
require_once dirname(__DIR__) . '/app/Edicio.php';
require_once dirname(__DIR__) . '/app/EdicioPack.php';
require_once dirname(__DIR__) . '/app/Info.php';
$checks = [];
$record = static function (string $name, bool $ok) use (&$checks): void {$checks[$name] = $ok;};

foreach ([Edicio::class, EdicioPack::class] as $class) {
    $ref = new ReflectionClass($class);
    $edition = $ref->newInstanceWithoutConstructor();
    $record($class . ':no-confirmed-profiles', $edition->obtenirPerfils() === []);
    $record($class . ':out-of-range', $edition->obtenirPerfil(0) === null
        && $edition->obtenirPerfil(-1) === null
        && $edition->obtenirPerfil('bad') === null);
    $active = new stdClass();
    $ref->getProperty('perfils')->setValue($edition, [$active]);
    $record($class . ':confirmed-existing', $edition->obtenirPerfils() === [$active]
        && $edition->obtenirPerfil(0) === $active
        && $edition->obtenirPerfil('0') === $active
        && $edition->obtenirPerfil(1) === null);
}
$infoRef = new ReflectionClass(Info::class);
$info = $infoRef->newInstanceWithoutConstructor();
$active = $infoRef->getMethod('__mostrarPerfilEdicions');
$pending = $infoRef->getMethod('__mostrarPerfilPendentsEdicions');
$record('Info:no-confirmed-is-empty-not-fatal', $active->invoke($info, [], '2026/2027') === '');
$record('Info:no-pending-is-empty-not-fatal', $pending->invoke($info, [], '2026/2027') === '');
$failed = array_keys(array_filter($checks, static fn(bool $v): bool => !$v));
echo json_encode(['scope'=>'UC014_EDITION_PROFILE_EMPTY_NO_DB',
 'passed'=>count($checks)-count($failed), 'total'=>count($checks),
 'failed'=>$failed,'checks'=>$checks], JSON_PRETTY_PRINT) . PHP_EOL;
exit($failed === [] ? 0 : 1);
