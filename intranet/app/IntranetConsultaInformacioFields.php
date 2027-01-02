<?php
declare(strict_types=1);

/** Read-only presentation and exact source selection for Consulta informació.
 * Codes are WEB codes, not inferred financial or Moodle states.
 */
final class IntranetConsultaInformacioFields
{
    public const ENROLLMENT_SQL = 'SELECT ID, ANY, MES, CURS, Grup, NOM, COGNOMS, DNI, CORREU,
        TELEFON, ADRECA, Codi_Postal, Poblacio, PERFIL, Titulacio, DATA_INSC,
        `INSC CURS` AS INSCRIT, TIPUS_INSC, TIPUS_DESC, PERENNE, INSC_MAILING, CERTIFICAT,
        `OBS CERT` AS OBS_CERT, GENERAT, OBSERVACIONS, COMENTARIS, DATA_BAIXA,
        MOTIU_BAIXA, QUI_BAIXA, USUARI AS MOODLE_USERNAME
        FROM inscripcions WHERE ID = ? AND BINARY DNI = BINARY ? LIMIT 2';

    public const OPTIONAL_COLUMNS_SQL = "SELECT COLUMN_NAME FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?
        AND COLUMN_NAME IN ('TIPUS_DOCUMENT','PAIS_EMISSOR_DOCUMENT','PAIS_DOMICILI','OBSERVACIONS_HUMANES')";
    public static function enrollmentSql(array $columns): string
    {
        $select=[];
        foreach (['TIPUS_DOCUMENT','PAIS_EMISSOR_DOCUMENT','PAIS_DOMICILI','OBSERVACIONS_HUMANES'] as $name) {
            $select[]=in_array($name,$columns,true)?'`'.$name.'`':'NULL AS `'.$name.'`';
        }
        return str_replace('FROM inscripcions',', '.implode(', ',$select).' FROM inscripcions',self::ENROLLMENT_SQL);
    }

    // Do not require a tutor to retrieve an edition. A missing/mismatched
    // classroom must not turn a course into a jornada or attribute another tutor.
    // Same exact group as the selected enrollment, retaining the original 0/1 population.
    public const GROUP_COUNT_SQL = "SELECT COUNT(*) AS TOTAL FROM inscripcions
        WHERE `INSC CURS` IN ('0','1') AND ANY=? AND BINARY MES=BINARY ?
        AND BINARY CURS=BINARY ? AND BINARY Grup=BINARY ?";
    public const COURSE_SQL = 'SELECT c.ID_CURS,c.NOM_CURS AS TITOL,c.HORES,c.DATAI,c.DATAF,
        a.GTAF_AULA AS GTAF,c.CURS_ESCOLAR,c.ESTAT,a.AULA AS ROOM
        FROM curs c LEFT JOIN aula a ON a.ID_AULA=c.ID_AULA AND BINARY a.AULA=BINARY ?
        WHERE BINARY c.ID_CURS=BINARY ? AND c.ANY=? AND BINARY c.MES=BINARY ?
        AND BINARY c.CURS=BINARY ? LIMIT 2';
    public const TUTOR_SQL = "SELECT DISTINCT p.DNI,p.NOM,p.COGNOMS FROM curs c
        JOIN aula a ON a.ID_AULA=c.ID_AULA
        JOIN rel_cuho r ON a.ID_CUHO=r.id_cuho
        JOIN honoraris h ON h.ID=r.id_hono JOIN personal p ON p.DNI=h.DNI_TUTOR
        WHERE BINARY c.ID_CURS=BINARY ? AND BINARY a.AULA=BINARY ? AND h.PERFIL='tutor'
        ORDER BY p.DNI";
    public const JOURNAL_SQL = 'SELECT TITOL,HORES,DATAI,DATAF,GTAF,CURS_ESCOLAR
        FROM jornades WHERE ANY=? AND BINARY MES=BINARY ? AND BINARY CODI_CURS=BINARY ?
        AND ESTAT=1 LIMIT 2';
    public const MOODLE_COURSE_SQL = 'SELECT id FROM mdl_course WHERE BINARY shortname=BINARY ? LIMIT 2';
    public const MOODLE_USER_SQL = 'SELECT id FROM mdl_user WHERE BINARY username=BINARY ? AND deleted=0 LIMIT 2';
    public const MOODLE_MEMBERSHIP_SQL = 'SELECT u.id FROM mdl_user u WHERE u.id=? AND u.deleted=0
        AND (EXISTS (SELECT 1 FROM mdl_user_enrolments ue JOIN mdl_enrol e ON e.id=ue.enrolid
            WHERE ue.userid=u.id AND e.courseid=?)
        OR EXISTS (SELECT 1 FROM mdl_grade_grades gg JOIN mdl_grade_items gi ON gi.id=gg.itemid
            WHERE gg.userid=u.id AND gi.courseid=?)) LIMIT 2';

