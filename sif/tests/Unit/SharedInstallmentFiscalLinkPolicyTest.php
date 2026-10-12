<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\SharedInstallmentFiscalLineBuilder;
use Prisma\Sif\Service\SharedInstallmentFiscalLinkPolicy;
use Prisma\Sif\Tests\Support\Assert;

final class SharedInstallmentFiscalLinkPolicyTest
{
    private const A = '11111111-1111-4111-8111-111111111111';
    private const B = '22222222-2222-4222-8222-222222222222';
    private const OP = '33333333-3333-4333-8333-333333333333';

    private function payload(): array
    {
        $lines = [
            [
                'uuid_line' => self::A, 'ordinal' => 1, 'id_insc' => 751,
                'recipient_key' => 'NIF:44444444G', 'description' => 'Curs A',
                'gross_amount' => '120.00', 'discount_amount' => '0.00',
                'net_amount' => '120.00', 'discount_materialized_before' => '0.00',
                'tax_regime' => 'EXEMPT', 'exemption_reason' => 'E1',
            ],
            [
                'uuid_line' => self::B, 'ordinal' => 2, 'id_insc' => 752,
                'recipient_key' => 'NIF:44444444G', 'description' => 'Curs B',
                'gross_amount' => '100.00', 'discount_amount' => '20.00',
                'net_amount' => '80.00', 'discount_materialized_before' => '0.00',
                'tax_regime' => 'EXEMPT', 'exemption_reason' => 'E1',
                'discount_origin' => 'GRUP', 'discount_text' => 'Descompte grup',
            ],
        ];
        $made = (new SharedInstallmentFiscalLineBuilder())->build(
            $lines,
            [self::A => '0.00', self::B => '0.00'],
            [self::A => '48.00', self::B => '32.00'],
            '80.00', 'NIF:44444444G'
        );
        return [
            'uuid_operation' => self::OP,
            'totals' => $made['totals'],
            'lines' => $made['lines'],
            'shared_net_line_links' => $made['net_line_links'],
        ];
    }

    public function testTwoProductsAndNegativeDiscountLinkExactlyTheirNetAmounts(): void
    {
        $mapped = (new SharedInstallmentFiscalLinkPolicy())->validate($this->payload());
        Assert::same(2, count($mapped));
        Assert::same('48.00', $mapped[0]['net_amount']);
        Assert::same(self::A, $mapped[0]['uuid_operation_line']);
        Assert::same('32.00', $mapped[1]['net_amount']);
        Assert::same(752, $mapped[1]['id_insc']);
        Assert::same(false, isset($mapped[2]));
    }

    public function testInvoiceGrossCannotReplacePerLineNetAmount(): void
    {
        $payload = $this->payload();
        $payload['shared_net_line_links'][1]['net_amount'] = '40.00';
        Assert::throws(SifException::class, static fn () =>
            (new SharedInstallmentFiscalLinkPolicy())->validate($payload), 409
        );
    }

    public function testCannotLinkDiscountOrWrongEnrollment(): void
    {
        $payload = $this->payload();
        $payload['shared_net_line_links'][1]['fiscal_line_index'] = 2;
        Assert::throws(SifException::class, static fn () =>
            (new SharedInstallmentFiscalLinkPolicy())->validate($payload), 409
        );
        $payload = $this->payload();
        $payload['shared_net_line_links'][0]['id_insc'] = 752;
        Assert::throws(SifException::class, static fn () =>
            (new SharedInstallmentFiscalLinkPolicy())->validate($payload), 409
        );
    }

    public function testCannotLeavePositiveProductUnlinkedOrDuplicateLine(): void
    {
        $payload = $this->payload();
        array_pop($payload['shared_net_line_links']);
        Assert::throws(SifException::class, static fn () =>
            (new SharedInstallmentFiscalLinkPolicy())->validate($payload), 409
        );
        $payload = $this->payload();
        $payload['shared_net_line_links'][1]['fiscal_line_index'] = 0;
        Assert::throws(SifException::class, static fn () =>
            (new SharedInstallmentFiscalLinkPolicy())->validate($payload), 409
        );
    }

    public function testCannotTreatSubcentOrAttributedDiscountAsValid(): void
    {
        $payload = $this->payload();
        $payload['shared_net_line_links'][0]['net_amount'] = '48.001';
        Assert::throws(SifException::class, static fn () =>
            (new SharedInstallmentFiscalLinkPolicy())->validate($payload), 422
        );
        $payload = $this->payload();
        $payload['lines'][2]['source_id'] = 752;
        Assert::throws(SifException::class, static fn () =>
            (new SharedInstallmentFiscalLinkPolicy())->validate($payload), 409
        );
    }
}
