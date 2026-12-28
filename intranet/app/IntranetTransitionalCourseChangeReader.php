<?php
declare(strict_types=1);
require_once __DIR__ . '/ConnexioWeb.php';

/**
 * #2007: private, read-only evidence for the transitional course-change modal.
 * Commercial estimates are optional and never constitute fiscal evidence or authorization.
 * Caller must enforce Consulta alumne READ+WRITE, same-origin POST and CSRF.
 * Do not pass client amounts, IDPAG, billing holder or payment status here.
 */
final class IntranetTransitionalCourseChangeReader
{
    public const SOURCE_SQL = "SELECT i.ID, i.DNI, i.ANY, i.MES, i.CURS, i.Grup,
        i.TIPUS_INSC, i.IDPAG, i.\x60INSC CURS\x60, i.A_PAGAR, i.PAGAMENT,
        i.TIPUS_DESC, i.VALID_DESC, i.DATA_INSC,
        COALESCE(i.OBSERVACIONS LIKE '%Carnet Jove%', 0),
        i.OBSERVACIONS, i.MOTIU_BAIXA, i.CERTIFICAT, i.GENERAT, i.FACTURA_RELACIONADA,
        i.PERENNE, i.FRACCIONAT, i.FRACCIO,
        EXISTS(SELECT 1 FROM inscripcions d WHERE BINARY d.DNI = BINARY i.DNI
            AND d.\x60INSC CURS\x60 = 'M' AND d.ENTITAT IS NOT NULL AND d.ENTITAT != ''),
        EXISTS(SELECT 1 FROM inscripcions m
            WHERE i.IDPAG > 0 AND m.IDPAG = i.IDPAG AND m.ID <> i.ID),
        EXISTS(SELECT 1 FROM regal r WHERE r.USAT = i.ID)
        FROM inscripcions i WHERE i.ID = ? AND i.DNI = ? LIMIT 2";

    // Same year/month/course and price-reference fields as the original
    // change endpoint. No new tariff, discount or availability policy.
    public const TARGET_SQL = 'SELECT ANY, MES, CURS, NOM_CURS, DATAI, DATAF,
        HORES, ID_PREU, ESTAT FROM curs WHERE ANY = ? AND MES = ? AND CURS = ? LIMIT 2';

    // Original catalogue predicate (current/future year, ESTAT != 0).
    // Listing a course is not a capacity, pricing or enrolment guarantee.
    private const CATALOG_SQL = "SELECT ANY, MES, CURS, NOM_CURS FROM curs
        WHERE ANY >= ? AND ESTAT != '0' ORDER BY ANY, MES, CURS LIMIT 1001";

    // Original buscarJorDispoAnyMes / buscarJorSegEd. A curs row takes
    // precedence even when disabled. Never reinterpret it as a jornada.
    private const EVENTS = "SELECT j.ANY, j.MES, j.CODI_CURS, j.TITOL FROM jornades j
        WHERE j.ANY >= ? AND NOT EXISTS (SELECT 1 FROM curs c
            WHERE c.ANY=j.ANY AND c.MES=j.MES AND c.CURS=j.CODI_CURS)
        ORDER BY j.ANY,j.MES,j.CODI_CURS LIMIT 1001";
    private const EVENT = "SELECT ANY,MES,CODI_CURS,TITOL,DATAI,DATAF,HORES,ID_PREU
        FROM jornades WHERE ANY=? AND MES=? AND CODI_CURS=? LIMIT 2";

    private static function edition(mixed $year, mixed $month, mixed $course): array
    {
        if ((!is_int($year) && !is_string($year))
            || preg_match('/^[0-9]{4}$/D', (string) $year) !== 1
            || !is_string($month) || !is_string($course)
            || $month === '' || $course === ''
            || strlen($month) > 32 || strlen($course) > 64
            || trim($month) !== $month || trim($course) !== $course
            || preg_match('/[\x00-\x1f\x7f]/', $month . $course) !== 0) {
            throw new RuntimeException('Edició de curs invàlida', 422);
        }
        return [(int) $year, $month, $course];
    }

