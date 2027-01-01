<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\LegacyUsocSnapshotRepository;
use Prisma\Sif\Tests\Support\Assert;

/** Contract tests for the current four-step WEB/quote USOC entity invoice read. */
final class LegacyUsocSnapshotRepositoryTest
{
    private function enrollment(): array
    {
        return [
            'ID' => '101', 'IDPAG' => '201', 'ANY' => '2026',
            'MES' => '10', 'CURS' => 'EX', 'TIPUS_DESC' => '4',
            'VALID_DESC' => '1', 'A_PAGAR' => '10.00',
            'NOM' => 'Nom sintetic', 'COGNOMS' => 'Prova',
            'DNI' => '00000000T',
        ];
    }

    private function quote(): array
    {
        return [
            'ID_INSC' => 101, 'IDPAG' => 201, 'ID_PREU' => 42,
            'COURSE_YEAR' => 2026, 'COURSE_MONTH' => '10', 'COURSE_CODE' => 'EX',
            'CONTRACT_REF' => 'CONVENI-TEST', 'APPROVAL_REF' => 'ACORD-TEST',
            'APPROVED_BY' => 'OPERADOR-SINTETIC',
            'APPROVED_AT' => (new \DateTimeImmutable('-1 day', new \DateTimeZone('UTC')))->format('Y-m-d H:i:s.u'),
            'VALID_UNTIL' => (new \DateTimeImmutable('+1 year', new \DateTimeZone('UTC')))->format('Y-m-d H:i:s.u'),
            'BASE_AMOUNT' => '100.00', 'DISCOUNT_AMOUNT' => '20.00',
            'CONTRACT_AMOUNT' => '80.00', 'STUDENT_AMOUNT' => '10.00',
            'ENTITY_AMOUNT' => '70.00', 'REVOKED_QUOTE_ID' => null,
        ];
    }

    private function db(?array $enrollment = null, ?array $quote = null, string $model = 'ENTITY_FINANCING'): LegacyUsocCurrentSpyPdo
    {
        return new LegacyUsocCurrentSpyPdo(
            $enrollment ?? $this->enrollment(),
            $quote ?? $this->quote(),
            $model
        );
    }

    private function load(LegacyUsocCurrentSpyPdo $db): array
    {
        return (new LegacyUsocSnapshotRepository())->loadByIdpag($db, 201, '10.00', '70.00', 101);
    }

    public function testLoadsValidatedTwoPayerSnapshotWithFourReadQueries(): void
    {
        $db = $this->db();
        $snapshot = $this->load($db);
        Assert::same('ENTITY_FINANCING', $snapshot['usoc_checkout_model']);
        Assert::same(101, $snapshot['inscription']['ID']);
        Assert::same(201, $snapshot['inscription']['IDPAG']);
        Assert::same(4, $snapshot['inscription']['TIPUS_DESC']);
        Assert::same(1, $snapshot['inscription']['VALID_DESC']);
        Assert::same('100.00', $snapshot['usoc']['base_amount']);
        Assert::same('20.00', $snapshot['usoc']['discount_amount']);
        Assert::same('80.00', $snapshot['usoc']['contract_amount']);
        Assert::same('10.00', $snapshot['usoc']['student_amount']);
        Assert::same('70.00', $snapshot['usoc']['entity_amount']);
        Assert::same('10.00', $snapshot['payment']['amount']);
        Assert::same([[201,101],[101,201],[2026,'10','EX'],[101,201,42]], $db->executedParams);
        Assert::same(4, count($db->preparedSql));
    }

    public function testQueriesRequireExactEnrollmentCourseAndNoSharedIdpag(): void
    {
        $db = $this->db();
        $this->load($db);
        Assert::stringContainsString('WHERE IDPAG = ?', $db->preparedSql[0]);
        Assert::stringContainsString('AND ID = ?', $db->preparedSql[0]);
        Assert::stringContainsString('TIPUS_INSC IS NULL', $db->preparedSql[0]);
        Assert::stringContainsString('NOT EXISTS', $db->preparedSql[0]);
        Assert::stringContainsString('other.IDPAG = inscripcions.IDPAG', $db->preparedSql[0]);
        Assert::stringContainsString('FROM curs', $db->preparedSql[2]);
    }

    public function testLeadingZeroSqlIntegersPreserveIdentity(): void
    {
        $enrollment = $this->enrollment();
        foreach (['ID'=>'000101','IDPAG'=>'00201','TIPUS_DESC'=>'04','VALID_DESC'=>'01'] as $field => $value) {
            $enrollment[$field] = $value;
        }
        $snapshot = $this->load($this->db($enrollment));
        Assert::same(101, $snapshot['inscription']['ID']);
        Assert::same(201, $snapshot['inscription']['IDPAG']);
    }

    public function testUnknownAndSharedIdentityRowFailBeforeFurtherReads(): void
    {
        foreach ([['ID'=>'102'], ['IDPAG'=>'202']] as $change) {
            $db = $this->db(array_replace($this->enrollment(), $change));
            Assert::throws(SifException::class, fn() => $this->load($db), 409);
            Assert::same(1, count($db->preparedSql));
        }
    }

    public function testInvalidNumericStatesFailBeforeAnyQuoteRead(): void
    {
        foreach ([['TIPUS_DESC'=>'4.0'], ['VALID_DESC'=>'1e0'], ['TIPUS_DESC'=>4.0],
                  ['VALID_DESC'=>'9223372036854775808']] as $change) {
            $db = $this->db(array_replace($this->enrollment(), $change));
            Assert::throws(SifException::class, fn() => $this->load($db), 422);
            Assert::same(1, count($db->preparedSql));
        }
    }

