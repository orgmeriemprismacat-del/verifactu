<?php
declare(strict_types=1);

require_once __DIR__ . '/ConnexioWeb.php';

/**
 * #2022: private read model for the edition reached from Consulta alumne.
 * Call only after authenticating the actor and checking READ for Consulta curs.
 * The caller must derive the edition tuple from an authorized enrollment.
 * No legacy renderer, Moodle writes, payment data, or cross-environment URLs.
 */
final class IntranetCourseEditionReader
{
    private const ENROLLMENT_SQL = 'SELECT ID, DNI, ANY, MES, CURS FROM inscripcions
        WHERE ID = ? AND DNI = ? LIMIT 2';

    private const EDITION_SQL = 'SELECT ID_CURS, ANY, MES, CURS, ID_AULA,
        NOM_CURS AS TITOL, DATAI, DATAF, HORES, CURS_ESCOLAR, GTAF, FISS,
        DATA_RESOL, DATA_QUAL, DATA_BLOQUEIG, DATA_VALORACIO, DATA_VALORACIO_FISS,
        ESTAT, PUBLIC, OBSERVACIONS
        FROM curs WHERE ANY = ? AND MES = ? AND CURS = ? LIMIT 2';

    private const LEGACY_SQL = 'SELECT id_Curs AS ID_CURS, ANY, MES, CURS, AULA,
        `NOM CURS` AS TITOL, `DATA INICI` AS DATAI, `DATA FIN` AS DATAF, HORES,
        curs_escolar AS CURS_ESCOLAR, `Codi GTAF` AS GTAF, FISS,
        `Data Resol` AS DATA_RESOL, data_qualificacions AS DATA_QUAL,
        data_bloqueig AS DATA_BLOQUEIG, data_valoracio AS DATA_VALORACIO,
        data_valoracio_fiss AS DATA_VALORACIO_FISS, codi_udg AS CODI_UDG,
        OBSERVACIONS, data_revisio AS DATA_REVISIO, data_informe AS DATA_INFORME
        FROM cursos WHERE ANY = ? AND MES = ? AND CURS = ?
        ORDER BY AULA LIMIT 101';

    private const ROOM_OWNER_SQL = 'SELECT ID_CURS FROM curs WHERE ID_AULA = ? LIMIT 2';

    private const ROOMS_SQL = 'SELECT AULA, DATA_REVISIO, DATA_INFORME, OBS AS OBSERVACIONS,
        DATA_BLOQUEIG, GTAF_AULA, DATA_RES, DATA_VALORACIO_AULA
        FROM aula WHERE ID_AULA = ? ORDER BY AULA LIMIT 101';

    private const EDITION_FIELDS = [
        'TITOL', 'DATAI', 'DATAF', 'HORES', 'CURS_ESCOLAR', 'GTAF', 'FISS',
        'DATA_RESOL', 'DATA_QUAL', 'DATA_BLOQUEIG', 'DATA_VALORACIO',
        'DATA_VALORACIO_FISS', 'OBSERVACIONS',
    ];
    private const ROOM_FIELDS = ['DATA_REVISIO', 'DATA_INFORME', 'OBSERVACIONS'];

    /**
     * The old navigation opens the edition (without aula), not the Moodle
     * shortname. Do not truncate a shortname or use prefix searches.
     */
    public static function editionCode(int $year, string $month, string $course): string
    {
        if ($year < 1000 || $year > 9999
            || preg_match('/^(?:0[1-9]|1[0-2])$/D', $month) !== 1
            || preg_match('/^[A-Za-z0-9_-]{1,10}$/D', $course) !== 1) {
            throw new RuntimeException('Identificador d’edició no vàlid', 422);
        }
        // Both ID_CURS columns have width 15; legacy id also has the aula suffix.
        $code = $year . $course . $month;
        if (strlen($code) > 14) {
            throw new RuntimeException('Identificador d’edició no vàlid', 422);
        }
        return $code;
    }

