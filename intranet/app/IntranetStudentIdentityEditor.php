<?php
declare(strict_types=1);

/**
 * #2023 identity editor: read-only snapshot and change preview.
 * The separately gated writer revalidates the scope in its own transaction.
 * Separate from the bounded personal editor and the fiscal recipient.
 */
final class IntranetStudentIdentityEditor
{
    private const TYPES = ['DNI', 'NIE', 'PASSAPORT', 'DOC_ID_ESTRANGER', 'ALTRE_ACREDITATIU'];

    public static function assertPreviewEnabled(): void
    {
        if (getenv('SIF_ENV') !== 'development'
            || getenv('INTRA_ACADEMIC_IDENTITY_PREVIEW_ENABLED') !== '1') {
            throw new RuntimeException('Previsualització d’identitat no disponible', 503);
        }
    }

    private static function scope(string $scope): void
    {
        if (!in_array($scope, ['general', 'enrollment'], true)) {
            throw new RuntimeException('Àmbit d’identitat invàlid', 422);
        }
    }

    /** Format candidate, aligned with UC087; does not claim authenticity. */
    public static function document(string $raw, ?string $type, ?string $country, int $capacity): string
    {
        if (!in_array($type, self::TYPES, true)
            || $country === null || preg_match('/^[A-Z]{2}$/D', $country) !== 1) {
            throw new RuntimeException('Document històric sense classificació; necessita revisió específica.', 422);
        }
        // Reject non-ASCII first; preserve the legacy slash in foreign IDs.
        if (strlen($raw) > 120 || preg_match('/[^\x20-\x7e]/', $raw) === 1) {
            throw new RuntimeException('Format de document invàlid', 422);
        }
        $number = strtoupper(trim($raw));
        if ($type === 'DNI' || $type === 'NIE') {
            $number = str_replace([' ', '.', '-'], '', $number);
            $letters = 'TRWAGMYFPDXBNJZSQVHLCKE';
            if ($country !== 'ES') throw new RuntimeException('País emissor incompatible amb DNI/NIE', 422);
            if ($type === 'DNI') {
                if (preg_match('/^[0-9]{8}[A-Z]$/D', $number) !== 1
                    || $letters[(int) substr($number, 0, 8) % 23] !== $number[8]) {
                    throw new RuntimeException('DNI invàlid', 422);
                }
            } else {
                if (preg_match('/^[XYZ][0-9]{7}[A-Z]$/D', $number) !== 1
                    || $letters[(int) (['X'=>'0','Y'=>'1','Z'=>'2'][$number[0]]
                        . substr($number, 1, 7)) % 23] !== $number[8]) {
                    throw new RuntimeException('NIE invàlid', 422);
                }
            }
        } elseif (strlen($number) < 3 || strlen($number) > 30
            || preg_match('~^[A-Z0-9][A-Z0-9 ./-]*[A-Z0-9]$~D', $number) !== 1) {
            throw new RuntimeException('Format de document estranger invàlid', 422);
        }
        if ($capacity < 1 || strlen($number) > $capacity) {
            throw new RuntimeException('El document supera la capacitat actual de WEB', 422);
        }
        return $number;
    }

    public static function email(string $raw, int $capacity): string
    {
        $email = trim($raw);
        if ($capacity < 1 || strlen($email) > min($capacity, 254)
            || preg_match('/[^\x21-\x7e]/', $email) === 1
            || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            throw new RuntimeException('Correu acadèmic invàlid o massa llarg', 422);
        }
        // Do not lowercase the stored local part; PAY currently normalizes
        // independently. Even a byte-only change requires identity revision.
        return $email;
    }

