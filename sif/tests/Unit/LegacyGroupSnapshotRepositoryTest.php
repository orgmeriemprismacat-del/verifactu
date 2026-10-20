<?php

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\LegacyGroupSnapshotRepository;
use Prisma\Sif\Tests\Support\Assert;

final class LegacyGroupSnapshotRepositoryTest
{
    public function testLoadsLegacyGroupSnapshotByIdpag(): void
    {
        $db = new LegacyGroupSpyPdo([
            [
                $this->inscription(801, 'Anna', 'Participant', '120.00', 9101),
                $this->inscription(802, 'Biel', 'Participant', '80.00', 9102),
            ],
            [
                'NOM' => 'Responsable',
                'COGNOMS' => 'Grup',
                'DNI' => '44444444G',
                'CORREU' => 'resp@example.test',
                'ADRECA' => 'Carrer Grup 4',
                'Codi_Postal' => '08004',
                'Poblacio' => 'Barcelona',
            ],
            [
                'NOM_CURS' => 'Comunicacio assertiva',
                'DATAI' => '2026-06-10',
                'DATAF' => '2026-06-20',
                'HORES' => '12',
                'GTAF' => 'ACTIU',
            ],
            [
                'NOM_CURS' => 'Comunicacio assertiva',
                'DATAI' => '2026-06-10',
                'DATAF' => '2026-06-20',
                'HORES' => '12',
                'GTAF' => 'ACTIU',
            ],
        ]);

        $snapshot = (new LegacyGroupSnapshotRepository())->loadByIdpag($db, 950, '200.00');

        Assert::same('200.00', $snapshot['payment']['amount']);
        Assert::same(950, $snapshot['payment']['idpag']);
        Assert::same('Responsable', $snapshot['responsible']['NOM']);
        Assert::same('44444444G', $snapshot['responsible']['DNI']);
        Assert::same(2, count($snapshot['items']));
        Assert::same(801, $snapshot['items'][0]['inscription']['ID']);
        Assert::same(950, $snapshot['items'][0]['inscription']['IDPAG']);
        Assert::same('Comunicacio assertiva', $snapshot['items'][0]['course']['NOM_CURS']);
        Assert::same(false, array_key_exists('GTAF', $snapshot['items'][0]['course']));
        Assert::same(802, $snapshot['items'][1]['inscription']['ID']);
        Assert::same(4, count($db->preparedSql));
        Assert::stringContainsString('ORDER BY ID LIMIT 2001', $db->preparedSql[0]);
        Assert::same(false, str_contains($db->preparedSql[0], "AND TIPUS_INSC = 'G'"));
        Assert::stringContainsString('respGrups', $db->preparedSql[1]);
        Assert::stringContainsString('FROM curs', $db->preparedSql[2]);
        Assert::stringContainsString('LIMIT 2', $db->preparedSql[2]);
    }

    public function testRejectsDuplicateResponsibleBeforeReadingCourseOrIssuingIntent(): void
    {
        $db = new LegacyGroupSpyPdo([
            [$this->inscription(801, 'Anna', 'Participant', '80.00', 9101)],
            [
                ['NOM' => 'Responsable A', 'DNI' => '11111111H'],
                ['NOM' => 'Responsable B', 'DNI' => '22222222J'],
            ],
        ]);

        Assert::throws(SifException::class, function () use ($db): void {
            (new LegacyGroupSnapshotRepository())->loadByIdpag($db, 950, '80.00');
        }, 409);

        Assert::same(2, count($db->preparedSql));
        Assert::stringContainsString('LIMIT 2', $db->preparedSql[1]);
    }

    public function testMissingResponsibleStillRejectsWithoutCourseQuery(): void
    {
        $db = new LegacyGroupSpyPdo([
            [$this->inscription(801, 'Anna', 'Participant', '80.00', 9101)],
            false,
        ]);

        Assert::throws(SifException::class, function () use ($db): void {
            (new LegacyGroupSnapshotRepository())->loadByIdpag($db, 950, '80.00');
        }, 409);

        Assert::same(2, count($db->preparedSql));
    }

