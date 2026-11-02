<?php

declare(strict_types=1);

/**
 * UC-111: consistent witness of the existing WEB JASOM enrollment facts.
 *
 * NOT a verified-person directory and NOT a fiscal approval: DNI/USUARI
 * remain legacy academic fields. Their values are compared only to detect
 * edits between the SIF staging checks; never use the digest as a party key.
 */
final class Uc111JasomEnrollmentFacts
{
    /** @return array{sha256:string,idpag:int} */
    public static function witness(mysqli $db, int $idInsc): array
    {
        if ($idInsc < 1) {
            throw new RuntimeException('UC111_STAGE_ENROLLMENT_FACTS_UNTRUSTED', 503);
        }
        try {
            $stmt = $db->prepare(
                'SELECT i.ID,i.IDPAG,i.CURS,i.ANY,i.MES,i.USUARI,' .
                'i.DNI,i.NOM,i.COGNOMS,i.A_PAGAR,i.TIPUS_DESC,i.VALID_DESC,r.VALIDAT,' .
                'i.`INSC CURS` ' .
                'FROM inscripcions i JOIN recent_titulat r ON r.ID_INSC=i.ID ' .
                'WHERE i.ID=? LIMIT 2'
            );
            if ($stmt === false) {
                throw new RuntimeException('UC111_STAGE_ENROLLMENT_FACTS_UNTRUSTED');
            }
            try {
                if (!$stmt->bind_param('i', $idInsc)
                    || !$stmt->execute()
                    || !$stmt->store_result()
                    || $stmt->num_rows !== 1
                    || !$stmt->bind_result(
                        $id, $idpag, $course, $year, $edition, $user,
                        $document, $name, $surnames, $net,
                        $discountType, $discountValid, $noviceState, $enrollmentState
                    )
                    || $stmt->fetch() !== true) {
                    throw new RuntimeException('UC111_STAGE_ENROLLMENT_FACTS_UNTRUSTED');
                }
                return self::fromRow([
                    'ID'=>$id,'IDPAG'=>$idpag,'CURS'=>$course,
                    'ANY'=>$year,'MES'=>$edition,'USUARI'=>$user,
                    'DNI'=>$document,'NOM'=>$name,'COGNOMS'=>$surnames,
                    'A_PAGAR'=>$net,'TIPUS_DESC'=>$discountType,
                    'VALID_DESC'=>$discountValid,'VALIDAT'=>$noviceState,
                    'ENROLLMENT_STATUS'=>$enrollmentState,
                ], $idInsc);
            } finally {
                $stmt->close();
            }
        } catch (Throwable $ignored) {
            // Do not leak source document, student name, SQL or DB credentials.
            throw new RuntimeException('UC111_STAGE_ENROLLMENT_FACTS_UNTRUSTED', 503);
        }
    }

