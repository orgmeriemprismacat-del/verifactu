<?php
declare(strict_types=1);
/** Real filesystem and realpath/symlink preflight tests, no DB/hosting. */
$source = dirname(__DIR__) . '/scripts/uc106-secretary-preflight.php';
$temp = sys_get_temp_dir() . '/uc106-secretary-release-' . bin2hex(random_bytes(8));
$public = $temp . '/intranet';
$private = $temp . '/private-web';
$pass = 0;
$check = static function (bool $ok, string $label) use (&$pass): void {
    if (!$ok) throw new RuntimeException('UC106 Secretary filesystem FAIL: ' . $label);
    ++$pass;
};
foreach ([$temp, $public, $public . '/scripts', $public . '/inc',
          $private, $private . '/inc'] as $dir) {
    if (!mkdir($dir, 0700)) throw new RuntimeException('Cannot create synthetic tree');
}
try {
    copy($source, $public . '/scripts/uc106-secretary-preflight.php');
    require $public . '/scripts/uc106-secretary-preflight.php';
    foreach (Uc106SecretaryPreflight::PUBLIC_FILES as $file) {
        file_put_contents($public . '/' . $file, '<?php // synthetic public code');
    }
    foreach (Uc106SecretaryPreflight::PRIVATE_FILES as $file) {
        file_put_contents($private . '/' . $file, '<?php // synthetic private code');
    }
    putenv('SIF_ENV=development');
    putenv('PRISMA_COURSE_ACCESS_CODE_ROOT=' . $private);
    $result = Uc106SecretaryPreflight::inspect();
    $check($result['checks']['private_root_resolved'] === true, 'root resolves');
    $check($result['checks']['private_outside_intranet_document_root'] === true, 'private root outside public');
    foreach (Uc106SecretaryPreflight::PRIVATE_FILES as $file) {
        $check($result['checks']['private_file_outside_public:' . $file] === true,
            'private PHP physically outside public ' . $file);
    }
    foreach (Uc106SecretaryPreflight::PUBLIC_FILES as $file) {
        $check($result['checks']['public_file:' . $file] === true,
            'public required page exists ' . $file);
    }
    $payload = json_encode($result, JSON_THROW_ON_ERROR);
    $check(!str_contains($payload, $private) && !str_contains($payload, $public),
        'report includes no server paths');
    // A symlink in an otherwise private WEB tree may resolve into public PHP.
    $target = $private . '/inc/PrismaPayUrls.php';
    unlink($target);
    symlink($public . '/Intranet.php', $target);
    $symlinkResult = Uc106SecretaryPreflight::inspect();
    $check($symlinkResult['checks']['private_file_outside_public:inc/PrismaPayUrls.php'] === false,
        'public PHP symlink rejected');
    unlink($target);
    file_put_contents($target, '<?php // restored');
    $alias = $temp . '/alias-to-public';
    symlink($public, $alias);
    putenv('PRISMA_COURSE_ACCESS_CODE_ROOT=' . $alias);
    $aliasResult = Uc106SecretaryPreflight::inspect();
    $check($aliasResult['checks']['private_outside_intranet_document_root'] === false,
        'code root symlink to DocumentRoot denied');
    putenv('PRISMA_COURSE_ACCESS_CODE_ROOT=' . $private);
    unlink($public . '/LegacyInvoiceReadContext.php');
    $missing = Uc106SecretaryPreflight::inspect();
    $check($missing['checks']['public_file:LegacyInvoiceReadContext.php'] === false,
        'missing live session dependency denied');
    putenv('SIF_ENV=DEVELOPMENT');
    $invalid = Uc106SecretaryPreflight::inspect();
    $check($invalid['checks']['known_environment'] === false, 'noncanonical environment denied');
    echo "UC106 Secretary real filesystem preflight: {$pass} PASS / 0 FAIL (no DB)\n";
} finally {
    putenv('SIF_ENV');
    putenv('PRISMA_COURSE_ACCESS_CODE_ROOT');
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($temp,
        FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($it as $item) {
        if ($item->isDir() && !$item->isLink()) rmdir($item->getPathname());
        else unlink($item->getPathname());
    }
    rmdir($temp);
}
