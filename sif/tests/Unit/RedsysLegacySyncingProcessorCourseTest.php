<?php

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Repository\LegacySyncRepository;
use Prisma\Sif\Service\CourseLegacyPaymentSyncService;
use Prisma\Sif\Service\LegacySyncService;
use Prisma\Sif\Service\RedsysJobProcessor;
use Prisma\Sif\Service\RedsysLegacySyncingProcessor;
use Prisma\Sif\Tests\Support\Assert;

final class RedsysLegacySyncingProcessorCourseTest
{
    public function testCourseJobProjectsConfirmedPaymentToLegacy(): void
    {
        $previousUc047 = getenv('SIF_UC047_WEB_WRITE_ENABLED');
        putenv('SIF_UC047_WEB_WRITE_ENABLED=1');
        try {
        $sif = new RedsysLegacySyncingProcessorSifPdo('95.50');
        $legacy = new RedsysLegacySyncingProcessorLegacyPdo('95.50');
        $inner = new RedsysLegacySyncingProcessorInner();
        $summaryWriter = new RedsysLegacySyncingProcessorLegacyPdo('95.50');

        $processor = new RedsysLegacySyncingProcessor(
            $inner,
            $legacy,
            new LegacySyncService(new LegacySyncRepository()),
            new CourseLegacyPaymentSyncService(),
            null,
            $summaryWriter
        );

        $job = [
            'SOURCE_TYPE' => 'CURS',
            'SNAPSHOT_JSON' => json_encode([
                'inscription' => ['ID' => 410, 'IDPAG' => 400],
                'payment' => ['idpag' => 400, 'amount' => '95.50'],
            ], JSON_UNESCAPED_SLASHES),
        ];

        $result = $processor->process($sif, $job);

        Assert::same(true, $result['legacy_sync_executed']);
        Assert::same('95.50', $result['legacy_payment_sync']['projected_payment']);
        Assert::same('PAID', $result['legacy_payment_sync']['status']);
        Assert::same('95.50', $legacy->updatedPayment);
        Assert::same(null, $summaryWriter->updatedPayment);
        Assert::same('VERIFIED', $result['legacy_summary_projection']['status']);
        Assert::same('PAID', $result['legacy_summary_projection']['invoices'][0]['estat_cobrament']);
        } finally {
            if ($previousUc047 === false) putenv('SIF_UC047_WEB_WRITE_ENABLED');
            else putenv('SIF_UC047_WEB_WRITE_ENABLED=' . $previousUc047);
        }
    }
}

final class RedsysLegacySyncingProcessorInner implements RedsysJobProcessor
{
    public function process(\PDO $sifDb, array $job): array
    {
        return [
            'ok' => true,
            'uuid_factura' => '11111111-1111-4111-8111-111111111111',
            'num_visible' => 'A2026/000001',
            'uuid_payment' => '22222222-2222-4222-8222-222222222222',
        ];
    }
}

final class RedsysLegacySyncingProcessorSifPdo extends \Prisma\Sif\Tests\Support\Uc047JournalPdo
{
    public function __construct(private string $sum) {
        parent::__construct();
        $this->invoice['NUM_VISIBLE'] = 'A2026/000001';
        $this->sources = [['SOURCE_TYPE'=>'INSCRIPCIO', 'SOURCE_ID'=>'410', 'FACTURA_RELACIONADA'=>null]];
    }
    public function prepare(string $query, array $options = []): \PDOStatement|false {
        if (str_contains($query, 'SELECT COALESCE(SUM')) return new RedsysLegacySyncingProcessorSifStatement($this->sum);
        return parent::prepare($query, $options);
    }
}

final class RedsysLegacySyncingProcessorSifStatement extends \PDOStatement
{
    public function __construct(private string $sum) {}
    public function execute(?array $params = null): bool { return true; }
    public function fetchColumn(int $column = 0): mixed { return $this->sum; }
}

final class RedsysLegacySyncingProcessorLegacyPdo extends \Prisma\Sif\Tests\Support\Uc047WebPdo
{
    public function __construct(string $total) {
        parent::__construct([410 => ['IDPAG'=>400, 'A_PAGAR'=>$total, 'PAGAMENT'=>'0.00', 'FRACCIO'=>'',
            'INSC CURS'=>'0', 'FACTURA_RELACIONADA'=>null, 'OBSERVACIONS'=>'']]);
    }
}