    /** @return array{dni:string,correu:?string} */
    public static function validate(array $row, array $expected, array $proposed, array $caps): array
    {
        foreach ([$expected, $proposed] as $input) {
            if (count($input) !== 2 || !array_key_exists('dni', $input)
                || !array_key_exists('correu', $input) || !is_string($input['dni'])
                || ($input['correu'] !== null && !is_string($input['correu']))) {
                throw new RuntimeException('Camps d’identitat invàlids', 422);
            }
        }
        if ($expected['dni'] !== $row['DNI'] || $expected['correu'] !== $row['CORREU']) {
            throw new RuntimeException('La identitat ha canviat. Torna a obrir la fitxa.', 409);
        }
        $dni = $proposed['dni'] === $row['DNI'] ? $row['DNI']
            : self::document($proposed['dni'], $row['TIPUS_DOCUMENT'], $row['PAIS_EMISSOR_DOCUMENT'], $caps['DNI']);
        $email = $row['CORREU'];
        if ($proposed['correu'] !== $email) {
            if ($proposed['correu'] === null) throw new RuntimeException('Cal un correu acadèmic vàlid', 422);
            $email = self::email($proposed['correu'], $caps['CORREU']);
        }
        if ($dni === $row['DNI'] && $email === $row['CORREU']) {
            throw new RuntimeException('No hi ha canvis per revisar', 422);
        }
        return ['dni'=>$dni, 'correu'=>$email];
    }

    public static function rows(mysqli $db, string $sql, string $types, array $params): array
    {
        $stmt = $db->prepare($sql);
        if (!$stmt instanceof mysqli_stmt) throw new RuntimeException('Consulta d’identitat no disponible', 503);
        try {
            if (($types !== '' && !$stmt->bind_param($types, ...$params))
                || !$stmt->execute() || !$stmt->store_result()) {
                throw new RuntimeException('Consulta d’identitat no disponible', 503);
            }
            $metadata = $stmt->result_metadata();
            if ($metadata === false) throw new RuntimeException('Consulta d’identitat no disponible', 503);
            $row = $bindings = [];
            try {
                foreach ($metadata->fetch_fields() as $field) {
                    $row[$field->name] = null;
                    $bindings[] = &$row[$field->name];
                }
            } finally { $metadata->free(); }
            if (!$stmt->bind_result(...$bindings)) throw new RuntimeException('Consulta d’identitat no disponible', 503);
            $rows = [];
            while (($status = $stmt->fetch()) === true) {
                $copy = [];
                foreach ($row as $key => $value) $copy[$key] = $value === null ? null : (string) $value;
                $rows[] = $copy;
            }
            if ($status === false || count($rows) !== (int)$stmt->num_rows) throw new RuntimeException('Consulta d’identitat no disponible', 503);
            return $rows;
        } finally { $stmt->close(); }
    }

