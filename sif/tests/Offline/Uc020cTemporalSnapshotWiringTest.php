<?php
declare(strict_types=1);

// Self-contained offline test: invokes the actual WEB proof and PAY/SIF reader.
// PDO is a spy; no MySQL, networking, AEAT, invoices or mutations.
require_once dirname(__DIR__, 2) . '/src/Exception/SifException.php';
require_once dirname(__DIR__, 2) . '/src/Domain/DecimalAmount.php';
require_once dirname(__DIR__, 2) . '/src/Repository/TemporalCourseSnapshotPolicy.php';
require_once dirname(__DIR__, 2) . '/src/Repository/TemporalCourseSnapshotReader.php';
require_once dirname(__DIR__, 2) . '/src/Repository/LegacyCourseSnapshotRepository.php';
require_once dirname(__DIR__, 2) . '/src/Service/FiscalYearResolver.php';
require_once dirname(__DIR__, 2) . '/src/Service/InvoiceDiscountLineSplitter.php';
require_once dirname(__DIR__, 2) . '/src/Service/CourseInstallmentDiscountAllocator.php';
require_once dirname(__DIR__, 2) . '/src/Service/TemporalCourseInvoiceSnapshotGuard.php';
require_once dirname(__DIR__, 2) . '/src/Service/LegacyCourseInvoicePayloadBuilder.php';
require_once dirname(__DIR__, 3) . '/web/inc/CourseTemporalPromotionProof.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\LegacyCourseSnapshotRepository;
use Prisma\Sif\Repository\TemporalCourseSnapshotPolicy;
use Prisma\Sif\Service\LegacyCourseInvoicePayloadBuilder;

$count = 0;
$assert = static function (bool $condition, string $message) use (&$count): void {
    if (!$condition) {
        throw new RuntimeException('UC020C test failed: ' . $message);
    }
    ++$count;
};
$reject = static function (callable $callback, string $message) use (&$count): void {
    try {
        $callback();
    } catch (SifException $error) {
        if ($error->getCode() !== 409) {
            throw new RuntimeException('Unexpected status ' . $error->getCode() . ': ' . $message);
        }
        ++$count;
        return;
    }
    throw new RuntimeException('Expected fail-closed: ' . $message);
};

$catalogueRow = [
    'ID' => '33', 'ID_PREU' => '4', 'TIPUS' => '20', 'CURS' => 'ABC',
    'MES' => 'OCT', 'START_EPOCH' => '100', 'END_EPOCH' => '300',
    'PERCENTATGE' => '20', 'PREU' => '80.00',
];
$proof = CourseTemporalPromotionProof::fromSelectedRow(
    $catalogueRow, 4, 'ABC', '30', 'OCT', '100.00', 200
);
$row = [
    'IDPAG' => '8123', 'ID_PREU' => '4', 'TIPUS' => '20',
    'DESCOMPTE_ID' => (string) $proof['discount_id'],
    'CURS_SCOPE' => (string) $proof['course_scope'],
    'MES_SCOPE' => (string) $proof['edition_scope'],
    'ENROLLMENT_COURSE_CODE' => (string) $proof['enrollment_course_code'],
    'ENROLLMENT_HOURS' => (string) $proof['enrollment_hours'],
    'ENROLLMENT_EDITION' => (string) $proof['enrollment_edition'],
    'RULE_VALID_FROM_EPOCH' => (string) $proof['valid_from_epoch'],
    'RULE_VALID_TO_EPOCH' => (string) $proof['valid_to_epoch'],
    'RULE_EVALUATED_AT_EPOCH' => (string) $proof['evaluated_at_epoch'],
    'PERCENTATGE' => '20', 'BASE_AMOUNT' => '100.00',
    'DISCOUNT_AMOUNT' => '20.00', 'NET_AMOUNT' => '80.00',
    'RULE_FINGERPRINT' => $proof['rule_fingerprint'],
];
$inscription = [
    'ID' => 91, 'ANY' => 2026, 'MES' => 'OCT', 'CURS' => 'ABC',
    'TIPUS_DESC' => 20, 'A_PAGAR' => '80.00',
    'NOM' => 'Persona', 'COGNOMS' => 'Prova', 'DNI' => '12345678Z',
    'CORREU' => 'test@example.invalid', 'ADRECA' => 'Carrer de prova 1',
    'Codi_Postal' => '08001', 'Poblacio' => 'Barcelona',
];
$course = ['ID_PREU' => 4, 'HORES' => '30', 'NOM_CURS' => 'Prova'];
$discount = TemporalCourseSnapshotPolicy::fromRow($row, $inscription, $course, 8123);
$assert($discount['origin'] === 'PROMOCIO_TEMPORAL', 'origin');
$assert($discount['base'] === '100.00', 'base');
$assert($discount['amount'] === '20.00', 'discount');
$assert($discount['pct'] === 20, 'percent');
$assert($discount['id'] === 33 && $discount['code'] === null, 'source identity, no coupon');
$laterCourse = array_replace($course, ['ID_PREU' => 19, 'HORES' => '60']);
$assert(TemporalCourseSnapshotPolicy::fromRow($row, $inscription, $laterCourse, 8123) === $discount,
    'later course catalogue changes cannot change a frozen commercial decision');