    public function testInvalidEnrollmentIdentifiersFailBeforeClassifying(): void
    {
        foreach ([['ID'=>'101e0'], ['IDPAG'=>'201.0'], ['ID'=>(string) PHP_INT_MAX . '1']] as $change) {
            $db = $this->db(array_replace($this->enrollment(), $change));
            Assert::throws(SifException::class, fn() => $this->load($db), 422);
            Assert::same(1, count($db->preparedSql));
        }
    }

    public function testDiscountNotValidatedDoesNotCreateDebt(): void
    {
        foreach ([['TIPUS_DESC'=>'3'], ['VALID_DESC'=>'0']] as $change) {
            $db = $this->db(array_replace($this->enrollment(), $change));
            Assert::throws(SifException::class, fn() => $this->load($db), 409);
            Assert::same(1, count($db->preparedSql));
        }
    }

    public function testOrdinaryAffiliateDoesNotCreateEntityInvoice(): void
    {
        $db = $this->db(model:'AFFILIATE_DISCOUNT');
        Assert::throws(SifException::class, fn() => $this->load($db), 409);
        Assert::same(2, count($db->preparedSql));
    }

    public function testExpiredAndRevokedContractQuotesFailClosed(): void
    {
        $expired = $this->quote();
        $expired['VALID_UNTIL'] = (new \DateTimeImmutable('-1 day', new \DateTimeZone('UTC')))->format('Y-m-d H:i:s.u');
        $db = $this->db(quote:$expired);
        Assert::throws(SifException::class, fn() => $this->load($db), 409);
        Assert::same(4, count($db->preparedSql));
        $revoked = $this->quote();
        $revoked['REVOKED_QUOTE_ID'] = 42;
        Assert::throws(SifException::class, fn() => $this->load($this->db(quote:$revoked)), 409);
    }

    public function testRejectsMissingOrAmbiguousCourseBeforeQuoteRead(): void
    {
        $course = ['ID_PREU'=>42, 'NOM_CURS'=>'Curs sintetic', 'HORES'=>20];
        foreach ([[], [$course, $course]] as $rows) {
            $db = $this->db();
            $db->courseRows = $rows;
            Assert::throws(SifException::class, fn() => $this->load($db), 409);
            Assert::same(3, count($db->preparedSql));
        }
    }

    public function testChangedWEBEnrollmentPayableFailsAgainstApprovedQuote(): void
    {
        foreach ([['11.00', 409], ['10.001', 422], ['1e1', 422], [10.0, 422], ['0', 422]] as [$changedPayable, $expectedCode]) {
            $row = $this->enrollment();
            $row['A_PAGAR'] = $changedPayable;
            $db = $this->db($row);
            Assert::throws(SifException::class, fn() => $this->load($db), $expectedCode);
            Assert::same(4, count($db->preparedSql));
            Assert::stringContainsString('usoc_enrollment_contract_quote', $db->preparedSql[3]);
        }
    }

    public function testRejectsInvalidRequestedIdBeforeReading(): void
    {
        $db = $this->db();
        Assert::throws(SifException::class, static fn () => (new LegacyUsocSnapshotRepository())
            ->loadByIdpag($db, 0, '10.00', '70.00', 101), 422);
        Assert::throws(SifException::class, static fn () => (new LegacyUsocSnapshotRepository())
            ->loadByIdpag($db, 201, '10.00', '70.00', 0), 422);
        Assert::same([], $db->preparedSql);
    }
}

final class LegacyUsocCurrentSpyPdo extends \PDO
{
    public ?array $courseRows = null;
    public array $preparedSql = [];
    public array $executedParams = [];
    public function __construct(
        private array $enrollment,
        private array $quote,
        private string $model
    ) {}
    public function prepare(string $query, array $options = []): \PDOStatement|false
    {
        if (!str_starts_with(ltrim($query), 'SELECT ')
            || preg_match('/\b(?:INSERT|UPDATE|DELETE|REPLACE|DROP|ALTER)\b/i', $query) === 1) {
            throw new \RuntimeException('USOC unit reader attempted non-SELECT');
        }
        $this->preparedSql[] = $query;
        $rows = match (true) {
            str_contains($query, 'usoc_enrollment_contract_quote') => [$this->quote],
            str_contains($query, 'USOC_PAYMENT_MODEL') => [[
                'USOC_PAYMENT_MODEL'=>$this->model,
                'ENTITAT'=>$this->model==='ENTITY_FINANCING' ? 'USOC' : '',
            ]],
            str_contains($query, 'FROM inscripcions') => [$this->enrollment],
            str_contains($query, 'FROM curs') => $this->courseRows ?? [[
                'ID_PREU'=>42, 'NOM_CURS'=>'Curs sintetic', 'HORES'=>20,
            ]],
            default => throw new \RuntimeException('Unexpected USOC select'),
        };
        return new LegacyUsocCurrentSpyStatement($this, $rows);
    }
    public function recordParams(?array $args): void { $this->executedParams[] = $args ?? []; }
}
final class LegacyUsocCurrentSpyStatement extends \PDOStatement
{
    public function __construct(private LegacyUsocCurrentSpyPdo $db, private array $rows) {}
    public function execute(?array $params = null): bool { $this->db->recordParams($params); return true; }
    public function fetch(int $mode=\PDO::FETCH_DEFAULT, int $cursorOrientation=\PDO::FETCH_ORI_NEXT, int $cursorOffset=0): mixed
    { return $this->rows[0] ?? false; }
    public function fetchAll(int $mode=\PDO::FETCH_DEFAULT, mixed ...$args): array { return $this->rows; }
}
