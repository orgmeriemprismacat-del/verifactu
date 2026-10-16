<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Unit;

use PDO;
use PDOStatement;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\LegacyCourseSnapshotRepository;
use Prisma\Sif\Tests\Support\Assert;

/**
 * Driver-free boundary check: the existing enrollment is the source for a
 * later course payment. The PDO double does not certify MySQL SQL behavior.
 */
final class Uc106PersistentEnrollmentReadTest
{
    public function testUnpaidEnrollmentSurvivesRepeatedCheckoutReads(): void
    {
        $db = new Uc106EnrollmentReadPdo([$this->enrollment()], [$this->course()]);
        $first = $this->lookup($db, 700);
        $second = $this->lookup($db, 700);

        Assert::same(710, (int) $first['inscription']['ID']);
        Assert::same('0.00', $first['inscription']['PAGAMENT']);
        Assert::same('120.00', $first['inscription']['A_PAGAR']);
        Assert::same($first['inscription']['ID'], $second['inscription']['ID']);
        Assert::same($first['inscription']['IDPAG'], $second['inscription']['IDPAG']);
        Assert::same(4, count($db->queries));
        Assert::same(0, $db->writes);
    }

    public function testAmbiguousIdpagFailsClosedBeforeCourseRead(): void
    {
        $other = $this->enrollment();
        $other['ID'] = 711;
        $other['INSC CURS'] = '1';
        $db = new Uc106EnrollmentReadPdo([$this->enrollment(), $other], [$this->course()]);

        Assert::throws(SifException::class, fn () => $this->lookup($db, 700), 409);
        Assert::same(1, count($db->queries));
        Assert::same(0, $db->writes);
    }

    public function testInactiveSiblingCannotRebindOriginalIdpag(): void
    {
        $other = $this->enrollment();
        $other['ID'] = 711;
        $other['INSC CURS'] = '2';
        $db = new Uc106EnrollmentReadPdo([$this->enrollment(), $other], [$this->course()]);

        // The old IDPAG still identifies two academic records: never guess
        // the current payer by ignoring the inactive sibling.
        Assert::throws(SifException::class, fn () => $this->lookup($db, 700), 409);
        Assert::same(1, count($db->queries));
        Assert::same(0, $db->writes);
    }

    public function testExistingMStatusRemainsEligible(): void
    {
        $row = $this->enrollment();
        $row['INSC CURS'] = 'M';
        $db = new Uc106EnrollmentReadPdo([$row], [$this->course()]);

        Assert::same('M', $this->lookup($db, 700)['inscription']['INSC CURS']);
    }

    public function testVeryOldUnpaidEnrollmentDoesNotExpireOnRead(): void
    {
        $old = $this->enrollment();
        $old['DATA_INSC'] = '2018-01-01 09:00:00';
        $db = new Uc106EnrollmentReadPdo([$old], [$this->course()]);

        $context = $this->lookup($db, 700);
        Assert::same(710, (int) $context['inscription']['ID']);
        Assert::same('2018-01-01 09:00:00', $context['inscription']['DATA_INSC']);
        Assert::same('0.00', $context['inscription']['PAGAMENT']);
        Assert::same(0, $db->writes);
    }

    public function testInactiveEnrollmentAloneIsNotPayable(): void
    {
        $inactive = $this->enrollment();
        $inactive['INSC CURS'] = '2';
        $db = new Uc106EnrollmentReadPdo([$inactive], [$this->course()]);

        Assert::throws(SifException::class, fn () => $this->lookup($db, 700), 409);
        Assert::same(1, count($db->queries));
        Assert::same(0, $db->writes);
    }

    public function testMissingAndInvalidIdpagFailClosedWithoutWriting(): void
    {
        $db = new Uc106EnrollmentReadPdo([], [$this->course()]);
        Assert::throws(SifException::class, fn () => $this->lookup($db, 700), 409);
        Assert::throws(SifException::class, fn () => $this->lookup($db, 0), 422);
        Assert::same(0, $db->writes);
    }

    public function testMissingCourseDoesNotChangeOrDeleteEnrollment(): void
    {
        $db = new Uc106EnrollmentReadPdo([$this->enrollment()], []);
        Assert::throws(SifException::class, fn () => $this->lookup($db, 700), 409);
        Assert::same(2, count($db->queries));
        Assert::same(0, $db->writes);
    }

