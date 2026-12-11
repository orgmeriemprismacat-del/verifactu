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

    private const LEGACY_TUTORS_SQL = 'SELECT c.id_Curs AS ID_CURS, c.AULA, c.DNI_TUTOR AS TUTOR_KEY,
        p.DNI AS PERSON_KEY, p.NOM, p.COGNOMS
        FROM cursos c LEFT JOIN personal p ON CAST(p.DNI AS BINARY) = CAST(c.DNI_TUTOR AS BINARY)
        WHERE c.ANY = ? AND c.MES = ? AND c.CURS = ? LIMIT 101';

    private const CURRENT_TUTORS_SQL = "SELECT a.AULA, a.ID_CUHO, h.DNI_TUTOR AS TUTOR_KEY,
        p.DNI AS PERSON_KEY, p.NOM, p.COGNOMS
        FROM aula a INNER JOIN rel_cuho r ON r.id_cuho = a.ID_CUHO
        INNER JOIN honoraris h ON h.ID = r.id_hono
        LEFT JOIN personal p ON CAST(p.DNI AS BINARY) = CAST(h.DNI_TUTOR AS BINARY)
        WHERE a.ID_AULA = ? AND r.ACTIU = 1 AND h.PERFIL = 'tutor' LIMIT 1001";

    private const ROOM_OWNER_SQL = 'SELECT ID_CURS FROM curs WHERE ID_AULA = ? LIMIT 2';

    private const ROOMS_SQL = 'SELECT AULA, ID_CUHO, DATA_REVISIO, DATA_INFORME, OBS AS OBSERVACIONS,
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

    /**
     * Bounded edition search. Same reader and connection as the detail.
     * Literal partial edition code, exact advanced filters; no wildcard syntax.
     * Keep historical-only and current-only editions visible, without N+1.
     */
    public static function search(array $filters): array
    {
        if (array_diff(array_keys($filters), ['code', 'year', 'month', 'course']) !== []) {
            throw new RuntimeException('Filtres no admesos', 422);
        }
        $patterns = [
            'code' => '/^[A-Za-z0-9_-]{1,14}$/D',
            'year' => '/^[1-9][0-9]{3}$/D',
            'month' => '/^(?:0[1-9]|1[0-2])$/D',
            'course' => '/^[A-Za-z0-9_-]{1,8}$/D',
        ];
        $conditions = [];
        $types = '';
        $params = [];
        foreach ($patterns as $key => $pattern) {
            if (!array_key_exists($key, $filters)) continue;
            $value = $filters[$key];
            if (!is_string($value) || preg_match($pattern, $value) !== 1) {
                throw new RuntimeException('Filtre de curs no vàlid', 422);
            }
            $conditions[] = match ($key) {
                'code' => 'LOCATE(CAST(? AS BINARY), CAST(CONCAT(ANY, CURS, MES) AS BINARY)) > 0',
                'year' => 'ANY = ?',
                'month' => 'CAST(MES AS BINARY) = CAST(? AS BINARY)',
                'course' => 'CAST(CURS AS BINARY) = CAST(? AS BINARY)',
            };
            $types .= $key === 'year' ? 'i' : 's';
            $params[] = $key === 'year' ? (int) $value : $value;
        }
        if ($conditions === []) throw new RuntimeException('Omple un filtre de cerca', 422);
        $where = ' WHERE ' . implode(' AND ', $conditions);
        $web = new ConnexioWeb();
        $web->connectarBD();
        try {
            $current = self::rows($web, 'SELECT ID_CURS, ANY, MES, CURS, NOM_CURS AS TITOL, ESTAT
                FROM curs' . $where . ' LIMIT 2001', $types, $params);
            if (count($current) > 2000) throw new RuntimeException('Acota la cerca', 413);
            $legacy = self::rows($web, 'SELECT id_Curs AS ID_CURS, ANY, MES, CURS, AULA, `NOM CURS` AS TITOL FROM cursos' . $where . ' LIMIT 20001', $types, $params);
            if (count($legacy) > 20000) throw new RuntimeException('Acota la cerca', 413);
            return self::assembleSearch($current, $legacy);
        } finally {
            $web->desconectarBD();
        }
    }

    /** Pure merge: do not infer missing aula A or select an arbitrary title. */
    public static function assembleSearch(array $current, array $legacy): array
    {
        if (count($current) > 2000 || count($legacy) > 20000) {
            throw new RuntimeException('Acota la cerca', 413);
        }
        $entries = [];
        $rooms = [];
        foreach (['current' => $current, 'legacy' => $legacy] as $source => $rows) {
            foreach ($rows as $row) {
                $year = (int) ($row['ANY'] ?? 0);
                $month = $row['MES'] ?? '';
                $course = $row['CURS'] ?? '';
                if (!is_string($month) || !is_string($course)) {
                    throw new RuntimeException('Identitat de curs incoherent', 409);
                }
                try { $code = self::editionCode($year, $month, $course); }
                catch (RuntimeException $error) {
                    throw new RuntimeException('Identitat de curs incoherent', 409, $error);
                }
                self::assertEdition($row, $year, $month, $course);
                $group = $source === 'legacy' ? ($row['AULA'] ?? null) : '';
                if (!is_string($group) || ($source === 'legacy' && preg_match('/^[A-Z0-9]$/D', $group) !== 1)
                    || ($row['ID_CURS'] ?? null) !== $code . $group) {
                    throw new RuntimeException('Identitat de curs incoherent', 409);
                }
                $key = 'edition:' . $code;
                if (!isset($entries[$key])) {
                    $entries[$key] = [
                        'code' => $code, 'year' => $year, 'month' => $month, 'course' => $course,
                        'current' => false, 'legacy' => false, 'legacy_a' => false,
                        'current_title' => null, 'legacy_title' => null, 'state' => null,
                    ];
                }
                if ($source === 'current') {
                    if ($entries[$key]['current']) throw new RuntimeException('Edició de curs ambigua', 409);
                    $entries[$key]['current'] = true;
                    $entries[$key]['current_title'] = $row['TITOL'] ?? null;
                    $entries[$key]['state'] = $row['ESTAT'] ?? null;
                } else {
                    if (isset($rooms[$key][$group])) throw new RuntimeException('Aula de curs ambigua', 409);
                    $rooms[$key][$group] = true;
                    if (count($rooms[$key]) > 100) throw new RuntimeException('Massa aules per verificar l’edició', 409);
                    $entries[$key]['legacy'] = true;
                    if ($group === 'A') {
                        $entries[$key]['legacy_a'] = true;
                        $entries[$key]['legacy_title'] = $row['TITOL'] ?? null;
                    }
                }
                if (count($entries) > 2000) throw new RuntimeException('Acota la cerca', 413);
            }
        }
        ksort($entries, SORT_STRING);
        return array_values($entries);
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
        $currentTutors = [];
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
                $currentTutors = self::rows($web, self::CURRENT_TUTORS_SQL, 'i', [(int) $id]);
            }
        }
        $data = self::assemble($year, $month, $course, $current, $legacy, $rooms);
        $legacyTutors = $legacy === [] ? [] : self::rows($web, self::LEGACY_TUTORS_SQL, 'iss', $params);
        return self::attachTutors($data, $legacyTutors, $currentTutors);
    }

    /**
     * Enrich already verified classroom pairs with tutor names only.
     * A missing or unresolved relation never discards the classroom.
     * Historical and current assignments are deliberately separate.
     */
    public static function attachTutors(array $data, array $legacy, array $current): array
    {
        if (count($legacy) > 100 || count($current) > 1000) {
            throw new RuntimeException('Massa assignacions de tutors', 409);
        }
        $index = [];
        foreach ($data['rooms'] as $i => $room) $index['room:' . $room['aula']] = $i;
        $maps = ['legacy' => [], 'current' => []];
        foreach (['legacy' => $legacy, 'current' => $current] as $source => $rows) {
            foreach ($rows as $row) {
                $group = $row['AULA'] ?? null;
                if (!is_string($group) || !isset($index['room:' . $group])) {
                    throw new RuntimeException('Relació de tutor incoherent', 409);
                }
                $room = $data['rooms'][$index['room:' . $group]][$source];
                if (!is_array($room)
                    || ($source === 'legacy' && ($row['ID_CURS'] ?? null) !== $data['code'] . $group)
                    || ($source === 'current' && (string) ($row['ID_CUHO'] ?? '') !== (string) ($room['ID_CUHO'] ?? ''))) {
                    throw new RuntimeException('Relació de tutor incoherent', 409);
                }
                $bucket = 'room:' . $group;
                $key = $row['TUTOR_KEY'] ?? null;
                $person = $row['PERSON_KEY'] ?? null;
                $resolved = is_string($key) && $key !== '' && $key === $person
                    && is_string($row['NOM'] ?? null) && is_string($row['COGNOMS'] ?? null)
                    && trim($row['NOM'] . ' ' . $row['COGNOMS']) !== '';
                $identity = 'tutor:' . (string) $key;
                if (isset($maps[$source][$bucket][$identity])) {
                    throw new RuntimeException('Assignació de tutor ambigua', 409);
                }
                $maps[$source][$bucket][$identity] = [
                    'name' => $resolved ? trim($row['NOM'] . ' ' . $row['COGNOMS']) : '',
                    'resolved' => $resolved,
                ];
            }
        }
        foreach ($data['rooms'] as &$room) {
            $bucket = 'room:' . $room['aula'];
            foreach (['legacy', 'current'] as $source) {
                if ($room[$source] === null) continue;
                $entries = $maps[$source][$bucket] ?? [];
                $names = [];
                $unresolved = 0;
                foreach ($entries as $entry) {
                    if ($entry['resolved']) $names[] = $entry['name'];
                    else $unresolved++;
                }
                sort($names, SORT_STRING);
                $room[$source]['TUTORS'] = $names === [] ? null : implode(' · ', $names);
                $room[$source]['TUTOR_STATUS'] = $entries === [] ? 'Sense assignació resolta'
                    : ($unresolved > 0 ? 'Assignació no resolta o parcial' : 'Assignació registrada');
                unset($room[$source]['ID_CUHO']);
            }
        }
        unset($room);
        return $data;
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
