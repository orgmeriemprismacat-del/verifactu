<?php

declare(strict_types=1);

/**
 * Isolated regression tests for the PAY-DEV PHP syntax release gate.
 * No MySQL, SMTP, AEAT, payment operations, repository edits or network.
 */
if (PHP_SAPI !== 'cli') exit(2);

$repo = dirname(__DIR__, 2);
$gate = $repo . '/sif/tools/validate-release-php-syntax.php';
$fixture = sys_get_temp_dir() . '/prisma-php-syntax-' . bin2hex(random_bytes(8));
$dir = $fixture . '/sif/tools';
$runtime = $fixture . '/sif/src/Service';
if (!mkdir($dir, 0700, true) || !mkdir($runtime, 0700, true)) {
    throw new RuntimeException('Cannot prepare syntax-gate fixture');
}
$checks = 0;
$check = static function (bool $ok, string $label) use (&$checks): void {
    if (!$ok) throw new RuntimeException('PHP syntax gate FAIL: ' . $label);
    ++$checks;
};
try {
    if (!copy($gate, $dir . '/validate-release-php-syntax.php')) {
        throw new RuntimeException('Could not copy syntax gate');
    }
    $marker = $fixture . '/source-executed-marker.txt';
    $valid = "<?php\nfile_put_contents(" . var_export($marker, true) . ", 'bad');\n";
    $broken = <<<'SOURCE'
<?php
final class BrokenSql {
    public function check(): void {
        $this->db->prepare("SELECT 1
           WHERE id = ?
        );
    }
}
SOURCE;
    file_put_contents($runtime . '/Good.php', $valid);
    file_put_contents($runtime . '/BrokenSql.php', $broken);

    $run = static function (array $names) use ($dir, $fixture): array {
        $process = proc_open([PHP_BINARY, $dir . '/validate-release-php-syntax.php'],
            [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes, $fixture);
        if (!is_resource($process)) throw new RuntimeException('Cannot start syntax gate');
        fwrite($pipes[0], json_encode($names, JSON_THROW_ON_ERROR));
        fclose($pipes[0]);
        $stdout = stream_get_contents($pipes[1]);
        $stderr = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        return [proc_close($process), $stdout, $stderr];
    };

    [$code, $out, $err] = $run(['sif/src/Service/Good.php']);
    $check($code === 0 && $err === ''
        && json_decode($out, true) === ['ok' => true, 'checked' => 1],
        'valid PHP is parsed without executing any PHP source');

    [$code, $out, $err] = $run(['sif/src/Service/BrokenSql.php']);
    $check($code === 1 && $out === ''
        && trim($err) === 'PAY_DEV_PHP_SYNTAX_INVALID sif/src/Service/BrokenSql.php',
        'unterminated SQL string blocks packaging with a safe file path');

    [$code, $out, $err] = $run(['sif/src/Service/Good.php', 'sif/src/Service/BrokenSql.php']);
    $check($code === 1 && $out === ''
        && trim($err) === 'PAY_DEV_PHP_SYNTAX_INVALID sif/src/Service/BrokenSql.php',
        'whole-inventory validation fails closed when any PHP is invalid');

    [$code, $out, $err] = $run(['sif/src/Service/Good.php', 'sif/src/Service/Good.php']);
    $check($code === 1 && trim($err) === 'PAY_DEV_PHP_SYNTAX_GATE_FAILED',
        'duplicate paths are not accepted');

    [$code, $out, $err] = $run(['sif/../../something.php']);
    $check($code === 1 && trim($err) === 'PAY_DEV_PHP_SYNTAX_GATE_FAILED',
        'traversal paths are rejected');

    [$code, $out, $err] = $run(['sif/src/Service/NotDeployed.php']);
    $check($code === 1 && trim($err) ===
        'PAY_DEV_PHP_SOURCE_UNAVAILABLE sif/src/Service/NotDeployed.php',
        'missing source fails closed');

    $check(!is_file($marker),
        'source never executed, only tokenized');

    echo "PAY-DEV PHP syntax release gate: {$checks} PASS / 0 FAIL (NO DB/SMTP/AEAT)\n";
} finally {
    $files = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($fixture, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST
    );
    foreach ($files as $item) {
        $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname());
    }
    rmdir($fixture);
}
