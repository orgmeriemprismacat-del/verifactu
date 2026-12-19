<?php
declare(strict_types=1);

/**
 * Bounded non-fiscal enrollment editor. The original form updated all fields
 * via GET; this adapter only changes explicit, validated fields on one row.
 * Legacy WEB inscripcions is MyISAM: use one conditional UPDATE, not a
 * pretend transaction, and compare the old values of every changed field.
 */
final class IntranetStudentPersonalEditor
{
    // column, label, maximum characters, required, multiline
    private const FIELDS = [
        'nom' => ['NOM', 'Nom', 50, true, false],
        'cognoms' => ['COGNOMS', 'Cognoms', 50, true, false],
        'telefon' => ['TELEFON', 'Telèfon', 10, true, false],
        'adreca' => ['ADRECA', 'Adreça', 100, false, false],
        'cp' => ['Codi_Postal', 'Codi postal', 8, false, false],
        'poblacio' => ['Poblacio', 'Població', 50, true, false],
        'perfil' => ['PERFIL', 'Treballa a', 255, false, false],
        'titulacio' => ['Titulacio', 'Titulació', 255, false, false],
        'observacions' => ['OBSERVACIONS', 'Observacions', 4000, false, true],
        'comentaris' => ['COMENTARIS', 'Comentaris', 4000, false, true],
    ];

    public static function fields(string $scope): array
    {
        if ($scope === 'general') return array_slice(self::FIELDS, 0, 8, true);
        if ($scope === 'enrollment') {
            return self::FIELDS + (self::identityEnabled() ? [
                'dni' => ['DNI', 'DNI / NIE', 32, true, false],
                'correu' => ['CORREU', 'Correu acadèmic', 254, true, false],
            ] : []) + (getenv('INTRA_STUDENT_HUMAN_NOTES_DEV') === '1' ? [
                'observacions_humanes' => ['OBSERVACIONS_HUMANES','Observacions humanes',4000,false,true],
            ] : []);
        }
        // #2006: administrative metadata only. Never accept fiscal/monetary fields.
        if ($scope === 'payment') return [
            'pag_observacions' => ['pag_observacions', 'Observacions de pagament', 4000, false, true],
            'reclamat' => ['reclamat', 'Reclamat', 4000, false, true],
            'data_reclamacio' => ['data_reclamacio', 'Data de reclamació', 19, false, false],
        ];
        throw new RuntimeException('Àmbit d’edició invàlid', 422);
    }

    private static function identityEnabled(): bool
    {
        return getenv('SIF_ENV') === 'development' && getenv('INTRA_STUDENT_IDENTITY_DEV') === '1';
    }

    /** Verify a Spanish DNI/NIE without normalizing the previous stored value. */
    private static function document(string $value): string
    {
        $value = strtoupper($value);
        if (!preg_match('/^([XYZ][0-9]{7}|[0-9]{8})([A-Z])$/D', $value, $parts)) {
            throw new RuntimeException('Introdueix un DNI o NIE vàlid.', 422);
        }
        $number = strtr($parts[1], ['X'=>'0', 'Y'=>'1', 'Z'=>'2']);
        if ('TRWAGMYFPDXBNJZSQVHLCKE'[(int)$number % 23] !== $parts[2]) {
            throw new RuntimeException('La lletra del DNI o NIE no és correcta.', 422);
        }
        return $value;
    }

