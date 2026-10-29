<?php

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\InvoiceQueryCriteriaValidator;
use Prisma\Sif\Tests\Support\Assert;

final class InvoiceQueryCriteriaValidatorTest
{
    public function testCanonicalTextSearchesRemainCompatible(): void
    {
        Assert::same([
            'uuid_factura' => '00000000-0000-4000-8000-000000000001',
            'num_visible' => 'F-2026/1',
            'billing_nif' => '12345678Z',
            'billing_email' => 'billing@example.test',
        ], $this->validate([
            'uuid_factura' => ' 00000000-0000-4000-8000-000000000001 ',
            'num_visible' => ' f-2026/1 ',
            'billing_nif' => ' 12345678z ',
            'billing_email' => ' Billing@Example.Test ',
        ]));
    }

    public function testOptionalNullAndBlankCriteriaRemainOmitted(): void
    {
        Assert::same(['num_visible' => 'F-1'], $this->validate([
            'num_visible' => 'F-1',
            'uuid_factura' => null,
            'billing_nif' => ' ',
            'billing_email' => '',
            'factura_relacionada' => null,
            'source_type' => null,
            'source_ids' => null,
        ]));
        Assert::same(['num_visible' => 'F-1'], $this->validate([
            'num_visible' => 'F-1', 'factura_relacionada' => '', 'source_type' => ' ',
        ]));
    }

    public function testTextCriteriaRejectScalarCoercions(): void
    {
        foreach (['uuid_factura', 'num_visible', 'billing_nif', 'billing_email', 'source_type'] as $key) {
            foreach ([true, false, 1, 0, 1.0] as $value) {
                $this->reject([$key => $value]);
            }
        }
    }

    public function testArraysAndObjectsAreNeverConvertedToText(): void
    {
        $object = new class {
            public int $casts = 0;
            public function __toString(): string
            {
                $this->casts++;
                return 'F-1';
            }
        };
        foreach (['uuid_factura', 'num_visible', 'billing_nif', 'billing_email', 'source_type'] as $key) {
            $this->reject([$key => []]);
            $this->reject([$key => ['F-1']]);
            $this->reject([$key => $object]);
        }
        Assert::same(0, $object->casts);
    }

    public function testMalformedTextCannotReachTheDatabase(): void
    {
        foreach (["F\xC3\x28", "F\0-1", "F\n-1", "F\x7F-1", "\0F-1\0", "\nF-1\n"] as $value) {
            $this->reject(['num_visible' => $value]);
            $this->reject(['billing_nif' => $value]);
        }
    }

    public function testExistingTextLengthsAndFormatsRemainEnforced(): void
    {
        Assert::same(['num_visible' => str_repeat('F', 40)], $this->validate(['num_visible' => str_repeat('F', 40)]));
        Assert::same(['billing_nif' => str_repeat('A', 32)], $this->validate(['billing_nif' => str_repeat('A', 32)]));
        $this->reject(['num_visible' => str_repeat('F', 41)]);
        $this->reject(['billing_nif' => str_repeat('A', 33)]);
        $this->reject(['billing_email' => 'not-an-email']);
        $this->reject(['billing_email' => str_repeat('a', 190) . '@example.test']);
        $this->reject(['uuid_factura' => 'not-a-uuid']);
        $this->reject(['source_type' => str_repeat('A', 31), 'source_ids' => [1]]);
        $this->reject(['source_type' => 'INSCRIPCIO OR 1=1', 'source_ids' => [1]]);
    }

    public function testBooleansAndFloatsCannotSelectAnIntegerId(): void
    {
        foreach ([true, false, 1.0, 1.5, INF, NAN] as $value) {
            $this->reject(['factura_relacionada' => $value]);
            $this->reject(['source_type' => 'INSCRIPCIO', 'source_ids' => [$value]]);
        }
    }

    public function testIdsRejectArraysAndObjectsWithoutCasting(): void
    {
        $object = new class {
            public int $casts = 0;
            public function __toString(): string
            {
                $this->casts++;
                return '1';
            }
        };
        foreach ([[], [1], $object] as $value) {
            $this->reject(['factura_relacionada' => $value]);
            $this->reject(['source_type' => 'INSCRIPCIO', 'source_ids' => [$value]]);
        }
        Assert::same(0, $object->casts);
    }

    public function testIdsRequirePositiveDecimalNotation(): void
    {
        foreach ([0, -1, PHP_INT_MIN, '0', '000', '-1', '+1', '1.0', '1e3', ' 1', '1 ', '1 OR 1=1', "1\n"] as $value) {
            $this->reject(['factura_relacionada' => $value]);
            $this->reject(['source_type' => 'INSCRIPCIO', 'source_ids' => [$value]]);
        }
        $this->reject(['source_type' => 'INSCRIPCIO', 'source_ids' => [null]]);
        $this->reject(['source_type' => 'INSCRIPCIO', 'source_ids' => ['']]);
    }

