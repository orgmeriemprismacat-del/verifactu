<?php

declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit(1); }
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Http\LegacyDivergencePanel;

try {
    if (!in_array(count($argv), [2, 3], true)
        || !preg_match('/^--actor=([A-Za-z0-9_.:@-]{1,120})$/D', $argv[1], $match)
        || (count($argv) === 3 && $argv[2] !== '--apply')) {
        throw new InvalidArgumentException('Usage: review-legacy-divergence.php --actor=ID [--apply] < request.json');
    }
    $body = stream_get_contents(STDIN, 65537);
    if (!is_string($body) || strlen($body) > 65536) throw new InvalidArgumentException('Request too large');
    $payload = json_decode($body, true, 32, JSON_THROW_ON_ERROR);
    if (!is_array($payload) || array_is_list($payload)
        || !in_array($payload['action'] ?? null, ['list', 'view', 'inspect', 'investigate', 'refer', 'resolve'], true)) {
        throw new InvalidArgumentException('Invalid investigation request');
    }
    if (in_array($payload['action'], ['refer', 'resolve'], true) && count($argv) !== 3) {
        throw new InvalidArgumentException('Mutation requires --apply');
    }
    $config = require dirname(__DIR__) . '/config/sif.php';
    if (!in_array($config['env'] ?? '', ['test', 'development', 'preproduction'], true)) {
        throw new RuntimeException('Investigation environment disabled');
    }
    // Same private process trust boundary as review-sif-legacy.php; never exposed over HTTP.
    $service = LegacyDivergencePanel::service($config, 'CLI');
    echo json_encode($service->dispatch(['actor_id' => $match[1], 'roles' => ['CLI_PROCESS']], $payload),
        JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), PHP_EOL;
} catch (Throwable $error) {
    fwrite(STDERR, json_encode(['ok' => false, 'error_code' => $error::class, 'status' => $error->getCode()]) . PHP_EOL);
    exit(1);
}
