<?php

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Tests\Support\Assert;

require_once dirname(__DIR__, 3) . '/codi-drive/web-actual/inc/PrismaPayUrls.php';

final class PrismaPayUrlsTest
{
    public function testEnvironmentSelectsDirectPayOriginWithoutUsingHostHeader(): void
    {
        $previous = getenv('SIF_ENV');
        try {
            foreach (['development' => '-dev', 'test' => '-test', 'preproduction' => '-pre', 'production' => ''] as $env => $suffix) {
                putenv('SIF_ENV=' . $env);
                $url = 'https://pay' . $suffix . '.prisma.cat/regal/pagament/a%2Bb%2Fc%3D?x=1&x=2';
                Assert::same($url, \PrismaPayUrls::url('/regal/pagament/a%2Bb%2Fc%3D?x=1&x=2'));
                Assert::same($url, \PrismaPayUrls::assertPayUrl($url));
            }
        } finally {
            putenv($previous === false ? 'SIF_ENV' : 'SIF_ENV=' . $previous);
        }
    }

    public function testMissingEnvironmentAndUnsafeDestinationsFailClosed(): void
    {
        $previous = getenv('SIF_ENV');
        try {
            putenv('SIF_ENV');
            Assert::throws(\RuntimeException::class, fn () => \PrismaPayUrls::url('/confirmacio/a'));
            putenv('SIF_ENV=preproduction');
            foreach (['https://www.prisma.cat/api/redsys/callback.php', 'https://pay.prisma.cat/api/redsys/callback.php',
                'http://pay-pre.prisma.cat/', 'https://pay-pre.prisma.cat:443/', 'https://user@pay-pre.prisma.cat/',
                "https://pay-pre.prisma.cat/\r\nx", 'https://pay-pre.prisma.cat/#x', 'https://pay-pre.prisma.cat.evil/'] as $url) {
                Assert::throws(\RuntimeException::class, fn () => \PrismaPayUrls::assertPayUrl($url));
            }
            foreach (['//evil/x', 'https://evil/x', "/foo\\bar", "/foo\nbar", ' /x'] as $path) {
                Assert::throws(\InvalidArgumentException::class, fn () => \PrismaPayUrls::url($path));
            }
        } finally {
            putenv($previous === false ? 'SIF_ENV' : 'SIF_ENV=' . $previous);
        }
    }
}