    private static function prepare(ConnexioWeb|LegacyConnexioWeb $db, string $sql): mysqli_stmt
    {
        $stmt = $db instanceof ConnexioWeb ? $db->prepareIndependent($sql) : $db->prepare($sql);
        if (!$stmt instanceof mysqli_stmt) {
            throw new RuntimeException('Consulta de canvi no disponible', 503);
        }
        return $stmt;
    }

    /**
     * WEB values are labelled as projections, not economic authority. The
     * source and target are read separately: they are not a locked snapshot.
     * Even a zero-paid individual enrollment remains NOT_AUTHORIZED.
     */
    public static function read(int $id, string $dni, ?array $target = null, ?LegacyConnexioWeb $transaction = null, ?callable $markStage = null): array
    {
        if ($id < 1 || $id > 2147483647
            || preg_match('~^[a-z0-9./ -]{1,32}$~iD', $dni) !== 1
            || trim($dni) !== $dni || $dni === '') {
            throw new RuntimeException('Matrícula invàlida', 422);
        }
        $requested = null;
        if ($target !== null) {
            if (count($target) !== 3 || !array_key_exists('year', $target)
                || !array_key_exists('month', $target) || !array_key_exists('course', $target)) {
                throw new RuntimeException('Destí invàlid', 422);
            }
            $requested = self::edition($target['year'], $target['month'], $target['course']);
        }

        // Optional diagnostic checkpoint for the read-only Consulta gateway.
        // Values are static labels; never include IDs, SQL or payment data.
        $markStage ??= static function (string $stage): void {};
        $markStage('COURSE_CHANGE_WEB_CONNECT');
        $db = $transaction ?? new ConnexioWeb();
        if ($transaction === null) $db->connectarBD();
        try {
            $markStage('COURSE_CHANGE_SOURCE_PREPARE');
            $giftVerified=true;
            try {
                $stmt = self::prepare($db, self::SOURCE_SQL);
            } catch (mysqli_sql_exception $error) {
                // Initial read only: an absent or inaccessible gift relation
                // is unknown, never evidence of an individual purchase.
                if ($requested!==null || $transaction!==null || !in_array((int)$error->getCode(),[1054,1142,1146],true)) throw $error;
                $giftVerified=false;
                $stmt=self::prepare($db,str_replace('EXISTS(SELECT 1 FROM regal r WHERE r.USAT = i.ID)','NULL',self::SOURCE_SQL));
                error_log('INTRA_COURSE_CHANGE_GIFT_UNAVAILABLE mysql_errno='.(int)$error->getCode());
            }
            try {
                $markStage('COURSE_CHANGE_SOURCE_READ');
                if (!$stmt->bind_param('is', $id, $dni) || !$stmt->execute() || !$stmt->store_result()) {
                    throw new RuntimeException('Consulta de canvi no disponible', 503);
                }
                if ($stmt->num_rows !== 1) {
                    throw new RuntimeException('Matrícula no trobada o ambigua', 404);
                }
                if (!$stmt->bind_result($sourceId, $sourceDni, $year, $month, $course,
                    $group, $kind, $idpag, $state, $price, $paid, $discountType, $discountState,
                    $enrolledAt, $youthCard, $observations, $cancellationReason, $certificate, $generated, $relatedInvoice,
                    $openClassroom, $split, $fraction, $debtor, $shared, $gift) || $stmt->fetch() !== true) {
                    throw new RuntimeException('Lectura de matrícula incompleta', 503);
                }
                // Do not let a case/accent-insensitive legacy collation decide
                // whether the enrollment belongs to the selected document.
                if ((int) $sourceId !== $id || (string) $sourceDni !== $dni) {
                    throw new RuntimeException('Matrícula no trobada', 404);
                }
                $markStage('COURSE_CHANGE_SOURCE_PROJECT');
                $sourceEdition = self::edition($year, $month, $course);
                $source = [
                    'id' => $id,
                    'year' => $sourceEdition[0],
                    'month' => $sourceEdition[1],
                    'course' => $sourceEdition[2],
                    'group' => (string) $group,
                    'kind' => (string) $kind,
                    'state' => (string) $state,
                    'idpag_present' => (int) $idpag > 0,
                    'shared_idpag' => (bool) $shared,
                    'gift_relation' => $giftVerified ? (bool) $gift : null,
                    'academic_review' => [
                        'course_access' => match ((string) $state) {
                            'M', '1' => 'CHECK_MOODLE',
                            'X', 'C', '0' => 'NO_COURSE_WITHDRAWAL',
                            default => 'REVIEW',
                        },
                        'open_classroom' => match ((string) $openClassroom) {
                            '1' => true, '0' => false, default => null,
                        },
                    ],
                    'original_context' => [
                        'enrolled_at' => $enrolledAt === null ? null : (string) $enrolledAt,
                        'observations' => $observations === null ? null : (string) $observations,
                        'cancellation_reason' => $cancellationReason === null ? null : (string) $cancellationReason,
                        // Presence only: a legacy certificate value can be a private filename.
                        'certificate_present' => $certificate !== null && !in_array((string)$certificate,['','0'],true),
                        // The original row also uses GENERAT=1/2 to prevent changes.
                        'generated' => match ((string)$generated) {
                            '0'=>0,'1'=>1,'2'=>2,default=>null,
                        },
                        'legacy_debtor_alert' => (bool) $debtor,
                    ],
                    'legacy_projection' => [
                        'split' => match ((string) $split) {
                            '1' => true, '0' => false, default => null,
                        },
                        'fraction' => ctype_digit((string) $fraction) ? (string) $fraction : null,
                        'a_pagar' => $price === null ? null : (string) $price,
                        'pagament' => $paid === null ? null : (string) $paid,
                        'discount_type' => $discountType === null ? null : (string) $discountType,
                        'discount_status' => $discountState === null ? null : (string) $discountState,
                    ],
                ];
            } finally {
                $stmt->close();
            }

            $markStage('COURSE_CHANGE_CONTEXT');
            require_once __DIR__ . '/IntranetTransitionalCourseChangeContext.php';
            try {
                $source['original_context'] += IntranetTransitionalCourseChangeContext::read(
                    $db, $source, $dni, $relatedInvoice === null ? null : (string) $relatedInvoice
                );
            } catch (Throwable $error) {
                if ($requested!==null || $transaction!==null) throw $error;
                error_log('INTRA_COURSE_CHANGE_HISTORY_UNAVAILABLE class='.get_class($error)
                    .($error instanceof mysqli_sql_exception?' mysql_errno='.(int)$error->getCode().' sqlstate='.$error->getSqlState():''));
                $source['original_context'] += ['history_status'=>'UNAVAILABLE','history'=>[]];
                $source['context_unavailable']=true;
            }
            if (($source['original_context']['event']??false)===true
                &&($source['state']!=='0'||$source['academic_review']['open_classroom']!==false
                    ||!isset($source['original_context']['event_scope']))) {
                // A jornada alone proves neither an active Moodle membership
                // nor its absence. State 0 + PERENNE 0 uses the existing
                // pending-enrolment empty-plan owner, not a jornada fallback.
                $source['academic_review']['course_access']='REVIEW';
            }
            if ($transaction === null) {
                $markStage('COURSE_CHANGE_PROGRESS');
                require_once __DIR__.'/IntranetCourseChangeProgress.php';
                $source['change_progress']=IntranetCourseChangeProgress::read($db,$id,$dni);
                // Presentation alone: use the existing native owner, never
                // the WEB group as proof of Moodle membership.
                $markStage('COURSE_CHANGE_MOODLE_READ');
                try {
                    require_once __DIR__.'/IntranetCourseChangeMoodle.php';
                    $source['academic_review']['moodle_status']=(new IntranetCourseChangeMoodle())->reviewSource($db,$source,$dni);
                } catch (Throwable $error) {
                    error_log('INTRA_UC071_MOODLE_READ_UNAVAILABLE class='.get_class($error));
                    $source['academic_review']['moodle_status']='UNAVAILABLE';
                }

            }
            $result = [
                'status' => 'NOT_AUTHORIZED',
                'source' => $source,
                'target' => null,
                'edition_relation' => null,
                'requires' => [
                    'DESTINATION_AVAILABILITY_AND_FINAL_PRICE',
                    'CANONICAL_PAYMENT_AND_FISCAL_EVIDENCE',
                    'HOLDER_AND_PURCHASE_SCOPE',
                    'PAY_ACCESS_REVOCATION_AND_CONCILIATION',
                    'APPROVED_TRANSITIONAL_PROCEDURE',
                ],
            ];
            if ($requested === null) {
                $markStage('COURSE_CHANGE_CATALOG');
                try {
                    $result['catalog'] = self::catalog($db, $sourceEdition);
                    try {
                        $events=self::catalog($db,$sourceEdition,true);
                        $result['catalog']=array_merge($result['catalog'],$events);
                    } catch (Throwable $error) {
                        $result['events_unavailable']=true;
                        error_log('INTRA_COURSE_CHANGE_EVENTS_UNAVAILABLE class='.get_class($error));
                    }
                }
                catch (Throwable $error) {
                    if ($transaction!==null) throw $error;
                    error_log('INTRA_COURSE_CHANGE_CATALOG_UNAVAILABLE class='.get_class($error));
                    $result['catalog']=[];
                    $result['source']['catalog_unavailable']=true;
                }
                return $result;
            }
            if ($requested[0] < (int) (new DateTimeImmutable('now', new DateTimeZone('Europe/Madrid')))->format('Y')) {
                throw new RuntimeException('Destí fora del catàleg actual', 409);
            }

            // Original flow rejected selecting the exact same year/month/course.
            // Group-only changes are not silently reinterpreted here.
            if ($requested === $sourceEdition) {
                throw new RuntimeException('Has escollit la mateixa edició', 409);
            }
            [$targetYear, $targetMonth, $targetCourse] = $requested;
            $markStage('COURSE_CHANGE_TARGET');
            $lock=$transaction===null?'':' FOR SHARE';
            $stmt = self::prepare($db, self::TARGET_SQL.$lock);
            try {
                if (!$stmt->bind_param('iss', $targetYear, $targetMonth, $targetCourse)
                    || !$stmt->execute() || !$stmt->store_result()) {
                    throw new RuntimeException('Consulta de destí no disponible', 503);
                }
                $event=$stmt->num_rows===0;
                if ($event) {
                    $courseStmt=$stmt;
                    $stmt=self::prepare($db,self::EVENT.$lock);
                    $courseStmt->close();
                    if (!$stmt->bind_param('iss',$targetYear,$targetMonth,$targetCourse)
                        || !$stmt->execute() || !$stmt->store_result()) {
                        throw new RuntimeException('Consulta de jornada no disponible',503);
                    }
                }
                if ($stmt->num_rows !== 1) {
                    throw new RuntimeException('Edició destí no trobada o ambigua; revisió necessària', 409);
                }
                $bound=$event
                    ? $stmt->bind_result($foundYear,$foundMonth,$foundCourse,$title,$start,$end,$hours,$priceId)
                    : $stmt->bind_result($foundYear, $foundMonth, $foundCourse,
                    $title, $start, $end, $hours, $priceId, $targetState);
                if (!$bound || $stmt->fetch() !== true) {
                    throw new RuntimeException('Lectura de destí incompleta', 503);
                }
                if ((!$event && ($targetState === null || (string) $targetState === '0'))
                    || self::edition($foundYear, $foundMonth, $foundCourse) !== $requested) {
                    throw new RuntimeException('Edició destí no coincideix', 409);
                }
                $result['target'] = [
                    'year' => $targetYear, 'month' => $targetMonth, 'course' => $targetCourse,
                    'title' => (string) $title,
                    'start' => $start === null ? null : (string) $start,
                    'end' => $end === null ? null : (string) $end,
                    'hours' => $hours === null ? null : (string) $hours,
                    'price_reference' => $priceId === null ? null : (string) $priceId,
                ];
                // Same catalogue code is only a comparison dimension, never
                // proof of fiscal equivalence (#1988).
                $result['edition_relation'] = $sourceEdition[2] === $targetCourse
                    ? 'SAME_COURSE_CODE_OTHER_EDITION' : 'DIFFERENT_COURSE_CODE';
            } finally {
                $stmt->close();
            }
            if ($event) {
                require_once __DIR__.'/IntranetCourseChangeNoticeData.php';
                $result['target']['event']=true;
                $result['target']['event_scope']=IntranetCourseChangeNoticeData::eventScope($result['target']);
                $result['target']['tutor_status']='UNAVAILABLE';
            } elseif ($transaction === null) {
                try {
                    $result['target']['tutor'] = IntranetTransitionalCourseChangeContext::tutor($db,$result['target'],null);
                } catch (Throwable $error) {
                    error_log('INTRA_COURSE_CHANGE_TARGET_TUTOR_UNAVAILABLE class='.get_class($error));
                    $result['target']['tutor'] = null;
                    $result['target']['tutor_status'] = 'UNAVAILABLE';
                }
            }
            $markStage('COURSE_CHANGE_PRICING');
            require_once __DIR__ . '/IntranetTransitionalCourseChangePricing.php';
            $result['commercial_preview'] = IntranetTransitionalCourseChangePricing::read(
                $db, $source, $result['target'], $dni, $enrolledAt, (bool) $youthCard
            );
            // Existing execution jobs hash the original commercial snapshot.
            if ($transaction !== null) unset($result['commercial_preview']['standard_cents']);
            return $result;
        } finally {
            if ($transaction === null && $db->connexio instanceof mysqli) $db->desconectarBD();
        }
    }