    /** An account with another DNI for this exact edition/group is ambiguous.
     * Same-DNI duplicate enrollments are not a different identity. */
    public const CAMPUS_IDENTITY_CONFLICT_SQL = 'SELECT ID FROM inscripcions
        WHERE USUARI=? AND ANY=? AND BINARY MES=BINARY ? AND BINARY CURS=BINARY ?
        AND BINARY Grup=BINARY ? AND NOT (BINARY DNI <=> BINARY ?) LIMIT 1';

    // GESTIO owns suspesos. WEB identity conflicts are checked independently
    // before and after this historical read, never by a cross-schema join.
    public const FOLLOWUP_SQL = 'SELECT s.seguiment FROM suspesos s
        WHERE BINARY s.codicurs=BINARY ? AND s.usuari=?
        AND EXISTS (SELECT 1 FROM cursos c WHERE BINARY c.id_Curs=BINARY s.codicurs)
        LIMIT 101';
    public const FOLLOWUP_SELECTED_EDITION_SQL = 'SELECT s.seguiment FROM suspesos s
        WHERE BINARY s.codicurs=BINARY ? AND s.usuari=? LIMIT 101';
    public static function canUseSelectedEditionFollowup(array $course,string $code,string $group): bool
    {
        return ($course['SOURCE']??null)==='curs'
            && ($course['ID_CURS']??null)===$code
            && ($course['ROOM']??null)===$group && $group!=='';
    }
    public static function restrictCampus(array $campus,bool $identityVerified): array
    {
        if (!$identityVerified && ($campus['status']??null)==='ready') {
            unset($campus['user_id']);
            $campus['status']='course';
        }
        return $campus;
    }

    public static function followup(array $rows): string
    {
        if (count($rows)>100) return 'Seguiment no disponible: cal revisar l’històric.';
        $notes=[];
        foreach ($rows as $row) {
            if (!is_array($row) || !array_key_exists('seguiment',$row)) return 'Seguiment acadèmic no disponible.';
            $note=$row['seguiment'];
            if ($note===null) continue;
            if (!is_string($note)) return 'Seguiment acadèmic no disponible.';
            if (trim($note)!=='') $notes[]=$note;
        }
        return $notes===[] ? 'No consta seguiment acreditat per a aquest curs i usuari.' : implode("\n",$notes);
    }

    /** Recognize only the complete machine-produced PACK token record. Mixed
     * historical human text and unknown formats remain visible as they are. */
    public static function isTechnicalPackObservation(mixed $value): bool
    {
        if (!is_string($value)) return false;
        return preg_match('/^PACK\|[0-9]+(?:[ \t]+(?:PACK_ORDINAL|PACK_BASE|PACK_DISCOUNT|PACK_DISCOUNT_PCT|PACK_TOTAL|RID|RH1)\|[^\s|<>]+)*[ \t]*$/D',$value)===1;
    }

    /** CUR010's native writer appends a terminal decision hash to the original
     * note. Recognize only that exact syntax and its cancellation context.
     * This is display classification, not validation of a journal/ACK. */
    public static function nativeCancellationObservation(mixed $value,mixed $state,mixed $perenne,mixed $reason): ?array
    {
        if (!is_string($value) || $state!=='X' || $perenne!=='X' || $reason!=='CURS ANUL·LAT'
            || preg_match('/ (\[SIF_CUR010_NATIVE:[a-f0-9]{64}\])$/D',$value,$match,PREG_OFFSET_CAPTURE)!==1) return null;
        return ['human'=>substr($value,0,$match[0][1]),'marker'=>$match[1][0]];
    }

