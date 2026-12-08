<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Support;

/** Minimal real MySQL catalog for UC-018 resolver/orchestrator tests. */
final class GiftDestinationCatalogFixture
{
    private const TABLES = ['informacio', 'curs', 'honoraris', 'rel_cuho', 'aula', 'params'];

    public static function create(\PDO $db, string $course, int $year, string $month, bool $temporary = true): void
    {
        $database = (string) $db->query('SELECT DATABASE()')->fetchColumn();
        if (!preg_match('/^sif_(?:legacy_)?test(?:_[a-z0-9_]+)?$/D', $database)) {
            throw new \RuntimeException('UC-018 fixture requires an isolated test database');
        }
        if (!$temporary) {
            self::dropPersistent($db);
        }
        $create = $temporary ? 'CREATE TEMPORARY TABLE ' : 'CREATE TABLE ';
        $db->exec($create . "curs (
            CURS VARCHAR(80) NOT NULL, ANY INT NOT NULL, MES VARCHAR(12) NOT NULL,
            HORES INT NOT NULL, ID_AULA INT NOT NULL DEFAULT 1,
            PUBLIC INT NOT NULL DEFAULT 1, ESTAT VARCHAR(1) NOT NULL DEFAULT '1',
            DATAI DATE NOT NULL
        ) ENGINE=InnoDB");
        $db->exec($create . 'aula (ID_AULA INT PRIMARY KEY, ID_CUHO INT NOT NULL, AULA VARCHAR(1) NOT NULL) ENGINE=InnoDB');
        $db->exec($create . 'rel_cuho (ID_CUHO INT, ID_HONO INT, ACTIU INT) ENGINE=InnoDB');
        $db->exec($create . 'honoraris (ID INT PRIMARY KEY, DNI_TUTOR VARCHAR(30), perfil VARCHAR(30), ORDRE_TUTOR INT) ENGINE=InnoDB');
        $db->exec($create . 'informacio (CODI_CURS VARCHAR(80), ESTAT INT) ENGINE=InnoDB');
        $db->exec($create . 'params (TIPUS VARCHAR(80), VALOR VARCHAR(80), DATAI DATETIME, DATAF DATETIME NULL) ENGINE=InnoDB');
        $db->exec("INSERT INTO aula VALUES (1, 17, 'A')");
        $db->exec('INSERT INTO rel_cuho VALUES (17, 1, 1)');
        $db->exec("INSERT INTO honoraris VALUES (1, 'GENERIC', 'tutor', 1)");
        $db->prepare('INSERT INTO informacio VALUES (?, 1)')->execute([$course]);
        $db->prepare("INSERT INTO params VALUES ('dies-inscriu-cursos', ?, DATE_SUB(CURRENT_TIMESTAMP, INTERVAL 1 DAY), NULL)")
            ->execute([$course . '|8']);
        self::replaceCourses($db, [[$course, $year, $month, 30]]);
    }

    /** Test matrix: calendar dates use DB clock, not the historical edition labels. */
    public static function replaceCourses(\PDO $db, array $rows): void
    {
        $db->exec('DELETE FROM curs');
        $insert = $db->prepare(
            'INSERT INTO curs (CURS, ANY, MES, HORES, DATAI)
             VALUES (?, ?, ?, ?, DATE_ADD(CURRENT_DATE, INTERVAL 30 DAY))'
        );
        foreach ($rows as $row) {
            $insert->execute($row);
        }
    }

    public static function dropPersistent(\PDO $db): void
    {
        $database = (string) $db->query('SELECT DATABASE()')->fetchColumn();
        if (!preg_match('/^sif_legacy_test(?:_[a-z0-9_]+)?$/D', $database)) {
            throw new \RuntimeException('Persistent UC-018 fixture requires isolated sif_legacy_test*');
        }
        foreach (self::TABLES as $table) {
            $db->exec('DROP TABLE IF EXISTS ' . $table);
        }
    }
}
