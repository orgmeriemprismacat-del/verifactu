<?php
declare(strict_types=1);

/**
 * Exercise the real Curs image renderer in a temporary WEB public/app fixture.
 * No network/DB/SMTP/FTP. Check native <img src> and optional srcset variants.
 */
$root = dirname(__DIR__);
$base = sys_get_temp_dir() . '/uc014-image-picture-' . bin2hex(random_bytes(8));
$app = $base . '/app';
$inc = $app . '/inc';
$public = $base . '/public/img/cursos';
mkdir($inc, 0700, true);
mkdir($public, 0700, true);
copy($root . '/app/Curs.php', $app . '/Curs.php');
file_put_contents($app . '/PrismaWebLayout.php', <<<'PHP'
<?php
final class PrismaWebLayout {
    public static function path(string $logical): string {return __DIR__ . '/' . $logical;}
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
$clear = static function (string $path) use (&$clear): void {
    if (!file_exists($path)) return;
    if (!is_dir($path)) {unlink($path);return;}
    foreach (new FilesystemIterator($path, FilesystemIterator::SKIP_DOTS) as $child)
        $clear($child->getPathname());
    rmdir($path);
};
$checks = [];
$record = static function (string $name, bool $ok) use (&$checks): void {$checks[$name] = $ok;};
try {
    require $app . '/Curs.php';
    $method = new ReflectionMethod(Curs::class, 'renderCoursePicture');
    $args = ['/img/cursos/test-course.jpg', 'Títol de prova', '123', ''];
    file_put_contents($public . '/test-course.jpg', 'original synthetic fixture');

    $originalOnly = $method->invoke(null, ...$args);
    $record('original-image-is-actual-src',
        str_contains($originalOnly,
        'src="https://web-dev.prisma.cat/img/cursos/test-course.jpg?ver=123"'));
    $record('original-is-independent-of-lazysizes',
        str_contains($originalOnly, ' loading="lazy"') && str_contains($originalOnly, 'data-src='));
    $record('no-phantom-responsive-files',
        !str_contains($originalOnly, '<source'));
    $record('no-PAY-domain-on-WEB-image',
        !str_contains($originalOnly, 'pay-dev.prisma.cat'));

    file_put_contents($public . '/test-course-260.webp', 'responsive synthetic fixture');
    file_put_contents($public . '/test-course-345.jpg', 'responsive synthetic fixture');
    file_put_contents($public . '/test-course.webp', 'responsive synthetic fixture');
    $responsive = $method->invoke(null, ...$args);
    $record('responsive-260-webp-with-version-after-extension',
        str_contains($responsive, '/img/cursos/test-course-260.webp?ver=123'));
    $record('responsive-345-jpeg-with-version-after-extension',
        str_contains($responsive, '/img/cursos/test-course-345.jpg?ver=123'));
    $record('fallback-webp-only-when-present',
        str_contains($responsive, '/img/cursos/test-course.webp?ver=123'));
    $record('unavailable-variants-not-advertised',
        !str_contains($responsive, '/img/cursos/test-course-540.webp')
        && !str_contains($responsive, '/img/cursos/test-course-210.jpg'));
    $record('broken-truncated-version-does-not-reappear',
        !str_contains($responsive, '?ve.webp') && !str_contains($responsive, '?ver.webp')
        && !str_contains($responsive, '.jpg?ve-'));
    $record('responsive-keeps-original-img-fallback',
        str_contains($responsive, 'src="https://web-dev.prisma.cat/img/cursos/test-course.jpg?ver=123"'));

    $other = $method->invoke(null, '/img/portades/not-existing.jpg', 'Alt', '3', '');
    $record('absent-original-still-produces-inspectable-url',
        str_contains($other, 'src="https://web-dev.prisma.cat/img/portades/not-existing.jpg?ver=3"')
        && !str_contains($other, '<source'));
    $record('html-escapes-alt-text',
        str_contains($method->invoke(null, '/img/cursos/test-course.jpg', 'A & "B"', '1', ''),
            'alt="A &amp; &quot;B&quot;"'));
} finally {
    $clear($base);
}
$failed = array_keys(array_filter($checks, static fn(bool $ok): bool => !$ok));
echo json_encode(['scope'=>'UC014_REAL_COURSE_PICTURE_NO_DB',
    'passed'=>count($checks)-count($failed), 'total'=>count($checks),
    'failed'=>$failed, 'checks'=>$checks, 'networkOrDb'=>false],
    JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . PHP_EOL;
exit($failed === [] ? 0 : 1);
