<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Tests\Support\Assert;
use Prisma\Sif\Tests\Support\ScriptRunner;

final class CliEnvironmentRejectionTest
{
    public function testForbiddenEnvironmentRejectsBeforeInvalidCredentialsAreLoaded(): void
    {
        foreach (['production', 'PRODUCTION', ' production '] as $environment) {
            foreach ($this->commands() as $script => $arguments) {
                $this->assertRejected($script, $arguments, [
                    'SIF_ENV' => $environment,
                    'SIF_DB_DSN' => 'invalid',
                    'SIF_RUNTIME_SECRETS_FILE' => '/nonexistent-synthetic-runtime.ini',
                ]);
            }
        }
    }

    public function testPrivateRuntimeProductionEnvironmentOverridesCallerTestEnvironment(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'sif-cli-env-');
        if ($file === false) { throw new \RuntimeException('Cannot prepare runtime fixture'); }
        try {
            file_put_contents($file, "SIF_ENV=\"production\"\nSIF_DB_DSN=\"invalid\"\n");
            foreach ($this->commands() as $script => $arguments) {
                $this->assertRejected($script, $arguments, [
                    'SIF_ENV' => 'test', 'SIF_RUNTIME_SECRETS_FILE' => $file,
                ]);
            }
        } finally {
            unlink($file);
        }
    }

    private function commands(): array
    {
        return [
            'scripts/query-invoice.php' => [],
            'scripts/preview-fiscal-record.php' => [],
            'scripts/process-fiscal-record.php' => [],
            'scripts/run-migrations.php' => [],
            'scripts/go-no-go-preproduction.php' => [],
            'scripts/e2e-incidents-panel.php' => [],
            'scripts/verify-incidents-panel-preproduction.php' => [],
            'scripts/prepare-incident-manager-e2e.php' => ['SYNTHETIC-PRODUCTION-BLOCK'],
            'scripts/verify-redsys-course-preproduction.php' => ['BOUNDARY00001'],
            'scripts/verify-redsys-pack-preproduction.php' => ['BOUNDARY00001'],
            'tests/run-tests.php' => [],
        ];
    }

    private function assertRejected(string $script, array $arguments, array $environment): void
    {
        $result = ScriptRunner::run($script, $environment, $arguments);
        Assert::same(1, $result['exit_code']);
        $output = $result['stdout'] . $result['stderr'];
        Assert::same(false, str_contains($output, 'SIF_DB_'));
        Assert::same(false, str_contains($output, 'Fatal error'));
        Assert::same(false, str_contains($output, 'Usage:'));
        if ($result['stdout'] !== '') {
            $json = json_decode($result['stdout'], true, 512, JSON_THROW_ON_ERROR);
            Assert::same(false, $json['ok']);
            Assert::same('production', $json['environment']);
            Assert::same(false, isset($json['errors']));
        } else {
            Assert::same(true, $result['stderr'] !== '');
        }
    }
}