    /** Prepared read, without requiring mysqlnd. */
    private static function rows(ConnexioWeb $web, string $sql, string $types, array $params): array
    {
        $stmt = $web->prepare($sql);
        if (!$stmt instanceof mysqli_stmt) throw new RuntimeException('Consulta de curs no disponible', 503);
        try {
            if (!$stmt->bind_param($types, ...$params) || !$stmt->execute() || !$stmt->store_result()) {
                throw new RuntimeException('Consulta de curs no disponible', 503);
            }
            $metadata = $stmt->result_metadata();
            if ($metadata === false) throw new RuntimeException('Consulta de curs no disponible', 503);
            $row = [];
            $bindings = [];
            try {
                foreach ($metadata->fetch_fields() as $field) {
                    $row[$field->name] = null;
                    $bindings[] = &$row[$field->name];
                }
            } finally {
                $metadata->free();
            }
            if (!$stmt->bind_result(...$bindings)) throw new RuntimeException('Consulta de curs no disponible', 503);
            $result = [];
            while (($fetched = $stmt->fetch()) === true) {
                $copy = [];
                foreach ($row as $key => $value) $copy[$key] = $value;
                $result[] = $copy;
            }
            if ($fetched === false || count($result) !== $stmt->num_rows) {
                throw new RuntimeException('Consulta de curs incompleta', 503);
            }
            return $result;
        } finally {
            $web->closeStmt();
        }
    }

    /**
     * Read WEB only. A missing projection is surfaced, not silently replaced.
     * MyISAM cannot promise a multi-table snapshot: this is an observation,
     * not an authorization to modify either source.
     */
    public static function read(int $year, string $month, string $course): array
    {
        self::editionCode($year, $month, $course);
        $web = new ConnexioWeb();
        $web->connectarBD();
        try {
            return self::readEdition($web, $year, $month, $course);
        } finally {
            $web->desconectarBD();
        }
    }

    /** Entry point for the student modal: never accept a separate course code. */
    public static function readForEnrollment(int $id, string $dni): array
    {
        if ($id < 1 || $id > 2147483647 || $dni === '' || strlen($dni) > 40) {
            throw new RuntimeException('Identificador de matrícula no vàlid', 422);
        }
        $web = new ConnexioWeb();
        $web->connectarBD();
        try {
            $rows = self::rows($web, self::ENROLLMENT_SQL, 'is', [$id, $dni]);
            if (count($rows) !== 1 || (string) $rows[0]['ID'] !== (string) $id
                || $rows[0]['DNI'] !== $dni) {
                throw new RuntimeException('Matrícula no trobada per a aquest alumne', 404);
            }
            $row = $rows[0];
            return self::readEdition($web, (int) $row['ANY'], (string) $row['MES'], (string) $row['CURS']);
        } finally {
            $web->desconectarBD();
        }
    }

    private static function readEdition(ConnexioWeb $web, int $year, string $month, string $course): array
    {
        self::editionCode($year, $month, $course);
        $params = [$year, $month, $course];
        $current = self::rows($web, self::EDITION_SQL, 'iss', $params);
        if (count($current) > 1) throw new RuntimeException('Edició de curs ambigua', 409);
        $legacy = self::rows($web, self::LEGACY_SQL, 'iss', $params);
        $rooms = [];
        if ($current !== []) {
            $id = $current[0]['ID_AULA'] ?? null;
            if ($id !== null) {
                if (preg_match('/^[1-9][0-9]{0,9}$/D', (string) $id) !== 1
                    || (int) $id > 2147483647) {
                    throw new RuntimeException('Relació d’aules no vàlida', 409);
                }
                $owners = self::rows($web, self::ROOM_OWNER_SQL, 'i', [(int) $id]);
                if (count($owners) !== 1 || ($owners[0]['ID_CURS'] ?? null) !== self::editionCode($year, $month, $course)) {
                    throw new RuntimeException('Relació d’aules compartida o ambigua', 409);
                }
                $rooms = self::rows($web, self::ROOMS_SQL, 'i', [(int) $id]);
            }
        }
        return self::assemble($year, $month, $course, $current, $legacy, $rooms);
    }

