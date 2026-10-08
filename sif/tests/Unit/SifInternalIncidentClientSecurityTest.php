<?php

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Tests\Support\Assert;

require_once dirname(__DIR__, 3) . '/codi-drive/intranet-actual/SifInternalIncidentClient.php';

final class SifInternalIncidentClientSecurityTest
{
    public function testPreproductionAcceptsPayPreAndRejectsProduction(): void
    {
        $previousSif = getenv('SIF_ENV');
        $previousPrisma = getenv('PRISMA_ENV');

        try {
            putenv('SIF_ENV=preproduction');
            putenv('PRISMA_ENV');

            $client = new \SifInternalIncidentClient(
                'https://pay-pre.prisma.cat/api/incidents/manage.php',
                '/api/incidents/manage.php',
                'test-key',
                str_repeat('s', 40)
            );

            Assert::same(\SifInternalIncidentClient::class, $client::class);

            Assert::throws(
                \RuntimeException::class,
                fn () => new \SifInternalIncidentClient(
                    'https://pay.prisma.cat/api/incidents/manage.php',
                    '/api/incidents/manage.php',
                    'test-key',
                    str_repeat('s', 40)
                )
            );
        } finally {
            $previousSif === false ? putenv('SIF_ENV') : putenv('SIF_ENV=' . $previousSif);
            $previousPrisma === false ? putenv('PRISMA_ENV') : putenv('PRISMA_ENV=' . $previousPrisma);
        }
    }

    public function testTestAndDevelopmentInternalClientsUseTheirExactHosts(): void
    {
        $previous = getenv('SIF_ENV');

        try {
            putenv('SIF_ENV=test');
            Assert::throws(
                \RuntimeException::class,
                fn () => new \SifInternalIncidentClient(
                    'https://pay-dev.prisma.cat/api/incidents/manage.php',
                    '/api/incidents/manage.php',
                    'test-key',
                    str_repeat('t', 40)
                )
            );

            putenv('SIF_ENV=development');
            $client = new \SifInternalIncidentClient(
                'https://pay-dev.prisma.cat/api/incidents/manage.php',
                '/api/incidents/manage.php',
                'test-key',
                str_repeat('d', 40)
            );
            Assert::same(\SifInternalIncidentClient::class, $client::class);

            Assert::throws(
                \RuntimeException::class,
                fn () => new \SifInternalIncidentClient(
                    'https://pay-test.prisma.cat/api/incidents/manage.php',
                    '/api/incidents/manage.php',
                    'test-key',
                    str_repeat('d', 40)
                )
            );
        } finally {
            $previous === false ? putenv('SIF_ENV') : putenv('SIF_ENV=' . $previous);
        }
    }

    public function testProductionRejectsPayPre(): void
    {
        $previous = getenv('SIF_ENV');

        try {
            putenv('SIF_ENV=production');

            Assert::throws(
                \RuntimeException::class,
                fn () => new \SifInternalIncidentClient(
                    'https://pay-pre.prisma.cat/api/incidents/manage.php',
                    '/api/incidents/manage.php',
                    'test-key',
                    str_repeat('p', 40)
                )
            );
        } finally {
            $previous === false ? putenv('SIF_ENV') : putenv('SIF_ENV=' . $previous);
        }
    }

    public function testRejectsExternalHostPathMismatchAndUnsupportedUrlComponents(): void
    {
        foreach ([
            'https://example.invalid/api/incidents/manage.php',
            'https://intranet.prisma.cat/api/incidents/manage.php',
            'https://pay-test.prisma.cat/api/incidents/manage.php?leak=1',
            'https://user:pass@pay-test.prisma.cat/api/incidents/manage.php',
            'https://pay-test.prisma.cat:8443/api/incidents/manage.php',
        ] as $url) {
            Assert::throws(
                \RuntimeException::class,
                fn () => new \SifInternalIncidentClient(
                    $url,
                    '/api/incidents/manage.php',
                    'test-key',
                    str_repeat('x', 40)
                )
            );
        }

        Assert::throws(
            \RuntimeException::class,
            fn () => new \SifInternalIncidentClient(
                'https://pay-test.prisma.cat/api/incidents/view.php',
                '/api/incidents/manage.php',
                'test-key',
                str_repeat('x', 40)
            )
        );
    }

    public function testExplicitRemoteApiIsRejectedWhenEnvironmentIsUnknown(): void
    {
        $previousSif = getenv('SIF_ENV');
        $previousPrisma = getenv('PRISMA_ENV');

        try {
            putenv('SIF_ENV=local');
            putenv('PRISMA_ENV');

            Assert::throws(
                \RuntimeException::class,
                fn () => new \SifInternalIncidentClient(
                    'https://pay-test.prisma.cat/api/incidents/manage.php',
                    '/api/incidents/manage.php',
                    'test-key',
                    str_repeat('u', 40)
                )
            );
        } finally {
            $previousSif === false ? putenv('SIF_ENV') : putenv('SIF_ENV=' . $previousSif);
            $previousPrisma === false ? putenv('PRISMA_ENV') : putenv('PRISMA_ENV=' . $previousPrisma);
        }
    }

    public function testWeakInternalApiSecretIsRejected(): void
    {
        Assert::throws(
            \RuntimeException::class,
            fn () => new \SifInternalIncidentClient(
                'https://pay-test.prisma.cat/api/incidents/manage.php',
                '/api/incidents/manage.php',
                'test-key',
                'too-short'
            )
        );
    }

    public function testHttpIsOnlyAllowedForExplicitLocalTestTransport(): void
    {
        $previous = getenv('SIF_INTERNAL_API_ALLOW_HTTP');

        try {
            putenv('SIF_INTERNAL_API_ALLOW_HTTP=1');

            $client = new \SifInternalIncidentClient(
                'http://127.0.0.1/api/incidents/manage.php',
                '/api/incidents/manage.php',
                'test-key',
                str_repeat('l', 40)
            );
            Assert::same(\SifInternalIncidentClient::class, $client::class);

            Assert::throws(
                \RuntimeException::class,
                fn () => new \SifInternalIncidentClient(
                    'http://pay-test.prisma.cat/api/incidents/manage.php',
                    '/api/incidents/manage.php',
                    'test-key',
                    str_repeat('l', 40)
                )
            );

            Assert::throws(
                \RuntimeException::class,
                fn () => new \SifInternalIncidentClient(
                    'http://127.0.0.1/api/incidents/other.php',
                    '/api/incidents/manage.php',
                    'test-key',
                    str_repeat('l', 40)
                )
            );
        } finally {
            $previous === false
                ? putenv('SIF_INTERNAL_API_ALLOW_HTTP')
                : putenv('SIF_INTERNAL_API_ALLOW_HTTP=' . $previous);
        }
    }
}
