<?php

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Tests\Support\Assert;
use Prisma\Sif\Tests\Support\ScriptRunner;

final class RuntimeSecretsConfigTest
{
    public function testSifConfigLoadsPrivateRuntimeSecretsFile(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'sif-runtime-');
        if ($file === false) {
            Assert::fail('Could not create temporary runtime secrets file.');
        }

        try {
            file_put_contents($file, implode(PHP_EOL, [
                'SIF_ENV="development"',
                'SIF_DB_DSN="mysql:host=dev-db;dbname=sif_dev;charset=utf8mb4"',
                'SIF_DB_USER="sif_dev_runtime"',
                'SIF_DB_PASSWORD="synthetic-runtime-fixture-only"',
                'SIF_LEGACY_DB_DSN=""',
                'SIF_LEGACY_DB_USER=""',
                'SIF_LEGACY_DB_PASSWORD=""',
                'SIF_LEGACY_INTRANET_DB_DSN=""',
                'SIF_LEGACY_INTRANET_DB_USER=""',
                'SIF_LEGACY_INTRANET_DB_PASSWORD=""',
                'SIF_DOCUMENT_ROOT="private/documents"',
            ]) . PHP_EOL);

            $result = ScriptRunner::run(
                'tests/Support/runtime-config-probe.php',
                [
                    'SIF_RUNTIME_SECRETS_FILE' => $file,
                    'SIF_ENV' => '',
                    'SIF_DB_DSN' => '',
                    'SIF_DB_USER' => '',
                ]
            );

            Assert::same(0, $result['exit_code']);
            $payload = json_decode($result['stdout'], true, flags: JSON_THROW_ON_ERROR);
            Assert::same('development', $payload['env']);
            Assert::same('mysql:host=dev-db;dbname=sif_dev;charset=utf8mb4', $payload['dsn']);
            Assert::same('sif_dev_runtime', $payload['user']);
            Assert::same(true, $payload['loaded']);
            Assert::same(
                dirname(__DIR__, 2) . '/private/documents',
                str_replace('\\', '/', $payload['document_root'])
            );
        } finally {
            @unlink($file);
        }
    }
}
