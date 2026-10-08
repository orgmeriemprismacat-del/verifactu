<?php

require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Service\RedsysCallbackEvidenceVerifier;

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "This script can only run from CLI.\n");
    exit(1);
}

$config = require dirname(__DIR__) . '/config/sif.php';
$environment = (string) ($config['env'] ?? 'local');
$allowProduction = filter_var(
    getenv('SIF_UC003_EVIDENCE_ALLOW_PRODUCTION') ?: '0',
    FILTER_VALIDATE_BOOLEAN
);

if ($environment === 'production' && !$allowProduction) {
    fwrite(
        STDERR,
        "Refusing UC-003 evidence verification with SIF_ENV=production unless "
        . "SIF_UC003_EVIDENCE_ALLOW_PRODUCTION=1.\n"
    );
    exit(1);
}

$dsOrder = '';
foreach (array_slice($argv, 1) as $argument) {
    $argument = trim((string) $argument);
    if (str_starts_with($argument, '--ds-order=')) {
        $dsOrder = trim(substr($argument, strlen('--ds-order=')));
    } elseif ($argument !== '' && !str_starts_with($argument, '--')) {
        $dsOrder = $argument;
    }
}

if ($dsOrder === '') {
    fwrite(
        STDERR,
        "Usage: php sif/scripts/verify-redsys-callback-evidence.php DS_ORDER\n"
    );
    exit(1);
}

try {
    $db = ConnectionFactory::make($config);
    $result = (new RedsysCallbackEvidenceVerifier())->verify($db, $dsOrder);
    $result['environment'] = $environment;
    $result['executed_at'] = (new DateTimeImmutable('now'))->format(DATE_ATOM);

    echo json_encode(
        $result,
        JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
    ), PHP_EOL;

    exit(($result['ok'] ?? false) === true ? 0 : 2);
} catch (Throwable $exception) {
    echo json_encode([
        'ok' => false,
        'scope' => 'uc-003-redsys-callback-evidence',
        'ds_order' => $dsOrder,
        'environment' => $environment,
        'verification_error' => true,
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), PHP_EOL;
    exit(1);
}
