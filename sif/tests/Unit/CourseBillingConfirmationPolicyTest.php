<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\CourseBillingConfirmationPolicy;
use Prisma\Sif\Tests\Support\Assert;

final class CourseBillingConfirmationPolicyTest
{
    public function testRecipientIsSeparateFromDeclaredPayer(): void
    {
        $confirmed = CourseBillingConfirmationPolicy::normalize($this->valid());
        Assert::same('00000000T', $confirmed['billing']['nif']);
        Assert::same('12345678Z', $confirmed['payer']['document']);
        Assert::same('PAY_CHECKOUT_DECLARED', $confirmed['payer']['source']);
        CourseBillingConfirmationPolicy::assertSameFrozen([
            'confirmed_billing' => $confirmed['billing'],
            'declared_payer' => $confirmed['payer'],
        ], $confirmed);
    }

    public function testMissingAndMalformedPayloadsFailClosed(): void
    {
        Assert::throws(SifException::class,
            static fn () => CourseBillingConfirmationPolicy::normalize(null), 422);
        Assert::throws(SifException::class,
            static fn () => CourseBillingConfirmationPolicy::normalize([]), 422);
        $changed = $this->valid();
        $changed['billing']['email'] = "invalid@example.org\nInjected: value";
        Assert::throws(SifException::class,
            static fn () => CourseBillingConfirmationPolicy::normalize($changed), 422);
    }

    public function testExpiredConfirmationIsRejected(): void
    {
        $changed = $this->valid();
        $changed['confirmed_at'] = gmdate('Y-m-d\TH:i:s\Z', time() - 3600);
        Assert::throws(SifException::class,
            static fn () => CourseBillingConfirmationPolicy::normalize($changed), 409);
    }

    public function testChangedFiscalRecipientRequiresManualReconciliationOfPendingIntent(): void
    {
        $current = CourseBillingConfirmationPolicy::normalize($this->valid());
        $old = [
            'confirmed_billing' => $current['billing'],
            'declared_payer' => $current['payer'],
        ];
        $current['billing']['name'] = 'Altre destinatari';
        Assert::throws(SifException::class,
            static fn () => CourseBillingConfirmationPolicy::assertSameFrozen($old, $current), 409);
    }

    public function testChangedPayerAlsoConflictsOnReplay(): void
    {
        $current = CourseBillingConfirmationPolicy::normalize($this->valid());
        $old = [
            'confirmed_billing' => $current['billing'],
            'declared_payer' => $current['payer'],
        ];
        $current['payer']['document'] = '99999999R';
        Assert::throws(SifException::class,
            static fn () => CourseBillingConfirmationPolicy::assertSameFrozen($old, $current), 409);
    }

    public function testMysqlObjectKeyReorderingPreservesExactBillingAndPayerReplay(): void
    {
        $current=CourseBillingConfirmationPolicy::normalize($this->valid());
        $stored=['confirmed_billing'=>array_reverse($current['billing'],true),
            'declared_payer'=>array_reverse($current['payer'],true)];
        CourseBillingConfirmationPolicy::assertSameFrozen($stored,$current);
        $stored['confirmed_billing']['cp']=17001;
        Assert::throws(SifException::class,fn()=>CourseBillingConfirmationPolicy::assertSameFrozen($stored,$current),409);
        $stored['confirmed_billing']=$current['billing']; $stored['confirmed_billing']['unexpected']='value';
        Assert::throws(SifException::class,fn()=>CourseBillingConfirmationPolicy::assertSameFrozen($stored,$current),409);
    }

    private function valid(): array
    {
        return [
            'billing' => [
                'name' => 'Destinatari fiscal', 'nif' => '00000000T',
                'address' => 'Carrer Fiscal 10', 'cp' => '17001',
                'city' => 'Girona', 'province' => 'Girona', 'country' => 'ES',
                'email' => 'facturacio@example.org',
            ],
            'payer' => [
                'name' => 'Persona pagadora',
                'document' => '12345678Z',
                'source' => 'PAY_CHECKOUT_DECLARED',
            ],
            'confirmed_at' => gmdate('Y-m-d\TH:i:s\Z'),
        ];
    }
}
