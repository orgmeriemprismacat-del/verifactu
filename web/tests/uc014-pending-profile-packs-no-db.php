<?php
declare(strict_types=1);

/** Unit-level pending/accredited WEB pack semantics. No MySQL or HTTP. */
require_once dirname(__DIR__) . '/app/inc/WebPendingProfiles.php';

$checks = [];
$expect = static function (string $name, bool $pass) use (&$checks): void {
    $checks[$name] = $pass;
};
$expect('empty-is-empty', WebPendingProfiles::parseIds(null) === []
    && WebPendingProfiles::parseIds('') === []);
$expect('pipe-dedup', WebPendingProfiles::parseIds('1|7| 2 |7|bad|0|') === [1, 7, 2]);
$expect('marketing-not-pending-claim', WebPendingProfiles::parseMarketingIds('80_1|70_7|invalid') === [1, 7]);

$rows = [
    ['pack'=>'10009','component'=>'101','pending'=>'1|7','confirmed'=>1],
    ['pack'=>'10009','component'=>'102','pending'=>'2|7','confirmed'=>7],
    ['pack'=>'10009','component'=>'102','pending'=>'2|7','confirmed'=>null],
    ['pack'=>'10014','component'=>'201','pending'=>'2','confirmed'=>2],
    ['pack'=>'10015','component'=>'301','pending'=>null,'confirmed'=>7],
];
$pending = WebPendingProfiles::groupPendingByPack($rows);
$expect('component-confirmation-not-global', ($pending['10009'] ?? []) === [7, 2]);
$expect('fully-confirmed-not-pending', !isset($pending['10014']));
$expect('no-explicit-pending-not-inferred', !isset($pending['10015']));

$root = dirname(__DIR__);
$base = sys_get_temp_dir() . '/uc014-pending-pack-badges-' . bin2hex(random_bytes(7));
$app = $base . '/app';
$inc = $app . '/inc';
mkdir($inc, 0700, true);
copy($root . '/app/Pack.php', $app . '/Pack.php');
file_put_contents($app . '/PrismaWebLayout.php', <<<'PHP'
<?php
final class PrismaWebLayout {
    public static function path(string $path): string {return __DIR__ . '/' . $path;}
}
PHP
);
file_put_contents($inc . '/PrismaPayUrls.php', <<<'PHP'
<?php
final class PrismaPayUrls {
    public static function webBase(): string {return 'https://web-dev.prisma.cat';}
}
PHP
);
file_put_contents($app . '/Text.php', <<<'PHP'
<?php
class Text {
    public function __construct(private string $text) {}
    public function obtenirText(): string {return $this->text;}
    public function obtenirNomCurt(): string {return $this->text;}
}
PHP
);
file_put_contents($app . '/Perfil.php', <<<'PHP'
<?php
require_once __DIR__ . '/Text.php';
class Perfil {
    public function __construct(private int $id) {}
    public function obtenirNomCurt(): Text {
        return new Text([1=>'DIVERS',7=>'DIGITAL',8=>'PENDENT'][$this->id] ?? 'PERFIL');
    }
    public function obtenirNomLlarg(): Text {
        return new Text([1=>'Atenció a la diversitat',7=>'Competència digital',8=>'Perfil futur'][$this->id] ?? 'Perfil');
    }
    public function obtenirIdPerfil(): int {return $this->id;}
}
PHP
);
$remove = static function (string $path) use (&$remove): void {
    if (!file_exists($path)) return;
    if (!is_dir($path)) {unlink($path); return;}
    foreach (new FilesystemIterator($path, FilesystemIterator::SKIP_DOTS) as $child) {
        $remove($child->getPathname());
    }
    rmdir($path);
};
try {
    require $app . '/Pack.php';
    $reflection = new ReflectionClass(Pack::class);
    $pack = $reflection->newInstanceWithoutConstructor();
    $reflection->getProperty('perfils')->setValue($pack, '80_1|70_7');
    $reflection->getProperty('perfilPendentIds')->setValue($pack, [7]);
    $method = $reflection->getMethod('etiquetaCursAmbPerfil');
    $markup = $method->invoke($pack);
    $expect('pending-badge-visible', str_contains($markup, '70 h DIGITAL · Pendent')
        && str_contains($markup, 'pendent d’acreditació'));
    $expect('other-marketing-claim-neutral', str_contains($markup, '80 h DIVERS')
        && !str_contains($markup, '80 h DIVERS · Pendent'));
    $expect('nonpending-does-not-claim-accreditation', str_contains($markup, 'Formació vinculada')
        && !str_contains($markup, 'cursos que acrediten'));

    $reflection->getProperty('perfils')->setValue($pack, null);
    $reflection->getProperty('perfilPendentIds')->setValue($pack, [8]);
    $markup = $method->invoke($pack);
    $expect('pending-without-marketing-tag', str_contains($markup, 'PENDENT · Pendent')
        && !str_contains($markup, '80 h'));

    $reflection->getProperty('perfilPendentIds')->setValue($pack, []);
    $expect('no-status-no-badge', $method->invoke($pack) === '');
} finally {
    $remove($base);
}
$failed = array_keys(array_filter($checks, static fn (bool $ok): bool => !$ok));
echo json_encode(['scope'=>'UC014_PENDING_PROFILES_PACKS_NO_DB',
    'passed'=>count($checks)-count($failed), 'total'=>count($checks),
    'failed'=>$failed, 'checks'=>$checks], JSON_PRETTY_PRINT) . PHP_EOL;
exit($failed === [] ? 0 : 1);