    public static function snapshotSql(string $scope): string
    {
        self::scope($scope);
        return 'SELECT i.ID,i.DNI,i.CORREU,i.TIPUS_DOCUMENT,i.PAIS_EMISSOR_DOCUMENT,i.IDPAG,i.TIPUS_INSC
            FROM inscripcions i'
            . ($scope === 'general' ? ' LEFT JOIN inscripcions newer ON newer.DNI=i.DNI
                AND (newer.DATA_INSC>i.DATA_INSC OR (newer.DATA_INSC=i.DATA_INSC AND newer.ID>i.ID))' : '')
            . ' WHERE i.ID=? AND BINARY i.DNI=BINARY ?'
            . ($scope === 'general' ? ' AND newer.ID IS NULL' : '') . ' LIMIT 2';
    }

    private static function withSnapshot(string $scope, int $id, string $dni, callable $work): array
    {
        self::assertPreviewEnabled();
        self::scope($scope);
        require_once __DIR__.'/LegacyConnexioWeb.php';
        $legacy = new LegacyConnexioWeb();
        $legacy->connectarBD();
        try {
            $db = $legacy->connexio;
            if (!$db instanceof mysqli || !$db->set_charset('utf8mb4')) {
                throw new RuntimeException('Consulta d’identitat no disponible', 503);
            }
            $schema = self::rows($db, "SELECT DATABASE() AS db", '', []);
            if (($schema[0]['db'] ?? null) !== 'web_dev') {
                throw new RuntimeException('Esquema WEB no disponible', 503);
            }
            $cols = self::rows($db, "SELECT COLUMN_NAME, CHARACTER_MAXIMUM_LENGTH
                FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='inscripcions'
                AND COLUMN_NAME IN ('DNI','CORREU','TIPUS_DOCUMENT','PAIS_EMISSOR_DOCUMENT')", '', []);
            $caps = [];
            foreach ($cols as $col) $caps[$col['COLUMN_NAME']] = (int) $col['CHARACTER_MAXIMUM_LENGTH'];
            if (count($caps) !== 4 || $caps['DNI'] < 1 || $caps['CORREU'] < 1) {
                throw new RuntimeException('Esquema documental pendent de validació', 503);
            }
            $rows = self::rows($db, self::snapshotSql($scope), 'is', [$id,$dni]);
            if (count($rows) !== 1 || (int)$rows[0]['ID'] !== $id || $rows[0]['DNI'] !== $dni) {
                throw new RuntimeException('La matrícula ha canviat. Torna a consultar l’alumne.', 409);
            }
            return $work($db, $rows[0], $caps);
        } finally {
            if ($legacy->connexio instanceof mysqli) $legacy->desconectarBD();
        }
    }

    public static function snapshot(string $scope, int $id, string $dni): array
    {
        return self::withSnapshot($scope, $id, $dni, static function(mysqli $db, array $row, array $caps) use ($scope,$id): array {
            return ['ok'=>true,'id'=>(string)$id,'scope'=>$scope,
                'current'=>['dni'=>$row['DNI'],'correu'=>$row['CORREU']],
                'document_type'=>$row['TIPUS_DOCUMENT'],'issuer_country'=>$row['PAIS_EMISSOR_DOCUMENT'],
                'limits'=>['dni'=>min(30,$caps['DNI']),'correu'=>min(254,$caps['CORREU'])],
                'document_editable'=>in_array($row['TIPUS_DOCUMENT'],self::TYPES,true)
                    && is_string($row['PAIS_EMISSOR_DOCUMENT']) && preg_match('/^[A-Z]{2}$/D',$row['PAIS_EMISSOR_DOCUMENT'])===1,
                'can_save'=>false];
        });
    }

    public static function assertReason(string $reason): void
    {
        if (strlen($reason)>1020 || preg_match('//u',$reason)!==1 || preg_match_all('/./us',$reason)>255
            || preg_match('/[\x00-\x1f\x7f]/',$reason)===1 || trim($reason)==='') {
            throw new RuntimeException('Cal indicar un motiu breu del canvi',422);
        }
    }

    public static function preview(string $scope, int $id, string $dni, array $expected, array $proposed, string $reason, string $actor = ''): array
    {
        self::assertReason($reason);
        require_once __DIR__.'/IntranetStudentIdentityWriter.php';
        if (IntranetStudentIdentityWriter::enabled()) {
            return ['ok'=>true,'id'=>(string)$id,'scope'=>$scope]
                + IntranetStudentIdentityWriter::run($scope,$id,$dni,$expected,$proposed,$reason,$actor);
        }
        return self::withSnapshot($scope,$id,$dni,static function(mysqli $db,array $row,array $caps) use ($scope,$id,$expected,$proposed):array {
            $change=self::validate($row,$expected,$proposed,$caps);
            $blockers=[];
            // Current readers group by legacy DNI: even a matching number
            // of another type/country is ambiguous (#1314). No merge here.
            if ($change['dni']!==$row['DNI']) {
                $matches=self::rows($db,'SELECT COUNT(*) AS n FROM inscripcions WHERE DNI=? AND ID<>?','si',[$change['dni'],$id]);
                if ((int)($matches[0]['n']??1)>0) $blockers[]='DOCUMENT_DESTI_EXISTENT';
                $oldGroup=self::rows($db,'SELECT COUNT(*) AS n FROM inscripcions WHERE DNI=? AND ID<>?','si',[$row['DNI'],$id]);
                if ((int)($oldGroup[0]['n']??1)>0) $blockers[]='HISTORIC_IDENTITAT_COMPARTIT';
            }
            if (!in_array($row['TIPUS_INSC'],['I'],true)) $blockers[]='TIPUS_REQUEREIX_CONCILIACIO';
            if ((int)$row['IDPAG']>0) {
                $siblings=self::rows($db,'SELECT COUNT(*) AS n FROM inscripcions WHERE IDPAG=?','s',[$row['IDPAG']]);
                if ((int)($siblings[0]['n']??0)!==1) $blockers[]='IDPAG_COMPARTIT_O_INCONSISTENT';
            }
            // Preview is advisory, never an authorization, audit of a save,
            // or atomic duplicate check. PAY coordination is not yet wired.
            $blockers[]='PAY_I_AUDITORIA_PENDENTS';
            return ['ok'=>true,'id'=>(string)$id,'scope'=>$scope,'proposed'=>$change,
                'blockers'=>$blockers,'can_save'=>false];
        });
    }
}
