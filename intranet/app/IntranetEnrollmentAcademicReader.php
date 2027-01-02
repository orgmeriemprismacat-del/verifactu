<?php
declare(strict_types=1);
require_once __DIR__ . '/ConnexioWeb.php';
require_once __DIR__ . '/ConnexioGestio.php';

require_once __DIR__ . '/IntranetEnrollmentCourseNavigation.php';
require_once __DIR__ . '/IntranetConsultaInformacioFields.php';
require_once __DIR__ . '/IntranetStudentProvince.php';

/**
 * Academic-only part of the original enrollment information modal.
 * Does not call the legacy renderer (which also generates payment links).
 */
final class IntranetEnrollmentAcademicReader
{
    /** SQL columns and predicates follow the original enrollment information. */
    public const ENROLLMENT_SQL = 'SELECT ANY, MES, CURS, Grup, NOM, COGNOMS, DNI, CORREU,
        TELEFON, ADRECA, Codi_Postal, Poblacio, PERFIL, Titulacio, DATA_INSC,
        `INSC CURS` AS INSCRIT, PERENNE, INSC_MAILING, CERTIFICAT,
        `OBS CERT` AS OBS_CERT, GENERAT, OBSERVACIONS, COMENTARIS, DATA_BAIXA,
        MOTIU_BAIXA, QUI_BAIXA, USUARI AS MOODLE_USERNAME FROM inscripcions WHERE ID = ? AND DNI = ? LIMIT 2';

