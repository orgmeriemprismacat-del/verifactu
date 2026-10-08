<?php

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\InternalApiRequestRepository;
use Prisma\Sif\Service\PanelLaunchAuthenticator;
use Prisma\Sif\Tests\Support\Assert;
use Prisma\Sif\Tests\Support\TestDatabase;

require_once dirname(__DIR__, 3) . '/codi-drive/intranet-actual/SifPanelLaunchToken.php';

final class PanelLaunchSecurityTest
{
    public function testSignedVersionPanelLaunchAuthenticatesAndRejectsReplay(): void
    {
        $db = TestDatabase::fresh();
        $keyId = 'panel-test-key';
        $secret = str_repeat('s', 48);
        $path = '/sif/versions/';

        $token = new \SifPanelLaunchToken(
            'https://pay-test.prisma.cat/sif/versions/',
            $path,
            $keyId,
            $secret
        );
        $launch = $token->create('meriem', ['SIF_ADMIN', 'SIF_AUDITOR']);

        $authenticator = new PanelLaunchAuthenticator(
            $db,
            new InternalApiRequestRepository(),
            $keyId,
            $secret,
            120
        );

        $actor = $authenticator->authenticate($launch['fields'], $path);
        Assert::same('meriem', $actor['actor_id']);
        Assert::same(['SIF_ADMIN', 'SIF_AUDITOR'], $actor['roles']);

        Assert::throws(
            SifException::class,
            fn () => $authenticator->authenticate($launch['fields'], $path),
            409
        );
    }

    public function testSignedLaunchRejectsTamperingAndWrongPath(): void
    {
        $db = TestDatabase::fresh();
        $keyId = 'panel-test-key';
        $secret = str_repeat('t', 48);
        $path = '/sif/versions/';

        $authenticator = new PanelLaunchAuthenticator(
            $db,
            new InternalApiRequestRepository(),
            $keyId,
            $secret,
            120
        );

        $token = new \SifPanelLaunchToken(
            'https://pay-test.prisma.cat/sif/versions/',
            $path,
            $keyId,
            $secret
        );

        $tampered = $token->create('meriem', ['SIF_ADMIN']);
        $tampered['fields']['roles'] = 'SIF_AUDITOR';
        Assert::throws(
            SifException::class,
            fn () => $authenticator->authenticate($tampered['fields'], $path),
            401
        );

        $wrongPath = $token->create('meriem', ['SIF_ADMIN']);
        Assert::throws(
            SifException::class,
            fn () => $authenticator->authenticate($wrongPath['fields'], '/sif/incidencies/'),
            401
        );
    }

    public function testTestAndDevelopmentLaunchesUseTheirExactHosts(): void
    {
        $previous = getenv('SIF_ENV');

        try {
            putenv('SIF_ENV=test');
            Assert::throws(
                \RuntimeException::class,
                fn () => new \SifPanelLaunchToken(
                    'https://pay-dev.prisma.cat/sif/incidencies/',
                    '/sif/incidencies/',
                    'panel-test-key',
                    str_repeat('t', 48)
                )
            );

            putenv('SIF_ENV=development');
            Assert::throws(
                \RuntimeException::class,
                fn () => new \SifPanelLaunchToken(
                    'https://pay-test.prisma.cat/sif/incidencies/',
                    '/sif/incidencies/',
                    'panel-test-key',
                    str_repeat('d', 48)
                )
            );

            $launch = (new \SifPanelLaunchToken(
                'https://pay-dev.prisma.cat/sif/incidencies/',
                '/sif/incidencies/',
                'panel-test-key',
                str_repeat('d', 48)
            ))->create('meriem', ['SIF_ADMIN']);
            Assert::same('https://pay-dev.prisma.cat/sif/incidencies/', $launch['url']);
        } finally {
            $previous === false ? putenv('SIF_ENV') : putenv('SIF_ENV=' . $previous);
        }
    }