    /**
     * Pure contract for an exact persisted DB row (not browser payload).
     * @param array<string,mixed> $row
     * @return array{sha256:string,idpag:int}
     */
    public static function fromRow(array $row, int $idInsc): array
    {
        $fields = [
            'ID','IDPAG','CURS','ANY','MES','USUARI','DNI','NOM',
            'COGNOMS','A_PAGAR','TIPUS_DESC','VALID_DESC','VALIDAT','ENROLLMENT_STATUS',
        ];
        $keys = array_keys($row);
        sort($keys, SORT_STRING);
        $wanted = $fields;
        sort($wanted, SORT_STRING);
        if ($keys !== $wanted || $idInsc < 1
            || !in_array($row['ID'], [$idInsc, (string)$idInsc], true)
            || $row['CURS'] !== 'JASOM'
            || !in_array($row['VALIDAT'], [0,'0'], true)
            || !in_array($row['ENROLLMENT_STATUS'], [0,1,'0','1'], true)
            || !in_array($row['VALID_DESC'], [0,1,2,'0','1','2'], true)) {
            throw new RuntimeException('UC111_STAGE_ENROLLMENT_FACTS_UNTRUSTED', 503);
        }
        $idpag = self::positiveId($row['IDPAG']);
        $year = self::positiveId($row['ANY']);
        // WEB schema-candidates: usuari INT NOT NULL (academic Moodle
        // correspondence only), TIPUS_DESC TINYINT, MES VARCHAR(2).
        // These fields are checked for coherent source data, NOT treated as
        // proof of verified identity or of a future promotional grant.
        $academicUser = self::academicUser($row['USUARI']);
        $discountType = self::unsignedTinyint($row['TIPUS_DESC']);
        if ($year < 2000
            || !is_string($row['MES'])
            || preg_match('/^[A-Za-z0-9]{1,2}$/D', $row['MES']) !== 1
            || !is_string($row['DNI']) || trim($row['DNI']) === ''
            || self::characters($row['DNI']) > 10
            || !is_string($row['NOM']) || trim($row['NOM']) === ''
            || self::characters($row['NOM']) > 50
            || !is_string($row['COGNOMS'])
            || self::characters($row['COGNOMS']) > 50
            || !is_string($row['A_PAGAR'])
            || preg_match('/^(0|[1-9][0-9]{0,7})\.[0-9]{2}$/D', $row['A_PAGAR']) !== 1
        ) {
            throw new RuntimeException('UC111_STAGE_ENROLLMENT_FACTS_UNTRUSTED', 503);
        }
        // A_PAGAR is an enrollment contract datum, not a complete fiscal
        // snapshot. Its original persisted value must not silently change.
        $canonical = [];
        foreach ($fields as $field) {
            $canonical[$field] = (string) $row[$field];
        }
        $canonical['ID'] = (string)$idInsc;
        $canonical['IDPAG'] = (string)$idpag;
        $canonical['ANY'] = (string)$year;
        $canonical['USUARI'] = (string)$academicUser;
        $canonical['TIPUS_DESC'] = (string)$discountType;
        $canonical['VALID_DESC'] = (string)(int)$row['VALID_DESC'];
        $canonical['VALIDAT'] = '0';
        $canonical['ENROLLMENT_STATUS'] = (string)(int)$row['ENROLLMENT_STATUS'];
        return [
            'sha256'=>hash(
                'sha256',
                'uc111:academic-enrollment-witness:v2|'
                    .json_encode($canonical, JSON_UNESCAPED_UNICODE
                        | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)
            ),
            'idpag'=>$idpag,
        ];
    }

    private static function characters(string $text): int
    {
        $count = preg_match_all('/./us', $text);
        if (!is_int($count)) {
            throw new RuntimeException('UC111_STAGE_ENROLLMENT_FACTS_UNTRUSTED', 503);
        }
        return $count;
    }

    private static function unsignedTinyint(mixed $raw): int
    {
        if (!is_int($raw)
            && !(is_string($raw)
                && preg_match('/^(0|[1-9][0-9]{0,2})$/D', $raw) === 1)) {
            throw new RuntimeException('UC111_STAGE_ENROLLMENT_FACTS_UNTRUSTED', 503);
        }
        $value = (int) $raw;
        if ($value < 0 || $value > 99 || (string)$value !== (string)$raw) {
            throw new RuntimeException('UC111_STAGE_ENROLLMENT_FACTS_UNTRUSTED', 503);
        }
        return $value;
    }

    private static function positiveId(mixed $raw): int
    {
        if (is_int($raw) && $raw > 0) return $raw;
        if (is_string($raw) && preg_match('/^[1-9][0-9]*$/D', $raw) === 1) {
            $number = filter_var($raw, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
            if ($number !== false && (string)$number === $raw) return $number;
        }
        throw new RuntimeException('UC111_STAGE_ENROLLMENT_FACTS_UNTRUSTED', 503);
    }

    /** UC087 preserves zero; this field never supplies the person identity. */
    private static function academicUser(mixed $raw): int
    {
        if ((is_int($raw) && $raw>=0)
            || (is_string($raw) && preg_match('/^(0|[1-9][0-9]{0,9})$/D',$raw)===1)) {
            $value=filter_var($raw,FILTER_VALIDATE_INT,['options'=>['min_range'=>0,'max_range'=>2147483647]]);
            if ($value!==false && (string)$value===(string)$raw) return $value;
        }
        throw new RuntimeException('UC111_STAGE_ENROLLMENT_FACTS_UNTRUSTED',503);
    }
}