    public const OTHER_ACTIVE_SQL = "SELECT 1 AS FOUND FROM inscripcions i
                    JOIN curs c ON c.ANY=i.ANY AND c.MES=i.MES AND c.CURS=i.CURS
                    JOIN aula a ON a.ID_AULA=c.ID_AULA AND a.AULA=i.Grup
                    WHERE i.ID<>? AND i.USUARI=? AND i.DNI=? AND i.`INSC CURS` IN ('0','1')
                    AND c.DATAF>NOW() LIMIT 1";
    public const CANCELLATION_EDITION_SQL = 'SELECT c.NOM_CURS AS TITOL,c.DATAI,c.DATAF,a.ID_CUHO
        FROM curs c JOIN aula a ON a.ID_AULA=c.ID_AULA WHERE c.ID_CURS=? AND a.AULA=? LIMIT 2';
    private const COURSE_SQL = 'SELECT c.NOM_CURS AS TITOL, c.HORES, c.DATAI, c.DATAF,
        a.GTAF_AULA AS GTAF, c.CURS_ESCOLAR, p.NOM AS TUTOR_NOM, p.COGNOMS AS TUTOR_COG
        FROM curs c INNER JOIN aula a ON c.ID_AULA = a.ID_AULA
        INNER JOIN rel_cuho r ON a.ID_CUHO = r.id_cuho
        INNER JOIN honoraris h ON h.ID = r.id_hono INNER JOIN personal p ON h.DNI_TUTOR = p.DNI
        WHERE c.ID_CURS = ? AND a.AULA = ? AND h.PERFIL = \'tutor\'';
    private const JOURNAL_SQL = 'SELECT TITOL, HORES, DATAI, DATAF, GTAF, CURS_ESCOLAR
        FROM jornades WHERE ANY = ? AND MES = ? AND CODI_CURS = ? AND ESTAT = 1';
    private const PROFILE_SQL = 'SELECT NCURT FROM perfils p INNER JOIN perfils_list l ON p.ID_PERFIL = l.ID
        WHERE codi = ? AND curs_escolar = ? AND codi_gtaf = ?';
    private const COUNT_SQL = 'SELECT COUNT(*) AS TOTAL FROM inscripcions
        WHERE (`INSC CURS` = \'0\' OR `INSC CURS` = \'1\')
        AND ANY = ? AND MES = ? AND CURS = ? AND Grup = ?';

    /** Prepared read, compatible with mysqli without mysqlnd/get_result. */
    private static function rows(ConnexioWeb|ConnexioMoodle|ConnexioGestio $web, string $sql, string $types, array $params): array
    {
        $stmt = ($web instanceof ConnexioWeb || $web instanceof ConnexioGestio) ? $web->prepareIndependent($sql) : $web->prepare($sql);
        if (!$stmt instanceof mysqli_stmt) throw new RuntimeException('Consulta acadèmica no disponible', 503);
        try {
            if (!$stmt->bind_param($types, ...$params) || !$stmt->execute() || !$stmt->store_result()) {
                throw new RuntimeException('Consulta acadèmica no disponible', 503);
            }
            $metadata = $stmt->result_metadata();
            if ($metadata === false) throw new RuntimeException('Consulta acadèmica no disponible', 503);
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
            if (!$stmt->bind_result(...$bindings)) throw new RuntimeException('Consulta acadèmica no disponible', 503);
            $rows = [];
            while (($fetched = $stmt->fetch()) === true) {
                $copy = [];
                foreach ($row as $key => $value) $copy[$key] = $value;
                $rows[] = $copy;
            }
            if ($fetched === false || count($rows) !== $stmt->num_rows) {
                throw new RuntimeException('Consulta acadèmica incompleta', 503);
            }
            return $rows;
        } finally {
            $stmt->close();
        }
    }

    public static function read(int $id, string $dni, ?callable $payment = null, bool $technicalNotices = false): string
    {
        $web = new ConnexioWeb();
        $web->connectarBD();
        try {
            $fields = IntranetConsultaInformacioFields::class;
            $warnings=[];
            $optional=static function(string $stage,callable $read) use (&$warnings):mixed {
                try { return $read(); }
                catch (Throwable $error) {
                    error_log('INTRA_DEV_STUDENT_ACADEMIC_OPTIONAL_UNAVAILABLE stage='.$stage.' class='.get_class($error)
                        .($error instanceof mysqli_sql_exception?' mysql_errno='.(int)$error->getCode().' sqlstate='.$error->getSqlState():''));
                    $warnings[]=$stage;
                    return null;
                }
            };
            $columns = $optional('CAMPS_COMPLEMENTARIS',fn()=>self::rows($web,$fields::OPTIONAL_COLUMNS_SQL,'s',['inscripcions']))??[];
            $enrollmentSql = $fields::enrollmentSql(array_column($columns,'COLUMN_NAME'));
            $enrollments = self::rows($web, $enrollmentSql, 'is', [$id, $dni]);
            if (count($enrollments) !== 1) throw new RuntimeException('Matrícula no trobada per a aquest alumne', 404);
            $e = $enrollments[0];
            $province = IntranetStudentProvince::read($web,$e['PAIS_DOMICILI']??null,$e['Codi_Postal']??null,$e['Poblacio']??null);
            $code = $e['ANY'] . $e['CURS'] . $e['MES'];
            $courses = $optional('CURS',fn()=>self::rows($web, $fields::COURSE_SQL, 'ssiss',
                [$e['Grup'], $code, (int)$e['ANY'], $e['MES'], $e['CURS']]));
            $course = [];
            if (is_array($courses) && count($courses) === 1) {
                $course = $courses[0] + ['SOURCE'=>'curs'];
                if ($course['ROOM'] !== null && $course['ROOM'] === $e['Grup']) {
                    $course['TUTORS'] = $fields::tutorNames($optional('TUTORS',fn()=>self::rows($web, $fields::TUTOR_SQL, 'ss', [$code,$e['Grup']]))??[]);
                }
            } elseif ($courses === []) {
                $journals = $optional('JORNADA',fn()=>self::rows($web, $fields::JOURNAL_SQL, 'iss', [(int)$e['ANY'],$e['MES'],$e['CURS']]))??[];
                if (count($journals) === 1) $course = $journals[0] + ['SOURCE'=>'jornades'];
                elseif (count($journals)>1) $warnings[]='JORNADA AMBIGUA';
            } elseif (is_array($courses) && count($courses)>1) {
                $warnings[]='EDICIÓ AMBIGUA';
            }
            $profiles = $course === [] || empty($course['GTAF']) || empty($course['CURS_ESCOLAR'])
                ? [] : ($optional('PERFILS',fn()=> self::rows($web, self::PROFILE_SQL, 'sss', [$e['CURS'],$course['CURS_ESCOLAR'],$course['GTAF']]))??[]);
            // Keep the original 0/1 count, scoped to the selected group.
            $counts = $optional('RECOMPTE',fn()=>self::rows($web, $fields::GROUP_COUNT_SQL, 'isss', [(int)$e['ANY'],$e['MES'],$e['CURS'],$e['Grup']]))??[];
            $identityVerified = !self::pendingGift($e) && self::campusIdentityVerified($web,$e,$dni);
            $campus = ['status'=>'pending','fingerprint'=>self::campusFingerprint($e)];
            $paymentHtml = $payment === null ? null : $optional('PAGAMENT',fn()=> $payment($id, $dni));
            // The payment owner also reports unavailable reads as HTML. Preserve its
            // original section ID and all independently authorized invoice controls.
            if ($paymentHtml!==null && class_exists(IntranetEnrollmentPaymentReader::class,false)
                && $paymentHtml===IntranetEnrollmentPaymentReader::unavailable()) {
                $paymentHtml=str_replace('id="prisma-academic-payment"', 'id="prisma-academic-payment" data-info-payment-unavailable="1"', $paymentHtml);
            }
            // Follow-up belongs to the COURSE+USER, not the latest profile or another enrollment.
            $followup='No consta seguiment acreditat per a aquest curs i usuari.';
            if ($identityVerified) {
                $gestio=null;
                try {
                    $gestio=new ConnexioGestio();
                    $gestio->connectarBD();
                    $params=[$code.$e['Grup'],(string)$e['MOODLE_USERNAME']];
                    try {$followup=$fields::followup(self::rows($gestio,$fields::FOLLOWUP_SQL,'ss',$params));}
                    catch(mysqli_sql_exception $error) {
                        // Only the historical catalog may be absent. Exact WEB
                        // edition/group independently proves course existence.
                        if ((int)$error->getCode()!==1146 || !$fields::canUseSelectedEditionFollowup($course,$code,$e['Grup'])) throw $error;
                        $followup=$fields::followup(self::rows($gestio,$fields::FOLLOWUP_SELECTED_EDITION_SQL,'ss',$params));
                    }
                } catch(Throwable $error) {
                    $followup='Seguiment acadèmic no disponible.';
                    error_log('INTRA_CONSULTA_INFO_FOLLOWUP_GESTIO_UNAVAILABLE class='.get_class($error)
                        .($error instanceof mysqli_sql_exception?' mysql_errno='.(int)$error->getCode().' sqlstate='.$error->getSqlState():''));
                } finally {
                    if ($gestio instanceof ConnexioGestio && $gestio->connexio instanceof mysqli) {
                        try { $gestio->desconectarBD(); }
                        catch (Throwable $error) { error_log('INTRA_CONSULTA_INFO_FOLLOWUP_GESTIO_CLOSE class='.get_class($error)); }
                    }
                }
            }
            $fresh = self::rows($web, $enrollmentSql, 'is', [$id,$dni]);
            if (count($fresh)!==1 || !$fields::sameEnrollment($e,$fresh[0])) {
                throw new RuntimeException('La matrícula ha canviat durant la consulta. Torna a obrir-la.',409);
            }
            // Another enrollment may change independently of this row while WEB is read.
            $identityStillVerified=$identityVerified && self::campusIdentityVerified($web,$fresh[0],$dni);
            if (!$identityStillVerified && IntranetEnrollmentCourseNavigation::positiveId($e['MOODLE_USERNAME']??null)!==null)
                $followup='Seguiment acadèmic no atribuïble amb seguretat al curs i usuari.';
            $html=self::render($e+['PROVINCIA_DOMICILI'=>$province,'SEGUIMENT_ACADEMIC'=>$followup,'HUMAN_NOTES_AVAILABLE'=>in_array('OBSERVACIONS_HUMANES',array_column($columns,'COLUMN_NAME'),true)],$course,$profiles,$counts[0]['TOTAL']??null,$campus,$paymentHtml,$technicalNotices);
            if ($warnings!==[]) $html='<p role="status" class="alert alert-warning">Consulta parcial: alguns camps complementaris no s’han pogut verificar ('.htmlspecialchars(implode(', ',$warnings),ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8').').</p>'.$html;
            return $html;
        } finally {
            if ($web->connexio instanceof mysqli) $web->desconectarBD();
        }
    }

    private static function pendingGift(array $row): bool
    {
        return trim((string)($row['OBSERVACIONS']??''))==='REGAL SIF PENDENT';
    }

    /** Bind the independent campus read to the exact WEB identity shown in the modal. */
    private static function campusFingerprint(array $e): string
    {
        return hash('sha256',json_encode(array_map(static fn(string $key): string =>
            (string)($e[$key]??''),['DNI','ANY','CURS','MES','Grup','MOODLE_USERNAME','INSCRIT','DATA_BAIXA']),JSON_THROW_ON_ERROR));
    }

    public static function readCampusLinks(int $id,string $dni,string $fingerprint,bool $technicalNotices=false): string
    {
        $web=new ConnexioWeb();
        $web->connectarBD();
        try {
            $sql='SELECT DNI,`ANY`,MES,CURS,Grup,OBSERVACIONS,USUARI AS MOODLE_USERNAME,`INSC CURS` AS INSCRIT,DATA_BAIXA FROM inscripcions WHERE ID=? AND BINARY DNI=BINARY ? LIMIT 2';
            $rows=self::rows($web,$sql,'is',[$id,$dni]);
            if (count($rows)!==1 || (string)$rows[0]['DNI']!==$dni || self::pendingGift($rows[0])
                || !hash_equals(self::campusFingerprint($rows[0]),$fingerprint))
                throw new RuntimeException('La matrícula ha canviat. Torna a obrir-la.',409);
            $e=$rows[0];
            $verified=self::campusIdentityVerified($web,$e,$dni);
            $code=$e['ANY'].$e['CURS'].$e['MES'];
            $campus=self::readCampus($code.$e['Grup'],$verified?($e['MOODLE_USERNAME']??null):null);
            $fresh=self::rows($web,$sql,'is',[$id,$dni]);
            if (count($fresh)!==1 || self::pendingGift($fresh[0]) || !hash_equals(self::campusFingerprint($fresh[0]),$fingerprint))
                throw new RuntimeException('La matrícula ha canviat. Torna a obrir-la.',409);
            $campus=IntranetConsultaInformacioFields::restrictCampus($campus,
                $verified && self::campusIdentityVerified($web,$fresh[0],$dni));
            return self::renderMoodleLinks($campus,$technicalNotices);
        } finally {
            if ($web->connexio instanceof mysqli) $web->desconectarBD();
        }
    }

    /** Only the modal read uses this guard; cancellation preview is unchanged. */
    private static function campusIdentityVerified(ConnexioWeb $web,array $e,string $dni): bool
    {
        if (IntranetEnrollmentCourseNavigation::positiveId($e['MOODLE_USERNAME']??null)===null
            || !is_string($e['Grup']??null) || $e['Grup']==='') return false;
        try {
            return self::rows($web,IntranetConsultaInformacioFields::CAMPUS_IDENTITY_CONFLICT_SQL,'sissss',
                [(string)$e['MOODLE_USERNAME'],(int)$e['ANY'],$e['MES'],$e['CURS'],$e['Grup'],$dni])===[];
        } catch(Throwable $error) {return false;}
    }

    /**
     * #2008: contextual academic cancellation review. Reuses the same
     * enrollment query and #2006 payment reader. The exact original CURS
     * link preview is delegated to the canonical payment-link service.
     * This is not a cancellation authorization, nor a cross-DB snapshot.
     */
    public static function readCancellationContext(int $id, string $dni, callable $payment, callable $linkPreview, ?Usuari $actor = null): string
    {
        $web = new ConnexioWeb();
        $web->connectarBD();
        try {
            $rows = self::rows($web, self::ENROLLMENT_SQL, 'is', [$id, $dni]);
            if (count($rows) !== 1 || (string) $rows[0]['DNI'] !== $dni) {
                throw new RuntimeException('Matrícula no trobada per a aquest alumne', 404);
            }
            $e = $rows[0];
            // Only check the CURS revocation ledger when the WEB source is
            // an unambiguous ordinary individual enrollment. Shared, gift,
            // USOC and unknown sources must not be interpreted as CURS.
            $link = 'No verificat: cal identificar el circuit de pagament.';
            try {
                $sources = self::rows($web, 'SELECT i.IDPAG, i.TIPUS_INSC, i.TIPUS_DESC, i.USOC_PAYMENT_MODEL,
                    (SELECT COUNT(*) FROM inscripcions m WHERE m.IDPAG = i.IDPAG) AS MEMBERS,
                    (SELECT COUNT(*) FROM regal r WHERE r.USAT = i.ID) AS GIFTS
                    FROM inscripcions i WHERE i.ID = ? AND BINARY i.DNI = BINARY ? LIMIT 2', 'is', [$id, $dni]);
                if (count($sources) === 1) {
                    $s = $sources[0];
                    // Presentation only. The private owner rechecks the entire family under lock.
                    $e['specialistWithdrawal'] = in_array($s['TIPUS_INSC'] ?? null, ['P','G'], true)
                        || (int)($s['TIPUS_DESC'] ?? 0) === 4
                        || trim((string)($s['USOC_PAYMENT_MODEL'] ?? '')) !== '';
                    $idpagText = IntranetEnrollmentCourseNavigation::positiveId($s['IDPAG'] ?? null);
                    if (($s['TIPUS_INSC']??null)==='I' && (string)($s['TIPUS_DESC']??'')==='4'
                        && ($s['USOC_PAYMENT_MODEL']??null)==='ENTITY_FINANCING' && (int)$s['MEMBERS']===1
                        && (int)$s['GIFTS']===0 && $idpagText!==null && (string)(int)$idpagText===$idpagText) {
                        $e['usocFinancingPaymentId']=$idpagText;
                    }
                    $idpag = $idpagText === null ? 0 : (int) $idpagText;
                    if ($idpag > 0 && (string) $idpag === $idpagText && ($s['TIPUS_INSC'] ?? null) === 'I'
                        && isset($s['TIPUS_DESC'], $s['MEMBERS'], $s['GIFTS'])
                        && array_key_exists('USOC_PAYMENT_MODEL', $s)
                        && (string) $s['TIPUS_DESC'] !== '4'
                        && trim((string) $s['USOC_PAYMENT_MODEL']) === ''
                        && (string) $s['MEMBERS'] === '1' && (string) $s['GIFTS'] === '0') {
                        $verified = $linkPreview($id, $idpag);
                        if (!is_bool($verified)) throw new RuntimeException('Invalid link preview');
                        $link = $verified ? 'Bloqueig CURS registrat al SIF.'
                            : 'No consta bloqueig CURS al SIF; no acredita que es pugui cobrar.';
                    }
                }
            } catch (Throwable $error) {
                error_log('INTRA_DEV_CANCELLATION_LINK_PREVIEW_UNAVAILABLE class=' . get_class($error));
                $link = 'Bloqueig PAY no verificable o sense permís.';
            }
            $paymentHtml = $payment($id, $dni, static function (array $projection) use (&$e): void {
                $e['projection'] = $projection;
            });
            try {
                $courses = self::rows($web, self::COURSE_SQL, 'ss',
                    [$e['ANY'] . $e['CURS'] . $e['MES'], $e['Grup']]);
                if (count($courses)!==1) {
                    $courses=self::rows($web,self::CANCELLATION_EDITION_SQL,'ss',
                        [$e['ANY'].$e['CURS'].$e['MES'],$e['Grup']]);
                }
                if (count($courses) === 1) $e['course'] = $courses[0];
                $e['more'] = self::rows($web, self::OTHER_ACTIVE_SQL, 'iss', [$id,$e['MOODLE_USERNAME'],$dni]) !== [];
            } catch (Throwable $error) {
                $e['previewIncomplete'] = true;
                error_log('INTRA_CANCELLATION_PREVIEW_UNAVAILABLE '.get_class($error));
            }
            // A WEB lookup failure must not be reported as a missing INTRA identity.
            if ($actor) {
                try {
                    if (is_callable([IntranetCancellationCommand::class,'individualSignature'])) {
                        $profile=IntranetCancellationCommand::individualSignature($actor);
                        $e['signatureCheck']='verified';
                    } else {
                        // A rolling deployment may still have the previous command.
                        $e['signatureCheck']='mixed';
                        require_once __DIR__.'/IntranetCancellationOperator.php';
                        $profile=IntranetCancellationOperator::individual($actor);
                    }
                    $e = array_replace($e, $profile);
                } catch (Throwable $error) {
                    $e['signatureCheck'] ??= 'unavailable';
                    error_log('INTRA_CANCELLATION_PREVIEW_PROFILE '.get_class($error));
                }
            }
            return self::renderCancellationContext($id, $e, $paymentHtml, $link);
        } finally {
            if ($web->connexio instanceof mysqli) $web->desconectarBD();
        }
    }

    public static function renderCancellationContext(int $id, array $e, string $paymentHtml, string $link): string
    {
        $status = (string) ($e['INSCRIT'] ?? '');
        require_once __DIR__.'/IntranetCancellationModal.php';
        if ($status==='M' && !IntranetCancellationModal::finished((string)($e['course']['DATAF']??''))) {
            return '<p class="alert alert-warning" role="status">Matrícula en estat de morositat. Cal acreditar que el curs ha acabat abans de tramitar la baixa.</p>';
        }
        $active = in_array($status, ['0', '1', 'M'], true)
            && !in_array((string) ($e['GENERAT'] ?? ''), ['1','2'], true);
        $title = $status === 'X' ? 'Baixa registrada a WEB' :
            ($active ? 'Matrícula en estat acadèmic 0/1/M' : 'Estat acadèmic no admès');
        $html = self::section('prisma-cancellation-context', 'Dades de la matrícula', [
            'ID INSCRIPCIÓ' => $id,
            'ALUMNE' => trim(($e['NOM'] ?? '') . ' ' . ($e['COGNOMS'] ?? '')),
            'ANY' => $e['ANY'] ?? '',
            'MES' => $e['MES'] ?? '',
            'CURS' => $e['CURS'] ?? '',
            'AULA' => $e['Grup'] ?? '',
            'CODI CURS' => ($e['ANY'] ?? '') . ($e['CURS'] ?? '') . ($e['MES'] ?? '') . ($e['Grup'] ?? ''),
            'ESTAT WEB' => $title,
            'AULA OBERTA' => $e['PERENNE'] ?? '',
            'DATA BAIXA' => self::date($e['DATA_BAIXA'] ?? ''),
            'MOTIU REGISTRAT' => $e['MOTIU_BAIXA'] ?? '',
            'QUI HA REGISTRAT LA BAIXA' => $e['QUI_BAIXA'] ?? '',
        ]);
        if (!$active) {
            $html .= '<p class="alert alert-warning">No es pot iniciar una nova baixa des d’aquest estat. '
                . 'Una baixa WEB no acredita que el SIF, PAY o Moodle estiguin conciliats.</p>';
        }
        if (($active || $status==='X') && $id>0 && isset($e['usocFinancingPaymentId'])
            && IntranetEnrollmentCourseNavigation::positiveId($e['usocFinancingPaymentId'])!==null
            && filter_var(getenv('SIF_USOC_UI_ENABLED') ?: '0', FILTER_VALIDATE_BOOLEAN)
            && getenv('SIF_USOC_CANCELLATION_UI_ENABLED')==='1') {
            $e['usocWithdrawalUrl']='/alumnes-usoc-financament.php?id_insc='.$id.'&idpag='.$e['usocFinancingPaymentId'].'#usoc-cancellation';
        }
        $modal = IntranetCancellationModal::render($active, $e);
        $commands = str_contains($modal, 'data-commands');
        $signatureStatus = match ($e['signatureCheck'] ?? null) {
            'verified' => 'Signatura de les comunicacions verificada amb el perfil de la intranet.',
            'mixed' => 'El formulari i el servei de baixa tenen versions diferents. Cal revisar el desplegament de la intranet.',
            'unavailable' => 'No s’ha pogut verificar la signatura de les comunicacions.',
            default => '',
        };
        return $modal
            . '<details class="my-3"><summary>Històric, pagaments i enllaç PAY</summary>' . $html . $paymentHtml
            . '<section class="my-3 border rounded p-3 text-start"><p class="titol-apartat">Estat del vincle PAY original</p>'
            . '<p data-baixa-pay-state>' . self::escape($link) . '</p><p class="small mb-0">Lectura puntual, no revoca cap intent, '
            . 'no acredita absència de callbacks tardans, ni deute o saldo zero. Les fonts s’han de revalidar abans d’executar.</p></section>'
            . '</details><details data-baixa-preflight><summary>Comprovacions pendents del mode transitori</summary>'
             . '<div class="alert alert-info" role="status"><strong>Mode transitori</strong>'
            . ($signatureStatus !== '' ? '<p data-baixa-signature>'.self::escape($signatureStatus).'</p>' : '')
            . '<p>Abans de confirmar una baixa cal verificar les factures i cobraments SIF, els imports pendents, '
            . 'les fraccions, la titularitat del pagament i els enllaços PAY. Cal conservar el deute exigible '
            . 'i conciliar els pagaments tardans; no anul·lar automàticament deute o documents.</p>'
            . '<p>Un retorn autoritzat necessita reserva i seguiment a Devolucions pendents (#2178); '
            . 'PAGAMENT no es redueix fins al retorn acreditat. Si correspon una rectificativa obligatòria, '
            . 'cal resoldre-la pel procediment fiscal autoritzat. En PACK, GRUP o pagador tercer cal atribució verificada.</p>'
            . '<p class="mb-0">La disponibilitat de cada opció depèn de l’estat acadèmic, '
            . 'l’atribució econòmica i la validació del coordinador de baixes. No es confirma cap baixa des d’aquest resum.</p></div>'
            . '</details>'.($commands?'':'<button type="button" class="btn btn-secondary mt-2" disabled aria-disabled="true">Confirma la baixa (pendent de validació)</button>');
    }

    /**
     * Read-only lookup using the current campus connection, as in the active
     * original code. No fallback to the commented-out old Moodle connector.
     * A missing/unavailable campus must not break WEB academic details.
     */
    private static function readCampus(string $shortname, mixed $username): array
    {
        if ($shortname === '' || strlen($shortname) > 255) return ['status' => 'absent'];
        // ConnexioMoodle owns environment-specific runtime configuration.
        // An absent legacy config file must not veto an authorized runtime reader.
        $stage='CONFIGURATION';
        try {
            require_once __DIR__ . '/ConnexioMoodle.php';
            $moodle = new ConnexioMoodle(studentRead:true);
            try {
                $stage='CONNECTION';$moodle->connectarBD();
                $stage='COURSE_LOOKUP';
                $courses = self::rows($moodle,
                    IntranetConsultaInformacioFields::MOODLE_COURSE_SQL, 's', [$shortname]);
                if (count($courses)>1) return ['status'=>'ambiguous'];
                if (count($courses) !== 1) return ['status' => 'absent'];
                $courseId = IntranetEnrollmentCourseNavigation::positiveId($courses[0]['id']);
                if ($courseId === null) return ['status' => 'absent'];
                $result = ['status' => 'course', 'course_id' => $courseId];
                $username = (string) ($username ?? '');
                if ($username !== '' && strlen($username) <= 100) {
                    try {
                    $users = self::rows($moodle,
                        IntranetConsultaInformacioFields::MOODLE_USER_SQL, 's', [$username]);
                    if (count($users)>1) $result['user_ambiguous']=true;
                    if (count($users) === 1) {
                        $userId = IntranetEnrollmentCourseNavigation::positiveId($users[0]['id']);
                        if ($userId !== null && count(self::rows($moodle, IntranetConsultaInformacioFields::MOODLE_MEMBERSHIP_SQL,
                            'sss', [$userId,$courseId,$courseId])) === 1) {
                            $result['status'] = 'ready';
                            $result['user_id'] = $userId;
                        }
                    }
                    } catch (Throwable $error) {
                        error_log('INTRA_DEV_ACADEMIC_CAMPUS_USER_READ_UNAVAILABLE class='.get_class($error));
                        $result['user_lookup_unavailable']=true;
                    }
                }
                return $result;
            } finally {
                if ($moodle->connexio instanceof mysqli) $moodle->desconectarBD();
            }
        } catch (Throwable $error) {
            // Do not leak IDs, connection details, SQL or exception messages.
            $reference=bin2hex(random_bytes(8));
            // No host, schema, credentials, query, user ID or arbitrary exception message.
            error_log('INTRA_DEV_ACADEMIC_CAMPUS_READ_UNAVAILABLE stage='.$stage.' reference='.$reference.' class='.get_class($error)
                .($error instanceof mysqli_sql_exception?' mysql_errno='.(int)$error->getCode().' sqlstate='.$error->getSqlState():''));
            return ['status'=>'unavailable','stage'=>$stage,'reference'=>$reference];
        }
    }

    private static function escape(mixed $value): string
    {
        return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    private static function date(mixed $value): string
    {
        $raw = (string) ($value ?? '');
        if ($raw === '' || $raw === '0000-00-00' || $raw === '0000-00-00 00:00:00') return '';
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})(.*)$/D', $raw, $m) !== 1) return $raw;
        return $m[3] . '/' . $m[2] . '/' . $m[1] . $m[4];
    }

    /** Original sections, with read-only Moodle navigation and no edit controls. */
    public static function render(array $e, array $course, array $profiles, mixed $count, array $campus = [], ?string $paymentHtml = null, bool $technicalNotices = false): string
    {
        $pendingGift=self::pendingGift($e);
        if ($pendingGift) $campus=['status'=>'absent'];
        $title = trim((string)($course['TITOL'] ?? '')) !== '' ? (string)$course['TITOL'] : 'Informació del curs no disponible';
        $code = ($e['ANY'] ?? '') . ($e['CURS'] ?? '') . ($e['MES'] ?? '') . ($e['Grup'] ?? '');
        $profile = implode(' | ', array_map(static fn (array $p): string => (string) ($p['NCURT'] ?? ''), $profiles));
        $gtaf = implode(' · ', array_filter([(string) ($course['GTAF'] ?? ''),
            (string) ($course['CURS_ESCOLAR'] ?? ''), $profile], static fn ($v) => $v !== ''));
        $html = self::section('prisma-academic-course', $title, [
            'CODI CURS' => $code, 'HORES' => $course['HORES'] ?? '',
            'DATES' => IntranetConsultaInformacioFields::dateRangeLabel($course['DATAI'] ?? null,$course['DATAF'] ?? null),
            'GTAF' => $gtaf, 'TUTOR' => $course['TUTORS'] ?? trim(($course['TUTOR_NOM'] ?? '') . ' ' . ($course['TUTOR_COG'] ?? '')),
            'INSCRIPCIONS' => $count ?? 'Recompte no disponible',
            'ESTAT DEL CURS' => (string)($course['ESTAT']??'')==='0' ? 'Anul·lat'
                : IntranetEnrollmentCourseNavigation::status($course['DATAI'] ?? null, $course['DATAF'] ?? null),
            'TIPUS' => match($e['TIPUS_INSC']??null) {
                'I'=>'Individual','R'=>'Regal','P'=>'Pack','G'=>'Grup',
                default=>IntranetConsultaInformacioFields::label('TIPUS_INSC',$e['TIPUS_INSC']??null),
            },
        ], self::renderCampus($campus, IntranetConsultaInformacioFields::editionUrl($e,$course),$technicalNotices)
            . (($course['SOURCE']??null)==='curs' && ($course['ROOM']??null)===null
                ? '<p role="status">Aula de la matrícula no localitzada en aquesta edició. Tutor i GTAF de l’aula no acreditats.</p>' : ''), ['CODI CURS'=>'codi_curs']);
        // Candidate only; SIF separately verifies the consumed right, its
        // recipient, exact course change, signed approval and current link.
        if(!$pendingGift && (($e['TIPUS_INSC']??null)==='R'||($e['INSCRIT']??null)==='R'
            ||stripos((string)($e['OBSERVACIONS']??''),'CURS REGAL')!==false))
            $html=str_replace('<section id="prisma-academic-course"','<section data-gift-right-candidate="1" id="prisma-academic-course"',$html);
        $fields = [
            'NOM' => 'NOM', 'COGNOMS' => 'COGNOMS', 'TIPUS DE DOCUMENT' => 'TIPUS_DOCUMENT', 'DNI' => 'DNI',
            'PAÍS EMISSOR DEL DOCUMENT' => 'PAIS_EMISSOR_DOCUMENT', 'E-MAIL' => 'CORREU',
            'TELÈFON' => 'TELEFON', 'ADREÇA' => 'ADRECA', 'CODI POSTAL' => 'Codi_Postal',
            'POBLACIÓ' => 'Poblacio', 'PROVÍNCIA' => 'PROVINCIA_DOMICILI', 'PAÍS DEL DOMICILI' => 'PAIS_DOMICILI', 'TREBALLA A' => 'PERFIL', 'TITULACIÓ' => 'Titulacio',
            'DATA INSC' => 'DATA_INSC', 'INSCRIPCIÓ' => 'INSCRIT', 'AULA'=>'Grup', 'AULA OBERTA' => 'PERENNE',
            'INSC MAILING' => 'INSC_MAILING', 'CERTIFICAT' => 'CERTIFICAT',
            'OBS. CERTIFICAT' => 'OBS_CERT', 'GENERAT' => 'GENERAT', 'OBSERVACIONS' => 'OBSERVACIONS',
            'COMENTARIS' => 'COMENTARIS', 'SEGUIMENT ACADÈMIC (CURS I USUARI)' => 'SEGUIMENT_ACADEMIC',
            'OBSERVACIONS HUMANES' => 'OBSERVACIONS_HUMANES', 'BAIXA [DATA]' => 'DATA_BAIXA', 'BAIXA [MOTIU]' => 'MOTIU_BAIXA',
            'BAIXA [QUI]' => 'QUI_BAIXA',
        ];
        $values = [];
        foreach ($fields as $label => $key) {
            if ($key==='OBSERVACIONS_HUMANES' && !($e['HUMAN_NOTES_AVAILABLE']??false)) continue;
            $values[$label] = $key==='PROVINCIA_DOMICILI' ? ($e[$key]??'No acreditada') : (in_array($key, ['DATA_INSC', 'DATA_BAIXA'], true)
                ? IntranetConsultaInformacioFields::dateLabel($e[$key] ?? null) : (in_array($key,['INSCRIT','PERENNE','INSC_MAILING','GENERAT','CERTIFICAT'],true)
                    ? IntranetConsultaInformacioFields::label($key,$e[$key]??null)
                    : (in_array($key,['TIPUS_DOCUMENT','PAIS_EMISSOR_DOCUMENT','PAIS_DOMICILI'],true)
                        ? ($e[$key]??'No consta') : ($key==='OBSERVACIONS_HUMANES' && !($e['HUMAN_NOTES_AVAILABLE']??false)
                            ? 'No disponible en l’esquema actual' : ($e[$key] ?? '')))));
        }
        if ($pendingGift) {
            $values['INSCRIPCIÓ']='Regal pendent de confirmació · alta provisional';
            $values['OBSERVACIONS']='Regal pendent de confirmació';
        }
        $html .= self::section('prisma-academic-enrollment', 'Dades personals', $values,
            '<button type="button" class="btn btn-outline-primary prisma-edit-enrollment" style="display:none">'
            . '<i class="material-icons" aria-hidden="true">edit</i> Edita les dades personals</button>'
            . ($technicalNotices?self::technicalNotice('DNI, correu i document: referències de la matrícula WEB. Si hi ha una correcció acadèmica, consulta el registre separat.','info-identity-technical'):''),
            [
                'NOM' => 'nom', 'COGNOMS' => 'cognoms', 'INSCRIPCIÓ'=>'inscrit', 'TELÈFON' => 'telefon',
                'ADREÇA' => 'adreca', 'CODI POSTAL' => 'cp', 'POBLACIÓ' => 'poblacio', 'PAÍS DEL DOMICILI'=>'pais_domicili',
                'TREBALLA A' => 'perfil', 'TITULACIÓ' => 'titulacio',
                'OBSERVACIONS' => 'observacions', 'COMENTARIS' => 'comentaris', 'OBS. CERTIFICAT' => 'obs_cert',
                'OBSERVACIONS HUMANES'=>'observacions_humanes', 'CERTIFICAT'=>'certificat_resultat',
            ], $technicalNotices, IntranetConsultaInformacioFields::nativeCancellationObservation(
                $e['OBSERVACIONS']??null,$e['INSCRIT']??null,$e['PERENNE']??null,$e['MOTIU_BAIXA']??null));
        return $html . ($paymentHtml ?? ('<div class="my-3 border rounded p-3 text-start" id="prisma-academic-payment-pending">'
            . '<p class="titol-apartat">Dades pagament</p><p class="mb-0">No s’ha pogut acreditar la situació de pagament WEB d’aquesta matrícula.</p><div class="v12-payment-invoice-entry"></div></div>'));
    }

    private static function renderCampus(array $campus, ?string $editionUrl = null, bool $technicalNotices = false): string
    {
        $pending=($campus['status']??'')==='pending';
        $marker=$pending?' data-campus-fingerprint="'.self::escape($campus['fingerprint']).'"':'';
        $html='<div class="info-course-accesses">'
            .'<h3>Accessos al curs</h3><div class="info-course-access-list">'
            .'<div class="info-campus-region"'.$marker.'>'.self::renderMoodleLinks($campus,$technicalNotices).'</div>';
        $edition=IntranetEnrollmentCourseNavigation::links([])[4];
        $edition['url']=$editionUrl;
        return $html.'<div class="info-edition-access">'.self::renderCourseLink($edition)
            .($technicalNotices?self::technicalNotice($editionUrl===null
                ?'Accés a les dades de l’edició no verificat per a aquesta matrícula.'
                :'Dades de l’edició i aules. L’accés requereix permís de lectura del gestor de cursos.'):'' ).'</div></div></div>';
    }

    private static function renderCourseLink(array $link): string
    {
        $label=self::escape($link['label']);
        $short=self::escape(match($link['label']) {
            'Usuaris inscrits al Moodle'=>'Inscrits',
            'Qualificacions de l’alumne'=>'Qualificacions',
            'Participacions de l’alumne'=>'Participacions',
            'Accés al curs del Moodle'=>'Curs Moodle',
            'Dades del curs a la intranet'=>'Dades del curs',
            default=>$link['label'],
        });
        $arrow='<span aria-hidden="true" class="info-course-arrow">↗</span>';
        if ($link['url']===null) return '<button type="button" class="btn btn-outline-secondary" disabled aria-disabled="true"'
            .' aria-label="'.$label.'" title="'.$label.' no disponible"><i class="'.$link['icon'].'" aria-hidden="true"></i> '.$short.$arrow.'</button>';
        return '<a class="btn btn-outline-primary" href="'.self::escape($link['url']).'"'
            .' aria-label="'.$label.'" title="'.$label.'" target="_blank" rel="noopener noreferrer" referrerpolicy="no-referrer">'
            .'<i class="'.$link['icon'].'" aria-hidden="true"></i> '.$short.$arrow.'</a>';
    }

    private static function technicalNotice(string $text,string $class=''): string
    {
        return '<p class="info-technical-notice small mb-0'.($class!==''?' '.self::escape($class):'').'">'.self::escape($text).'</p>';
    }

    private static function renderMoodleLinks(array $campus,bool $technicalNotices=false): string
    {
        $html='<div data-info-campus-links="1" class="d-flex flex-wrap justify-content-center gap-2">';
        foreach (array_slice(IntranetEnrollmentCourseNavigation::links($campus),0,4) as $link)
            $html.=self::renderCourseLink($link);
        $html.='</div>';
        if (($campus['status']??'')==='pending') {
            $html.='<p role="status" class="small text-muted mb-0">Carregant els accessos de Moodle…</p>';
        } elseif (($campus['status']??'')==='unavailable') {
            $reason=match($campus['stage']??null) {
                'CONFIGURATION'=>'Configuració del campus no disponible.',
                'CONNECTION'=>'No s’ha pogut connectar al campus.',
                'COURSE_LOOKUP'=>'No s’ha pogut consultar el curs al campus.',
                default=>'No s’ha pogut consultar el Moodle.',
            };
            $reference=$campus['reference']??null;
            $html.='<p data-campus-retry="1" class="small mb-0'.($technicalNotices?' info-technical-notice':' text-muted').'">'
                .($technicalNotices?self::escape($reason):'Accessos de Moodle temporalment no disponibles.')
                .($technicalNotices&&is_string($reference)&&preg_match('/^[a-f0-9]{16}$/D',$reference)?' Referència: '.self::escape($reference):'').'</p>';
        } elseif (($campus['status']??'')==='ambiguous') {
            $html.='<p role="status">Hi ha més d’un curs amb aquest codi al Moodle. Cal revisar l’edició i el grup.</p>';
        } elseif (($campus['status']??'')==='course' && !empty($campus['user_ambiguous'])) {
            $html.='<p role="status">Hi ha més d’un usuari coincident al Moodle. Qualificacions i participacions no disponibles.</p>';
        } elseif (($campus['status']??'')==='course') {
            $html.='<p'.(($campus['user_lookup_unavailable']??false)?' data-campus-retry="1"':'').' class="small text-muted mb-0">'.(($campus['user_lookup_unavailable']??false)?'No s’ha pogut consultar la vinculació personal al Moodle.':'No s’ha acreditat la relació de l’usuari amb el curs de Moodle.').' Els accessos personals no estan disponibles.</p>';
        } elseif (($campus['status']??'')!=='ready' && $technicalNotices) {
            $html.=self::technicalNotice('Curs no localitzat al Moodle actual.');
        }
        return $html.'<!--info-campus-end-->';
    }

    /** The academic modal is a human-facing projection, not a decoder for
     * historical WEB codes. Keep raw values in the reader/editor contracts. */
    public static function compactFieldValue(string $label,mixed $raw): string
    {
        $value=trim((string)$raw);
        if ($value==='' || in_array($value,['No consta (NULL)','No consta (buit)','No consta (data zero)',
            'Sense anotació WEB (valor buit)','No consta seguiment acreditat per a aquest curs i usuari.'],true)) return '—';
        $known=[
            'INSCRIPCIÓ'=>['No inscrit [0]'=>'No inscrit','Inscrit [1]'=>'Inscrit','Baixa [X]'=>'Baixa','Canvi [C]'=>'Canvi','Duplicat [D]'=>'Duplicat','Morós [M]'=>'Morós'],
            'AULA OBERTA'=>['Pendent de pujada a l’aula oberta [0]'=>'No','Pujat a l’aula oberta [1]'=>'Sí',
                'Estat X (inicial o de canvi/baixa) [X]'=>'Pendent de revisar'],
            'INSC MAILING'=>['No consta marcat [0]'=>'No','Casella de mailing marcada [1]'=>'Sí'],
            'GENERAT'=>['No generat (flag WEB) [0]'=>'No generat','Generat (registre de certificació; no acredita emissió PDF) [1]'=>'Generat (registre WEB)',
                'Estat 2: bloqueja canvi i baixa; significat exacte no acreditat [2]'=>'Estat 2 · canvi de curs i baixa bloquejats'],
        ];
        return $known[$label][$value]??(str_starts_with($value,'Valor original no interpretat [')?'Pendent de revisar':(string)$raw);
    }

    private static function section(string $id, string $title, array $fields, string $extraHtml = '', array $fieldIds = [], bool $technicalNotices = false, ?array $nativeCancellation = null): string
    {
        $html = '<section id="' . $id . '" class="v12-native-panel">'
            . '<p class="titol-apartat">' . self::escape($title) . '</p>';
        $groups = $id==='prisma-academic-enrollment' ? [
            [1,'Identificació',['NOM','COGNOMS','TIPUS DE DOCUMENT','DNI','PAÍS EMISSOR DEL DOCUMENT']],
            [1,'Contacte',['E-MAIL','TELÈFON']],
            [1,'Adreça',['ADREÇA','CODI POSTAL','POBLACIÓ','PROVÍNCIA','PAÍS DEL DOMICILI']],
            [1,'Perfil professional',['TREBALLA A','TITULACIÓ']],
            [2,'Inscripció',['DATA INSC','INSCRIPCIÓ','AULA','AULA OBERTA','INSC MAILING']],
            [2,'Certificat',['CERTIFICAT','GENERAT','OBS. CERTIFICAT']],
            [2,'Seguiment',['OBSERVACIONS','COMENTARIS','SEGUIMENT ACADÈMIC (CURS I USUARI)','OBSERVACIONS HUMANES']],
            [2,'Baixa',['BAIXA [DATA]','BAIXA [MOTIU]','BAIXA [QUI]']],
        ] : [[0,'',array_keys($fields)]];
        $html .= '<div class="apartat v12-native-academic">';
        $seen=[];
        foreach ($groups as [$tab,$heading,$labels]) {
            $html .= '<section class="v12-field-group" data-tab="'.$tab.'">'
                .($heading!==''?'<h3>'.self::escape($heading).'</h3>':'')
                .'<div class="v12-field-grid">';
            foreach ($labels as $label) {
                if (!array_key_exists($label,$fields)) continue;
                $seen[$label]=true;
                $fieldId = isset($fieldIds[$label]) ? ' id="prisma-academic-field-' . self::escape($fieldIds[$label]) . '"' : '';
                $wide=in_array($label,['OBS. CERTIFICAT','OBSERVACIONS','COMENTARIS','SEGUIMENT ACADÈMIC (CURS I USUARI)','OBSERVACIONS HUMANES','BAIXA [MOTIU]'],true);
                $native=$label==='OBSERVACIONS' ? $nativeCancellation : null;
                // The original note remains untouched in WEB. Only the exact
                // owner-generated cancellation suffix is separated in this modal.
                $raw=$native!==null ? $native['human'] : $fields[$label];
                $technical=$label==='OBSERVACIONS' && IntranetConsultaInformacioFields::isTechnicalPackObservation($raw);
                $display=$id==='prisma-academic-enrollment'?self::compactFieldValue($label,$raw):$raw;
                $original=$technicalNotices && $display!==$raw && is_string($raw) && $raw!==''
                    ? ' title="'.self::escape($raw).'"':'';

                $html .= '<div class="field-wrap v12-native-value'.($wide?' v12-field-wide':'').'"><p class="v12-field-label">'
                    . self::escape($id==='prisma-academic-enrollment' ? (['DATA INSC'=>'DATA D’INSCRIPCIÓ','INSC MAILING'=>'INSCRIPCIÓ MAILING',
                        'OBS. CERTIFICAT'=>'OBSERVACIONS DEL CERTIFICAT','BAIXA [DATA]'=>'DATA DE BAIXA','BAIXA [MOTIU]'=>'MOTIU DE BAIXA',
                        'BAIXA [QUI]'=>'QUI HA TRAMITAT LA BAIXA'][$label]??$label) : $label) . '</p><p' . $fieldId . ' class="form-control no-edit v12-field-value"'.$original.'>'
                    . self::escape($technical?'Registre tècnic PACK (no és una observació humana).':$display) . '</p>';
                if ($technical) $html.='<details class="info-proof-details"><summary>Mostra el registre tècnic original</summary>'
                    .'<p class="small text-muted text-break">'.self::escape($raw).'</p></details>';
                if ($native!==null && $technicalNotices) $html.='<details class="info-proof-details"><summary>Mostra el marcador tècnic de la baixa</summary>'
                    .'<p class="info-technical-notice text-break">'.self::escape($native['marker']).'</p></details>';
                $html.='</div>';
            }
            $html .= '</div></section>';
        }
        // Every returned field must be represented exactly once, including newly
        // introduced fields. Fail before publishing an incomplete modal.
        if (count($seen)!==count($fields)) throw new LogicException('Grups acadèmics incomplets');
        return $html . '</div>' . $extraHtml . '</section>';
    }
}

