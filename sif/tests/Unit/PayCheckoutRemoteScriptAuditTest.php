<?php
declare(strict_types=1);

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Service\PayCheckoutRemoteScriptAudit;
use Prisma\Sif\Tests\Support\Assert;

require_once dirname(__DIR__, 2) . '/src/Service/PayCheckoutRemoteScriptAudit.php';

final class PayCheckoutRemoteScriptAuditTest
{
    public function testKeepsPinnedJqueryBootstrapAndExternalFontAwesomeKit(): void
    {
        $root = sys_get_temp_dir() . '/pay-js-policy-' . bin2hex(random_bytes(8));
        if (!mkdir($root, 0700)) {
            throw new \RuntimeException('Could not create PAY fixture');
        }
        $kit = '<script defer src="https://kit.fontawesome.com/5b3303ad4a.js" crossorigin="anonymous"></script>';
        $jquery = '<script src="https://cdnjs.cloudflare.com/ajax/libs/jquery/3.5.1/jquery.min.js"></script>';
        $bootstrap = '<script async src="https://stackpath.bootstrapcdn.com/bootstrap/4.5.0/js/bootstrap.min.js"></script>';
        $config = [
            'pages' => ['confirmacio' => 'confirmacio.php'],
            'post' => ['efectPagAuto' => 'efectuar.php'],
            'returns' => [],
        ];
        try {
            file_put_contents($root . '/confirmacio.php', $jquery . $kit . '<script src="/js1619773569/prisma-pay.js"></script>');
            file_put_contents($root . '/efectuar.php', $bootstrap . $kit);
            $result = PayCheckoutRemoteScriptAudit::inspect($root, $config);
            Assert::same(true, $result['ok']);
            Assert::same(4, $result['approved_dependency_count']);
            Assert::same(0, $result['blocked_dependency_count']);
            Assert::same([], $result['kit_issues']);

            file_put_contents($root . '/confirmacio.php', $jquery . $kit . '<script src="https://example.invalid/track.js"></script>');
            $result = PayCheckoutRemoteScriptAudit::inspect($root, $config);
            Assert::same(false, $result['ok']);
            Assert::same(1, $result['blocked_dependency_count']);

            file_put_contents($root . '/confirmacio.php', $jquery . $kit . '<script src="//example.invalid/tracker.js"></script>');
            $result = PayCheckoutRemoteScriptAudit::inspect($root, $config);
            Assert::same(false, $result['ok']);

            file_put_contents($root . '/confirmacio.php', $jquery . $kit . $kit);
            $result = PayCheckoutRemoteScriptAudit::inspect($root, $config);
            Assert::same(false, $result['ok']);
            Assert::same(2, $result['kit_issues'][0]['kit_count']);

            file_put_contents($root . '/confirmacio.php', $jquery);
            $result = PayCheckoutRemoteScriptAudit::inspect($root, $config);
            Assert::same(false, $result['ok']);
            Assert::same(0, $result['kit_issues'][0]['kit_count']);

            file_put_contents($root . '/confirmacio.php', $jquery . $kit . '<link href="/css/font-awesome-prisma.min.css" rel="stylesheet">');
            $result = PayCheckoutRemoteScriptAudit::inspect($root, $config);
            Assert::same(false, $result['ok']);
        } finally {
            foreach (['confirmacio.php', 'efectuar.php'] as $f) {
                if (is_file($root . '/' . $f)) unlink($root . '/' . $f);
            }
            rmdir($root);
        }
    }
}
