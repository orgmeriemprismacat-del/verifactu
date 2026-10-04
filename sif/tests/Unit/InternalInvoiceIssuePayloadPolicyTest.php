<?php

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\InternalInvoiceIssuePayloadPolicy;
use Prisma\Sif\Tests\Support\Assert;

final class InternalInvoiceIssuePayloadPolicyTest
{
    public function testUsesAuthenticatedActorAndNeverAcceptsChannelAeatFields(): void
    {
        $policy = new InternalInvoiceIssuePayloadPolicy('G17881988', 'Associacio PrisMa');

        Assert::throws(SifException::class, function () use ($policy): void {
            $policy->prepare([
                'source_channel' => 'INTRANET',
                'aeat_fields' => ['DescripcionOperacion' => 'spoof'],
            ], ['actor_id' => 'adam']);
        }, 422);

        Assert::throws(SifException::class, function () use ($policy): void {
            $policy->prepare([
                'source_channel' => 'INTRANET',
                'aeat_header' => ['ObligadoEmision' => ['NIF' => '00000000T']],
            ], ['actor_id' => 'adam']);
        }, 422);
    }

    public function testPropagatesAuthenticatedRequestContextWithoutChangingBusinessFields(): void
    {
        $prepared = (new InternalInvoiceIssuePayloadPolicy(
            'G17881988',
            'Associacio PrisMa'
        ))->prepare([
            'idempotency_key' => 'INTRANET|TRACE|POLICY',
            'source_channel' => 'INTRANET',
            'correlation_id' => 'BUSINESS-CORRELATION-1',
        ], [
            'actor_id' => 'gestio-test',
            'roles' => ['ALTRES', 'FACTURACIO'],
            'invoice_issue_role' => 'FACTURACIO',
            'request_id' => '11111111-1111-4111-8111-111111111111',
        ]);

        Assert::same('gestio-test', $prepared['created_by']);
        Assert::same('11111111-1111-4111-8111-111111111111', $prepared['request_id']);
        Assert::same('BUSINESS-CORRELATION-1', $prepared['correlation_id']);
        Assert::same('FACTURACIO', $prepared['actor_role']);
        Assert::same('SYSTEM', $prepared['actor_type']);
        Assert::same(false, array_key_exists('aeat_fields', $prepared));
        Assert::same(false, array_key_exists('aeat_header', $prepared));
    }

    public function testQualifiedEnvironmentLeavesAeatGenerationToCentralSnapshotMapper(): void
    {
        $prepared = (new InternalInvoiceIssuePayloadPolicy(
            'G17881988',
            'Associacio PrisMa',
            true,
            [
                'system_name' => 'SIF PrisMa',
                'system_id' => 'PM',
                'system_version' => '1.0.0',
                'installation_id' => 'PAY-PRISMA-01',
            ]
        ))->prepare([
            'idempotency_key' => 'INTRANET|AEAT|CENTRAL',
            'source_channel' => 'INTRANET',
        ], [
            'actor_id' => 'gestio-test',
            'roles' => ['FACTURACIO'],
            'invoice_issue_role' => 'FACTURACIO',
            'request_id' => '11111111-1111-4111-8111-111111111111',
        ]);

        Assert::same(false, array_key_exists('aeat_fields', $prepared));
        Assert::same(false, array_key_exists('aeat_header', $prepared));
        Assert::same('gestio-test', $prepared['created_by']);
    }

    public function testRejectsRedsysInvoiceThroughGenericInternalEndpoint(): void
    {
        Assert::throws(SifException::class, function (): void {
            (new InternalInvoiceIssuePayloadPolicy('G17881988', 'Associacio PrisMa'))->prepare([
                'source_channel' => 'REDSYS',
            ], ['actor_id' => 'adam']);
        }, 422);
    }

    public function testRejectsRedsysPaymentThroughGenericInternalEndpoint(): void
    {
        Assert::throws(SifException::class, function (): void {
            (new InternalInvoiceIssuePayloadPolicy('G17881988', 'Associacio PrisMa'))->prepare([
                'source_channel' => 'INTRANET',
                'payment' => ['method' => 'REDSYS', 'source_channel' => 'REDSYS'],
            ], ['actor_id' => 'adam']);
        }, 422);
    }

    public function testRejectsInvoiceBeforePaymentBypass(): void
    {
        Assert::throws(SifException::class, function (): void {
            (new InternalInvoiceIssuePayloadPolicy('G17881988', 'Associacio PrisMa'))->prepare([
                'source_channel' => 'INTRANET',
                'emesa_abans_cobrament' => 1,
            ], ['actor_id' => 'adam']);
        }, 422);
    }
}
