<?php

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\InternalStudentEconomicScopeResolver;
use Prisma\Sif\Tests\Support\Assert;

final class InternalStudentEconomicScopeResolverTest
{
    public function testFullRoleResolvesStudentAndInvoiceReadScopes(): void
    {
        $resolver = new InternalStudentEconomicScopeResolver(['FACTURACIO'], ['SUPORT']);
        $actor = $resolver->resolve([
            'actor_id' => 'operator-1',
            'roles' => ['suport', 'facturacio'],
            'request_id' => '11111111-1111-4111-8111-111111111111',
        ]);

        Assert::same('FULL', $actor['student_economic_scope']['projection']);
        Assert::same(true, $actor['student_economic_scope']['all']);
        Assert::same(true, $actor['student_scope']['all']);
        Assert::same(false, $actor['student_scope']['write']);
        Assert::same('FULL', $actor['invoice_scope']['projection']);
        Assert::same('FACTURACIO', $actor['student_economic_scope_role']);
    }

    public function testMinimalRoleKeepsInvoiceProjectionMinimal(): void
    {
        $resolver = new InternalStudentEconomicScopeResolver(['FACTURACIO'], ['SUPORT']);
        $actor = $resolver->resolve([
            'actor_id' => 'support-1',
            'roles' => ['suport'],
        ]);

        Assert::same('MINIMAL', $actor['student_economic_scope']['projection']);
        Assert::same('MINIMAL', $actor['invoice_scope']['projection']);
        Assert::same('SUPORT', $actor['student_economic_scope_role']);
    }

    public function testPaymentMethodFilterRequiresFullProjection(): void
    {
        $resolver = new InternalStudentEconomicScopeResolver(['FACTURACIO', '12'], ['SUPORT', '15']);
        $allowed = $resolver->resolveFull(['actor_id'=>'operator','roles'=>['suport','facturacio']]);
        Assert::same('FULL', $allowed['student_economic_scope']['projection']);
        Assert::same(false, $allowed['student_scope']['write']);
        $numeric = $resolver->resolveFull(['actor_id'=>'operator','roles'=>[12]]);
        Assert::same('FULL', $numeric['student_economic_scope']['projection']);
        foreach ([['SUPORT'], ['15'], ['ALTRE'], []] as $roles) {
            Assert::throws(
                SifException::class,
                static fn () => $resolver->resolveFull(['actor_id'=>'operator','roles'=>$roles]),
                403
            );
        }
    }

    public function testUnknownRoleFailsClosed(): void
    {
        $resolver = new InternalStudentEconomicScopeResolver(['FACTURACIO'], ['SUPORT']);

        Assert::throws(
            SifException::class,
            static fn () => $resolver->resolve([
                'actor_id' => 'other-1',
                'roles' => ['ALTRE'],
            ]),
            403
        );
    }
}
