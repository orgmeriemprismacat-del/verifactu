<?php
declare(strict_types=1);

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Service\PayCheckoutRemoteScriptAudit;
use Prisma\Sif\Tests\Support\Assert;

require_once dirname(__DIR__, 2) . '/src/Service/PayCheckoutRemoteScriptAudit.php';

final class PayCheckoutRemoteScriptAuditTest
{
    public function testExternalScriptSourcesAreReleaseBlockers(): void
    {
        $root = sys_get_temp_dir() . '/pay-js-sources-' . bin2hex(random_bytes(8));
        if (!mkdir($root, 0700)) {
            throw new \RuntimeException('Could not create PAY fixture');
        }
        try {
            $config = [
                'pages' => ['confirmacio' => 'confirmacio.php'],
                'post' => ['efectPagAuto' => 'efectuar.php'],
                'returns' => [],
            ];
            file_put_contents(
                $root . '/confirmacio.php',
                '<script src="https://cdnjs.cloudflare.com/ajax/libs/jquery/3.5.1/jquery.min.js"></script>' .
                '<script src="/js1619773569/prisma-pay.js"></script>'
            );
            file_put_contents(
                $root . '/efectuar.php',
                '<script src="https://www.prisma.cat/js1619773569/lazysizes.min.js"></script>'
            );
            $result = PayCheckoutRemoteScriptAudit::inspect($root, $config);
            Assert::same(false, $result['ok']);
            Assert::same(2, $result['remote_script_count']);
            Assert::same(2, $result['checked_pages']);

            file_put_contents($root . '/confirmacio.php', '<script src="/js1619773569/jquery.local.js"></script>');
            file_put_contents($root . '/efectuar.php', '<script src="/js1619773569/lazysizes.local.js"></script>');
            $result = PayCheckoutRemoteScriptAudit::inspect($root, $config);
            Assert::same(true, $result['ok']);
            Assert::same(0, $result['remote_script_count']);

            file_put_contents($root . '/confirmacio.php', '<script src="//evil.example/analytics.js"></script>');
            $result = PayCheckoutRemoteScriptAudit::inspect($root, $config);
            Assert::same(false, $result['ok']);
            Assert::same('evil.example', $result['remote_scripts'][0]['host']);
        } finally {
            foreach (['confirmacio.php', 'efectuar.php'] as $f) {
                if (is_file($root . '/' . $f)) unlink($root . '/' . $f);
            }
            rmdir($root);
        }
    }
}
