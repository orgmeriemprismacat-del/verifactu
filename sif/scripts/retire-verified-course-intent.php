<?php

declare(strict_types=1);

// Private administrative CLI. Never expose as a URL or run from a browser.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Service\VerifiedCourseIntentRetirementService;

try {
    if (!in_array(strtolower((string) getenv('SIF_ENV')), ['development', 'dev', 'test', 'testing'], true)) {
        throw new RuntimeException('Verified retirement is restricted to development/test');
    }
    $proof = json_decode(stream_get_contents(STDIN), true, 32, JSON_THROW_ON_ERROR);
    if (!is_array($proof)) throw new InvalidArgumentException('Expected reconciliation JSON');
    $actor = (string) getenv('SIF_RECONCILIATION_ACTOR');
    $config = require dirname(__DIR__) . '/config/sif.php';
    $db = ConnectionFactory::make($config);
    $result = (new VerifiedCourseIntentRetirementService())->retire(
        $db, $proof, $actor, in_array('--apply', $argv, true)
    );
    // No order, bank reference, evidence or personal details in output.
    echo json_encode($result, JSON_THROW_ON_ERROR), PHP_EOL;
} catch (Throwable $error) {
    fwrite(STDERR, "Verified course intent retirement refused; inspect schema, proof and reconciliation state privately.\n");
    exit(1);
}