    private static function catalog(ConnexioWeb|LegacyConnexioWeb $db, array $source, bool $events=false): array
    {
        $year = (int) (new DateTimeImmutable('now', new DateTimeZone('Europe/Madrid')))->format('Y');
        $stmt = self::prepare($db, $events ? self::EVENTS : self::CATALOG_SQL);
        try {
            if (!$stmt->bind_param('i', $year) || !$stmt->execute() || !$stmt->store_result()
                || !$stmt->bind_result($y, $m, $code, $name)) {
                throw new RuntimeException('Catàleg no disponible', 503);
            }
            if ($stmt->num_rows > 1000) {
                throw new RuntimeException('Catàleg massa ampli; cal acotar la consulta', 409);
            }
            $rows = [];
            $seen = [];
            $count = 0;
            while (($ok = $stmt->fetch()) === true) {
                ++$count;
                $edition = self::edition($y, $m, $code);
                if ($edition === $source) continue;
                $key = json_encode($edition, JSON_THROW_ON_ERROR);
                if (isset($seen[$key])) {
                    // Do not display ambiguous catalogue editions as selectable.
                    unset($rows[$key]);
                    continue;
                }
                $seen[$key] = true;
                $rows[$key] = [
                    'year' => $edition[0], 'month' => $edition[1], 'course' => $edition[2],
                    'title' => ($events ? 'Jornada · ' : '') . (string) $name,
                ];
            }
            if ($ok === false || $count !== (int) $stmt->num_rows) {
                throw new RuntimeException('Catàleg incomplet', 503);
            }
            return array_values($rows);
        } finally {
            $stmt->close();
        }
    }
}