    public function testIntegerBoundariesAreExactBeforeCasting(): void
    {
        foreach ([PHP_INT_MAX, (string) PHP_INT_MAX, '000' . PHP_INT_MAX] as $value) {
            Assert::same(['factura_relacionada' => PHP_INT_MAX], $this->validate(['factura_relacionada' => $value]));
            Assert::same(['source_type' => 'INSCRIPCIO', 'source_ids' => [PHP_INT_MAX]], $this->validate([
                'source_type' => 'INSCRIPCIO', 'source_ids' => [$value],
            ]));
        }
        $maximum = (string) PHP_INT_MAX;
        // PHP_INT_MAX ends in 7 on supported 32/64-bit runtimes; no overflowing arithmetic.
        $aboveMaximum = substr($maximum, 0, -1) . '8';
        foreach ([$aboveMaximum, '000' . $aboveMaximum, $maximum . '0', str_repeat('9', 80)] as $value) {
            $this->reject(['factura_relacionada' => $value]);
            $this->reject(['source_type' => 'INSCRIPCIO', 'source_ids' => [$value]]);
        }
    }

    public function testDecimalStringsAndDeduplicationRemainCompatible(): void
    {
        Assert::same(['factura_relacionada' => 42], $this->validate(['factura_relacionada' => '00042']));
        Assert::same(['source_type' => 'INSCRIPCIO', 'source_ids' => [42, 7]], $this->validate([
            'source_type' => ' inscripcio ', 'source_ids' => [42, '42', '00042', '7'],
        ]));
    }

    public function testSourceIdsMustBeAList(): void
    {
        foreach ([['id' => 1], [1 => 1], [0 => 1, 2 => 2], '1', 1, true] as $ids) {
            $this->reject(['source_type' => 'INSCRIPCIO', 'source_ids' => $ids]);
        }
    }

    public function testSourceTypeAndNonemptyIdsAreRequiredTogether(): void
    {
        $this->reject(['source_type' => 'INSCRIPCIO']);
        $this->reject(['source_ids' => [1]]);
        $this->reject(['source_type' => ' ', 'source_ids' => [1]]);
        $this->reject(['source_type' => 'INSCRIPCIO', 'source_ids' => []]);
        $this->reject(['source_type' => 'INSCRIPCIO', 'source_ids' => null]);
    }

    public function testDistinctSourceIdLimitRemainsTwoHundred(): void
    {
        Assert::same(range(1, 200), $this->validate([
            'source_type' => 'INSCRIPCIO', 'source_ids' => range(1, 200),
        ])['source_ids']);
        Assert::same([1], $this->validate([
            'source_type' => 'INSCRIPCIO', 'source_ids' => array_fill(0, 250, '1'),
        ])['source_ids']);
        $this->reject(['source_type' => 'INSCRIPCIO', 'source_ids' => range(1, 201)]);
    }

    public function testUnknownAndEmptyCriteriaRemainRejected(): void
    {
        $this->reject([]);
        $this->reject(['num_visible' => ' ']);
        $this->reject(['num_visible' => 'F-1', 'unexpected' => 'value']);
        $this->reject(['projection' => 'FULL']);
    }

    public function testQueryRejectsMalformedCriteriaBeforeAnyDatabaseRead(): void
    {
        $db = new class extends \PDO {
            public int $prepareCalls = 0;
            public function __construct() {}
            public function prepare(string $query, array $options = []): \PDOStatement|false
            {
                $this->prepareCalls++;
                throw new \RuntimeException('Synthetic database boundary reached', 731);
            }
        };
        $visibility = new class implements \Prisma\Sif\Contract\InvoiceVisibilityPolicyInterface {
            public function canView(array $actor, array $invoice, array $relations): bool { return true; }
            public function project(array $actor, array $view): array { return $view; }
        };
        $query = new \Prisma\Sif\Service\InvoiceQueryService(
            $db, new \Prisma\Sif\Repository\InvoiceReadRepository(), $visibility
        );
        foreach ([
            ['source_type' => 'INSCRIPCIO', 'source_ids' => [true]],
            ['factura_relacionada' => (string) PHP_INT_MAX . '0'],
            ['num_visible' => []],
        ] as $criteria) {
            Assert::throws(SifException::class, static fn () => $query->search([], $criteria), 422);
            Assert::same(0, $db->prepareCalls);
        }
        // Prove the sentinel is connected to the real service/repository path.
        Assert::throws(\RuntimeException::class, static fn () => $query->search([], ['num_visible' => 'F-1']), 731);
        Assert::same(1, $db->prepareCalls);
    }

    private function validate(array $criteria): array
    {
        return (new InvoiceQueryCriteriaValidator())->validate($criteria);
    }

    private function reject(array $criteria): void
    {
        Assert::throws(SifException::class, fn () => $this->validate($criteria), 422);
    }
}