$percent25Proof = CourseTemporalPromotionProof::fromSelectedRow(
    array_replace($catalogueRow, ['PERCENTATGE' => '25', 'PREU' => '75.00']),
    4, 'ABC', '30', 'OCT', '100.00', 200
);
$percent25Row = array_replace($row, [
    'PERCENTATGE' => '25', 'NET_AMOUNT' => '75.00',
    'DISCOUNT_AMOUNT' => '25.00', 'RULE_FINGERPRINT' => $percent25Proof['rule_fingerprint'],
]);
$percent25Inscription = array_replace($inscription, ['A_PAGAR' => '75.00']);
$percent25 = TemporalCourseSnapshotPolicy::fromRow($percent25Row, $percent25Inscription, $course, 8123);
$assert($percent25['mode'] === 'PERCENT' && $percent25['pct'] === 25,
    'percentage always applied to original tariff');

foreach ([
    'wrong IDPAG' => [array_replace($row, ['IDPAG' => '8124']), $inscription, $course, 8123],
    'wrong tariff' => [array_replace($row, ['ID_PREU' => '5']), $inscription, $course, 8123],
    'wrong discount type' => [array_replace($row, ['TIPUS' => '21']), $inscription, $course, 8123],
    'stale enrollment net' => [$row, array_replace($inscription, ['A_PAGAR' => '81.00']), $course, 8123],
    'changed catalogue ID' => [array_replace($row, ['DESCOMPTE_ID' => '34']), $inscription, $course, 8123],
    'changed expiry' => [array_replace($row, ['RULE_VALID_TO_EPOCH' => '301']), $inscription, $course, 8123],
    'expiry before evaluation' => [array_replace($row, ['RULE_VALID_TO_EPOCH' => '199']), $inscription, $course, 8123],
    'changed scope' => [array_replace($row, ['CURS_SCOPE' => 'XYZ']), $inscription, $course, 8123],
    'changed original course' => [array_replace($row, ['ENROLLMENT_COURSE_CODE' => 'XYZ']), $inscription, $course, 8123],
    'changed original edition' => [array_replace($row, ['ENROLLMENT_EDITION' => 'NOV']), $inscription, $course, 8123],
    'empty original hours' => [array_replace($row, ['ENROLLMENT_HOURS' => '']), $inscription, $course, 8123],
    'changed percent' => [array_replace($row, ['PERCENTATGE' => '21']), $inscription, $course, 8123],
    'zero percent invalid' => [array_replace($row, ['PERCENTATGE' => '0']), $inscription, $course, 8123],
    'changed net' => [array_replace($row, ['NET_AMOUNT' => '79.00']), $inscription, $course, 8123],
    'invalid amount' => [array_replace($row, ['DISCOUNT_AMOUNT' => '20.001']), $inscription, $course, 8123],
    'hash corrupt' => [array_replace($row, ['RULE_FINGERPRINT' => str_repeat('0', 64)]), $inscription, $course, 8123],
] as $label => [$changedRow, $changedInscription, $changedCourse, $idpag]) {
    $reject(static fn() => TemporalCourseSnapshotPolicy::fromRow(
        $changedRow, $changedInscription, $changedCourse, $idpag
    ), $label);
}

