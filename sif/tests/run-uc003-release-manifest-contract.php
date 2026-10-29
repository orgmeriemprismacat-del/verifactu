<?php

declare(strict_types=1);

// Read-only integration contract: inspect the declared PAY code release.
// Never load SIF configuration, the application autoloader or a database.
if (PHP_SAPI !== 'cli' || count($argv) > 2) {
    fwrite(STDERR, "Usage: php sif/tests/run-uc003-release-manifest-contract.php [manifest.json]\n");
    exit(2);
}

$manifestPath = $argv[1] ?? dirname(__DIR__) . '/config/pay-domain-deployment.json';
$required = [
    'public/api/redsys/callback.php',
    'scripts/process-redsys-callback-queue.php',
    'src/autoload.php',
    'src/Contract/PayloadIdempotencyValidatorInterface.php',
    'src/Domain/UuidGenerator.php',
    'src/Exception/SifException.php',
    'src/Exception/StaleRedsysJobClaimException.php',
    'src/Repository/IncidentActionRepository.php',
    'src/Repository/IncidentRepository.php',
    'src/Repository/RedsysCallbackQueueRepository.php',
    'src/Repository/RedsysNotificationRepository.php',
    'src/Repository/RedsysPaymentIntentRepository.php',
    'src/Repository/RedsysSignedCallbackEvidenceRepository.php',
    'src/Service/PayloadIdempotencyValidator.php',
    'src/Database/TransactionRunner.php',
    'src/Repository/PaymentActionEventWriter.php',
    'src/Repository/PaymentActionEventRepository.php',
    'src/Service/PaymentActionAttempt.php',
    'src/Service/PaymentActionGateway.php',
    'src/Service/CompositePaymentActionService.php',
    'src/Service/PaymentAuditContextFactory.php',
    'src/Service/RedsysCallbackDispatcher.php',
    'src/Service/RedsysCallbackService.php',
    'src/Service/RedsysCallbackWorker.php',
    'src/Service/RedsysIntentHandler.php',
    'src/Service/RedsysJobProcessor.php',
    'src/Service/RedsysOrderCriticalSection.php',
    'src/Service/RedsysSignatureValidator.php',
    'src/Service/RedsysWorkerResultClassifier.php',
    'src/Service/SensitiveDataRedactor.php',
];
// #838's writer is opt-in at runtime, but the complete code package still
// needs its source files: the current builder checks every PHP under src/.
$projection = [
    'src/Service/WebInvoiceRelationOutbox.php',
    'src/Service/WebInvoiceRelationWriter.php',
];

try {
    $bytes = is_file($manifestPath) ? file_get_contents($manifestPath) : false;
    if (!is_string($bytes)) throw new RuntimeException('Manifest is unavailable');
    $manifest = json_decode($bytes, true, 512, JSON_THROW_ON_ERROR);
    $files = $manifest['sifFiles'] ?? null;
    if (!is_array($files) || !array_is_list($files)) throw new RuntimeException('Invalid sifFiles list');
    foreach ($files as $file) {
        if (!is_string($file) || $file === '') throw new RuntimeException('Invalid sifFiles entry');
    }
    if (count(array_unique($files)) !== count($files)) throw new RuntimeException('Duplicate sifFiles entries');
    $missingCore = array_values(array_diff($required, $files));
    $missingProjection = array_values(array_diff($projection, $files));
    $ok = $missingCore === [] && $missingProjection === [];
    echo json_encode([
        'ok' => $ok,
        'scope' => 'UC003_DECLARED_RELEASE_DEPENDENCIES_ONLY',
        'manifest_sha256' => hash('sha256', $bytes),
        'checked_core_paths' => count($required),
        'missing_core_files' => $missingCore,
        'missing_projection_files' => $missingProjection,
        'package_built' => false,
        'environment_verified' => false,
        'production_authorized' => false,
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR), PHP_EOL;
    exit($ok ? 0 : 1);
} catch (Throwable) {
    fwrite(STDERR, "UC-003 release manifest could not be validated\n");
    exit(2);
}