    public function testMixedActiveIdpagNeverSilentlyDropsPackParticipants(): void
    {
        $group = $this->inscription(801, 'Anna', 'Participant', '80.00', 9101);
        $pack = $this->inscription(802, 'Biel', 'Participant', '80.00', 9102);
        $pack['TIPUS_INSC'] = 'P';
        $db = new LegacyGroupSpyPdo([[$group, $pack]]);

        Assert::throws(SifException::class, function () use ($db): void {
            (new LegacyGroupSnapshotRepository())->loadByIdpag($db, 950, '80.00');
        }, 409);
        Assert::same(1, count($db->preparedSql));
    }

    public function testMoreThanTwoThousandActiveMembersFailBeforeFiscalOrBillingRead(): void
    {
        $member = $this->inscription(801, 'Anna', 'Participant', '0.01', 9101);
        $db = new LegacyGroupSpyPdo([array_fill(0, 2001, $member)]);

        Assert::throws(SifException::class, function () use ($db): void {
            (new LegacyGroupSnapshotRepository())->loadByIdpag($db, 950, '20.01');
        }, 409);
        Assert::same(1, count($db->preparedSql));
    }

    public function testRejectsOverpaidParticipantEvenWhenOtherMembersHaveDebt(): void
    {
        $first = $this->inscription(801, 'Anna', 'Participant', '50.00', 9101);
        $first['PAGAMENT'] = '50.01';
        $second = $this->inscription(802, 'Biel', 'Participant', '100.00', 9102);
        $second['PAGAMENT'] = '0.00';
        $db = new LegacyGroupSpyPdo([[$first, $second]]);

        Assert::throws(SifException::class, function () use ($db): void {
            (new LegacyGroupSnapshotRepository())->loadByIdpag($db, 950, '80.00');
        }, 409);
        Assert::same(1, count($db->preparedSql));
    }

    public function testRejectsMalformedParticipantMoneyBeforeFiscalIdentityRead(): void
    {
        foreach ([
            ['A_PAGAR', '1.005', 422],
            ['PAGAMENT', '1e2', 422],
            ['PAGAMENT', -1.0, 422],
            ['PAGAMENT', '-0.01', 409],
            ['A_PAGAR', '-1.00', 409],
            ['PAGAMENT', true, 422],
        ] as [$field, $invalid, $code]) {
            $member = $this->inscription(801, 'Anna', 'Participant', '80.00', 9101);
            $member[$field] = $invalid;
            $db = new LegacyGroupSpyPdo([[$member]]);
            Assert::throws(SifException::class, function () use ($db): void {
                (new LegacyGroupSnapshotRepository())->loadByIdpag($db, 950, '0.01');
            }, $code);
            Assert::same(1, count($db->preparedSql));
        }
    }

    public function testGroupCourseGtafMustStillBeAvailableAtSifSnapshot(): void
    {
        foreach ([null, '', '   '] as $gtaf) {
            $course = [
                'NOM_CURS' => 'Curs de prova', 'DATAI' => '2026-06-10',
                'DATAF' => '2026-06-20', 'HORES' => '12', 'GTAF' => $gtaf,
            ];
            $db = new LegacyGroupSpyPdo([
                [$this->inscription(801, 'Anna', 'Participant', '80.00', 9101)],
                [
                    'NOM' => 'Responsable', 'COGNOMS' => 'Grup',
                    'DNI' => '44444444G', 'CORREU' => 'resp@example.test',
                ],
                $course,
            ]);
            Assert::throws(SifException::class, function () use ($db): void {
                (new LegacyGroupSnapshotRepository())->loadByIdpag($db, 950, '80.00');
            }, 409);
            Assert::same(3, count($db->preparedSql));
            Assert::stringContainsString('HORES, GTAF', $db->preparedSql[2]);
        }
    }

    public function testAmbiguousCourseEditionIsRejectedBeforeFiscalSnapshot(): void
    {
        $course = [
            'NOM_CURS' => 'Curs de prova', 'DATAI' => '2026-06-10',
            'DATAF' => '2026-06-20', 'HORES' => '12', 'GTAF' => 'ACTIU',
        ];
        $db = new LegacyGroupSpyPdo([
            [$this->inscription(801, 'Anna', 'Participant', '80.00', 9101)],
            [
                'NOM' => 'Responsable', 'COGNOMS' => 'Grup',
                'DNI' => '44444444G', 'CORREU' => 'resp@example.test',
            ],
            [$course, array_replace($course, ['NOM_CURS' => 'Un altre curs'])],
        ]);
        Assert::throws(SifException::class, function () use ($db): void {
            (new LegacyGroupSnapshotRepository())->loadByIdpag($db, 950, '80.00');
        }, 409);
        Assert::same(3, count($db->preparedSql));
        Assert::stringContainsString('CURS = ? LIMIT 2', $db->preparedSql[2]);
    }

