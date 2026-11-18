<?php

declare(strict_types=1);

/**
 * Run the real CURS and PACK/GRUP Comvive wrappers in a private fake runtime.
 * The WEB "mock" policy must be reached before any WEB/SIF DB or SMTP I/O.
 *
 * php sif/tests/run-uc058-comvive-smtp-policy-bootstrap-no-db.php
 */
if (PHP_SAPI !== 'cli' || !function_exists('proc_open')) {
    fwrite(STDERR, "UC058_SMTP_BOOTSTRAP_REQUIRES_CLI\n");
    exit(1);
}

$root = dirname(__DIR__);
$fixture = sys_get_temp_dir() . '/uc058-smtp-bootstrap-' . bin2hex(random_bytes(8));
$cases = [
    [
        'script' => 'comvive-postpayment-course-mail.php',
        'flag' => 'SIF_POSTPAYMENT_COURSE_SMTP_DEV_ENABLED',
        'report' => 'postpayment-course-mail-last.json',
        'error' => 'SMTP_QA_RECIPIENT_NOT_READY',
    ],
    [
        'script' => 'comvive-postpayment-receipt-mail.php',
        'flag' => 'SIF_POSTPAYMENT_RECEIPT_SMTP_DEV_ENABLED',
        'report' => 'postpayment-receipt-mail-last.json',
        'error' => 'RECEIPT_SMTP_QA_NOT_READY',
    ],
];

try {
    foreach (['', '/scripts', '/config', '/src', '/src/Service', '/private'] as $subdir) {
        if (!is_dir($fixture . $subdir)
            && !mkdir($fixture . $subdir, 0700)) {
            throw new RuntimeException('Fixture directory unavailable');
        }
    }
    foreach ([
        'src/autoload.php',
        'src/Service/CronLogFileNamer.php',
        'src/Service/PostPaymentCronResultRecorder.php',
        'src/Service/CourseLegacyNoticePolicy.php',
        'scripts/comvive-postpayment-course-mail.php',
        'scripts/comvive-postpayment-receipt-mail.php',
    ] as $path) {
        $source = $root . '/' . $path;
        if (!is_file($source) || is_link($source) || !copy($source, $fixture . '/' . $path)) {
            throw new RuntimeException('Fixture source unavailable');
        }
        token_get_all((string) file_get_contents($source), TOKEN_PARSE);
    }
    file_put_contents($fixture . '/config/sif.php',
        "<?php\nputenv('SIF_ENV=development');\nreturn ['env'=>'development'];\n");

    $passed = 0;
    foreach ($cases as $case) {
        $env = getenv();
        if (!is_array($env)) throw new RuntimeException('Process env unavailable');
        $env['SIF_ENV'] = 'development';
        $env['SIF_POSTPAYMENT_COURSE_SMTP_DEV_ENABLED'] = '0';
        $env['SIF_POSTPAYMENT_RECEIPT_SMTP_DEV_ENABLED'] = '0';
        $env[$case['flag']] = '1';
        $env['SIF_NOTIFICATION_SMTP_ENABLED'] = '1';
        $env['SIF_DEV_SMTP_TEST_RECIPIENT'] = 'qa@example.test';
        $env['WEB_DEV_SMTP_MODE'] = 'mock';
        $env['WEB_DEV_SMTP_TEST_RECIPIENT'] = 'qa@example.test';
        $process = proc_open(
            [PHP_BINARY, $fixture . '/scripts/' . $case['script']],
            [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes, $fixture, $env
        );
        if (!is_resource($process)) throw new RuntimeException('Cannot run isolated worker');
        fclose($pipes[0]);
        $stdout = stream_get_contents($pipes[1]);
        $stderr = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $exit = proc_close($process);
        $reportPath = $fixture . '/private/logs/' . $case['report'];
        $report = is_file($reportPath)
            ? json_decode((string) file_get_contents($reportPath), true) : null;
        if ($exit !== 1 || $stdout !== '' || $stderr !== ''
            || !is_array($report)
            || ($report['status'] ?? null) !== 'BLOCKED'
            || ($report['error_code'] ?? null) !== $case['error']) {
            throw new RuntimeException('SMTP policy bootstrap failed: ' . $case['script']);
        }
        echo 'PASS ', $case['script'],
            ': autoloaded WEB mock guard, no DB/SMTP', PHP_EOL;
        ++$passed;
    }
    echo "UC058 Comvive SMTP bootstrap: {$passed}/2 PASS (offline)\n";
} finally {
    if (is_dir($fixture)) {
        $entries = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($fixture, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($entries as $entry) {
            $entry->isDir() ? rmdir($entry->getPathname()) : unlink($entry->getPathname());
        }
        rmdir($fixture);
    }
}
