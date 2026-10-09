<?php

require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Service\ReleaseManifestBuilder;

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "This script can only run from CLI.\n");
    exit(1);
}

$config = require dirname(__DIR__) . '/config/sif.php';
$destination = trim((string) ($config['version_governance']['release_manifest_path'] ?? ''));
$gitRevision = trim((string) ($config['version_governance']['runtime_git_revision'] ?? ''));

try {
    $result = (new ReleaseManifestBuilder())->build(
        dirname(__DIR__),
        $destination,
        $gitRevision
    );

    echo json_encode(
        $result,
        JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
    ), PHP_EOL;
    exit(0);
} catch (Throwable $exception) {
    fwrite(STDERR, 'Release manifest build failed: ' . $exception->getMessage() . PHP_EOL);
    exit(1);
}
