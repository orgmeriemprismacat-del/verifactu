<?php

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Tests\Support\Assert;

require_once dirname(__DIR__, 3) . '/codi-drive/intranet-actual/SifInternalApiClient.php';
require_once dirname(__DIR__, 3) . '/codi-drive/intranet-actual/SifInternalDocumentClient.php';

final class SifInternalApiClientTest
{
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

    public function testInternalClientsRejectWeakSharedSecret(): void
    {
        Assert::throws(\RuntimeException::class, static function (): void {
            new \SifInternalApiClient(
                'https://pay.prisma.cat/sif/public/api/factures/before-payment.php',
                '/api/factures/before-payment.php',
                'test-key',
                'short-secret'
            );
        });

        Assert::throws(\RuntimeException::class, static function (): void {
            new \SifInternalDocumentClient(
                'https://pay.prisma.cat/sif/public/api/factures/before-payment-document.php',
                '/api/factures/before-payment-document.php',
                'test-key',
                'short-secret'
            );
        });
    }

}