    public function testPreproductionLaunchDefaultsToPreproductionAndRejectsProductionHost(): void
    {
        $previous = getenv('SIF_ENV');

        try {
            putenv('SIF_ENV=preproduction');

            $token = new \SifPanelLaunchToken(
                null,
                null,
                'panel-test-key',
                str_repeat('p', 48)
            );
            $launch = $token->create('meriem', ['SIF_ADMIN']);

            Assert::same('https://pay-pre.prisma.cat/sif/incidencies/', $launch['url']);

            Assert::throws(
                \RuntimeException::class,
                fn () => new \SifPanelLaunchToken(
                    'https://pay.prisma.cat/sif/incidencies/',
                    '/sif/incidencies/',
                    'panel-test-key',
                    str_repeat('p', 48)
                )
            );
        } finally {
            if ($previous === false) {
                putenv('SIF_ENV');
            } else {
                putenv('SIF_ENV=' . $previous);
            }
        }
    }

    public function testProductionLaunchRejectsPreproductionHost(): void
    {
        $previous = getenv('SIF_ENV');

        try {
            putenv('SIF_ENV=production');

            Assert::throws(
                \RuntimeException::class,
                fn () => new \SifPanelLaunchToken(
                    'https://pay-pre.prisma.cat/sif/incidencies/',
                    '/sif/incidencies/',
                    'panel-test-key',
                    str_repeat('r', 48)
                )
            );
        } finally {
            if ($previous === false) {
                putenv('SIF_ENV');
            } else {
                putenv('SIF_ENV=' . $previous);
            }
        }
    }

    public function testUnconfiguredLocalLaunchDoesNotFallbackToProduction(): void
    {
        $previousEnv = getenv('SIF_ENV');
        $previousUrl = getenv('SIF_PANEL_INCIDENTS_URL');

        try {
            putenv('SIF_ENV=local');
            putenv('SIF_PANEL_INCIDENTS_URL');

            Assert::throws(
                \RuntimeException::class,
                fn () => new \SifPanelLaunchToken(
                    null,
                    null,
                    'panel-test-key',
                    str_repeat('l', 48)
                )
            );
        } finally {
            if ($previousEnv === false) {
                putenv('SIF_ENV');
            } else {
                putenv('SIF_ENV=' . $previousEnv);
            }
            if ($previousUrl === false) {
                putenv('SIF_PANEL_INCIDENTS_URL');
            } else {
                putenv('SIF_PANEL_INCIDENTS_URL=' . $previousUrl);
            }
        }
    }

    public function testExplicitRemoteLaunchIsRejectedWhenEnvironmentIsUnknown(): void
    {
        $previousSif = getenv('SIF_ENV');
        $previousPrisma = getenv('PRISMA_ENV');

        try {
            putenv('SIF_ENV=local');
            putenv('PRISMA_ENV');

            Assert::throws(
                \RuntimeException::class,
                fn () => new \SifPanelLaunchToken(
                    'https://pay-test.prisma.cat/sif/incidencies/',
                    '/sif/incidencies/',
                    'panel-test-key',
                    str_repeat('u', 40)
                )
            );
        } finally {
            $previousSif === false ? putenv('SIF_ENV') : putenv('SIF_ENV=' . $previousSif);
            $previousPrisma === false ? putenv('PRISMA_ENV') : putenv('PRISMA_ENV=' . $previousPrisma);
        }
    }

    public function testLaunchTokenRejectsWeakSecret(): void
    {
        Assert::throws(
            \RuntimeException::class,
            fn () => new \SifPanelLaunchToken(
                'https://pay-test.prisma.cat/sif/incidencies/',
                '/sif/incidencies/',
                'panel-test-key',
                'too-short'
            )
        );
    }

    public function testLaunchTokenRejectsExternalHostAndMismatchedUrlPath(): void
    {
        Assert::throws(
            \RuntimeException::class,
            fn () => new \SifPanelLaunchToken(
                'https://example.invalid/sif/versions/',
                '/sif/versions/',
                'key',
                str_repeat('z', 40)
            )
        );

        Assert::throws(
            \RuntimeException::class,
            fn () => new \SifPanelLaunchToken(
                'https://intranet.prisma.cat/sif/versions/',
                '/sif/versions/',
                'key',
                str_repeat('z', 40)
            )
        );

        Assert::throws(
            \RuntimeException::class,
            fn () => new \SifPanelLaunchToken(
                'https://pay.prisma.cat/sif/incidencies/',
                '/sif/versions/',
                'key',
                str_repeat('z', 40)
            )
        );

        Assert::throws(
            \RuntimeException::class,
            fn () => new \SifPanelLaunchToken(
                'https://pay.prisma.cat/sif/versions/?leak=1',
                '/sif/versions/',
                'key',
                str_repeat('z', 40)
            )
        );
    }
}
