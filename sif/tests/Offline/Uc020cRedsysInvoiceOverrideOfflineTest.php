<?php
declare(strict_types=1);

// Real RedsysCourseInvoiceService with isolated fake repositories/builders;
// no real Redsys notification, bank account, HTTP, SQL, fiscal invoice or AEAT.
namespace Prisma\Sif\Repository {
    class RedsysNotificationRepository {
        public array $notification = ['STATUS' => 'VALIDATED', 'IDPAG' => '8123', 'IMPORT' => '80.00'];
        public int $reads = 0;
        public function findByDsOrder(\PDO $db, string $dsOrder): ?array {
            ++$this->reads;
            if ($dsOrder !== 'TEST-ORDER') throw new \LogicException('Unexpected synthetic order');
            return $this->notification;
        }
    }
    class LegacyCourseSnapshotRepository {
        public array $snapshot = [];
        public int $reads = 0;
        public function loadByIdpag(\PDO $db, int $idpag, mixed $amount): array {
            ++$this->reads;
            if ($idpag !== 8123 || $amount !== '80.00') {
                throw new \LogicException('Unexpected synthetic course IDPAG/amount');
            }
            return $this->snapshot;
        }
    }
}
namespace Prisma\Sif\Service {
    class LegacyCourseInvoicePayloadBuilder {
        public int $builds = 0;
        public ?array $lastDiscount = null;
        public function build(array $snapshot): array {
            ++$this->builds;
            $this->lastDiscount = $snapshot['discount'] ?? null;
            return ['relations' => [['source_type' => 'INSCRIPCIO', 'source_id' => 91]]];
        }
    }
    class RedsysInvoicePayloadBuilder {
        public int $builds = 0;
        public function buildFromValidatedNotification(\PDO $db, string $order, array $payload): array {
            ++$this->builds;
            return $payload + ['payment' => ['amount' => '80.00']];
        }
    }
    class InvoiceService {
        public int $issues = 0;
        public function issueInvoice(array $payload): array {
            ++$this->issues;
            return ['fake_invoice' => true]; // no fiscal records created
        }
    }
}
namespace {
    require_once dirname(__DIR__, 2) . '/src/Exception/SifException.php';
    require_once dirname(__DIR__, 2) . '/src/Service/RedsysIntentHandler.php';
    require_once dirname(__DIR__, 2) . '/src/Service/RedsysCourseReceiptIssuer.php';
    require_once dirname(__DIR__, 2) . '/src/Service/TemporalCourseDiscountOverrideGuard.php';
    require_once dirname(__DIR__, 2) . '/src/Service/RedsysCourseInvoiceService.php';

    use Prisma\Sif\Exception\SifException;
    use Prisma\Sif\Repository\RedsysNotificationRepository;
    use Prisma\Sif\Repository\LegacyCourseSnapshotRepository;
    use Prisma\Sif\Service\LegacyCourseInvoicePayloadBuilder;
    use Prisma\Sif\Service\RedsysInvoicePayloadBuilder;
    use Prisma\Sif\Service\InvoiceService;
    use Prisma\Sif\Service\RedsysCourseInvoiceService;

    final class Uc020cNoRedsysDb extends \PDO { public function __construct() {} }
    $notifications = new RedsysNotificationRepository();
    $course = new LegacyCourseSnapshotRepository();
    $coursePayload = new LegacyCourseInvoicePayloadBuilder();
    $redsysPayload = new RedsysInvoicePayloadBuilder();
    $issuer = new InvoiceService();
    $service = new RedsysCourseInvoiceService(
        $notifications, $course, $coursePayload, $redsysPayload, $issuer
    );
    $sif = new Uc020cNoRedsysDb();
    $web = new Uc020cNoRedsysDb();
    $claim = ['origin' => 'CODI_PROMO', 'amount' => '0.00'];
    $frozen = ['origin' => 'PROMOCIO_TEMPORAL', 'base' => '100.00', 'amount' => '20.00'];
    $count = 0;
    $eq = static function (mixed $actual, mixed $expected, string $label) use (&$count): void {
        if ($actual !== $expected) throw new \LogicException('UC020c Redsys: ' . $label);
        ++$count;
    };
    $course->snapshot = ['inscription' => ['TIPUS_DESC' => 20], 'discount' => $frozen];
    try {
        $service->issueFromValidatedNotification($sif, $web, 'TEST-ORDER', $claim);
        throw new \LogicException('Altered temporal discount reached the invoice builder');
    } catch (SifException $e) {
        $eq($e->getCode(), 409, 'override rejected');
    }
    $eq($coursePayload->builds, 0, 'gross/discount builder untouched');
    $eq($redsysPayload->builds, 0, 'Redsys invoice mapper untouched');
    $eq($issuer->issues, 0, 'no fake invoice on forged override');

    $result = $service->issueFromValidatedNotification($sif, $web, 'TEST-ORDER', null);
    $eq($result['fake_invoice'], true, 'original frozen amount follows legacy route');
    $eq($coursePayload->lastDiscount, $frozen, 'immutable discount preserved in invoice builder');
    $eq($issuer->issues, 1, 'only legitimate route reaches fake issuer');

    $course->snapshot = ['inscription' => ['TIPUS_DESC' => 0]];
    $service->issueFromValidatedNotification($sif, $web, 'TEST-ORDER', $claim);
    $eq($coursePayload->lastDiscount, $claim, 'non-temporal explicit discount compatible');
    $eq($issuer->issues, 2, 'pre-existing non-temporal path reaches fake issuer');

    $course->snapshot = ['inscription' => ['TIPUS_DESC' => 15]];
    try {
        $service->issueFromValidatedNotification($sif, $web, 'TEST-ORDER', []);
        throw new \LogicException('Missing frozen temporal discount bypassed guard');
    } catch (SifException $e) {
        $eq($e->getCode(), 409, 'type 15 remains fail-closed');
    }
    $eq($issuer->issues, 2, 'no fake invoice for missing temporal proof override');

    $notifications->notification = ['STATUS'=>'PENDING','IDPAG'=>'8123','IMPORT'=>'80.00'];
    try {
        $service->issueFromValidatedNotification($sif, $web, 'TEST-ORDER', null);
        throw new \LogicException('Unvalidated synthetic notification accepted');
    } catch (SifException $e) {
        $eq($e->getCode(), 409, 'bank notification status preserved');
    }
    $eq($issuer->issues, 2, 'no fake invoice on pending bank notification');
    echo "UC-020c RedsysCourseInvoiceService override ordering: {$count} PASS (fake issuer, no DB)\n";
}
