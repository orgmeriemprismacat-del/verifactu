<?php

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Tests\Support\Assert;

require_once dirname(__DIR__, 3)
    . '/codi-drive/web-actual/inc/BrowserTokenExchangeAuthorization.php';

final class BrowserTokenExchangeAuthorizationTest
{
    public function testSameOriginPostIsAccepted(): void
    {
        $this->withRequest([
            'REQUEST_METHOD' => 'POST',
            'HTTP_ORIGIN' => 'https://www.prisma.cat',
            'HTTP_SEC_FETCH_SITE' => 'same-origin',
        ], null, function (): void {
            \BrowserTokenExchangeAuthorization::assertAllowedFormPost();
            Assert::same(true, true);
        });
    }

    public function testConfiguredSameSiteOriginIsAccepted(): void
    {
        $this->withRequest([
            'REQUEST_METHOD' => 'POST',
            'HTTP_ORIGIN' => 'https://checkout.prisma.cat',
            'HTTP_SEC_FETCH_SITE' => 'same-site',
        ], 'https://www.prisma.cat;https://checkout.prisma.cat', function (): void {
            \BrowserTokenExchangeAuthorization::assertAllowedFormPost();
            Assert::same(true, true);
        });
    }

    public function testCrossSiteOriginIsRejected(): void
    {
        $this->withRequest([
            'REQUEST_METHOD' => 'POST',
            'HTTP_ORIGIN' => 'https://evil.example',
            'HTTP_SEC_FETCH_SITE' => 'cross-site',
        ], null, function (): void {
            Assert::throws(
                \RuntimeException::class,
                function (): void {
                    \BrowserTokenExchangeAuthorization::assertAllowedFormPost();
                }
            );
        });
    }

    public function testHttpOriginIsRejectedEvenWhenFetchSiteSaysSameSite(): void
    {
        $this->withRequest([
            'REQUEST_METHOD' => 'POST',
            'HTTP_ORIGIN' => 'http://prisma.cat',
            'HTTP_SEC_FETCH_SITE' => 'same-site',
        ], 'https://www.prisma.cat;https://prisma.cat', function (): void {
            Assert::throws(
                \RuntimeException::class,
                function (): void {
                    \BrowserTokenExchangeAuthorization::assertAllowedFormPost();
                }
            );
        });
    }

    public function testSameOriginFetchMetadataCanBackstopMissingOriginAndReferer(): void
    {
        $this->withRequest([
            'REQUEST_METHOD' => 'POST',
            'HTTP_SEC_FETCH_SITE' => 'same-origin',
        ], null, function (): void {
            \BrowserTokenExchangeAuthorization::assertAllowedFormPost();
            Assert::same(true, true);
        });
    }

    public function testSameSiteFetchMetadataAloneIsNotEnough(): void
    {
        $this->withRequest([
            'REQUEST_METHOD' => 'POST',
            'HTTP_SEC_FETCH_SITE' => 'same-site',
        ], null, function (): void {
            Assert::throws(
                \RuntimeException::class,
                function (): void {
                    \BrowserTokenExchangeAuthorization::assertAllowedFormPost();
                }
            );
        });
    }

    public function testAuthorizedRefererIsAcceptedWhenOriginIsMissing(): void
    {
        $this->withRequest([
            'REQUEST_METHOD' => 'POST',
            'HTTP_REFERER' => 'https://www.prisma.cat/pagaments/',
            'HTTP_SEC_FETCH_SITE' => 'same-origin',
        ], null, function (): void {
            \BrowserTokenExchangeAuthorization::assertAllowedFormPost();
            Assert::same(true, true);
        });
    }

    public function testMissingOriginEvidenceFailsClosed(): void
    {
        $this->withRequest([
            'REQUEST_METHOD' => 'POST',
        ], null, function (): void {
            Assert::throws(
                \RuntimeException::class,
                function (): void {
                    \BrowserTokenExchangeAuthorization::assertAllowedFormPost();
                }
            );
        });
    }

    public function testNonPostMethodIsRejected(): void
    {
        $this->withRequest([
            'REQUEST_METHOD' => 'GET',
            'HTTP_ORIGIN' => 'https://www.prisma.cat',
            'HTTP_SEC_FETCH_SITE' => 'same-origin',
        ], null, function (): void {
            Assert::throws(
                \RuntimeException::class,
                function (): void {
                    \BrowserTokenExchangeAuthorization::assertAllowedFormPost();
                }
            );
        });
    }

    private function withRequest(
        array $server,
        ?string $allowedOrigins,
        callable $callback
    ): void {
        $keys = [
            'REQUEST_METHOD',
            'HTTP_ORIGIN',
            'HTTP_REFERER',
            'HTTP_SEC_FETCH_SITE',
        ];
        $previousServer = [];
        foreach ($keys as $key) {
            $previousServer[$key] = array_key_exists($key, $_SERVER)
                ? $_SERVER[$key]
                : null;
            unset($_SERVER[$key]);
        }

        $previousAllowedOrigins = getenv('WEB_ALLOWED_ORIGINS');

        try {
            foreach ($server as $key => $value) {
                $_SERVER[$key] = $value;
            }

            $allowedOrigins === null
                ? putenv('WEB_ALLOWED_ORIGINS')
                : putenv('WEB_ALLOWED_ORIGINS=' . $allowedOrigins);

            $callback();
        }
        finally {
            foreach ($keys as $key) {
                if ($previousServer[$key] === null) {
                    unset($_SERVER[$key]);
                }
                else {
                    $_SERVER[$key] = $previousServer[$key];
                }
            }

            $previousAllowedOrigins === false
                ? putenv('WEB_ALLOWED_ORIGINS')
                : putenv('WEB_ALLOWED_ORIGINS=' . $previousAllowedOrigins);
        }
    }
}
