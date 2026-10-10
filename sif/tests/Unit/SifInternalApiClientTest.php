<?php

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Tests\Support\Assert;

require_once dirname(__DIR__, 3) . '/codi-drive/intranet-actual/SifInternalApiClient.php';

final class SifInternalApiClientTest
{
    /**
     * Main uses intranet/SifInternalApiClient.php; the original codi-drive
     * copy remains a reference. Do not silently test only the old copy when
     * adding executable methods to the maintained intranet client.
     */
    public function testDevelopedIntranetClientContainsSignedCourseChangeActions(): void
    {
        $path = dirname(__DIR__, 3) . '/intranet/SifInternalApiClient.php';
        $source = file_get_contents($path);
        if ($source === false) {
            Assert::fail('Maintained intranet SIF client is missing');
        }

        $this->assertClientActionDelegates(
            $source,
            'reserveCourseChangeTarget',
            'target_reserve'
        );
        $this->assertClientActionDelegates(
            $source,
            'completeCourseChangeEconomic',
            'economic_complete'
        );

        Assert::stringContainsString(
            'private function manageCourseChange(',
            $source
        );
        Assert::stringContainsString(
            '$payload[\'action\'] = $action;',
            $source
        );
    }

    private function assertClientActionDelegates(
        string $source,
        string $method,
        string $action
    ): void {
        $pattern = sprintf(
            '~public function %s\s*\([^)]*\)\s*:\s*array\s*\{([^}]*)\}~s',
            preg_quote($method, '~')
        );
        $matches = [];
        Assert::same(1, preg_match($pattern, $source, $matches));
        Assert::stringContainsString(
            "return \$this->manageCourseChange(\$actorId, \$roles, '$action', \$payload);",
            $matches[1]
        );
    }

    public function testDerivedPaymentEndpointsPreserveConfiguredBasePath(): void
    {
        $client = new \SifInternalApiClient(
            'https://pay.prisma.cat/sif/public/api/factures/query.php',
            '/api/factures/query.php',
            'test-key',
            str_repeat('x', 32)
        );

        $reflection = new \ReflectionClass($client);

        foreach ([
            'paymentUrl' => 'https://pay.prisma.cat/sif/public/api/payments/register.php',
            'paymentReconciliationUrl' => 'https://pay.prisma.cat/sif/public/api/payments/reconcile.php',
            'creditApplyUrl' => 'https://pay.prisma.cat/sif/public/api/credits/apply.php',
            'invoiceIssueUrl' => 'https://pay.prisma.cat/sif/public/api/factures/issue.php',
        ] as $property => $expected) {
            Assert::same(
                $expected,
                $reflection->getProperty($property)->getValue($client)
            );
        }
    }

    public function testExplicitEndpointUrlStillWinsOverDerivedUrl(): void
    {
        $client = new \SifInternalApiClient(
            url: 'https://pay.prisma.cat/sif/public/api/factures/query.php',
            signedPath: '/api/factures/query.php',
            keyId: 'test-key',
            secret: str_repeat('x', 32),
            paymentUrl: 'https://payments.internal.example/register',
            paymentSignedPath: '/api/payments/register.php'
        );

        $reflection = new \ReflectionClass($client);

        Assert::same(
            'https://payments.internal.example/register',
            $reflection->getProperty('paymentUrl')->getValue($client)
        );
    }
}
