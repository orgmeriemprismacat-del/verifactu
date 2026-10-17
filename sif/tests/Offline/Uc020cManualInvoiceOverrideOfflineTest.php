<?php
declare(strict_types=1);

// Isolated actual ManualCourseInvoiceService with fake dependencies.
// No SIF DB, no legacy DB, no fiscal issuance and no external network.
namespace Prisma\Sif\Repository {
    class LegacyCourseSnapshotRepository {
        public array $snapshot = [];
        public int $reads = 0;
        public function loadByIdpag(\PDO $db, int $idpag, mixed $amount): array {
            ++$this->reads;
            if ($idpag !== 8123 || (string) $amount !== '80.00') {
                throw new \LogicException('Unexpected manual fixture request');
            }
            return $this->snapshot;
        }
    }
}
namespace Prisma\Sif\Service {
    class ManualCourseInvoicePayloadBuilder {
        public int $builds = 0;
        public ?array $lastDiscount = null;
        public function buildFromSnapshot(array $snapshot, array $input): array {
            ++$this->builds;
            $this->lastDiscount = $snapshot['discount'] ?? null;
            return ['relations' => [['source_type' => 'INSCRIPCIO', 'source_id' => 91]],
                'payment' => ['amount' => '80.00']];
        }
    }
    class InvoiceService {
        public int $issues = 0;
        public function issueInvoice(array $payload): array {
            ++$this->issues;
            return ['fake_invoice' => true]; // not a real fiscal or persisted invoice
        }
    }
}
namespace {
    require_once dirname(__DIR__, 2) . '/src/Exception/SifException.php';
    require_once dirname(__DIR__, 2) . '/src/Service/TemporalCourseDiscountOverrideGuard.php';
    require_once dirname(__DIR__, 2) . '/src/Service/TemporalCourseManualAmountGuard.php';
    require_once dirname(__DIR__, 2) . '/src/Service/ManualCourseInvoiceService.php';

    use Prisma\Sif\Exception\SifException;
    use Prisma\Sif\Repository\LegacyCourseSnapshotRepository;
    use Prisma\Sif\Service\ManualCourseInvoicePayloadBuilder;
    use Prisma\Sif\Service\InvoiceService;
    use Prisma\Sif\Service\ManualCourseInvoiceService;

    class Uc020cNoDbPdo extends \PDO { public function __construct() {} }
    $repo = new LegacyCourseSnapshotRepository();
    $builder = new ManualCourseInvoicePayloadBuilder();
    $issuer = new InvoiceService();
    $service = new ManualCourseInvoiceService($repo, $builder, $issuer);
    $db = new Uc020cNoDbPdo();
    $input = ['amount' => '80.00'];
    $claimed = ['origin' => 'CODI_PROMO', 'amount' => '0.00'];
    $frozen = ['origin' => 'PROMOCIO_TEMPORAL', 'base' => '100.00', 'amount' => '20.00'];
    $checks = 0;
    $eq = static function (mixed $actual, mixed $expected, string $label) use (&$checks): void {
        if ($actual !== $expected) throw new \LogicException('UC020c manual: ' . $label);
        ++$checks;
    };
    $repo->snapshot = ['inscription' => ['TIPUS_DESC' => 20], 'discount' => $frozen];
    try {
        $service->issueFromLegacyCoursePayment($db, 8123, $input, $claimed);
        throw new \LogicException('UC020c manual did not reject altered temporal discount');
    } catch (SifException $e) {
        $eq($e->getCode(), 409, 'override rejected before issuing');
    }
    $eq($builder->builds, 0, 'builder not reached on override');
    $eq($issuer->issues, 0, 'invoice writer not reached on override');

    $result = $service->issueFromLegacyCoursePayment($db, 8123, $input, null);
    $eq($result['fake_invoice'], true, 'normal frozen temporal path accepted');
    $eq($builder->lastDiscount, $frozen, 'frozen discount preserved unchanged');
    $eq($issuer->issues, 1, 'fake issuer reached only on authorized path');

    foreach (['80.001', '8e1', '080.00'] as $badAmount) {
        try {
            $service->issueFromLegacyCoursePayment(
                $db, 8123, ['amount' => $badAmount], null
            );
            throw new \LogicException('UC020c manual silently rounded ' . $badAmount);
        } catch (SifException $e) {
            $eq($e->getCode(), 409, 'rounded/sub-cent/exponent amount rejected');
        }
        $eq($issuer->issues, 1, 'no fake invoice for invalid exact input');
    }

    $repo->snapshot = ['inscription' => ['TIPUS_DESC' => 4], 'discount' => null];
    $service->issueFromLegacyCoursePayment($db, 8123, $input, $claimed);
    $eq($builder->lastDiscount, $claimed, 'legacy non-temporal override remains allowed');
    $eq($issuer->issues, 2, 'old non-temporal path still reaches fake issuer');

    $repo->snapshot = ['inscription' => ['TIPUS_DESC' => 15]];
    try {
        $service->issueFromLegacyCoursePayment($db, 8123, $input, []);
        throw new \LogicException('UC020c manual missing frozen discount unexpectedly accepted');
    } catch (SifException $e) {
        $eq($e->getCode(), 409, 'type 15 rejects override even if proof omitted');
    }
    $eq($issuer->issues, 2, 'no fake invoice after failed type 15');
    echo "UC-020c ManualCourseInvoiceService override ordering: {$checks} PASS (fake issuer, no DB)\n";
}
