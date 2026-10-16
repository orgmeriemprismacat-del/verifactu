<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\UsocAffiliateDiscountSnapshotReader;

final class Uc019TariffScopePdo extends PDO
{
    public array $queries = [];
    public array $args = [];
    public function __construct(private array $discountRows) {}

    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        if (!str_starts_with($query, 'SELECT ') || str_contains($query, 'UPDATE ') || str_contains($query, 'DELETE ')) {
            throw new RuntimeException('Affiliate reader attempted a non-read query');
        }
        $this->queries[] = $query;
        return new Uc019TariffScopeStmt($this, $query, $this->discountRows);
    }
    public function record(array $args): void { $this->args[] = $args; }
}

final class Uc019TariffScopeStmt extends PDOStatement
{
    private array $visible = [];
    public function __construct(
        private Uc019TariffScopePdo $db,
        private string $query,
        private array $discountRows
    ) {}

    public function execute(?array $params = null): bool
    {
        $this->db->record($params ?? []);
        // Simulate the exact course/edition predicate encoded in the SQL.
        // With a legacy price-only SELECT, mismatched rows remain visible.
        $scoped = str_contains($this->query, 'd.CURS')
            && str_contains($this->query, 'd.MES')
            && is_array($params) && count($params) === 4;
        $this->visible = array_values(array_filter($this->discountRows, static function (array $row) use ($scoped, $params): bool {
            if ($row['price_id'] !== $params[0]) return false;
            if (!$scoped) return true;
            return in_array($row['course_scope'], ['TOTS', $params[1], $params[2]], true)
                && in_array($row['edition_scope'], ['TOTS', $params[3]], true);
        }));
        return true;
    }

    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array
    {
        return array_map(static fn (array $row): array => [
            'BASE_AMOUNT' => $row['base'], 'AFFILIATE_AMOUNT' => $row['net'],
        ], $this->visible);
    }
}

$pass = 0;
$eq = static function (mixed $expected, mixed $actual, string $label) use (&$pass): void {
    if ($expected !== $actual) throw new RuntimeException($label . ': ' . var_export($actual, true));
    ++$pass;
};
$reject = static function (callable $fn, string $label) use (&$pass): void {
    try { $fn(); } catch (SifException $exception) {
        if ($exception->getCode() !== 409) throw new RuntimeException($label . ': expected 409');
        ++$pass;
        return;
    }
    throw new RuntimeException($label . ': expected fail-closed');
};
$inscription = [
    'TIPUS_DESC' => 4, 'VALID_DESC' => 1, 'USOC_PAYMENT_MODEL' => 'AFFILIATE_DISCOUNT',
    'CURS' => 'CURS-ALFA', 'MES' => '10', 'A_PAGAR' => '80.00',
];
$course = ['ID_PREU' => 42, 'HORES' => 20];
$reader = new UsocAffiliateDiscountSnapshotReader();
$validRow = ['price_id' => 42, 'course_scope' => 'CURS-ALFA', 'edition_scope' => '10', 'base' => '100.00', 'net' => '80.00'];
$wrongCourse = $validRow + [];
$wrongCourse['course_scope'] = 'CURS-BETA';
$wrongEdition = $validRow + [];
$wrongEdition['edition_scope'] = '11';
$db = new Uc019TariffScopePdo([$validRow, $wrongCourse, $wrongEdition]);
$result = $reader->load($db, $inscription, $course);
$eq('80.00', $result['net_amount'], 'correct exact scoped tariff');
$eq([[42, 'CURS-ALFA', '20', '10']], $db->args, 'authoritative course and edition binding');
$eq(1, count($db->queries), 'single select');
$eq(true, str_contains($db->queries[0], 'd.CURS') && str_contains($db->queries[0], 'd.MES'), 'SQL course edition predicates');
$db = new Uc019TariffScopePdo([$wrongCourse]);
$reject(static fn () => $reader->load($db, $inscription, $course), 'other course cannot authorize discount');
$db = new Uc019TariffScopePdo([$wrongEdition]);
$reject(static fn () => $reader->load($db, $inscription, $course), 'other edition cannot authorize discount');
$wildcard = $validRow;
$wildcard['course_scope'] = 'TOTS';
$wildcard['edition_scope'] = 'TOTS';
$eq('80.00', $reader->load(new Uc019TariffScopePdo([$wildcard]), $inscription, $course)['net_amount'], 'all-courses all-editions legacy tariff');
$hours = $validRow;
$hours['course_scope'] = '20';
$eq('80.00', $reader->load(new Uc019TariffScopePdo([$hours]), $inscription, $course)['net_amount'], 'hour-specific legacy tariff');
$ambiguous = new Uc019TariffScopePdo([$validRow, $wildcard]);
$reject(static fn () => $reader->load($ambiguous, $inscription, $course), 'ambiguous relevant tariffs');
$missing = $inscription;
$missing['CURS'] = '';
$reject(static fn () => $reader->load(new Uc019TariffScopePdo([$validRow]), $missing, $course), 'missing course fail-closed');
$missing = $inscription;
$missing['MES'] = '';
$reject(static fn () => $reader->load(new Uc019TariffScopePdo([$validRow]), $missing, $course), 'missing edition fail-closed');
$wrong = $inscription;
$wrong['USOC_PAYMENT_MODEL'] = 'ENTITY_FINANCING';
$reject(static fn () => $reader->load(new Uc019TariffScopePdo([$validRow]), $wrong, $course), 'entity-financing excluded');

