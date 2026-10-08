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
                $this->inscription(801, 'Anna', 'Participant', '100.00', 9101),
                $this->inscription(802, 'Biel', 'Participant', '100.00', 9102),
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
                'ID_PREU' => 33,
            ],
            [
                'NOM_CURS' => 'Comunicacio assertiva',
                'DATAI' => '2026-06-10',
                'DATAF' => '2026-06-20',
                'HORES' => '12',
                'ID_PREU' => 33,
            ],
            [[
                'IMPORT' => '120.00',
                'DATAI' => '2026-01-01 00:00:00',
                'DATAF' => null,
            ]],
            [[
                'NUM_ALUMN_MIN' => 2,
                'NUM_ALUMN_MAX' => 5,
                'PREU' => '100.00',
                'DATAI' => '2026-01-01 00:00:00',
                'DATAF' => null,
            ]],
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
        Assert::same(33, (int) $snapshot['items'][0]['course']['ID_PREU']);
        Assert::same('120.00', $snapshot['items'][0]['inscription']['IMPORT_BASE']);
        Assert::same('20.00', $snapshot['items'][0]['inscription']['DESC_IMPORT']);
        Assert::same('100.00', $snapshot['items'][0]['inscription']['TOTAL']);
        Assert::same('descomptes_grup', $snapshot['pricing']['source']);
        Assert::same(33, $snapshot['pricing']['id_preu']);
        Assert::same(2, $snapshot['pricing']['participant_count']);
        Assert::matchesRegularExpression('/^[a-f0-9]{64}$/', $snapshot['pricing']['rule_hash']);
        Assert::same(802, $snapshot['items'][1]['inscription']['ID']);
        Assert::same(6, count($db->preparedSql));
        Assert::stringContainsString('TIPUS_INSC = \'G\'', $db->preparedSql[0]);
        Assert::stringContainsString('respGrups', $db->preparedSql[1]);
        Assert::stringContainsString('FROM curs', $db->preparedSql[2]);
        Assert::stringContainsString('FROM preu', $db->preparedSql[4]);
        Assert::stringContainsString('descomptes_grup', $db->preparedSql[5]);
    }

    public function testRejectsLegacyGroupWithPreviousPayment(): void
    {
        $inscriptions = [
            $this->inscription(801, 'Anna', 'Participant', '100.00', 9101),
            $this->inscription(802, 'Biel', 'Participant', '100.00', 9102),
        ];
        $inscriptions[0]['PAGAMENT'] = '20.00';

        $db = new LegacyGroupSpyPdo([
            $inscriptions,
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
                'ID_PREU' => 33,
            ],
            [
                'NOM_CURS' => 'Comunicacio assertiva',
                'DATAI' => '2026-06-10',
                'DATAF' => '2026-06-20',
                'HORES' => '12',
                'ID_PREU' => 33,
            ],
            [[
                'IMPORT' => '120.00',
                'DATAI' => '2026-01-01 00:00:00',
                'DATAF' => null,
            ]],
            [[
                'NUM_ALUMN_MIN' => 2,
                'NUM_ALUMN_MAX' => 5,
                'PREU' => '100.00',
                'DATAI' => '2026-01-01 00:00:00',
                'DATAF' => null,
            ]],
        ]);

        Assert::throws(SifException::class, function () use ($db): void {
            (new LegacyGroupSnapshotRepository())->loadByIdpag($db, 950, '180.00');
        }, 409);

        Assert::same(6, count($db->preparedSql));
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
            'DATA_INSC' => '2026-02-15 10:00:00',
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
        if (is_array($this->row) && array_is_list($this->row)) {
            return array_shift($this->row) ?: false;
        }

        $row = $this->row;
        $this->row = false;

        return $row;
    }

    public function fetchAll(int $mode = \PDO::FETCH_DEFAULT, mixed ...$args): array
    {
        if (is_array($this->row) && array_is_list($this->row)) {
            return $this->row;
        }

        if (is_array($this->row)) {
            return [$this->row];
        }

        return [];
    }
}
