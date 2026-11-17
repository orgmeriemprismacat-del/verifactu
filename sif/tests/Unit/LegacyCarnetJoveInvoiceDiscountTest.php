<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\LegacyCourseSnapshotRepository;
use Prisma\Sif\Service\InvoicePayloadValidator;
use Prisma\Sif\Service\LegacyCourseInvoicePayloadBuilder;
use Prisma\Sif\Tests\Support\Assert;

/**
 * No database, TPV or external Carnet Jove provider is contacted.
 * The reader is fed WEB-like persisted rows, not browser price claims.
 */
final class LegacyCarnetJoveInvoiceDiscountTest
{
    public function testFullPaymentHasOriginalCoursePriceAndCarnetJoveDiscountLines(): void
    {
        $db = $this->fixture();
        $snapshot = (new LegacyCourseSnapshotRepository())->loadByIdpag($db, 900, '58.00');
        Assert::same('CARNET_JOVE', $snapshot['discount']['origin']);
        Assert::same('80.00', $snapshot['discount']['base']);
        Assert::same('22.00', $snapshot['discount']['amount']);

        $invoice = (new LegacyCourseInvoicePayloadBuilder())->build($snapshot);
        (new InvoicePayloadValidator())->validate($invoice);

        Assert::same(2, count($invoice['lines']));
        Assert::same('80.00', $invoice['lines'][0]['total']);
        Assert::same('Descompte Carnet Jove', $invoice['lines'][1]['concept']);
        Assert::same('-22.00', $invoice['lines'][1]['total']);
        Assert::same('22.00', $invoice['lines'][1]['discount_amount']);
        Assert::same('80.00', $invoice['totals']['import_base']);
        Assert::same('22.00', $invoice['totals']['discount']);
        Assert::same('58.00', $invoice['totals']['total']);
        Assert::same('E1', $invoice['lines'][1]['exemption_reason']);
        Assert::same('2026-11-17 10:00:00', $snapshot['discount']['price_source']['evaluated_at']);
        Assert::stringContainsString('TIPUS = 2', implode("\n", $db->queries));
    }

    public function testFractionalReceiptsAllocateTheOriginalDiscountOnlyOnce(): void
    {
        $snapshot = (new LegacyCourseSnapshotRepository())->loadByIdpag($this->fixture(), 900, '29.00');
        $snapshot['payment']['contract_total'] = '58.00';
        $snapshot['payment']['paid_before'] = '0.00';
        $first = (new LegacyCourseInvoicePayloadBuilder())->build($snapshot);
        (new InvoicePayloadValidator())->validate($first);

        $snapshot['payment']['paid_before'] = '29.00';
        $second = (new LegacyCourseInvoicePayloadBuilder())->build($snapshot);
        (new InvoicePayloadValidator())->validate($second);

        foreach ([$first, $second] as $invoice) {
            Assert::same(2, count($invoice['lines']));
            Assert::same('40.00', $invoice['lines'][0]['total']);
            Assert::same('-11.00', $invoice['lines'][1]['total']);
            Assert::same('29.00', $invoice['totals']['total']);
        }
        Assert::same('58.00', $first['totals']['total']);
        // Each of the two NET receipts is 29.00, not the original contract.
        Assert::same(2200,
            (int) round((float) $first['totals']['discount'] * 100)
            + (int) round((float) $second['totals']['discount'] * 100));
    }

    public function testHistoricalPriceDriftBlocksIssuance(): void
    {
        $db = $this->fixture();
        $db->discountRows = [['PREU' => '57.00']];
        Assert::throws(SifException::class, static function () use ($db): void {
            (new LegacyCourseSnapshotRepository())->loadByIdpag($db, 900, '58.00');
        }, 409);
    }

