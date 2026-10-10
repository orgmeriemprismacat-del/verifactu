<?php

declare(strict_types=1);

require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Database\MigrationRunner;
use Prisma\Sif\Database\Uc010MigrationReadinessInspector;

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "UC-010 migration preflight requires CLI.\n");
    exit(2);
}

$options = getopt('', ['expected-schema:', 'expected-server-uuid:']);
$expectedSchema = trim((string) ($options['expected-schema'] ?? ''));
$expectedServerUuid = trim((string) ($options['expected-server-uuid'] ?? ''));
if (count($argv) !== 3 || $expectedSchema === '' || $expectedServerUuid === '') {
    fwrite(STDERR, "Usage: php sif/scripts/preflight-uc010-migration-readiness.php --expected-schema=EXACT_MYSQL_SCHEMA --expected-server-uuid=UUID\n");
    exit(2);
}

try {
    $baseDir = dirname(__DIR__);
    $config = require $baseDir . '/config/sif.php';
    if (!in_array($config['env'] ?? null, ['development', 'local', 'test', 'preproduction'], true)) {
        throw new \RuntimeException('UC-010 migration readiness requires a non-production SIF_ENV.');
    }
    $db = ConnectionFactory::make($config);
    $runner = new MigrationRunner($baseDir . '/database');
    $result = (new Uc010MigrationReadinessInspector())->inspect($db, $runner->files(), $expectedSchema, $expectedServerUuid);
    echo json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR), PHP_EOL;
    exit($result['ok'] ? 0 : 1);
} catch (\Throwable $exception) {
    fwrite(STDERR, '[UC-010 READ-ONLY PREFLIGHT] ' . $exception->getMessage() . PHP_EOL);
    exit(2);
}
