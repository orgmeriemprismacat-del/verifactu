<?php
declare(strict_types=1);

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Service\TransitionalEnrollmentInvoiceScopePlan as Plan;
use Prisma\Sif\Tests\Support\Assert;

final class TransitionalEnrollmentInvoiceScopePlanTest
{
    private static function id(int $n): string
    {
        return sprintf('00000000-0000-4000-8000-%012d', $n);
    }

    public function testProposalKeepsCurrentAndOriginalInvoiceDistinct(): void
    {
        $lot = self::id(1);
        $a = self::id(2);
        $b = self::id(3);
        $c = self::id(4);
        $proof = [$lot => [
            'root_movement_uuid' => self::id(5), 'uuid_payment' => self::id(6),
            'uuid_factura' => $a, 'line_id' => 9, 'root_enrollment_id' => 11,
            'remaining_cents' => 4000, 'current_invoice_uuid' => $b,
        ]];
        $p = Plan::prepare(12, 13, $b, $c, 'test-operation', 3000, [$lot => 3000], $proof);
        Assert::same('REVIEW', $p['status']);
        Assert::same($a, $p['manifest']['lots'][$lot]['original_invoice_uuid']);
        Assert::same($b, $p['manifest']['source_invoice']);
        Assert::same($c, $p['manifest']['destination_invoice']);
        Assert::same(3000, $p['manifest']['amount_cents']);
        Assert::same(64, strlen($p['manifest_sha256']));
        $proof[$lot]['remaining_cents'] = 3500;
        $changed = Plan::prepare(12, 13, $b, $c, 'test-operation', 3000, [$lot => 3000], $proof);
        Assert::same(false, $p['manifest_sha256'] === $changed['manifest_sha256']);
    }

    public function testOrderingIsCanonicalAndInvalidScopesFailClosed(): void
    {
        $x = self::id(1);
        $y = self::id(2);
        $source = self::id(3);
        $target = self::id(4);
        $a = [
            'root_movement_uuid' => self::id(5), 'uuid_payment' => self::id(6),
            'uuid_factura' => self::id(7), 'line_id' => 9, 'root_enrollment_id' => 11,
            'remaining_cents' => 4000, 'current_invoice_uuid' => $source,
        ];
        $b = $a;
        $b['root_movement_uuid'] = self::id(8);
        $p = Plan::prepare(12, 13, $source, $target, 'op', 5000,
            [$x => 2000, $y => 3000], [$x => $a, $y => $b]);
        $q = Plan::prepare(12, 13, $source, $target, 'op', 5000,
            [$y => 3000, $x => 2000], [$y => $b, $x => $a]);
        Assert::same($p, $q);
        foreach ([
            [$source, $target, 5000, [$x => 2000, $y => 3000], [$x => $a]],
            [$source, $target, 5000, [$x => 5000], [$x => $a]],
            [$source, $target, 5001, [$x => 2000, $y => 3000], [$x => $a, $y => $b]],
            [$source, $source, 2000, [$x => 2000], [$x => $a]],
            [$source, $target, 2000, [$x => 2000], [$x => ['current_invoice_uuid' => null] + $a]],
            [$source, $target, 2000, [$x => 2000], [$x => ['current_invoice_uuid' => $a['uuid_factura']] + $a]],
            [$source, $target, 2000, [$x => 2000], [$x => ['remaining_cents' => '4000'] + $a]],
            [$source, $target, 5000, [$x => 2000, $y => 3000],
                [$x => $a, $y => ['uuid_payment' => self::id(9)] + $a]],
        ] as [$s, $d, $total, $parts, $proof]) {
            $failed = false;
            try { Plan::prepare(12, 13, $s, $d, 'op', $total, $parts, $proof); }
            catch (\DomainException) { $failed = true; }
            Assert::same(true, $failed);
        }
    }
}