$zeroPadded = $course;
$zeroPadded['ID_PREU'] = '00042';
$eq(42, $reader->load(new Uc019TariffScopePdo([$validRow]), $inscription, $zeroPadded)['price_id'],
    'legitimate zero padded SQL numeric ID');
foreach (['42garbage', '42.0', '4.2e1', '', '0', '-42', (string) PHP_INT_MAX . '1', 42.0, true] as $badId) {
    $badCourse = $course;
    $badCourse['ID_PREU'] = $badId;
    $reject(static fn () => $reader->load(new Uc019TariffScopePdo([$validRow]), $inscription, $badCourse),
        'noncanonical or saturated price identifier');
}
$maxRow = $validRow;
$maxRow['price_id'] = PHP_INT_MAX;
$maxCourse = $course;
$maxCourse['ID_PREU'] = PHP_INT_MAX;
$eq(PHP_INT_MAX, $reader->load(new Uc019TariffScopePdo([$maxRow]), $inscription, $maxCourse)['price_id'],
    'exact largest representable numeric identifier');
$overflowCourse = $maxCourse;
$overflowCourse['ID_PREU'] = (string) PHP_INT_MAX . '99';
$reject(static fn () => $reader->load(new Uc019TariffScopePdo([$maxRow]), $inscription, $overflowCourse),
    'oversized input must not alias PHP_INT_MAX row');
foreach ([
    ['TIPUS_DESC' => '4malformed'],
    ['VALID_DESC' => '1malformed'],
    ['TIPUS_DESC' => 4.0],
    ['VALID_DESC' => 1.0],
    ['TIPUS_DESC' => '4.0'],
    ['VALID_DESC' => '01e0'],
    ['TIPUS_DESC' => '99999999999999999999999994'],
] as $changes) {
    $bad = array_replace($inscription, $changes);
    $reject(static fn () => $reader->load(new Uc019TariffScopePdo([$validRow]), $bad, $course),
        'legacy discount validation state must be exact');
}
$zeroPaddedState = $inscription;
$zeroPaddedState['TIPUS_DESC'] = '04';
$zeroPaddedState['VALID_DESC'] = '01';
$eq('80.00', $reader->load(new Uc019TariffScopePdo([$validRow]), $zeroPaddedState, $course)['net_amount'],
    'canonical legacy decimal state with zero-padding');


echo "UC019 affiliate tariff scope: {$pass} PASS / 0 FAIL\n";
