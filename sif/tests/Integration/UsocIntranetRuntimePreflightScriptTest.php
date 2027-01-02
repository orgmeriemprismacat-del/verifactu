<?php
namespace Prisma\Sif\Tests\Integration;
use Prisma\Sif\Tests\Support\Assert;

final class UsocIntranetRuntimePreflightScriptTest
{
    public function testValidCanonicalConfigurationAndNoSecretDisclosure(): void
    {
        [$exit, $report, $output] = $this->run([]);
        Assert::same(0, $exit);
        Assert::same(true, $report['ok']);
        Assert::same('intranet_runtime', $report['scope']);
        Assert::same(true, $report['safe_config']['secret_present']);
        Assert::same(false, str_contains($output, 'synthetic-secret-never-print'));
        Assert::same(['ADMIN'], $report['safe_config']['menu_roles']);
        Assert::same(true, $report['checks']['file:app/ajax/alumnes/sifUsoc.php']);
    }

    public function testRejectsUnsafeOrMismatchedUrls(): void
    {
        foreach ([
            'http://pay.example.test/api/usoc/manage.php',
            'https://wrong.example.test/api/usoc/manage.php',
            'https://pay.example.test/api/other.php',
            'https://user:password@pay.example.test/api/usoc/manage.php',
            'https://pay.example.test/api/usoc/manage.php?token=secret',
            'https://pay.example.test/api/usoc/manage.php#fragment', 'https://',
        ] as $url) {
            [$exit, $report, $output] = $this->run(['SIF_INTERNAL_USOC_URL' => $url]);
            Assert::same(1, $exit);
            Assert::same(false, $report['ok']);
            Assert::same(false, str_contains($output, $url));
        }
    }

    public function testMissingConfigurationAndDisabledUiFailClosed(): void
    {
        foreach ([
            'SIF_INTERNAL_API_SECRET' => '', 'SIF_INTERNAL_API_KEY_ID' => '',
            'SIF_USOC_MENU_ROLES' => '', 'SIF_USOC_UI_ENABLED' => '0',
            'SIF_INTERNAL_USOC_EXPECTED_HOST' => '',
            'SIF_INTERNAL_USOC_SIGNED_PATH' => '/api/other.php',
        ] as $key => $value) {
            [$exit, $report] = $this->run([$key => $value]);
            Assert::same(1, $exit);
            Assert::same(false, $report['ok']);
        }
    }

    private function run(array $overrides): array
    {
        $env = array_merge([
            'SIF_INTERNAL_USOC_URL' => 'https://pay.example.test/api/usoc/manage.php',
            'SIF_INTERNAL_USOC_EXPECTED_HOST' => 'pay.example.test',
            'SIF_INTERNAL_USOC_SIGNED_PATH' => '/api/usoc/manage.php',
            'SIF_INTERNAL_API_KEY_ID' => 'test-key',
            'SIF_INTERNAL_API_SECRET' => 'synthetic-secret-never-print',
            'SIF_USOC_MENU_ROLES' => 'admin,ADMIN', 'SIF_USOC_UI_ENABLED' => '1',
        ], $overrides);
        $process = proc_open([PHP_BINARY, dirname(__DIR__, 3) . '/intranet/preflight-sif-usoc-runtime.php'],
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, null, $env);
        if (!is_resource($process)) throw new \RuntimeException('Could not run preflight');
        $output = stream_get_contents($pipes[1]); $error = stream_get_contents($pipes[2]);
        fclose($pipes[1]); fclose($pipes[2]); $exit = proc_close($process);
        Assert::same('', $error);
        return [$exit, json_decode($output, true, 512, JSON_THROW_ON_ERROR), $output];
    }
}
