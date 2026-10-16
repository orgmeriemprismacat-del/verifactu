<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\UsocEntityInvoiceService;
use Prisma\Sif\Tests\Support\Assert;

/** No database or emission: exercise the real service's input boundary. */
final class UsocEntityInvoiceInputBoundaryTest
{
    public function testExactMoneyAcceptedWithoutRounding(): void
    {
        foreach ([
            [120, '120.00'], ['120', '120.00'], ['120.0', '120.00'],
            ['0.01', '0.01'], ['0.29', '0.29'], ['0.58', '0.58'],
            ['1.13', '1.13'], ['19.99', '19.99'],
            ['9999999999.99', '9999999999.99'],
        ] as [$input, $expected]) {
            Assert::same($expected, $this->normalize('positiveMoney', $input));
        }
    }

    public function testSubcentAndExponentMoneyRejected(): void
    {
        foreach (['120.001', '120.000', '0.001', '1.2e2', '10000000000.00'] as $input) {
            $this->assertNormalizationRejected('positiveMoney', $input);
        }
    }

    public function testFloatAndNonScalarMoneyRejected(): void
    {
        foreach ([120.0, 0.29, INF, NAN, true, false, null, [], new \stdClass()] as $input) {
            $this->assertNormalizationRejected('positiveMoney', $input);
        }
        $this->assertNormalizationRejected('positiveMoney', new class implements \Stringable {
            public function __toString(): string { return '120.00'; }
        });
    }

    public function testExistingPositiveShareRequirementPreserved(): void
    {
        foreach ([0, '0', '0.00', '-0.00', '-1.00', '120,00', '', 'abc'] as $input) {
            $this->assertNormalizationRejected('positiveMoney', $input);
        }
    }

    public function testExactPositiveIdentifiersAccepted(): void
    {
        foreach ([1, '1', 880, '880', PHP_INT_MAX, (string) PHP_INT_MAX] as $input) {
            Assert::same((int) $input, $this->normalize('positiveInt', $input));
        }
    }

    public function testLossyIdentifiersRejected(): void
    {
        foreach (['1.9', '1e2', '1.0', '+1', '01', 1.0, (string) PHP_INT_MAX . '0'] as $input) {
            $this->assertNormalizationRejected('positiveInt', $input);
        }
    }

    public function testNonPositiveAndNonScalarIdentifiersRejected(): void
    {
        foreach ([0, '0', -1, '-1', true, false, null, [], new \stdClass(), ''] as $input) {
            $this->assertNormalizationRejected('positiveInt', $input);
        }
    }

    public function testBothMoneyInputsFailBeforeAnyRepositoryAccess(): void
    {
        foreach (['student_amount', 'amount'] as $field) {
            foreach (['120.001', '120.000', '0.001', '1.2e2', 120.0, '10000000000.00'] as $input) {
                $this->assertPublicBoundaryRejected($field, $input);
            }
        }
    }

    public function testBothIdentifiersFailBeforeAnyRepositoryAccess(): void
    {
        foreach (['idpag', 'id_insc'] as $field) {
            foreach (['1.9', '1e2', '1.0', 1.0, true, (string) PHP_INT_MAX . '0'] as $input) {
                $this->assertPublicBoundaryRejected($field, $input);
            }
        }
    }

    public function testMissingBillingStillFailsBeforeAnyRepositoryAccess(): void
    {
        $this->assertPublicBoundaryRejected('billing', []);
    }

    private function service(): UsocEntityInvoiceService
    {
        // Deliberately uninitialized collaborators: any attempted repository
        // access raises Error, NOT the expected SifException(422).
        return (new \ReflectionClass(UsocEntityInvoiceService::class))->newInstanceWithoutConstructor();
    }

    private function normalize(string $method, mixed $input): mixed
    {
        return (new \ReflectionMethod(UsocEntityInvoiceService::class, $method))
            ->invoke($this->service(), $input, 'Invalid fixture input');
    }

    private function assertNormalizationRejected(string $method, mixed $input): void
    {
        Assert::throws(SifException::class, fn () => $this->normalize($method, $input), 422);
    }

    private function assertPublicBoundaryRejected(string $field, mixed $input): void
    {
        $payload = [
            'idpag' => '800', 'id_insc' => '880',
            'student_amount' => '75.00', 'amount' => '25.00',
            'student_invoice_uuid' => '00000000-0000-4000-8000-000000000001',
            'billing' => ['name' => 'Synthetic USOC entity', 'nif' => 'TEST-ONLY'],
        ];
        $payload[$field] = $input;
        $db = new class extends \PDO {
            public function __construct() {} // No connection, SQL or transaction.
        };
        Assert::throws(SifException::class, fn () => $this->service()
            ->issueEntityFromExplicitInput($db, $db, $payload), 422);
    }
}