    private static function assertEdition(array $row, int $year, string $month, string $course): void
    {
        // SQL collations may consider different identifiers equivalent.
        if ((string) ($row['ANY'] ?? '') !== (string) $year
            || ($row['MES'] ?? null) !== $month || ($row['CURS'] ?? null) !== $course) {
            throw new RuntimeException('Identitat d’edició incoherent', 409);
        }
    }

    private static function roomMap(array $rows): array
    {
        if (count($rows) > 100) throw new RuntimeException('Massa aules per verificar l’edició', 409);
        $map = [];
        foreach ($rows as $row) {
            $key = $row['AULA'] ?? null;
            if (!is_string($key) || preg_match('/^[A-Za-z0-9]$/D', $key) !== 1
                || array_key_exists(strtoupper($key), $map)) {
                throw new RuntimeException('Relació d’aules ambigua', 409);
            }
            // Never merge two differently cased group codes.
            if ($key !== strtoupper($key)) throw new RuntimeException('Codi d’aula incoherent', 409);
            $map[$key] = $row;
        }
        ksort($map, SORT_STRING);
        return $map;
    }

    private static function differences(array $left, array $right, array $fields): array
    {
        $out = [];
        foreach ($fields as $field) {
            $a = $left[$field] ?? null;
            $b = $right[$field] ?? null;
            // Do not collapse null into an empty string or zero.
            if (($a === null) !== ($b === null)
                || ($a !== null && (string) $a !== (string) $b)) {
                $out[] = $field;
            }
        }
        return $out;
    }

    /** Pure assembly: never pair rooms by row position as the original did. */
    public static function assemble(
        int $year, string $month, string $course, array $current, array $legacy, array $rooms
    ): array {
        $code = self::editionCode($year, $month, $course);
        if (count($current) > 1) throw new RuntimeException('Edició de curs ambigua', 409);
        if ($current === [] && $legacy === []) throw new RuntimeException('Edició de curs no trobada', 404);
        if ($current === [] && $rooms !== []) throw new RuntimeException('Aules sense edició', 409);
        $edition = $current[0] ?? null;
        if ($edition !== null) {
            self::assertEdition($edition, $year, $month, $course);
            if (($edition['ID_CURS'] ?? null) !== $code) {
                throw new RuntimeException('Codi d’edició incoherent', 409);
            }
        }
        $old = self::roomMap($legacy);
        foreach ($old as $row) {
            self::assertEdition($row, $year, $month, $course);
            if (($row['ID_CURS'] ?? null) !== $code . $row['AULA']) {
                throw new RuntimeException('Codi d’aula històric incoherent', 409);
            }
        }
        $new = self::roomMap($rooms);
        $groups = array_unique(array_merge(array_keys($old), array_keys($new)));
        sort($groups, SORT_STRING);
        $paired = [];
        foreach ($groups as $group) {
            $a = $old[$group] ?? null;
            $b = $new[$group] ?? null;
            $paired[] = [
                'aula' => (string) $group,
                'legacy' => $a,
                'current' => $b,
                'status' => $a === null ? 'current_only' : ($b === null ? 'legacy_only' : 'both'),
                'differences' => $a !== null && $b !== null ? self::differences($a, $b, self::ROOM_FIELDS) : [],
            ];
        }
        // Original edition-level comparison uses aula A, never the first
        // arbitrary historical classroom if A is absent.
        $reference = $old['A'] ?? null;
        return [
            'code' => $code,
            'current' => $edition,
            'legacy_reference' => $reference,
            'status' => $edition === null ? 'legacy_only' : ($reference === null ? 'current_without_legacy_a' : 'both'),
            'differences' => $edition !== null && $reference !== null
                ? self::differences($reference, $edition, self::EDITION_FIELDS) : [],
            'rooms' => $paired,
        ];
    }
}