    /** Distinguish missing, zero, invalid and valid historical dates. Do not repair bytes. */
    public static function dateLabel(mixed $value): string
    {
        if ($value===null) return 'No consta (NULL)';
        $raw=(string)$value;
        if ($raw==='') return 'No consta (buit)';
        if (in_array($raw,['0000-00-00','0000-00-00 00:00:00'],true)) return 'No consta (data zero)';
        if (preg_match('/^([1-9][0-9]{3})-([0-9]{2})-([0-9]{2})(?: ([0-9]{2}):([0-9]{2}):([0-9]{2}))?$/D',$raw,$m)!==1
            || !checkdate((int)$m[2],(int)$m[3],(int)$m[1])
            || (isset($m[4]) && ((int)$m[4]>23 || (int)$m[5]>59 || (int)$m[6]>59)))
            return 'Data original no vàlida ['.$raw.']';
        return $m[3].'/'.$m[2].'/'.$m[1].(isset($m[4])?' '.$m[4].':'.$m[5].':'.$m[6]:'');
    }

    /** Compact presentation only: retain the original dateLabel contract for diagnostics. */
    public static function compactDateLabel(mixed $value): string
    {
        $label=self::dateLabel($value);
        return str_starts_with($label,'No consta (') ? '—' : $label;
    }

    public static function dateRangeLabel(mixed $start,mixed $end): string
    {
        $from=self::compactDateLabel($start);
        $to=self::compactDateLabel($end);
        return $from==='—' && $to==='—' ? '—' : $from.' – '.$to;
    }

    public static function label(string $field, mixed $value): string
    {
        if ($field==='CERTIFICAT') {
            if ($value===null) return 'No consta (NULL)';
            if ($value==='') return 'Sense anotació WEB (valor buit)';
            // Empty is a candidate for CUR-019 review, not proof of completion or PDF issuance.
            return (string)$value;
        }
        if ($value === null || $value === '') return '—';
        $code = (string)$value;
        $labels = match($field) {
            'INSCRIT'=>['0'=>'No inscrit','1'=>'Inscrit','X'=>'Baixa','C'=>'Canvi','D'=>'Duplicat','M'=>'Morós'],
            'PERENNE'=>['0'=>'Pendent de pujada a l’aula oberta','1'=>'Pujat a l’aula oberta','X'=>'Estat X (inicial o de canvi/baixa)'],
            'INSC_MAILING'=>['0'=>'No consta marcat','1'=>'Casella de mailing marcada'],
            'GENERAT'=>['0'=>'No generat (flag WEB)','1'=>'Generat (registre de certificació; no acredita emissió PDF)',
                '2'=>'Estat 2: bloqueja canvi i baixa; significat exacte no acreditat'],
            'TIPUS_INSC'=>['I'=>'Individual','R'=>'Regal','P'=>'Pack','G'=>'Grup'],
            'ESTAT'=>['0'=>'Anul·lat','1'=>'Actiu','T'=>'Tancat','P'=>'Pendent','I'=>'Intensiu'],
            default=>null,
        };
        if ($labels === null) return $code;
        return isset($labels[$code]) ? $labels[$code].' ['.$code.']' : 'Valor original no interpretat ['.$code.']';
    }

    /** Exact edition link: main already owns this route, including its READ ACL.
     * The destination shows the edition and available classrooms, not a purported
     * group-specific route. No link for ambiguous or journal-only records.
     */
    public static function editionUrl(array $e, array $course): ?string
    {
        if (($course['SOURCE']??null)!=='curs' || ($course['ROOM']??null)!==($e['Grup']??null)
            || !is_string($course['ROOM']??null)) return null;
        $year=(string)($e['ANY']??''); $month=(string)($e['MES']??''); $code=(string)($e['CURS']??'');
        if (!preg_match('/^[1-9][0-9]{3}$/D',$year) || !preg_match('/^(0[1-9]|1[0-2])$/D',$month)
            || !preg_match('/^[A-Za-z0-9_-]{1,10}$/D',$code)
            || ($course['ID_CURS']??null)!==$year.$code.$month) return null;
        return '/curs/mostrar-curs/?'.http_build_query(['any'=>$year,'mes'=>$month,'curs'=>$code],'','&',PHP_QUERY_RFC3986);
    }

    public static function tutorNames(array $rows): string
    {
        return implode(' | ',array_filter(array_map(static fn(array $r): string =>
            trim(($r['NOM']??'').' '.($r['COGNOMS']??'')), $rows),static fn(string $v): bool=>$v!==''));
    }

    /** The caller must re-read after external lookup; no cross-DB snapshot claim. */
    public static function sameEnrollment(array $before, array $after): bool
    {
        return $before === $after;
    }
}
