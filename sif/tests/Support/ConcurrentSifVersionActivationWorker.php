<?php

declare(strict_types=1);

require dirname(__DIR__) . '/bootstrap.php';

use Prisma\Sif\Database\MigrationRunner;
use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\BackupRestoreEvidenceRepository;
use Prisma\Sif\Repository\SifAuditEventRepository;
use Prisma\Sif\Repository\SifDeclarationRepository;
use Prisma\Sif\Repository\SifVersionActivationRepository;
use Prisma\Sif\Repository\SifVersionRepository;
use Prisma\Sif\Service\RuntimeVersionInspector;
use Prisma\Sif\Service\SifVersionService;
use Prisma\Sif\Tests\Support\TestDatabase;

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "CLI only\n");
    exit(2);
}

$barrierDir = (string) ($argv[1] ?? '');
$worker = preg_replace('/[^a-zA-Z0-9_-]/', '', (string) ($argv[2] ?? 'worker')) ?: 'worker';
$uuidVersion = strtolower(trim((string) ($argv[3] ?? '')));
$runtimeDir = (string) ($argv[4] ?? '');
$manifestPath = (string) ($argv[5] ?? '');
$declarationRoot = (string) ($argv[6] ?? '');

if ($barrierDir === '' || $uuidVersion === '' || $runtimeDir === '' || $manifestPath === '' || $declarationRoot === '') {
    fwrite(STDERR, "Invalid UC-010 concurrency worker arguments\n");
    exit(2);
}

try {
    $db = TestDatabase::connect();
    $config = require dirname(__DIR__, 2) . '/config/sif.php';
    $config['env'] = 'test';
    $config['version_governance'] = [
        'read_roles' => ['SIF_AUDITOR'],
        'manage_roles' => ['SIF_ADMIN'],
        'runtime_git_revision' => str_repeat('a', 40),
        'release_manifest_path' => $manifestPath,
        'declaration_root' => $declarationRoot,
        'activation_enabled' => true,
        'require_backup_evidence' => false,
        'require_maker_checker' => false,
    ];

    $service = new SifVersionService(
        $db,
        new TransactionRunner($db),
        new SifVersionRepository(),
        new SifDeclarationRepository(),
        new SifVersionActivationRepository(),
        new BackupRestoreEvidenceRepository(),
        new SifAuditEventRepository(new UuidGenerator()),
        new RuntimeVersionInspector(
            $runtimeDir,
            new MigrationRunner(dirname(__DIR__, 2) . '/database')
        ),
        $config
    );

    if (!is_dir($barrierDir) && !mkdir($barrierDir, 0700, true) && !is_dir($barrierDir)) {
        throw new RuntimeException('Could not create UC-010 concurrency barrier');
    }

    file_put_contents($barrierDir . '/ready-' . $worker, (string) getmypid());

    $deadline = microtime(true) + 10;
    while (!is_file($barrierDir . '/go')) {
        if (microtime(true) >= $deadline) {
            throw new RuntimeException('UC-010 concurrency barrier timeout');
        }
        usleep(10000);
    }

    $actor = [
        'actor_id' => 'uc010-concurrency-' . $worker,
        'roles' => ['SIF_ADMIN'],
        'source_channel' => 'TEST_CONCURRENCY',
    ];

    try {
        $result = $service->activate($actor, $uuidVersion, [
            'request_id' => 'REQ-UC010-CONCURRENT-' . strtoupper($worker),
            'correlation_id' => 'CORR-UC010-CONCURRENT-' . strtoupper($worker),
            'idempotency_key' => 'IDEMP-UC010-CONCURRENT-' . strtoupper($worker),
            'reason_code' => 'APPROVED_RELEASE',
        ]);

        echo json_encode([
            'ok' => true,
            'worker' => $worker,
            'reused' => (bool) ($result['reused'] ?? false),
            'uuid_activation' => (string) ($result['activation']['UUID_ACTIVATION'] ?? ''),
            'uuid_version' => (string) ($result['activation']['UUID_VERSION'] ?? $uuidVersion),
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL;
    } catch (SifException $exception) {
        echo json_encode([
            'ok' => false,
            'worker' => $worker,
            'code' => (int) $exception->getCode(),
            'error' => $exception->getMessage(),
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL;
    }

    exit(0);
} catch (Throwable $exception) {
    fwrite(STDERR, $exception::class . ': ' . $exception->getMessage() . PHP_EOL);
    exit(1);
}
