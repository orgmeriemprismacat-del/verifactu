<?php

declare(strict_types=1);

/**
 * Tests the exact parameterless SIF src PHP audit script in an isolated fixture.
 * No database, SMTP, Redsys, AEAT, real SIF files, subprocess inside the audit,
 * or changes to the caller's repository.
 */
if (PHP_SAPI !== 'cli') exit(2);

$source = dirname(__DIR__) . '/scripts/comvive-sif-src-audit.php';
$tmp = sys_get_temp_dir() . '/sif-src-audit-' . bin2hex(random_bytes(7));
foreach (['scripts', 'src/Service', 'private'] as $directory) {
    if (!mkdir($tmp . '/' . $directory, 0700, true)) {
        throw new RuntimeException('Audit test fixture cannot be created');
    }
}
$checks = 0;
$check = static function (bool $ok, string $label) use (&$checks): void {
    if (!$ok) throw new RuntimeException('SIF src audit failed: ' . $label);
    ++$checks;
};
try {
    copy($source, $tmp . '/scripts/comvive-sif-src-audit.php');
    $marker = $tmp . '/must-not-execute.txt';
    $good = "<?php\nfile_put_contents(" . var_export($marker, true) . ", 'unexpected');\n";
    $broken = <<<'SOURCE'
<?php
final class Broken {
    public function doSomething(): void {
        $db->prepare("SELECT 1
          WHERE id = 1
        );
    }
}
SOURCE;
    file_put_contents($tmp . '/src/Service/Good.php', $good);
    file_put_contents($tmp . '/src/Service/Broken.php', $broken);
    file_put_contents($tmp . '/src/Service/MissingOpeningTag.php', 'not actually PHP');

    $run = static function (array $args = []) use ($tmp): array {
        $proc = proc_open([PHP_BINARY, $tmp . '/scripts/comvive-sif-src-audit.php', ...$args],
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $tmp);
        if (!is_resource($proc)) throw new RuntimeException('Fixture PHP process failed');
        $out = stream_get_contents($pipes[1]);
        $err = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $code = proc_close($proc);
        $json = json_decode((string) file_get_contents(
            $tmp . '/private/logs/sif-src-audit-last.json'), true);
        if (!is_array($json)) throw new RuntimeException('Missing private audit JSON');
        return [$code, $out, $err, $json];
    };

    [$exit, $stdout, $stderr, $report] = $run();
    $check($exit === 1 && $stderr === '' && $report['status'] === 'ISSUES_FOUND'
        && $report['files_found'] === 3 && $report['files_checked'] === 3
        && $report['issues_total'] === 2,
        'no-argument scan covers all available PHP files and reports failures');
    $byFile = [];
    foreach ($report['issues'] as $issue) $byFile[$issue['file']] = $issue;
    $check(($byFile['src/Service/Broken.php']['error_code'] ?? '') === 'PHP_SYNTAX_INVALID'
        && ($byFile['src/Service/Broken.php']['line'] ?? 0) > 0,
        'unclosed SQL string is reported with relative path and line');
    $check(($byFile['src/Service/MissingOpeningTag.php']['error_code'] ?? '')
        === 'PHP_OPEN_TAG_MISSING', 'missing PHP opening tag is not silently skipped');
    $raw = json_encode($report, JSON_THROW_ON_ERROR);
    $check(!str_contains($raw, 'SELECT 1')
        && !str_contains($raw, 'must-not-execute')
        && !str_contains($raw, $tmp),
        'private JSON does not expose code, absolute paths or fixture secrets');
    $check(!is_file($marker), 'token parser does not run source PHP');
    $check((fileperms($tmp . '/private/logs/sif-src-audit-last.json') & 0777) === 0600,
        'private report has owner-only file permissions');

    [$exit, $stdout, $stderr, $report] = $run(['--unapproved']);
    $check($exit === 2 && $report['status'] === 'ISSUES_FOUND',
        'arguments are rejected without overwriting the report');

    unlink($tmp . '/src/Service/Broken.php');
    unlink($tmp . '/src/Service/MissingOpeningTag.php');
    // Simulate the exact main inventory size. A partial upload must not
    // report success even when every file it happens to contain parses.
    for ($i = 1; $i < 1109; $i++) {
        file_put_contents($tmp . '/src/Service/Fixture' . $i . '.php', "<?php\n");
    }
    [$exit, $stdout, $stderr, $report] = $run();
    $check($exit === 0 && $report['status'] === 'PASSED'
        && $report['files_found'] === 1109
        && $report['files_checked'] === 1109
        && $report['issues_total'] === 0,
        'full 1109-file parse passes and reports complete coverage');

    unlink($tmp . '/src/Service/Fixture1108.php');
    [$exit, $stdout, $stderr, $report] = $run();
    $check($exit === 1 && $report['status'] === 'INCOMPLETE'
        && $report['files_found'] === 1108 && $report['issues_total'] === 0,
        'incomplete FTP deployment fails even without syntax errors');

    echo "SIF src parameterless PHP audit: {$checks} PASS / 0 FAIL (NO DB/SMTP/AEAT)\n";
} finally {
    $files = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($tmp, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST
    );
    foreach ($files as $file) {
        $file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname());
    }
    rmdir($tmp);
}
