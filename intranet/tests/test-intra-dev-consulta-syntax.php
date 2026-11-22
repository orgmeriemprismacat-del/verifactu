<?php
declare(strict_types=1);

/**
 * CLI-only PHP syntax preflight, suitable for a private Comvive cron.
 * Uses PHP's tokenizer with TOKEN_PARSE; no shell_exec, DB, network or HTTP.
 * No personal records, runtime secrets or payment state are read.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(2);
}

$root = dirname(__DIR__);
$targets = [
    'app/IntranetAcademicCertificateService.php',
    'app/IntranetStudentConsultationAccess.php',
    'app/IntranetMutationCsrf.php',
    'app/IntranetPublicBoundary.php',
    'app/LegacyConnexioWeb.php',
    'app/ajax/alumnes/certificat.php',
    'app/ajax/alumnes/consulta.php',
    'app/pages/alumnes-mostrar-alumne.php',
    'public/ajax/alumnes/certificat.php',
    'public/ajax/alumnes/consulta.php',
];

$checked = 0;
foreach ($targets as $relative) {
    $file = $root . '/' . $relative;
    $size = @filesize($file);
    if (!is_file($file) || is_link($file)
        || !is_int($size) || $size < 10 || $size > 250000) {
        echo 'INTRA_DEV_CONSULTA_SYNTAX: FAIL [FILE_UNAVAILABLE]' . PHP_EOL;
        exit(1);
    }

    $source = @file_get_contents($file);
    if (!is_string($source) || strlen($source) !== $size
        || !str_starts_with($source, '<?php')) {
        echo 'INTRA_DEV_CONSULTA_SYNTAX: FAIL [INVALID_SOURCE]' . PHP_EOL;
        exit(1);
    }
    try {
        // This asks the PHP engine to validate grammar without requiring,
        // executing or loading any source file. No mutations are possible.
        token_get_all($source, TOKEN_PARSE);
    } catch (ParseError $ignored) {
        echo 'INTRA_DEV_CONSULTA_SYNTAX: FAIL [PHP_PARSE]' . PHP_EOL;
        exit(1);
    } catch (Throwable $ignored) {
        echo 'INTRA_DEV_CONSULTA_SYNTAX: FAIL [PHP_RUNTIME]' . PHP_EOL;
        exit(1);
    }
    ++$checked;
}

echo 'INTRA_DEV_CONSULTA_SYNTAX: PASS (' . $checked
    . ' PHP source files; no DB, PDF, HTTP, or user data)' . PHP_EOL;
