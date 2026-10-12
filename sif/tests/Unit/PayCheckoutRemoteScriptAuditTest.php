<?php
declare(strict_types=1);

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Service\PayCheckoutRemoteScriptAudit;
use Prisma\Sif\Tests\Support\Assert;

require_once dirname(__DIR__, 2) . '/src/Service/PayCheckoutRemoteScriptAudit.php';

final class PayCheckoutRemoteScriptAuditTest
{
    public function testRequiresLocalSvgAndRejectsRemoteBrowserScripts(): void
    {
        $root = sys_get_temp_dir() . '/pay-js-policy-' . bin2hex(random_bytes(8));
        if (!mkdir($root, 0700)) {
            throw new \RuntimeException('Could not create PAY fixture');
        }
        $kit = '<script defer src="/js1619773569/fontawesome-free-7.3.1.min.js"></script>';
        $jquery = '<script src="/js1619773569/jquery-3.5.1.min.js"></script>';
        $bootstrap = '<script async src="/js1619773569/bootstrap-4.5.0.min.js"></script>';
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
            Assert::same(5, $result['approved_dependency_count']);
            Assert::same(0, $result['blocked_dependency_count']);
            Assert::same([], $result['kit_issues']);

            file_put_contents($root . '/confirmacio.php', $jquery . $kit . '<script src="https://example.invalid/track.js"></script>');
            $result = PayCheckoutRemoteScriptAudit::inspect($root, $config);
            Assert::same(false, $result['ok']);
            Assert::same(1, $result['blocked_dependency_count']);

            file_put_contents($root . '/confirmacio.php', $jquery . $kit . '<script src="//example.invalid/tracker.js"></script>');
            $result = PayCheckoutRemoteScriptAudit::inspect($root, $config);
            Assert::same(false, $result['ok']);

            file_put_contents($root . '/confirmacio.php', $jquery . $kit . '<script src="https://kit.fontawesome.com/4243633f4a.js"></script>');
            Assert::same(false, PayCheckoutRemoteScriptAudit::inspect($root, $config)['ok']);

            file_put_contents($root . '/confirmacio.php', $jquery . $kit
                . '<link rel="stylesheet" href="https://fonts.googleapis.com/css?family=Roboto">');
            $result = PayCheckoutRemoteScriptAudit::inspect($root, $config);
            Assert::same(false, $result['ok']);

            file_put_contents($root . '/confirmacio.php', $jquery . $kit
                . '<script>window.dataLayer=[]; function gtag(){}</script>');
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