    public function testMissingOrAmbiguousHistoricalTariffBlocksIssuance(): void
    {
        $missing = $this->fixture();
        $missing->discountRows = [];
        Assert::throws(SifException::class, static function () use ($missing): void {
            (new LegacyCourseSnapshotRepository())->loadByIdpag($missing, 900, '58.00');
        }, 409);

        $ambiguous = $this->fixture();
        $ambiguous->baseRows = [['IMPORT' => '80.00'], ['IMPORT' => '80.00']];
        Assert::throws(SifException::class, static function () use ($ambiguous): void {
            (new LegacyCourseSnapshotRepository())->loadByIdpag($ambiguous, 900, '58.00');
        }, 409);
    }

    public function testUnapprovedCarnetJoveCannotBePricedAsApproved(): void
    {
        $db = $this->fixture();
        $db->inscription['VALID_DESC'] = 0;
        Assert::throws(SifException::class, static function () use ($db): void {
            (new LegacyCourseSnapshotRepository())->loadByIdpag($db, 900, '58.00');
        }, 409);
    }

    private function fixture(): CarnetJoveInvoiceFakePdo
    {
        return new CarnetJoveInvoiceFakePdo(
            [
                'ID' => 200, 'IDPAG' => 900, 'ANY' => 2026, 'MES' => '11',
                'CURS' => 'MIC', 'DATA_INSC' => '2026-11-17 10:00:00',
                'TIPUS_DESC' => 2, 'VALID_DESC' => 1,
                'NOM' => 'Persona', 'COGNOMS' => 'Exemple', 'DNI' => '12345678Z',
                'CORREU' => 'test@example.test', 'ADRECA' => 'Carrer Fictici 1',
                'Codi_Postal' => '08001', 'Poblacio' => 'Barcelona',
                'A_PAGAR' => '58.00', 'PAGAMENT' => '0.00', 'FRACCIONAT' => 1,
                'INSC CURS' => '1', 'FACTURA_RELACIONADA' => null,
            ],
            [
                'NOM_CURS' => 'Microhabilitats Comunicatives',
                'DATAI' => '2026-12-01', 'DATAF' => '2027-01-12',
                'HORES' => '30', 'ID_PREU' => 5,
            ],
            [['IMPORT' => '80.00']],
            [['PREU' => '58.00']]
        );
    }
}

final class CarnetJoveInvoiceFakePdo extends \PDO
{
    public array $queries = [];

    public function __construct(
        public array $inscription,
        public array $course,
        public array $baseRows,
        public array $discountRows
    ) {
    }

    public function prepare(string $query, array $options = []): \PDOStatement|false
    {
        $this->queries[] = $query;
        if (str_contains($query, 'FROM inscripcions')) $type = 'inscription';
        elseif (str_contains($query, 'FROM curs')) $type = 'course';
        elseif (str_contains($query, 'FROM preu')) $type = 'base';
        elseif (str_contains($query, 'FROM descomptes')) $type = 'discount';
        elseif (str_contains($query, 'FROM course_enrollment_pricing_snapshot')) $type = 'promo';
        else throw new \RuntimeException('Unexpected SQL in Carnet Jove invoice fixture');
        return new CarnetJoveInvoiceFakeStatement($this, $type);
    }

    public function fetchRow(string $type): mixed
    {
        return match ($type) {
            'inscription' => $this->inscription,
            'course' => $this->course,
            default => false,
        };
    }

    public function fetchRows(string $type): array
    {
        return match ($type) {
            'base' => $this->baseRows,
            'discount' => $this->discountRows,
            default => [],
        };
    }
}

final class CarnetJoveInvoiceFakeStatement extends \PDOStatement
{
    public function __construct(private CarnetJoveInvoiceFakePdo $db, private string $type)
    {
    }

    public function execute(?array $params = null): bool
    {
        return true;
    }

    public function fetch(
        int $mode = \PDO::FETCH_DEFAULT,
        int $cursorOrientation = \PDO::FETCH_ORI_NEXT,
        int $cursorOffset = 0
    ): mixed {
        return $this->db->fetchRow($this->type);
    }

    public function fetchAll(int $mode = \PDO::FETCH_DEFAULT, mixed ...$args): array
    {
        return $this->db->fetchRows($this->type);
    }
}