    public function testMalformedCourseAcademicYearRejectedWithoutCourseSelect(): void
    {
        foreach (['02026', '2026.0', '2.026e3', '-2026', '9223372036854775808', 2026.0, true] as $year) {
            $member = $this->inscription(801, 'Anna', 'Participant', '80.00', 9101);
            $member['ANY'] = $year;
            $db = new LegacyGroupSpyPdo([
                [$member],
                [
                    'NOM' => 'Responsable', 'COGNOMS' => 'Grup',
                    'DNI' => '44444444G', 'CORREU' => 'resp@example.test',
                ],
            ]);
            Assert::throws(SifException::class, function () use ($db): void {
                (new LegacyGroupSnapshotRepository())->loadByIdpag($db, 950, '80.00');
            }, 422);
            Assert::same(2, count($db->preparedSql));
        }
    }

    public function testRejectsInvalidIdpagBeforeQueryingLegacy(): void
    {
        $db = new LegacyGroupSpyPdo([]);

        Assert::throws(SifException::class, function () use ($db): void {
            (new LegacyGroupSnapshotRepository())->loadByIdpag($db, 0, '200.00');
        }, 422);

        Assert::same([], $db->preparedSql);
    }

    private function inscription(int $id, string $name, string $surname, string $amount, int $facturaRelacionada): array
    {
        return [
            'ID' => $id,
            'IDPAG' => 950,
            'ANY' => 2026,
            'MES' => '06',
            'CURS' => 'COM',
            'Grup' => 'A',
            'TIPUS_INSC' => 'G',
            'NOM' => $name,
            'COGNOMS' => $surname,
            'DNI' => $id . 'Z',
            'CORREU' => strtolower($name) . '@example.test',
            'FACTURA_RELACIONADA' => $facturaRelacionada,
            'A_PAGAR' => $amount,
            'PAGAMENT' => '0.00',
            'INSC CURS' => '1',
            'FRACCIO' => 0,
            'FRACCIONAT' => 0,
            'pag_observacions' => '',
        ];
    }
}

final class LegacyGroupSpyPdo extends \PDO
{
    public array $preparedSql = [];
    public array $executedParams = [];

    public function __construct(private array $rows)
    {
    }

    public function prepare(string $query, array $options = []): \PDOStatement|false
    {
        $this->preparedSql[] = $query;

        return new LegacyGroupSpyStatement($this);
    }

    public function nextRow(): mixed
    {
        if ($this->rows === []) {
            return false;
        }

        return array_shift($this->rows);
    }

    public function recordParams(?array $params): void
    {
        $this->executedParams[] = $params ?? [];
    }
}

final class LegacyGroupSpyStatement extends \PDOStatement
{
    private mixed $row = null;

    public function __construct(private LegacyGroupSpyPdo $db)
    {
    }

    public function execute(?array $params = null): bool
    {
        $this->db->recordParams($params);
        $this->row = $this->db->nextRow();

        return true;
    }

    public function fetch(int $mode = \PDO::FETCH_DEFAULT, int $cursorOrientation = \PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed
    {
        if (is_array($this->row) && $this->isList($this->row)) {
            return array_shift($this->row) ?: false;
        }

        $row = $this->row;
        $this->row = false;

        return $row;
    }

    public function fetchAll(int $mode = \PDO::FETCH_DEFAULT, mixed ...$args): array
    {
        if (is_array($this->row) && $this->isList($this->row)) {
            return $this->row;
        }

        if (is_array($this->row)) {
            return [$this->row];
        }

        return [];
    }    private function isList(array $value): bool
    {
        $expected = 0;
        foreach (array_keys($value) as $key) {
            if ($key !== $expected) {
                return false;
            }
            $expected++;
        }

        return true;
    }

}
