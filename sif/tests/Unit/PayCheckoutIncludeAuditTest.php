<?php
declare(strict_types=1);

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Service\PayCheckoutIncludeAudit;
use Prisma\Sif\Tests\Support\Assert;

require_once dirname(__DIR__, 2) . '/src/Service/PayCheckoutIncludeAudit.php';

final class PayCheckoutIncludeAuditTest
{
    public function testPinnedVendorImporterRequiresExactLoaderAndEveryTarget(): void
    {
        $root = sys_get_temp_dir() . '/pay-vendor-' . bin2hex(random_bytes(8));
        mkdir($root, 0700);
        try {
            file_put_contents($root . '/loader.php', '<?php include $file;');
            file_put_contents($root . '/target.php', '<?php return true;');
            $pin = ['loader.php:1' => ['sha256' => hash_file('sha256', $root . '/loader.php'),
                'targets' => ['target.php' => hash_file('sha256', $root . '/target.php')]]];
            Assert::same(0, PayCheckoutIncludeAudit::inspect($root, ['loader.php'], $pin)['dynamic_includes_pending']);
            file_put_contents($root . '/target.php', '<?php return false;');
            Assert::same(1, PayCheckoutIncludeAudit::inspect($root, ['loader.php'], $pin)['dynamic_includes_pending']);
            file_put_contents($root . '/target.php', '<?php return true;');
            file_put_contents($root . '/loader.php', '<?php include $differentFile;');
            Assert::same(1, PayCheckoutIncludeAudit::inspect($root, ['loader.php'], $pin)['dynamic_includes_pending']);
        } finally {
            unlink($root . '/loader.php'); unlink($root . '/target.php'); rmdir($root);
        }
    }

    public function testEntrypointAuditFollowsTransitiveImportsAndIgnoresUnreachableTests(): void
    {
        $root = sys_get_temp_dir() . '/pay-closure-' . bin2hex(random_bytes(8));
        mkdir($root . '/ajax', 0700, true);
        try {
            file_put_contents($root . '/ajax/handler.php', '<?php require "../helper.php";');
            file_put_contents($root . '/helper.php', '<?php require __DIR__ . "/leaf.php";');
            file_put_contents($root . '/unreachable.php', '<?php require "missing-test-bootstrap.php";');
            $result = PayCheckoutIncludeAudit::inspect($root, ['ajax/handler.php']);
            Assert::same(false, $result['ok']);
            Assert::same(1, $result['missing_count']);
            Assert::same('helper.php', $result['missing'][0]['source']);
            file_put_contents($root . '/leaf.php', '<?php require "helper.php";');
            $result = PayCheckoutIncludeAudit::inspect($root, ['ajax/handler.php']);
            Assert::same(true, $result['ok']);
            Assert::same(3, $result['checked_php_files']);
            file_put_contents($root . '/leaf.php', '<?php require $dynamicPath;');
            $result = PayCheckoutIncludeAudit::inspect($root, ['ajax/handler.php']);
            Assert::same(1, $result['dynamic_includes_pending']);
            Assert::same('leaf.php', $result['dynamic_include_sources'][0]['source']);
        } finally {
            foreach (['ajax/handler.php', 'helper.php', 'leaf.php', 'unreachable.php'] as $file) {
                if (is_file($root . '/' . $file)) unlink($root . '/' . $file);
            }
            rmdir($root . '/ajax');
            rmdir($root);
        }
    }

    public function testLiteralImportsResolveAndMissingFilesBlockRelease(): void
    {
        $root = sys_get_temp_dir() . '/pay-includes-' . bin2hex(random_bytes(8));
        if (!mkdir($root . '/ajax', 0700, true)) {
            throw new \RuntimeException('Cannot create dependency fixture');
        }
        try {
            file_put_contents($root . '/helper.php', '<?php return true;');
            file_put_contents($root . '/ajax/handler.php', '<?php require "../helper.php";');
            $result = PayCheckoutIncludeAudit::inspect($root);
            Assert::same(true, $result['ok']);
            Assert::same(0, $result['missing_count']);

            file_put_contents($root . '/ajax/handler.php', '<?php require "../missing.php";');
            $result = PayCheckoutIncludeAudit::inspect($root);
            Assert::same(false, $result['ok']);
            Assert::same(1, $result['missing_count']);
            Assert::same('../missing.php', $result['missing'][0]['include']);

            file_put_contents($root . '/ajax/handler.php', '<?php // require "ignored.php";');
            $result = PayCheckoutIncludeAudit::inspect($root);
            Assert::same(true, $result['ok']);
            Assert::same(0, $result['missing_count']);

            file_put_contents($root . '/ajax/handler.php', '<?php require __DIR__ . "/../helper.php";');
            $result = PayCheckoutIncludeAudit::inspect($root);
            Assert::same(true, $result['ok']);
            Assert::same(0, $result['dynamic_includes_pending']);

            file_put_contents($root . '/ajax/handler.php', '<?php require dirname(__DIR__) . "/helper.php";');
            $result = PayCheckoutIncludeAudit::inspect($root);
            Assert::same(true, $result['ok']);
            Assert::same(0, $result['missing_count']);

            file_put_contents($root . '/ajax/handler.php', '<?php require __DIR__ . "/missing.php";');
            $result = PayCheckoutIncludeAudit::inspect($root);
            Assert::same(false, $result['ok']);
            Assert::same(1, $result['missing_count']);

            file_put_contents($root . '/ajax/handler.php', '<?php $path="missing.php"; require $path;');
            $result = PayCheckoutIncludeAudit::inspect($root);
            Assert::same(true, $result['ok']);
            Assert::same(1, $result['dynamic_includes_pending']);
        } finally {
            foreach (['ajax/handler.php', 'helper.php'] as $file) {
                if (is_file($root . '/' . $file)) unlink($root . '/' . $file);
            }
            if (is_dir($root . '/ajax')) rmdir($root . '/ajax');
            if (is_dir($root)) rmdir($root);
        }
    }
}
