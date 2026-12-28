<?php
declare(strict_types=1);

/**
 * #2007: original course-change modal context. This is historical WEB
 * evidence only, not a count of approved changes or authority over funds.
 * Call only after exact enrollment ID and DNI have been verified.
 */
final class IntranetTransitionalCourseChangeContext
{
    private static function prepare(ConnexioWeb|LegacyConnexioWeb $db, string $sql): mysqli_stmt
    {
        $stmt = $db instanceof ConnexioWeb ? $db->prepareIndependent($sql) : $db->prepare($sql);
        if (!$stmt instanceof mysqli_stmt) {
            throw new RuntimeException('Context original no disponible', 503);
        }
        return $stmt;
    }

    /** Never pick the first tutor from several destination classrooms. */
    public static function tutor(ConnexioWeb|LegacyConnexioWeb $db, array $edition, ?string $group): ?string
    {
        $stmt = self::prepare($db, "SELECT DISTINCT h.DNI_TUTOR, p.NOM, p.COGNOMS
            FROM curs c JOIN aula a ON a.ID_AULA=c.ID_AULA
            JOIN rel_cuho r ON r.id_cuho=a.ID_CUHO JOIN honoraris h ON h.ID=r.id_hono
            LEFT JOIN personal p ON p.DNI=h.DNI_TUTOR
            WHERE c.ANY=? AND c.MES=? AND c.CURS=? AND (? IS NULL OR a.AULA=?)
            AND h.PERFIL='tutor' LIMIT 2");
        try {
            if (!$stmt->bind_param('issss', $edition['year'], $edition['month'], $edition['course'], $group, $group)
                || !$stmt->execute() || !$stmt->store_result()) throw new RuntimeException('Tutoria no disponible',503);
            if ($stmt->num_rows !== 1) return null;
            if (!$stmt->bind_result($key,$name,$last) || !$stmt->fetch() || $key === 'GENERIC') return null;
            return trim($name.' '.$last) ?: null;
        } finally { $stmt->close(); }
    }

    public static function read(ConnexioWeb|LegacyConnexioWeb $db, array $source, string $dni, ?string $invoice): array
    {
        // A curs row takes precedence, just as when selecting the destination.
        // Query by the already verified matrícula and exact DNI; a missing
        // or ambiguous course cannot be treated as an empty context.
        $read = static function (string $sql) use ($db,$source,$dni):?array {
            $stmt=self::prepare($db,$sql);
            try {
                if (!$stmt->bind_param('is',$source['id'],$dni)||!$stmt->execute()||!$stmt->store_result())
                    throw new RuntimeException('Context original no disponible',503);
                if ($stmt->num_rows===0) return null;
                if ($stmt->num_rows!==1) throw new RuntimeException('Edició d’origen ambigua',409);
                if (!$stmt->bind_result($elapsed,$atCancellation,$title,$start,$end,$hours,$year,$month,$course,$price_reference)||$stmt->fetch()!==true)
                    throw new RuntimeException('Lectura del context incompleta',503);
                $days=$atCancellation!==null?(int)$atCancellation:($elapsed===null?null:max(0,(int)$elapsed));
                return compact('title','start','end','hours','year','month','course','price_reference')+['days_elapsed'=>$days];
            } finally { $stmt->close(); }
        };
        $info=$read("SELECT DATEDIFF(CURRENT_DATE,c.DATAI),DATEDIFF(i.DATA_BAIXA,c.DATAI),c.NOM_CURS,c.DATAI,c.DATAF,c.HORES,c.ANY,c.MES,c.CURS,c.ID_PREU
            FROM inscripcions i INNER JOIN curs c ON c.ANY=i.ANY AND c.MES=i.MES AND c.CURS=i.CURS
            WHERE i.ID=? AND BINARY i.DNI=BINARY ? LIMIT 2");
        $event=$info===null;
        if ($event) {
            $info=$read("SELECT DATEDIFF(CURRENT_DATE,j.DATAI),DATEDIFF(i.DATA_BAIXA,j.DATAI),j.TITOL,j.DATAI,j.DATAF,j.HORES,j.ANY,j.MES,j.CODI_CURS,j.ID_PREU
                FROM inscripcions i INNER JOIN jornades j ON j.ANY=i.ANY AND j.MES=i.MES AND j.CODI_CURS=i.CURS
                WHERE i.ID=? AND BINARY i.DNI=BINARY ? AND NOT EXISTS (SELECT 1 FROM curs c
                    WHERE c.ANY=i.ANY AND c.MES=i.MES AND c.CURS=i.CURS) LIMIT 2");
        }
        if ($info===null) throw new RuntimeException('Edició d’origen no trobada',409);
        $days=$info['days_elapsed'];
        $info['tutor']=null;
        if ($event) {
            $info['event']=true;
            $info['tutor_status']='UNAVAILABLE';
            // Selection by a collation-insensitive join is not an immutable
            // edition identity. Bind only the exact, complete WEB row.
            if ([(string)$info['year'],(string)$info['month'],(string)$info['course']]
                ===[(string)$source['year'],(string)$source['month'],(string)$source['course']]) {
                require_once __DIR__.'/IntranetCourseChangeNoticeData.php';
                try { $info['event_scope']=IntranetCourseChangeNoticeData::eventScope($info); }
                catch (DomainException|JsonException) { /* quote only */ }
                // Quote even if the storage engine is unknown, but do not
                // enable confirmation until both catalogue rows can be locked.
                $info['event_lockable']=false;
                if (isset($info['event_scope'])) {
                    try {
                        $engines=self::prepare($db,"SELECT COUNT(*) FROM information_schema.tables
                            WHERE table_schema=DATABASE() AND table_name IN ('curs','jornades') AND ENGINE='InnoDB'");
                        try {
                            if ($engines->execute()&&$engines->bind_result($n)&&$engines->fetch()===true)
                                $info['event_lockable']=(int)$n===2;
                        } finally {$engines->close();}
                    } catch (Throwable $error) {
                        if (!$db instanceof ConnexioWeb) throw $error;
                        error_log('INTRA_COURSE_CHANGE_SOURCE_EVENT_ENGINE_UNAVAILABLE class='.get_class($error));
                    }
                }
            }
        } else {
            try { $info['tutor']=self::tutor($db,$source,$source['group']); }
            catch (Throwable $error) {
                if (!$db instanceof ConnexioWeb) throw $error;
                error_log('INTRA_COURSE_CHANGE_TUTOR_UNAVAILABLE class='.get_class($error));
                $info['tutor_status']='UNAVAILABLE';
            }
        }

        unset($info['year'],$info['month'],$info['course'],$info['price_reference']);

        $origins=null;
        if ($db instanceof ConnexioWeb) {
            try {
                require_once __DIR__.'/IntranetCourseChangeFeeHistory.php';
                $origins=IntranetCourseChangeFeeHistory::predecessors($db->connexio,$source['id'],$dni,
                    $source['legacy_projection']['a_pagar']);
            } catch (Throwable $error) {
                error_log('INTRA_UC071_HISTORY code='.(int)$error->getCode());
            }
        }
        $ids=$origins??[];
        $linked=$origins?' OR (i.ID IN ('.implode(',',array_fill(0,count($origins),'?')).') AND i.`INSC CURS`=\'C\')':'';
        // Match the original same-course/same-related-invoice history; for
        // pre-2015 rows it used the presence of a payment date. A missing
        // relation must not join unrelated empty invoice references.
        if ($invoice !== null && (trim($invoice) === '' || trim($invoice) === '0')) $invoice = null;
        $join=$event
            ? 'jornades c ON c.ANY=i.ANY AND c.CODI_CURS=i.CURS AND c.MES=i.MES'
            : 'curs c ON c.ANY=i.ANY AND c.CURS=i.CURS AND c.MES=i.MES';
        $stmt = self::prepare($db, "SELECT i.ID, i.DNI, i.CURS, i.ANY, i.MES, i.DATA_INSC, i.PAGAMENT,
            i.OBSERVACIONS, i.`DATA PAG`, i.MOTIU_BAIXA, c.DATAI,
            DATEDIFF(i.DATA_BAIXA,i.DATA_INSC), DATEDIFF(i.DATA_BAIXA,c.DATAI)
            FROM inscripcions i INNER JOIN $join
            WHERE BINARY i.DNI=BINARY ? AND i.ID!=? AND UPPER(i.`INSC CURS`)!='D'
              AND ((BINARY i.CURS=BINARY ? AND ((i.ANY>=2015 AND ? IS NOT NULL AND ?!='' AND BINARY i.FACTURA_RELACIONADA=BINARY ?)
                OR (i.ANY<2015 AND i.`DATA PAG` IS NOT NULL))) $linked)
            ORDER BY i.ANY DESC, i.MES DESC, i.ID DESC LIMIT 101");
        try {
            if (!$stmt->bind_param('sissss'.str_repeat('i',count($ids)), $dni, $source['id'], $source['course'], $invoice, $invoice, $invoice, ...$ids)
                || !$stmt->execute() || !$stmt->store_result()
                || !$stmt->bind_result($id, $foundDni, $historyCourse, $year, $month, $enrolled, $paid,
                    $notes, $paymentDate, $reason, $start, $daysFromEnrollment, $daysFromStart)) {
                throw new RuntimeException('Històric de canvi no disponible', 503);
            }
            if ($stmt->num_rows > 100) {
                return $info + ['days_elapsed' => $days, 'history_status' => 'REVIEW', 'history' => []];
            }
            $rows = [];
            $seen = [];
            while (($ok = $stmt->fetch()) === true) {
                if ((string) $foundDni !== $dni || isset($seen[(int) $id])) {
                    return $info + ['days_elapsed' => $days, 'history_status' => 'REVIEW', 'history' => []];
                }
                $seen[(int) $id] = true;
                $rowDays = null;
                if ($enrolled !== null && $start !== null) {
                    $rowDays = (string) $enrolled > (string) $start
                        ? ($daysFromEnrollment === null ? null : (int) $daysFromEnrollment)
                        : ($daysFromStart === null ? null : max(0, (int) $daysFromStart));
                }
                $rows[] = [
                    'course'=>(string)$historyCourse,
                    'year' => (string) $year,
                    'month' => (string) $month,
                    'enrolled_at' => $enrolled === null ? null : (string) $enrolled,
                    'days' => $rowDays,
                    'paid_projection' => $paid === null ? null : (string) $paid,
                    'payment_date' => $paymentDate === null || (string) $paymentDate === '0000-00-00 00:00:00'
                        ? null : (string) $paymentDate,
                    'observations' => $notes === null ? null : (string) $notes,
                    'reason' => $reason === null ? null : (string) $reason,
                ];
            }
            if ($ok === false || count($rows) !== (int) $stmt->num_rows) {
                throw new RuntimeException('Lectura de l’històric incompleta', 503);
            }
            return $info + [
                'days_elapsed' => $days,
                'journal_count'=>$origins!==null && !array_diff($origins,array_keys($seen)) ? count($origins) : null,
                'history_status' => $event || $invoice === null || trim($invoice) === '' || $invoice === '0'
                    ? 'NO_VERIFIED_RELATION' : 'LEGACY_MATCH_ONLY',
                'history' => $rows,
            ];
        } finally {
            $stmt->close();
        }
    }
}
