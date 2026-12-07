<?php

declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit(1); }
require dirname(__DIR__) . '/src/autoload.php';
use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Database\Uc047LegacyWebWriterConnection;
use Prisma\Sif\Service\LegacyReconciliationWorkflow;
try {
    if (count($argv) !== 2 || !preg_match('/^--actor=([A-Za-z0-9_.:@-]{1,120})$/D', $argv[1], $match)) {
        throw new InvalidArgumentException('Usage: review-sif-legacy.php --actor=ID < request.json');
    }
    $body = stream_get_contents(STDIN, 65537);
    if (strlen($body) > 65536) throw new InvalidArgumentException('Request too large');
    $payload = json_decode($body, true, 32, JSON_THROW_ON_ERROR);
    if (!is_array($payload) || array_is_list($payload)) throw new InvalidArgumentException('Invalid request');
    $config = require dirname(__DIR__) . '/config/sif.php';
    if (!in_array($config['env'] ?? '', ['test','development','preproduction'], true)) throw new RuntimeException('Environment disabled');
    $sif = ConnectionFactory::make($config);
    $reader = ConnectionFactory::makeLegacy($config);
    // The existing private CLI process boundary is trusted; no browser-supplied roles.
    $service = new LegacyReconciliationWorkflow($sif, $reader, ['CLI_PROCESS'], ['CLI_PROCESS'], $config['env'],
        static fn(): PDO => Uc047LegacyWebWriterConnection::open($config, $reader), 'CLI');
    echo json_encode($service->dispatch(['actor_id'=>$match[1], 'roles'=>['CLI_PROCESS']], $payload), JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR), PHP_EOL;
} catch (Throwable $error) {
    fwrite(STDERR, json_encode(['ok'=>false, 'error_code'=>$error::class, 'status'=>$error->getCode()]) . PHP_EOL);
    exit(1);
}
