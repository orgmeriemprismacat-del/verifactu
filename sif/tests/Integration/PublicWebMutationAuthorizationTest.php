<?php

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Tests\Support\Assert;

final class PublicWebMutationAuthorizationTest
{
    public function testDevelopmentWebAcceptsItsOwnAjaxAndRejectsProductionOrigins(): void
    {
        $oldHost = $_SERVER['HTTP_HOST'] ?? null;
        try {
            foreach (['web-dev.prisma.cat', 'web-pre.prisma.cat'] as $host) {
                $_SERVER['HTTP_HOST'] = $host;
                $this->withGuardEnvironment('https://' . $host, '', 'XMLHttpRequest',
                    static fn () => \PublicWebMutationAuthorization::assertSameOriginAjax(), '');
                $this->withGuardEnvironment('', 'https://' . $host . '/inscripcions/curs', 'XMLHttpRequest',
                    static fn () => \PublicWebMutationAuthorization::assertSameOriginAjax(), '');
                foreach (['https://www.prisma.cat', 'https://pay.prisma.cat', 'https://pay-dev.prisma.cat'] as $origin) {
                    $this->withGuardEnvironment($origin, '', 'XMLHttpRequest',
                        static fn () => Assert::throws(\RuntimeException::class,
                            static fn () => \PublicWebMutationAuthorization::assertSameOriginAjax(), 403), '');
                }
            }
            $_SERVER['HTTP_HOST'] = 'unconfigured.example';
            $this->withGuardEnvironment('https://www.prisma.cat', '', 'XMLHttpRequest',
                static fn () => Assert::throws(\RuntimeException::class,
                    static fn () => \PublicWebMutationAuthorization::assertSameOriginAjax(), 403), '');
        } finally {
            if ($oldHost === null) unset($_SERVER['HTTP_HOST']);
            else $_SERVER['HTTP_HOST'] = $oldHost;
        }
    }

    public function testPayAjaxUsesItsOwnHostWithoutTrustingOtherEnvironments(): void
    {
        $oldHost = $_SERVER['HTTP_HOST'] ?? null;
        $_SERVER['HTTP_HOST'] = 'pay-pre.prisma.cat';
        try {
            $this->withGuardEnvironment('https://pay-pre.prisma.cat', '', 'XMLHttpRequest',
                static fn () => \PublicWebMutationAuthorization::assertSameOriginAjax(), '');
            foreach (['https://pay.prisma.cat', 'https://www.prisma.cat'] as $origin) {
                $this->withGuardEnvironment($origin, '', 'XMLHttpRequest',
                    static fn () => Assert::throws(\RuntimeException::class,
                        static fn () => \PublicWebMutationAuthorization::assertSameOriginAjax(), 403), '');
            }
        } finally {
            if ($oldHost === null) unset($_SERVER['HTTP_HOST']);
            else $_SERVER['HTTP_HOST'] = $oldHost;
        }
    }

    public function testAllowsConfiguredSameOriginAjaxRequest(): void
    {
        $this->withGuardEnvironment(
            'https://www.prisma.cat',
            '',
            'XMLHttpRequest',
            static function (): void {
                \PublicWebMutationAuthorization::assertSameOriginAjax();
            }
        );
    }

    public function testAllowsAdditionalConfiguredOrigin(): void
    {
        $this->withGuardEnvironment(
            'https://checkout.prisma.cat',
            '',
            'XMLHttpRequest',
            static function (): void {
                \PublicWebMutationAuthorization::assertSameOriginAjax();
            },
            'https://www.prisma.cat;https://prisma.cat;https://checkout.prisma.cat'
        );
    }

    public function testRejectsCrossOriginRequest(): void
    {
        $this->expect403(
            'https://evil.example',
            '',
            'XMLHttpRequest'
        );
    }

    public function testRejectsNonAjaxRequest(): void
    {
        $this->expect403(
            'https://www.prisma.cat',
            '',
            ''
        );
    }

    public function testAllowsConfiguredRefererFallback(): void
    {
        $this->withGuardEnvironment(
            '',
            'https://www.prisma.cat/pack/exemple',
            'XMLHttpRequest',
            static function (): void {
                \PublicWebMutationAuthorization::assertSameOriginAjax();
            }
        );
    }

    private function expect403(string $origin, string $referer, string $requestedWith): void
    {
        $caught = null;
        $this->withGuardEnvironment(
            $origin,
            $referer,
            $requestedWith,
            static function () use (&$caught): void {
                try {
                    \PublicWebMutationAuthorization::assertSameOriginAjax();
                } catch (\RuntimeException $exception) {
                    $caught = $exception;
                }
            }
        );

        Assert::same(true, $caught instanceof \RuntimeException);
        Assert::same(403, $caught?->getCode());
    }

    private function withGuardEnvironment(
        string $origin,
        string $referer,
        string $requestedWith,
        callable $callback,
        string $allowedOrigins = 'https://www.prisma.cat;https://prisma.cat'
    ): void {
        require_once dirname(__DIR__, 3)
            . '/web/app/inc/PublicWebMutationAuthorization.php';

        $oldAllowed = getenv('WEB_ALLOWED_ORIGINS');
        $oldOrigin = $_SERVER['HTTP_ORIGIN'] ?? null;
        $oldReferer = $_SERVER['HTTP_REFERER'] ?? null;
        $oldRequested = $_SERVER['HTTP_X_REQUESTED_WITH'] ?? null;

        putenv('WEB_ALLOWED_ORIGINS=' . $allowedOrigins);
        $this->setServer('HTTP_ORIGIN', $origin);
        $this->setServer('HTTP_REFERER', $referer);
        $this->setServer('HTTP_X_REQUESTED_WITH', $requestedWith);

        try {
            $callback();
        } finally {
            if ($oldAllowed === false) {
                putenv('WEB_ALLOWED_ORIGINS');
            } else {
                putenv('WEB_ALLOWED_ORIGINS=' . $oldAllowed);
            }
            $this->restoreServer('HTTP_ORIGIN', $oldOrigin);
            $this->restoreServer('HTTP_REFERER', $oldReferer);
            $this->restoreServer('HTTP_X_REQUESTED_WITH', $oldRequested);
        }
    }

    private function setServer(string $key, string $value): void
    {
        if ($value === '') {
            unset($_SERVER[$key]);
            return;
        }
        $_SERVER[$key] = $value;
    }

    private function restoreServer(string $key, mixed $value): void
    {
        if ($value === null) {
            unset($_SERVER[$key]);
            return;
        }
        $_SERVER[$key] = $value;
    }
}