final class Uc020cSpyPdo extends PDO
{
    public array $sql = [];
    public function __construct(private array $rows) {}
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        $this->sql[] = $query;
        return new Uc020cSpyStatement($this);
    }
    public function next(): mixed
    {
        return array_shift($this->rows);
    }
}
final class Uc020cSpyStatement extends PDOStatement
{
    public function __construct(private Uc020cSpyPdo $db) {}
    public function execute(?array $params = null): bool { return true; }
    public function fetch(int $mode = PDO::FETCH_DEFAULT, int $cursorOrientation = PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed
    {
        return $this->db->next();
    }
}
$repo = new LegacyCourseSnapshotRepository();
putenv('SIF_COURSE_PROMOTIONAL_SNAPSHOT_READ_ENABLED=1');
putenv('SIF_COURSE_TEMPORAL_SNAPSHOT_READ_ENABLED=1');
$db = new Uc020cSpyPdo([$inscription, $course, $row]);
$snapshot = $repo->loadByIdpag($db, 8123, '80.00');
$assert($snapshot['discount']['origin'] === 'PROMOCIO_TEMPORAL', 'repository source');
$assert($snapshot['discount']['amount'] === '20.00', 'repository reduction');
$assert(count($db->sql) === 3, 'reads inscription, course and snapshot only');
$assert(str_contains($db->sql[2], 'course_enrollment_temporal_snapshot'), 'immutable snapshot query');
$assert(!str_contains(implode(' ', $db->sql), 'FROM descomptes'), 'no mutable catalogue query');
$payload = (new LegacyCourseInvoicePayloadBuilder())->build($snapshot);
$assert(count($payload['lines']) === 2, 'one course and one negative discount line');
$assert($payload['lines'][0]['total'] === '100.00', 'gross course line');
$assert($payload['lines'][1]['total'] === '-20.00', 'separate discount line');
$assert($payload['lines'][1]['discount_origin'] === 'PROMOCIO_TEMPORAL', 'fiscal origin');
$assert($payload['totals']['total'] === '80.00', 'fiscal header remains net');
$partialSumGross = 0;
$partialSumReduction = 0;
foreach ([['40.00', '0.00'], ['40.00', '40.00']] as [$amountPaid, $previouslyCovered]) {
    $fractionSnapshot = $snapshot;
    $fractionSnapshot['payment'] = [
        'amount' => $amountPaid,
        'contract_total' => '80.00',
        'paid_before' => $previouslyCovered,
    ];
    $partial = (new LegacyCourseInvoicePayloadBuilder())->build($fractionSnapshot);
    $assert(count($partial['lines']) === 2, 'fraction retains two separate lines');
    $assert($partial['totals']['total'] === $amountPaid, 'fraction invoice matches confirmed receipt');
    // Tests must also use exact cents rather than binary floating point.
    [$grossEuro, $grossCent] = explode('.', $partial['lines'][0]['total']);
    [$redEuro, $redCent] = explode('.', substr($partial['lines'][1]['total'], 1));
    $partialSumGross += ((int) $grossEuro * 100) + (int) $grossCent;
    $partialSumReduction += ((int) $redEuro * 100) + (int) $redCent;
}
$assert($partialSumGross === 10000 && $partialSumReduction === 2000,
    'installments sum to original contract gross and one total discount');
$reject(static fn() => $repo->loadByIdpag(
    new Uc020cSpyPdo([$inscription, $course, false]), 8123, '80.00'
), 'missing temporal snapshot');
$reject(static fn() => $repo->loadByIdpag(
    new Uc020cSpyPdo([$inscription, $course, $row, $row]), 8123, '80.00'
), 'duplicate temporal snapshots are never silently selected');
putenv('SIF_COURSE_TEMPORAL_SNAPSHOT_READ_ENABLED=0');
$reject(static fn() => $repo->loadByIdpag(
    new Uc020cSpyPdo([$inscription, $course, $row]), 8123, '80.00'
), 'independent temporal flag OFF must block after generic coupon reader enabled');
putenv('SIF_COURSE_TEMPORAL_SNAPSHOT_READ_ENABLED=1');
putenv('SIF_COURSE_PROMOTIONAL_SNAPSHOT_READ_ENABLED=0');
$reject(static fn() => $repo->loadByIdpag(
    new Uc020cSpyPdo([$inscription, $course, $row]), 8123, '80.00'
), 'disabled SIF flag must not issue NET-only');
putenv('SIF_COURSE_PROMOTIONAL_SNAPSHOT_READ_ENABLED');
putenv('SIF_COURSE_TEMPORAL_SNAPSHOT_READ_ENABLED');

echo "UC-020c WEB-proof/PAY-SIF-reader offline: {$count} checks PASS (no MySQL/E2E)\n";
