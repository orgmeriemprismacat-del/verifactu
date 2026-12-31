<?php

declare(strict_types=1);

// Private administrative CLI. Never expose as a URL or run from a browser.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require dirname(__DIR__, 2) . '/src/autoload.php';

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Service\VerifiedCourseIntentRetirementService;

try {
    // Load the private runtime configuration before trusting the environment:
    // on FTP/cron hosting SIF_ENV may exist only in the private INI, and
    // loading it after the check could otherwise change the effective target.
    $config = require dirname(__DIR__, 2) . '/config/sif.php';
    $expectedSchema = match (strtolower(trim((string) getenv('SIF_ENV')))) {
        'development', 'dev' => 'sif_dev',
        'test', 'testing' => 'sif_test',
        default => throw new RuntimeException('Verified retirement is restricted to development/test'),
    };
    $proof = json_decode(stream_get_contents(STDIN), true, 32, JSON_THROW_ON_ERROR);
    if (!is_array($proof)) throw new InvalidArgumentException('Expected reconciliation JSON');
    $actor = (string) getenv('SIF_RECONCILIATION_ACTOR');
    if (trim($actor) === '') throw new RuntimeException('Verified retirement requires a configured reconciliation actor');
    $db = ConnectionFactory::make($config);
    if ($db->query('SELECT DATABASE()')->fetchColumn() !== $expectedSchema) {
        throw new RuntimeException('Verified retirement schema does not match the effective environment');
    }
    if (!isset($verifiedRetirementServiceClass) || !in_array($verifiedRetirementServiceClass, [
        VerifiedCourseIntentRetirementService::class,
        \Prisma\Sif\Service\VerifiedSharedIntentRetirementService::class,
    ], true)) throw new RuntimeException('Unsupported retirement entrypoint');
    $result = (new $verifiedRetirementServiceClass())->retire(
        $db, $proof, $actor, in_array('--apply', $argv, true)
    );
    // No order, bank reference, evidence or personal details in output.
    echo json_encode($result, JSON_THROW_ON_ERROR), PHP_EOL;
} catch (Throwable $error) {
    fwrite(STDERR, "Verified intent retirement refused; inspect schema, proof and reconciliation state privately.\n");
    exit(1);
}
