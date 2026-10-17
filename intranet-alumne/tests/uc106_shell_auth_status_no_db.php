<?php
declare(strict_types=1);

/**
 * UC-106: execute the actual shell authentication helper with an isolated,
 * synthetic Moodle principal. No real services, identity records, or secrets.
 * Run: php -n intranet-alumne/tests/uc106_shell_auth_status_no_db.php
 */
$source = dirname(__DIR__) . '/inc/Uc106StudentShellAuth.php';
$tmp = sys_get_temp_dir() . '/uc106-auth-status-' . bin2hex(random_bytes(8));
$portal = $tmp . '/public-campus';
$private = $tmp . '/private-web';
$pass = 0;
$assert = static function (bool $valid, string $message) use (&$pass): void {
    if (!$valid) throw new RuntimeException('UC106 status FAIL: ' . $message);
    ++$pass;
};
foreach ([$tmp, $portal, $portal . '/inc', $private, $private . '/inc'] as $dir) {
    if (!mkdir($dir, 0700)) throw new RuntimeException('Fixture directory unavailable');
}
try {
    if (!copy($source, $portal . '/inc/Uc106StudentShellAuth.php')) {
        throw new RuntimeException('Cannot copy real helper');
    }
    file_put_contents($portal . '/inc/CampusPaymentSession.php', <<<'STUB'
<?php
final class CampusPaymentSession {
    public static function principal(): array {
        $status = (int) (getenv('UC106_FIXTURE_PRINCIPAL_STATUS') ?: '200');
        if ($status !== 200) throw new RuntimeException('Private fixture error', $status);
        return ['origin' => 'https://campus-dev.example.test',
            'user_id' => '19', 'username' => 'student.one'];
    }
}
STUB
);
    file_put_contents($private . '/inc/PrismaPayUrls.php', "<?php\nfinal class PrismaPayUrls {}\n");
    require $portal . '/inc/Uc106StudentShellAuth.php';

    putenv('PRISMA_COURSE_ACCESS_CODE_ROOT=' . $private);
    foreach ([200 => [true, 200], 401 => [false, 401],
              403 => [false, 503], 404 => [false, 503],
              500 => [false, 503], 503 => [false, 503]] as $reported => $expected) {
        putenv('UC106_FIXTURE_PRINCIPAL_STATUS=' . $reported);
        $status = null;
        $allowed = Uc106StudentShellAuth::authenticated($status);
        $assert($allowed === $expected[0], 'Boolean principal ' . $reported);
        $assert($status === $expected[1], 'Bounded HTTP status ' . $reported);
    }
    putenv('UC106_FIXTURE_PRINCIPAL_STATUS=200');
    $assert(Uc106StudentShellAuth::authenticated() === true,
        'Old boolean-only callers remain supported');

    foreach (['', 'relative/path', '/definitely/absent/uc106', $portal] as $invalid) {
        putenv('PRISMA_COURSE_ACCESS_CODE_ROOT=' . $invalid);
        $status = 999;
        $assert(!Uc106StudentShellAuth::authenticated($status),
            'Invalid/private-root refusal');
        $assert($status === 503, 'Invalid root gives generic 503');
    }
    $alias = $tmp . '/external-alias';
    if (!symlink($portal, $alias)) throw new RuntimeException('Symlink fixture unavailable');
    putenv('PRISMA_COURSE_ACCESS_CODE_ROOT=' . $alias);
    $status = 999;
    $assert(!Uc106StudentShellAuth::authenticated($status), 'Symlink into public portal refused');
    $assert($status === 503, 'Public symlink gives 503');
    unlink($alias);

    putenv('PRISMA_COURSE_ACCESS_CODE_ROOT=' . $private);
    rename($private . '/inc/PrismaPayUrls.php', $private . '/inc/PrismaPayUrls.off.php');
    $status = 999;
    $assert(!Uc106StudentShellAuth::authenticated($status), 'Missing private code refused');
    $assert($status === 503, 'Missing private code gives 503');
    // The private directory may be safe while one included PHP is a symlink
    // back into the public Moodle tree. Reject before PHP side effects.
    $publicTrap = $portal . '/inc/PublicPayUrlsTrap.php';
    $trapMarker = $tmp . '/public-helper-executed';
    file_put_contents($publicTrap, '<?php file_put_contents('
        . var_export($trapMarker, true) . ", 'EXECUTED');\n");
    $assert(symlink($publicTrap, $private . '/inc/PrismaPayUrls.php'),
        'Public symlink fixture created');
    $status = 999;
    $assert(!Uc106StudentShellAuth::authenticated($status),
        'A public PHP symlink cannot authorize the Moodle shell');
    $assert($status === 503,
        'A public PHP symlink fails closed with generic 503');
    $assert(!file_exists($trapMarker),
        'The public trap PHP was never executed');
    unlink($private . '/inc/PrismaPayUrls.php');
    rename($private . '/inc/PrismaPayUrls.off.php', $private . '/inc/PrismaPayUrls.php');

    // The public host root is broader than /intranet-alumnes. Both a whole
    // WEB directory and an individual PHP target under a public sibling
    // must be refused without executing that target.
    $docRoot = $tmp . '/public-http-root';
    $otherPublic = $docRoot . '/other-site';
    foreach ([$docRoot, $otherPublic, $otherPublic . '/inc'] as $dir) {
        if (!mkdir($dir, 0700)) throw new RuntimeException('DocumentRoot fixture directory');
    }
    file_put_contents($otherPublic . '/inc/PrismaPayUrls.php',
        "<?php\nfinal class PrismaPayUrlsPublicFixture {}\n");
    $_SERVER['DOCUMENT_ROOT'] = $docRoot;
    putenv('PRISMA_COURSE_ACCESS_CODE_ROOT=' . $otherPublic);
    $status = 999;
    $assert(!Uc106StudentShellAuth::authenticated($status),
        'Sibling PHP directory inside host DocumentRoot refused');
    $assert($status === 503, 'Sibling public directory returns 503');
    putenv('PRISMA_COURSE_ACCESS_CODE_ROOT=' . $private);
    rename($private . '/inc/PrismaPayUrls.php', $private . '/inc/PrismaPayUrls.off.php');
    $siblingTrap = $otherPublic . '/inc/sibling-trap.php';
    $siblingMarker = $tmp . '/sibling-php-executed';
    file_put_contents($siblingTrap, '<?php file_put_contents('
        . var_export($siblingMarker, true) . ", 'EXECUTED');\n");
    $assert(symlink($siblingTrap, $private . '/inc/PrismaPayUrls.php'),
        'Sibling public PHP target symlink fixture created');
    $status = 999;
    $assert(!Uc106StudentShellAuth::authenticated($status),
        'Individual PHP symlink into sibling DocumentRoot refused');
    $assert($status === 503, 'Sibling public PHP symlink returns 503');
    $assert(!file_exists($siblingMarker), 'Sibling public PHP never executed');
    unlink($private . '/inc/PrismaPayUrls.php');
    rename($private . '/inc/PrismaPayUrls.off.php', $private . '/inc/PrismaPayUrls.php');
    unset($_SERVER['DOCUMENT_ROOT']);
    echo "UC106 actual helper / synthetic principal: {$pass} PASS / 0 FAIL\n";
} finally {
    foreach ([$portal . '/inc/Uc106StudentShellAuth.php',
              $portal . '/inc/CampusPaymentSession.php',
              $private . '/inc/PrismaPayUrls.php',
              $private . '/inc/PrismaPayUrls.off.php',
              $portal . '/inc/PublicPayUrlsTrap.php',
              $otherPublic . '/inc/PrismaPayUrls.php',
              $otherPublic . '/inc/sibling-trap.php',
              $tmp . '/public-helper-executed',
              $tmp . '/sibling-php-executed'] as $file) {
        if (is_file($file)) unlink($file);
    }
    foreach ([$portal . '/inc', $private . '/inc', $otherPublic . '/inc',
              $otherPublic, $docRoot, $portal, $private, $tmp] as $dir) {
        if (is_dir($dir)) rmdir($dir);
    }
}
