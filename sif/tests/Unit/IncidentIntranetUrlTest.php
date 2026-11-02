<?php

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Http\IncidentIntranetUrl;
use Prisma\Sif\Tests\Support\Assert;

final class IncidentIntranetUrlTest
{
    public function testEachKnownEnvironmentHasAnExactIntranetOrigin(): void
    {
        foreach ([
            'production' => 'https://intranet.prisma.cat',
            'preproduction' => 'https://intranet-pre.prisma.cat/intranet-pre',
            'test' => 'https://intranet-test.prisma.cat',
            'development' => 'https://intranet-pre.prisma.cat/intranet-dev',
            'dev' => 'https://intranet-pre.prisma.cat/intranet-dev',
        ] as $environment => $url) {
            Assert::same($url, IncidentIntranetUrl::forEnvironment($environment, $url));
            Assert::same($url, IncidentIntranetUrl::forEnvironment($environment, $url . '/'));
        }
    }

    public function testPreproductionCanNeverReturnProductionOrOtherEnvironment(): void
    {
        foreach ([
            'https://intranet.prisma.cat',
            'https://intranet-test.prisma.cat',
            'https://intranet-dev.prisma.cat',
            'https://intranet-pre.prisma.cat.evil.example',
        ] as $url) {
            Assert::throws(
                \RuntimeException::class,
                fn () => IncidentIntranetUrl::forEnvironment('preproduction', $url)
            );
        }

        Assert::throws(
            \RuntimeException::class,
            fn () => IncidentIntranetUrl::forEnvironment('production', 'https://intranet-pre.prisma.cat')
        );
    }

    public function testInvalidUrlComponentsFailClosed(): void
    {
        foreach ([
            '',
            'http://intranet-pre.prisma.cat',
            'https://admin:secret@intranet-pre.prisma.cat',
            'https://intranet-pre.prisma.cat:8443',
            'https://intranet-pre.prisma.cat/x',
            'https://intranet-pre.prisma.cat/?q=1',
            'https://intranet-pre.prisma.cat/#fragment',
            'https://intranet-pre.prisma.cat\\@evil.example',
            'https://evil.example',
        ] as $url) {
            Assert::throws(
                \RuntimeException::class,
                fn () => IncidentIntranetUrl::forEnvironment('preproduction', $url)
            );
        }
    }

    public function testUnknownEnvironmentFailsClosedEvenWithAllowlistedUrl(): void
    {
        foreach (['', 'local', 'unknown', 'staging'] as $environment) {
            Assert::throws(
                \RuntimeException::class,
                fn () => IncidentIntranetUrl::forEnvironment($environment, 'https://intranet-pre.prisma.cat')
            );
        }
    }

    public function testExplicitHttpsDefaultPortCanonicalizesToOrigin(): void
    {
        Assert::same(
            'https://intranet-pre.prisma.cat/intranet-pre',
            IncidentIntranetUrl::forEnvironment('preproduction', 'https://intranet-pre.prisma.cat:443/intranet-pre/')
        );
    }


    public function testSharedHostnameCanNeverSwapDevelopmentAndPreproductionPaths(): void
    {
        foreach (['development', 'dev'] as $environment) {
            foreach ([
                'https://intranet-pre.prisma.cat/intranet-pre',
                'https://intranet-pre.prisma.cat/intranet-pre/',
                'https://intranet-dev.prisma.cat',
                'https://intranet-pre.prisma.cat',
                'https://intranet-pre.prisma.cat/intranet-dev/../intranet-pre',
                'https://intranet-pre.prisma.cat/intranet-dev//',
                'https://intranet-pre.prisma.cat/%69ntranet-dev',
                'https://intranet-pre.prisma.cat/intranet-dev?q=1',
                'https://intranet-pre.prisma.cat/intranet-dev#fragment',
            ] as $url) {
                Assert::throws(\RuntimeException::class, fn () =>
                    IncidentIntranetUrl::forEnvironment($environment, $url)
                );
            }
        }

        foreach ([
            'https://intranet-pre.prisma.cat/intranet-dev',
            'https://intranet-pre.prisma.cat/intranet-dev/',
            'https://intranet-pre.prisma.cat',
            'https://intranet-pre.prisma.cat/intranet-pre//',
            'https://intranet-pre.prisma.cat/intranet-pre/../intranet-dev',
            'https://intranet-pre.prisma.cat/%69ntranet-pre',
        ] as $url) {
            Assert::throws(\RuntimeException::class, fn () =>
                IncidentIntranetUrl::forEnvironment('preproduction', $url)
            );
        }
    }

    public function testBothSifPanelsUseTheSameExactEnvironmentPathGuard(): void
    {
        $root = dirname(__DIR__, 2);
        foreach (['incidencies', 'versions'] as $panel) {
            $page = file_get_contents($root . '/public/sif/' . $panel . '/index.php');
            Assert::same(true, is_string($page));
            Assert::stringContainsString('IncidentIntranetUrl::forEnvironment(', $page);
            Assert::stringContainsString('$returnToIntranetUrl', $page);
        }
    }

    public function testPanelLinkContractUsesResolverNotHardcodedProduction(): void
    {
        $root = dirname(__DIR__, 2);
        $page = file_get_contents($root . '/public/sif/incidencies/index.php');
        $js = file_get_contents($root . '/public/sif/incidencies/app.js');
        Assert::same(true, is_string($page) && is_string($js));
        Assert::stringContainsString('IncidentIntranetUrl::forEnvironment(', $page);
        Assert::stringContainsString('data-intranet-base=', $page);
        Assert::stringContainsString('intranetUrl(', $js);
        Assert::stringContainsString("intranetUrl('/alumnes-factura.php?uuid_factura='", $js);
        Assert::stringContainsString("intranetUrl('/sif-registres-aeat.php?queue_id='", $js);
        Assert::stringContainsString("intranetUrl('/sif-verifactu.php')", $js);
        if (str_contains($js, 'https://intranet.prisma.cat/') || str_contains($page, 'href="https://intranet.prisma.cat/')) {
            Assert::fail('Incident panel must not hardcode links to production intranet');
        }
    }
}