    public function testUniqueTallerCannotEnterCourseCheckout(): void
    {
        $row = $this->enrollment();
        $row['TIPUS_INSC'] = 'T';
        $db = new Uc106EnrollmentReadPdo([$row], [$this->course()]);
        Assert::throws(SifException::class, fn () => $this->lookup($db, 700), 409);
        Assert::same(1, count($db->queries));
        Assert::same(0, $db->writes);
    }

    private function lookup(Uc106EnrollmentReadPdo $db, int $idpag): array
    {
        $key = 'SIF_COURSE_PROMOTIONAL_SNAPSHOT_READ_ENABLED';
        $before = getenv($key);
        putenv($key . '=0');
        try {
            return (new LegacyCourseSnapshotRepository())->loadCourseContextByIdpag($db, $idpag);
        } finally {
            if ($before === false) {
                putenv($key);
            } else {
                putenv($key . '=' . $before);
            }
        }
    }

    private function enrollment(): array
    {
        return [
            'ID' => 710, 'IDPAG' => 700, 'ANY' => 2026, 'MES' => '10',
            'CURS' => 'ABC', 'INSC CURS' => '0', 'PAGAMENT' => '0.00',
            'A_PAGAR' => '120.00',
        ];
    }

    private function course(): array
    {
        return [
            'ANY' => 2026, 'MES' => '10', 'CURS' => 'ABC',
            'NOM_CURS' => 'Curs de prova', 'DATAI' => '2026-10-01',
            'DATAF' => '2026-10-31', 'HORES' => 30, 'ID_PREU' => 1,
        ];
    }
}

final class Uc106EnrollmentReadPdo extends PDO
{
    public array $queries = [];
    public int $writes = 0;

    public function __construct(public array $enrollments, public array $courses)
    {
    }

    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        $this->queries[] = $query;
        if (preg_match('/^\s*SELECT\s+/i', $query) !== 1) {
            ++$this->writes;
            throw new \RuntimeException('UC-106 read must not mutate data');
        }
        if (preg_match('/\bEXPIRES_AT\b|\bDATE_ADD\b|\bCURRENT_TIMESTAMP\b/i', $query) === 1) {
            throw new \RuntimeException('Academic enrollment read must not impose an expiry');
        }

        return new Uc106EnrollmentReadStatement($this, $query);
    }
}

final class Uc106EnrollmentReadStatement extends PDOStatement
{
    private array $result = [];

    public function __construct(
        private Uc106EnrollmentReadPdo $db,
        private string $sql
    ) {
    }

    public function execute(?array $params = null): bool
    {
        $params ??= [];
        $this->result = [];
        if (str_contains($this->sql, 'FROM inscripcions')) {
            // Assert the production query contains the correlated uniqueness guard;
            // the spy's simulated selection is not a MySQL execution.
            if (preg_match('/\bNOT\s+EXISTS\s*\(\s*SELECT\s+1\s+FROM\s+inscripcions\s+AS\s+other/i', $this->sql) !== 1
                || !str_contains($this->sql, 'other.IDPAG = inscripcions.IDPAG')
                || !str_contains($this->sql, 'other.ID <> inscripcions.ID')
                || str_contains($this->sql, 'other.`INSC CURS`')
                || !str_contains($this->sql, "TIPUS_INSC IS NULL OR TIPUS_INSC <> 'T'")
            ) {
                throw new \RuntimeException('UC-106 ambiguous IDPAG guard missing from SELECT');
            }
            $matching = array_values(array_filter(
                $this->db->enrollments,
                static fn (array $row): bool => (int) $row['IDPAG'] === (int) ($params[0] ?? 0)
            ));
            if (count($matching) === 1
                && in_array((string) $matching[0]['INSC CURS'], ['0', '1', 'M'], true)
                && ($matching[0]['TIPUS_INSC'] ?? null) !== 'T') {
                $this->result = [$matching[0]];
            }
        } elseif (str_contains($this->sql, 'FROM curs')) {
            $matching = array_values(array_filter(
                $this->db->courses,
                static fn (array $row): bool => (int) $row['ANY'] === (int) ($params[0] ?? 0)
                    && (string) $row['MES'] === (string) ($params[1] ?? '')
                    && (string) $row['CURS'] === (string) ($params[2] ?? '')
            ));
            $this->result = array_slice($matching, 0, 1);
        } else {
            throw new \RuntimeException('Unexpected query in UC-106 read-only fixture');
        }
        return true;
    }

    public function fetch(
        int $mode = PDO::FETCH_DEFAULT,
        int $cursorOrientation = PDO::FETCH_ORI_NEXT,
        int $cursorOffset = 0
    ): mixed {
        return array_shift($this->result) ?: false;
    }
}