    private static function identitySafe(): string
    {
        return "(i.TIPUS_INSC='I' AND i.`INSC CURS`='0' AND i.GENERAT=0
            AND TRIM(COALESCE(i.IDPAG,'')) IN ('','0')
            AND TRIM(COALESCE(i.PAGAMENT,'')) REGEXP '^$|^0+([.]0+)?
            AND TRIM(COALESCE(i.FACTURA_RELACIONADA,'')) IN ('','0')
            AND TRIM(COALESCE(i.USUARI,''))=''
            AND TRIM(COALESCE(i.`OBS CERT`,''))=''
            AND TRIM(COALESCE(i.CERTIFICAT,''))=''
            AND NOT EXISTS (SELECT 1 FROM regal g WHERE g.USAT=i.ID))";
    }

    private static function supported(string $value, int $max, bool $multiline): bool
    {
        if (strlen($value) > $max * 4 || preg_match('//u', $value) !== 1
            || preg_match_all('/./us', $value) > $max
            || strpbrk($value, '<>') !== false
            || preg_match($multiline ? '/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/' : '/[\x00-\x1F\x7F]/', $value) === 1) {
            return false;
        }
        // MySQL's legacy latin1 is Windows-1252; never silently replace
        // unsupported characters or truncate a legacy value on saving.
        if (!function_exists('iconv')) throw new RuntimeException('Validació de caràcters no disponible', 503);
        $encoded = @iconv('UTF-8', 'Windows-1252', $value);
        return is_string($encoded) && @iconv('Windows-1252', 'UTF-8', $encoded) === $value;
    }

    /** Existing purchase/redemption markers are not free-form notes. */
    public static function technicalObservation(string $column, string $value): bool
    {
        if ($column === 'COMENTARIS') return stripos($value, 'REVISAT DUPLICAT') !== false;
        return in_array($column, ['OBSERVACIONS', 'pag_observacions', 'reclamat'], true) && (
            preg_match('/(?:^|[^A-Z0-9_])(?:PACK(?:_[A-Z0-9_]+)?|RID|RH1)\|/i', $value) === 1
            || stripos($value, 'CURS REGAL') !== false
        );
    }

    /** MySQL DATETIME, optional time on input. Never coerce impossible dates. */
    private static function claimDate(mixed $raw, bool $expected): ?string
    {
        if ($raw === null && $expected) return null;
        if ($raw === '' && !$expected) return null;
        if (!is_string($raw) || preg_match('/^([1-9][0-9]{3})-([0-9]{2})-([0-9]{2})(?: ([0-9]{2}):([0-9]{2}):([0-9]{2}))?$/D', $raw, $m) !== 1
            || !checkdate((int) $m[2], (int) $m[3], (int) $m[1])
            || ($expected && !isset($m[4]))
            || (isset($m[4]) && ((int) $m[4] > 23 || (int) $m[5] > 59 || (int) $m[6] > 59))) {
            throw new RuntimeException('Data de reclamació invàlida. Format AAAA-MM-DD o AAAA-MM-DD HH:MM:SS.', 422);
        }
        return isset($m[4]) ? $raw : $raw . ' 00:00:00';
    }

    private static function validate(array $field, mixed $raw, bool $expected = false): ?string
    {
        [$column, $label, $max, $required, $multiline] = $field;
        if ($column === 'data_reclamacio') return self::claimDate($raw, $expected);
        if ($raw === null && $expected) return null;
        if (!is_string($raw) || !self::supported($raw, $max, $multiline)) {
            throw new RuntimeException('Valor no admès: ' . $label, 422);
        }
        if (self::technicalObservation($column, $raw)) {
            throw new RuntimeException('Les observacions contenen dades tècniques de la inscripció i necessiten una edició específica.', 422);
        }
        if ($expected) return $raw; // exact old bytes, including spaces
        $value = trim($raw);
        if ($required && $value === '') throw new RuntimeException('Camp obligatori: ' . $label, 422);
        if ($column === 'DNI') return self::document($value);
        if ($column === 'CORREU' && !filter_var($value, FILTER_VALIDATE_EMAIL)) {
            throw new RuntimeException('Introdueix un correu acadèmic vàlid.', 422);
        }
        if ($column === 'TELEFON' && (preg_match('/^[1-9][0-9]{0,9}$/D', $value) !== 1
            || (int) $value > 2147483647)) {
            throw new RuntimeException('El telèfon ha de ser numèric i compatible amb el camp actual', 422);
        }
        return $value;
    }

    private static function latestJoin(): string
    {
        // The general profile uses the latest enrollment. Equal timestamps
        // are resolved by ID, and the same test is inside the atomic UPDATE.
        return ' LEFT JOIN inscripcions newer ON newer.DNI = i.DNI AND (newer.DATA_INSC > i.DATA_INSC'
            . ' OR (newer.DATA_INSC = i.DATA_INSC AND newer.ID > i.ID))';
    }

    /** REGAL can use an opaque redemption code in pag_observacions. */
    private static function paymentAgreementSafe(): string
    {
        return "(UPPER(COALESCE(i.TIPUS_INSC,''))<>'R' AND UPPER(COALESCE(i.`INSC CURS`,''))<>'R'
            AND UPPER(COALESCE(i.OBSERVACIONS,'')) NOT LIKE '%CURS REGAL%'
            AND NOT EXISTS (SELECT 1 FROM regal g WHERE g.USAT=i.ID
                OR BINARY g.CODI=BINARY NULLIF(i.pag_observacions,'')))";
    }

    public static function snapshotSql(string $scope): string
    {
        $columns = array_map(static fn (array $f): string => 'i.' . chr(96) . $f[0] . chr(96), self::fields($scope));
        if ($scope === 'payment') $columns[] = 'CASE WHEN '.self::paymentAgreementSafe().' THEN 1 ELSE 0 END';
        if (isset(self::fields($scope)['dni'])) {
            $columns[] = 'CASE WHEN '.self::identitySafe().' THEN 1 ELSE 0 END';
            $columns[] = 'CASE WHEN NOT EXISTS (SELECT 1 FROM inscripcions sibling WHERE sibling.DNI=i.DNI AND sibling.ID<>i.ID)
                AND NOT EXISTS (SELECT 1 FROM aobservacions note WHERE note.dni=i.DNI) THEN 1 ELSE 0 END';
        }
        return 'SELECT i.ID, ' . implode(', ', $columns) . ' FROM inscripcions i'
            . ($scope === 'general' ? self::latestJoin() : '')
            . ' WHERE i.ID = ? AND BINARY i.DNI = BINARY ?'
            . ($scope === 'general' ? ' AND newer.ID IS NULL' : '') . ' LIMIT 2';
    }

    /** Pure planner: column names never come from request data. */
    public static function plan(string $scope, int $id, string $dni, array $changes): array
    {
        $fields = self::fields($scope);
        if ($changes === [] || count($changes) > count($fields) || array_is_list($changes)) {
            throw new RuntimeException('Canvis invàlids', 422);
        }
        $sets = $conditions = $newValues = $oldValues = $audit = [];
        foreach ($changes as $key => $change) {
            if (!isset($fields[$key]) || !is_array($change) || count($change) !== 2
                || !array_key_exists('old', $change) || !array_key_exists('value', $change)) {
                throw new RuntimeException('Camp d’edició no admès', 422);
            }
            $old = self::validate($fields[$key], $change['old'], true);
            $value = self::validate($fields[$key], $change['value']);
            if ($old === $value || ($old === null && $value === '')) continue;
            $column = 'i.' . chr(96) . $fields[$key][0] . chr(96);
            $sets[] = $column . ' = ?';
            // Compare exact UTF-8 bytes, not the case/accent-insensitive
            // WEB collation; NULL is different from an empty string.
            $conditions[] = '(BINARY CONVERT(' . $column . ' USING utf8mb4) <=> BINARY ?)';
            $newValues[] = $value;
            $oldValues[] = $old;
            $audit[$key] = ['old'=>$old, 'value'=>$value];
        }
        if ($sets === []) throw new RuntimeException('No hi ha canvis per desar', 422);
        if ($scope === 'payment' && isset($audit['pag_observacions'])) $conditions[] = self::paymentAgreementSafe();
        $join = $scope === 'general' ? self::latestJoin() : '';
        $joinParams = [];
        if (isset($audit['dni']) || isset($audit['correu'])) {
            $conditions[] = self::identitySafe();
        }
        if (isset($audit['dni'])) {
            $join .= ' LEFT JOIN inscripcions linked ON linked.ID<>i.ID AND (linked.DNI=i.DNI OR linked.DNI=?)';
            $joinParams[] = $audit['dni']['value'];
            $conditions[] = 'linked.ID IS NULL';
            $conditions[] = 'NOT EXISTS (SELECT 1 FROM aobservacions note WHERE note.dni=i.DNI OR note.dni=?)';
            $oldValues[] = $audit['dni']['value'];
        }
        $sql = 'UPDATE inscripcions i' . $join
            . ' SET ' . implode(', ', $sets) . ' WHERE i.ID = ? AND BINARY i.DNI = BINARY ?'
            . ($scope === 'general' ? ' AND newer.ID IS NULL' : '')
            . ' AND ' . implode(' AND ', $conditions);
        return ['sql' => $sql, 'types' => str_repeat('s', count($joinParams) + count($sets)) . 'is' . str_repeat('s', count($oldValues)),
            'params' => array_merge($joinParams, $newValues, [$id, $dni], $oldValues), 'audit'=>$audit];
    }

    public static function snapshot(string $scope, int $id, string $dni): array
    {
        $fields = self::fields($scope);
        $db = new LegacyConnexioWeb();
        $db->connectarBD();
        try {
            $stmt = $db->prepare(self::snapshotSql($scope));
            if (!$stmt instanceof mysqli_stmt) throw new RuntimeException('Edició no disponible', 503);
            try {
                if (!$stmt->bind_param('is', $id, $dni) || !$stmt->execute() || !$stmt->store_result()) {
                    throw new RuntimeException('Edició no disponible', 503);
                }
                if ($stmt->num_rows !== 1) throw new RuntimeException('La matrícula ha canviat. Torna a consultar l’alumne.', 409);
                $row = array_fill(0, count($fields) + 1 + ($scope==='payment'?1:0) + (isset($fields['dni'])?2:0), null);
                $bindings = [];
                foreach ($row as &$v) $bindings[] = &$v;
                unset($v);
                if (!$stmt->bind_result(...$bindings) || $stmt->fetch() !== true || (int) $row[0] !== $id) {
                    throw new RuntimeException('Edició no disponible', 503);
                }
                $result = [];
                $i = 1;
                foreach ($fields as $key => $field) {
                    $value = $row[$i++];
                    $value = $value === null ? null : (string) $value;
                    $editable = $value === null || (self::supported($value, $field[2], $field[4])
                        && !self::technicalObservation($field[0], $value));
                    if ($key === 'pag_observacions' && (string)$row[count($fields)+1] !== '1') $editable = false;
                    if ($key === 'dni' || $key === 'correu') {
                        $editable = $editable && (string)$row[count($fields)+1] === '1'
                            && ($key !== 'dni' || (string)$row[count($fields)+2] === '1');
                    }
                    if ($key === 'data_reclamacio') {
                        try {
                            self::claimDate($value, true);
                            $editable = true;
                        } catch (RuntimeException $error) {
                            $editable = false;
                        }
                    }
                    // Never truncate or overwrite an oversized or incompatible
                    // historical value. It remains visible in the read view.
                    $result[] = ['key' => $key, 'label' => $field[1],
                        'value' => $editable ? $value : null, 'max' => $field[2],
                        'required' => $field[3], 'multiline' => $field[4], 'editable' => $editable];
                }
                return ['ok' => true, 'id' => (string) $id, 'scope' => $scope, 'fields' => $result];
            } finally {
                $stmt->close();
            }
        } finally {
            if ($db->connexio instanceof mysqli) $db->desconectarBD();
        }
    }

    public static function save(string $scope, int $id, string $dni, array $changes): void
    {
        $plan = self::plan($scope, $id, $dni, $changes);
        if (isset($plan['audit']['dni']) || isset($plan['audit']['correu'])) {
            throw new RuntimeException('La correcció d’identitat requereix auditoria.', 503);
        }
        $db = new LegacyConnexioWeb();
        $db->connectarBD();
        try {
            // Prevent permissive SQL modes from silently coercing text.
            if (!$db->connexio->set_charset('utf8mb4')
                || !$db->connexio->query("SET SESSION sql_mode = CONCAT_WS(',', NULLIF(@@SESSION.sql_mode, ''), 'STRICT_ALL_TABLES')")) {
                throw new RuntimeException('Edició no disponible', 503);
            }
            $stmt = $db->prepare($plan['sql']);
            if (!$stmt instanceof mysqli_stmt) throw new RuntimeException('Edició no disponible', 503);
            try {
                $params = $plan['params'];
                if (!$stmt->bind_param($plan['types'], ...$params) || !$stmt->execute()) {
                    throw new RuntimeException('No s’han pogut desar les dades', 503);
                }
                if ($stmt->affected_rows !== 1) {
                    throw new RuntimeException('Les dades han canviat. Torna a obrir l’edició abans de desar.', 409);
                }
            } finally {
                $stmt->close();
            }
        } finally {
            if ($db->connexio instanceof mysqli) $db->desconectarBD();
        }
    }
}

            AND TRIM(COALESCE(i.FACTURA_RELACIONADA,'')) IN ('','0')
            AND TRIM(COALESCE(i.USUARI,''))=''
            AND TRIM(COALESCE(i.`OBS CERT`,''))=''
            AND TRIM(COALESCE(i.CERTIFICAT,''))=''
            AND NOT EXISTS (SELECT 1 FROM regal g WHERE g.USAT=i.ID))";
    }

    private static function supported(string $value, int $max, bool $multiline): bool
    {
        if (strlen($value) > $max * 4 || preg_match('//u', $value) !== 1
            || preg_match_all('/./us', $value) > $max
            || strpbrk($value, '<>') !== false
            || preg_match($multiline ? '/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/' : '/[\x00-\x1F\x7F]/', $value) === 1) {
            return false;
        }
        // MySQL's legacy latin1 is Windows-1252; never silently replace
        // unsupported characters or truncate a legacy value on saving.
        if (!function_exists('iconv')) throw new RuntimeException('Validació de caràcters no disponible', 503);
        $encoded = @iconv('UTF-8', 'Windows-1252', $value);
        return is_string($encoded) && @iconv('Windows-1252', 'UTF-8', $encoded) === $value;
    }

    /** Existing purchase/redemption markers are not free-form notes. */
    public static function technicalObservation(string $column, string $value): bool
    {
        if ($column === 'COMENTARIS') return stripos($value, 'REVISAT DUPLICAT') !== false;
        return in_array($column, ['OBSERVACIONS', 'pag_observacions', 'reclamat'], true) && (
            preg_match('/(?:^|[^A-Z0-9_])(?:PACK(?:_[A-Z0-9_]+)?|RID|RH1)\|/i', $value) === 1
            || stripos($value, 'CURS REGAL') !== false
        );
    }

    /** MySQL DATETIME, optional time on input. Never coerce impossible dates. */
    private static function claimDate(mixed $raw, bool $expected): ?string
    {
        if ($raw === null && $expected) return null;
        if ($raw === '' && !$expected) return null;
        if (!is_string($raw) || preg_match('/^([1-9][0-9]{3})-([0-9]{2})-([0-9]{2})(?: ([0-9]{2}):([0-9]{2}):([0-9]{2}))?$/D', $raw, $m) !== 1
            || !checkdate((int) $m[2], (int) $m[3], (int) $m[1])
            || ($expected && !isset($m[4]))
            || (isset($m[4]) && ((int) $m[4] > 23 || (int) $m[5] > 59 || (int) $m[6] > 59))) {
            throw new RuntimeException('Data de reclamació invàlida. Format AAAA-MM-DD o AAAA-MM-DD HH:MM:SS.', 422);
        }
        return isset($m[4]) ? $raw : $raw . ' 00:00:00';
    }

    private static function validate(array $field, mixed $raw, bool $expected = false): ?string
    {
        [$column, $label, $max, $required, $multiline] = $field;
        if ($column === 'data_reclamacio') return self::claimDate($raw, $expected);
        if ($raw === null && $expected) return null;
        if (!is_string($raw) || !self::supported($raw, $max, $multiline)) {
            throw new RuntimeException('Valor no admès: ' . $label, 422);
        }
        if (self::technicalObservation($column, $raw)) {
            throw new RuntimeException('Les observacions contenen dades tècniques de la inscripció i necessiten una edició específica.', 422);
        }
        if ($expected) return $raw; // exact old bytes, including spaces
        $value = trim($raw);
        if ($required && $value === '') throw new RuntimeException('Camp obligatori: ' . $label, 422);
        if ($column === 'DNI') return self::document($value);
        if ($column === 'CORREU' && !filter_var($value, FILTER_VALIDATE_EMAIL)) {
            throw new RuntimeException('Introdueix un correu acadèmic vàlid.', 422);
        }
        if ($column === 'TELEFON' && (preg_match('/^[1-9][0-9]{0,9}$/D', $value) !== 1
            || (int) $value > 2147483647)) {
            throw new RuntimeException('El telèfon ha de ser numèric i compatible amb el camp actual', 422);
        }
        return $value;
    }

    private static function latestJoin(): string
    {
        // The general profile uses the latest enrollment. Equal timestamps
        // are resolved by ID, and the same test is inside the atomic UPDATE.
        return ' LEFT JOIN inscripcions newer ON newer.DNI = i.DNI AND (newer.DATA_INSC > i.DATA_INSC'
            . ' OR (newer.DATA_INSC = i.DATA_INSC AND newer.ID > i.ID))';
    }

    /** REGAL can use an opaque redemption code in pag_observacions. */
    private static function paymentAgreementSafe(): string
    {
        return "(UPPER(COALESCE(i.TIPUS_INSC,''))<>'R' AND UPPER(COALESCE(i.`INSC CURS`,''))<>'R'
            AND UPPER(COALESCE(i.OBSERVACIONS,'')) NOT LIKE '%CURS REGAL%'
            AND NOT EXISTS (SELECT 1 FROM regal g WHERE g.USAT=i.ID
                OR BINARY g.CODI=BINARY NULLIF(i.pag_observacions,'')))";
    }

    public static function snapshotSql(string $scope): string
    {
        $columns = array_map(static fn (array $f): string => 'i.' . chr(96) . $f[0] . chr(96), self::fields($scope));
        if ($scope === 'payment') $columns[] = 'CASE WHEN '.self::paymentAgreementSafe().' THEN 1 ELSE 0 END';
        if (isset(self::fields($scope)['dni'])) {
            $columns[] = 'CASE WHEN '.self::identitySafe().' THEN 1 ELSE 0 END';
            $columns[] = 'CASE WHEN NOT EXISTS (SELECT 1 FROM inscripcions sibling WHERE sibling.DNI=i.DNI AND sibling.ID<>i.ID)
                AND NOT EXISTS (SELECT 1 FROM aobservacions note WHERE note.dni=i.DNI) THEN 1 ELSE 0 END';
        }
        return 'SELECT i.ID, ' . implode(', ', $columns) . ' FROM inscripcions i'
            . ($scope === 'general' ? self::latestJoin() : '')
            . ' WHERE i.ID = ? AND BINARY i.DNI = BINARY ?'
            . ($scope === 'general' ? ' AND newer.ID IS NULL' : '') . ' LIMIT 2';
    }

    /** Pure planner: column names never come from request data. */
    public static function plan(string $scope, int $id, string $dni, array $changes): array
    {
        $fields = self::fields($scope);
        if ($changes === [] || count($changes) > count($fields) || array_is_list($changes)) {
            throw new RuntimeException('Canvis invàlids', 422);
        }
        $sets = $conditions = $newValues = $oldValues = $audit = [];
        foreach ($changes as $key => $change) {
            if (!isset($fields[$key]) || !is_array($change) || count($change) !== 2
                || !array_key_exists('old', $change) || !array_key_exists('value', $change)) {
                throw new RuntimeException('Camp d’edició no admès', 422);
            }
            $old = self::validate($fields[$key], $change['old'], true);
            $value = self::validate($fields[$key], $change['value']);
            if ($old === $value || ($old === null && $value === '')) continue;
            $column = 'i.' . chr(96) . $fields[$key][0] . chr(96);
            $sets[] = $column . ' = ?';
            // Compare exact UTF-8 bytes, not the case/accent-insensitive
            // WEB collation; NULL is different from an empty string.
            $conditions[] = '(BINARY CONVERT(' . $column . ' USING utf8mb4) <=> BINARY ?)';
            $newValues[] = $value;
            $oldValues[] = $old;
            $audit[$key] = ['old'=>$old, 'value'=>$value];
        }
        if ($sets === []) throw new RuntimeException('No hi ha canvis per desar', 422);
        if ($scope === 'payment' && isset($audit['pag_observacions'])) $conditions[] = self::paymentAgreementSafe();
        $join = $scope === 'general' ? self::latestJoin() : '';
        $joinParams = [];
        if (isset($audit['dni']) || isset($audit['correu'])) {
            $conditions[] = self::identitySafe();
        }
        if (isset($audit['dni'])) {
            $join .= ' LEFT JOIN inscripcions linked ON linked.ID<>i.ID AND (linked.DNI=i.DNI OR linked.DNI=?)';
            $joinParams[] = $audit['dni']['value'];
            $conditions[] = 'linked.ID IS NULL';
            $conditions[] = 'NOT EXISTS (SELECT 1 FROM aobservacions note WHERE note.dni=i.DNI OR note.dni=?)';
            $oldValues[] = $audit['dni']['value'];
        }
        $sql = 'UPDATE inscripcions i' . $join
            . ' SET ' . implode(', ', $sets) . ' WHERE i.ID = ? AND BINARY i.DNI = BINARY ?'
            . ($scope === 'general' ? ' AND newer.ID IS NULL' : '')
            . ' AND ' . implode(' AND ', $conditions);
        return ['sql' => $sql, 'types' => str_repeat('s', count($joinParams) + count($sets)) . 'is' . str_repeat('s', count($oldValues)),
            'params' => array_merge($joinParams, $newValues, [$id, $dni], $oldValues), 'audit'=>$audit];
    }

    public static function snapshot(string $scope, int $id, string $dni): array
    {
        $fields = self::fields($scope);
        $db = new LegacyConnexioWeb();
        $db->connectarBD();
        try {
            $stmt = $db->prepare(self::snapshotSql($scope));
            if (!$stmt instanceof mysqli_stmt) throw new RuntimeException('Edició no disponible', 503);
            try {
                if (!$stmt->bind_param('is', $id, $dni) || !$stmt->execute() || !$stmt->store_result()) {
                    throw new RuntimeException('Edició no disponible', 503);
                }
                if ($stmt->num_rows !== 1) throw new RuntimeException('La matrícula ha canviat. Torna a consultar l’alumne.', 409);
                $row = array_fill(0, count($fields) + 1 + ($scope==='payment'?1:0) + (isset($fields['dni'])?2:0), null);
                $bindings = [];
                foreach ($row as &$v) $bindings[] = &$v;
                unset($v);
                if (!$stmt->bind_result(...$bindings) || $stmt->fetch() !== true || (int) $row[0] !== $id) {
                    throw new RuntimeException('Edició no disponible', 503);
                }
                $result = [];
                $i = 1;
                foreach ($fields as $key => $field) {
                    $value = $row[$i++];
                    $value = $value === null ? null : (string) $value;
                    $editable = $value === null || (self::supported($value, $field[2], $field[4])
                        && !self::technicalObservation($field[0], $value));
                    if ($key === 'pag_observacions' && (string)$row[count($fields)+1] !== '1') $editable = false;
                    if ($key === 'dni' || $key === 'correu') {
                        $editable = $editable && (string)$row[count($fields)+1] === '1'
                            && ($key !== 'dni' || (string)$row[count($fields)+2] === '1');
                    }
                    if ($key === 'data_reclamacio') {
                        try {
                            self::claimDate($value, true);
                            $editable = true;
                        } catch (RuntimeException $error) {
                            $editable = false;
                        }
                    }
                    // Never truncate or overwrite an oversized or incompatible
                    // historical value. It remains visible in the read view.
                    $result[] = ['key' => $key, 'label' => $field[1],
                        'value' => $editable ? $value : null, 'max' => $field[2],
                        'required' => $field[3], 'multiline' => $field[4], 'editable' => $editable];
                }
                return ['ok' => true, 'id' => (string) $id, 'scope' => $scope, 'fields' => $result];
            } finally {
                $stmt->close();
            }
        } finally {
            if ($db->connexio instanceof mysqli) $db->desconectarBD();
        }
    }

    public static function save(string $scope, int $id, string $dni, array $changes): void
    {
        $plan = self::plan($scope, $id, $dni, $changes);
        $db = new LegacyConnexioWeb();
        $db->connectarBD();
        try {
            // Prevent permissive SQL modes from silently coercing text.
            if (!$db->connexio->set_charset('utf8mb4')
                || !$db->connexio->query("SET SESSION sql_mode = CONCAT_WS(',', NULLIF(@@SESSION.sql_mode, ''), 'STRICT_ALL_TABLES')")) {
                throw new RuntimeException('Edició no disponible', 503);
            }
            $stmt = $db->prepare($plan['sql']);
            if (!$stmt instanceof mysqli_stmt) throw new RuntimeException('Edició no disponible', 503);
            try {
                $params = $plan['params'];
                if (!$stmt->bind_param($plan['types'], ...$params) || !$stmt->execute()) {
                    throw new RuntimeException('No s’han pogut desar les dades', 503);
                }
                if ($stmt->affected_rows !== 1) {
                    throw new RuntimeException('Les dades han canviat. Torna a obrir l’edició abans de desar.', 409);
                }
            } finally {
                $stmt->close();
            }
        } finally {
            if ($db->connexio instanceof mysqli) $db->desconectarBD();
        }
    }
}
