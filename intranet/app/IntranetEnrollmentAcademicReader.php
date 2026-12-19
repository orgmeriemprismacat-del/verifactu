<?php
declare(strict_types=1);

require_once __DIR__ . '/IntranetEnrollmentCourseNavigation.php';

/**
 * Academic-only part of the original enrollment information modal.
 * Does not call the legacy renderer (which also generates payment links).
 */
final class IntranetEnrollmentAcademicReader
{
    /** Shared column list and exact selector; cancellation's SQL stays identical. */
    private const ENROLLMENT_FIELDS = 'ANY, MES, CURS, Grup, NOM, COGNOMS, DNI, CORREU,
        TELEFON, ADRECA, Codi_Postal, Poblacio, PERFIL, Titulacio, DATA_INSC,
        `INSC CURS` AS INSCRIT, PERENNE, INSC_MAILING, CERTIFICAT,
        `OBS CERT` AS OBS_CERT, GENERAT, OBSERVACIONS, COMENTARIS, DATA_BAIXA,
        MOTIU_BAIXA, QUI_BAIXA, USUARI AS MOODLE_USERNAME';
    private const ENROLLMENT_SCOPE = ' FROM inscripcions WHERE ID = ? AND DNI = ? LIMIT 2';
    public const ENROLLMENT_SQL = 'SELECT ' . self::ENROLLMENT_FIELDS . self::ENROLLMENT_SCOPE;
    public const INFORMATION_ENROLLMENT_SQL = 'SELECT ID, TIPUS_INSC, ' . self::ENROLLMENT_FIELDS . self::ENROLLMENT_SCOPE;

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
    // Consulta informació identifies the edition independently of tutor assignment.
    // The original INNER JOIN to honoraris is retained above for cancellation.
    public const INFORMATION_COURSE_SQL = 'SELECT c.NOM_CURS AS TITOL, c.HORES, c.DATAI, c.DATAF,
        a.GTAF_AULA AS GTAF, c.CURS_ESCOLAR, c.ESTAT, a.ID_CUHO, a.AULA AS AULA_MATCH
        FROM curs c LEFT JOIN aula a ON c.ID_AULA = a.ID_AULA AND a.AULA = ?
        WHERE c.ID_CURS = ? AND c.ANY = ? AND c.MES = ? AND c.CURS = ? LIMIT 2';
    public const INFORMATION_TUTOR_SQL = 'SELECT DISTINCT p.NOM AS TUTOR_NOM, p.COGNOMS AS TUTOR_COG
        FROM rel_cuho r INNER JOIN honoraris h ON h.ID = r.id_hono
        INNER JOIN personal p ON h.DNI_TUTOR = p.DNI
        WHERE r.id_cuho = ? AND h.PERFIL = \'tutor\'
        ORDER BY p.NOM, p.COGNOMS';
    public const INFORMATION_JOURNAL_SQL = 'SELECT TITOL, HORES, DATAI, DATAF, GTAF, CURS_ESCOLAR, ESTAT
        FROM jornades WHERE ANY = ? AND MES = ? AND CODI_CURS = ? LIMIT 2';
    private const PROFILE_SQL = 'SELECT NCURT FROM perfils p INNER JOIN perfils_list l ON p.ID_PERFIL = l.ID
        WHERE codi = ? AND curs_escolar = ? AND codi_gtaf = ?';
    private const COUNT_SQL = 'SELECT COUNT(*) AS TOTAL FROM inscripcions
        WHERE (`INSC CURS` = \'0\' OR `INSC CURS` = \'1\')
        AND ANY = ? AND MES = ? AND CURS = ? AND Grup = ?';

    /** Prepared read, compatible with mysqli without mysqlnd/get_result. */
    private static function rows(LegacyConnexioWeb|ConnexioMoodle $web, string $sql, string $types, array $params): array
    {
        $stmt = $web->prepare($sql);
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

    public static function read(int $id, string $dni, ?callable $payment = null): string
    {
        $web = new LegacyConnexioWeb();
        $web->connectarBD();
        try {
            $enrollments = self::rows($web, self::INFORMATION_ENROLLMENT_SQL, 'is', [$id, $dni]);
            if (count($enrollments) !== 1) throw new RuntimeException('Matrícula no trobada per a aquest alumne', 404);
            $e = $enrollments[0];
            $code = $e['ANY'] . $e['CURS'] . $e['MES'];
            $courses = self::rows($web, self::INFORMATION_COURSE_SQL, 'ssiss',
                [$e['Grup'], $code, (int) $e['ANY'], $e['MES'], $e['CURS']]);
            $source = 'CURS';
            // A missing tutor is not a missing course. A duplicate edition is
            // ambiguous, not a reason to silently choose a journal or first row.
            if ($courses === []) {
                $source = 'JORNADA';
                $courses = self::rows($web, self::INFORMATION_JOURNAL_SQL, 'iss',
                    [(int) $e['ANY'], $e['MES'], $e['CURS']]);
            }
            $course = count($courses) === 1 ? $courses[0] : [];
            if ($course !== []) {
                $course['SOURCE'] = $source;
                if ($source === 'CURS' && $course['AULA_MATCH'] !== null) {
                    $course['TUTORS'] = self::rows($web, self::INFORMATION_TUTOR_SQL, 'i',
                        [(int) $course['ID_CUHO']]);
                }
            } elseif (count($courses) > 1) {
                $course['LOOKUP_AMBIGUOUS'] = true;
            }
            $profiles = !isset($course['TITOL']) ? [] : self::rows($web, self::PROFILE_SQL, 'sss',
                [$e['CURS'], $course['CURS_ESCOLAR'], $course['GTAF']]);
            $counts = self::rows($web, self::COUNT_SQL, 'isss', [(int) $e['ANY'], $e['MES'], $e['CURS'], $e['Grup']]);
            $campus = self::readCampus($code . $e['Grup'], $e['MOODLE_USERNAME'] ?? null);
            return self::render($e, $course, $profiles, $counts[0]['TOTAL'] ?? null, $campus,
                $payment === null ? null : $payment($id, $dni));
        } finally {
            if ($web->connexio instanceof mysqli) $web->desconectarBD();
        }
    }

    /**
     * #2008: contextual academic cancellation review. Reuses the same
     * enrollment query and #2006 payment reader. The exact original CURS
     * link preview is delegated to the canonical payment-link service.
     * This is not a cancellation authorization, nor a cross-DB snapshot.
     */
    public static function readCancellationContext(int $id, string $dni, callable $payment, callable $linkPreview, ?Usuari $actor = null): string
    {
        $web = new LegacyConnexioWeb();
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
                    $idpagText = IntranetEnrollmentCourseNavigation::positiveId($s['IDPAG'] ?? null);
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
                if ($actor) {
                    $e['author'] = trim($actor->getNom()->get().' '.$actor->getCognom()->get());
                    $e['department'] = $actor->getDepart()->get();
                }
            } catch (Throwable $error) {
                error_log('INTRA_CANCELLATION_PREVIEW_UNAVAILABLE '.get_class($error));
            }
            return self::renderCancellationContext($id, $e, $paymentHtml, $link);
        } finally {
            if ($web->connexio instanceof mysqli) $web->desconectarBD();
        }
    }

    public static function renderCancellationContext(int $id, array $e, string $paymentHtml, string $link): string
    {
        $status = (string) ($e['INSCRIT'] ?? '');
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
        require_once __DIR__.'/IntranetCancellationModal.php';
        $modal = IntranetCancellationModal::render($active, $e);
        $commands = str_contains($modal, 'data-commands');
        return $modal
            . '<details class="my-3"><summary>Històric, pagaments i enllaç PAY</summary>' . $html . $paymentHtml
            . '<section class="my-3 border rounded p-3 text-start"><p class="titol-apartat">Estat del vincle PAY original</p>'
            . '<p>' . self::escape($link) . '</p><p class="small mb-0">Lectura puntual, no revoca cap intent, '
            . 'no acredita absència de callbacks tardans, ni deute o saldo zero. Les fonts s’han de revalidar abans d’executar.</p></section>'
            . '</details><details><summary>Comprovacions pendents del mode transitori</summary>'
             . '<div class="alert alert-info" role="status"><strong>Mode transitori</strong>'
            . '<p>Abans de confirmar una baixa cal verificar les factures i cobraments SIF, els imports pendents, '
            . 'les fraccions, la titularitat del pagament i els enllaços PAY. Cal conservar el deute exigible '
            . 'i conciliar els pagaments tardans; no anul·lar automàticament deute o documents.</p>'
            . '<p>Un retorn autoritzat necessita reserva i seguiment a Devolucions pendents (#2178); '
            . 'PAGAMENT no es redueix fins al retorn acreditat. Si correspon una rectificativa obligatòria, '
            . 'cal resoldre-la pel procediment fiscal autoritzat. En PACK, GRUP o pagador tercer cal atribució verificada.</p>'
            . '<p class="mb-0">La confirmació només és possible per a un curs individual sense pagament, '
            . 'sense factura ni fraccions i amb el circuit habilitat.</p></div>'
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
        // The private runtime config is supplied outside Git. Avoid a
        // require warning (and a broken HTML response) on unconfigured DEV.
        $config = dirname(__DIR__) . '/private/config/parametres-connexio-moodle.php';
        if (!is_file($config) || !is_readable($config)) return ['status' => 'unavailable'];
        try {
            $moodle = new ConnexioMoodle();
            try {
                $moodle->connectarBD();
                $courses = self::rows($moodle,
                    'SELECT id FROM mdl_course WHERE shortname = ? LIMIT 2', 's', [$shortname]);
                if (count($courses) !== 1) return ['status' => 'absent'];
                $courseId = IntranetEnrollmentCourseNavigation::positiveId($courses[0]['id']);
                if ($courseId === null) return ['status' => 'absent'];
                $result = ['status' => 'course', 'course_id' => $courseId];
                $username = trim((string) ($username ?? ''));
                if ($username !== '' && strlen($username) <= 100) {
                    $users = self::rows($moodle,
                        'SELECT id FROM mdl_user WHERE username = ? AND deleted = 0 LIMIT 2', 's', [$username]);
                    if (count($users) === 1) {
                        $userId = IntranetEnrollmentCourseNavigation::positiveId($users[0]['id']);
                        if ($userId !== null) {
                            $result['status'] = 'ready';
                            $result['user_id'] = $userId;
                        }
                    }
                }
                return $result;
            } finally {
                if ($moodle->connexio instanceof mysqli) $moodle->desconectarBD();
            }
        } catch (Throwable $error) {
            // Do not leak IDs, connection details, SQL or exception messages.
            error_log('INTRA_DEV_ACADEMIC_CAMPUS_READ_UNAVAILABLE');
            return ['status' => 'unavailable'];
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

    /**
     * Textual projections only: never replace stored codes or infer certificate
     * eligibility, payment authority or effective Moodle enrollment from them.
     * Sources: original/intranet/Intranet.php (__inscripcio table, certificate
     * update, aula oberta upload, mailing acknowledgement, change/cancellation)
     * and WEB bootstrap DDL. Keep unknown historical values visible.
     */
    private static function codeLabel(mixed $value, array $labels): string
    {
        if ($value === null || $value === '') return 'No consta';
        $code = (string) $value;
        return ($labels[$code] ?? 'Valor original no interpretat') . ' (' . $code . ')';
    }

    private static function enrollmentValue(string $key, mixed $value): mixed
    {
        return match ($key) {
            'DATA_INSC', 'DATA_BAIXA' => self::date($value),
            'INSCRIT' => self::codeLabel($value, [
                '0' => 'No inscrit', '1' => 'Inscrit', 'X' => 'Baixa',
                'C' => 'Canvi de curs', 'D' => 'Duplicat', 'M' => 'Morós',
            ]),
            'TIPUS_INSC' => self::codeLabel($value, [
                'I' => 'Individual', 'G' => 'Grup', 'P' => 'Pack', 'R' => 'Regal',
            ]),
            'PERENNE' => self::codeLabel($value, [
                '0' => 'Sense alta registrada; pendent de pujada si està inscrit',
                '1' => 'Alta a l’aula oberta registrada',
                'X' => 'Sense alta registrada (valor per defecte o baixa/canvi)',
            ]),
            'INSC_MAILING' => self::codeLabel($value, [
                '0' => 'No consta inscripció al mailing', '1' => 'Inscrit al mailing',
            ]),
            'GENERAT' => self::codeLabel($value, [
                '0' => 'Sense marca de generació',
                '1' => 'Marca de certificat registrada; criteri original de curs realitzat',
                '2' => 'Marca històrica: restringeix canvi i baixa; significat exacte no acreditat',
            ]),
            'CERTIFICAT', 'OBS_CERT' => $value === null || $value === '' ? 'No consta' : $value,
            // The original modal converted these two persisted markers to <br>.
            // Decode for presentation only, then escape as plain text in section().
            'OBSERVACIONS' => str_replace(['/n', '/r'], "\n", (string) ($value ?? '')),
            default => $value ?? '',
        };
    }

    private static function courseState(array $course): string
    {
        if (($course['LOOKUP_AMBIGUOUS'] ?? false) === true) return 'Edició ambigua; cal revisar les dades WEB';
        if (!isset($course['TITOL'])) return 'Edició no localitzada';
        if (($course['SOURCE'] ?? '') === 'CURS') {
            // curs.ESTAT comment in the WEB bootstrap schema.
            return self::codeLabel($course['ESTAT'] ?? null, [
                '0' => 'Anul·lat', '1' => 'Actiu', 'T' => 'Tancat', 'P' => 'Pendent', 'I' => 'Intensiu',
            ]);
        }
        // jornades.ESTAT has no documented equivalence with curs.ESTAT.
        if (($course['SOURCE'] ?? '') === 'JORNADA') {
            return self::codeLabel($course['ESTAT'] ?? null, ['1' => 'Jornada (valor inclòs a la consulta original)']);
        }
        return 'No consta';
    }

    /** Original sections, read-only status fields and Moodle navigation. */
    public static function render(array $e, array $course, array $profiles, mixed $count, array $campus = [], ?string $paymentHtml = null): string
    {
        $title = $course['TITOL'] ?? 'Informació del curs no disponible';
        $code = ($e['ANY'] ?? '') . ($e['CURS'] ?? '') . ($e['MES'] ?? '') . ($e['Grup'] ?? '');
        $profile = implode(' | ', array_map(static fn (array $p): string => (string) ($p['NCURT'] ?? ''), $profiles));
        $gtaf = implode(' · ', array_filter([(string) ($course['GTAF'] ?? ''),
            (string) ($course['CURS_ESCOLAR'] ?? ''), $profile], static fn ($v) => $v !== ''));
        $tutor = trim(($course['TUTOR_NOM'] ?? '') . ' ' . ($course['TUTOR_COG'] ?? ''));
        if (isset($course['TUTORS'])) {
            $names = array_map(static fn (array $t): string => trim(($t['TUTOR_NOM'] ?? '') . ' ' . ($t['TUTOR_COG'] ?? '')), $course['TUTORS']);
            $tutor = implode(' / ', array_unique(array_filter($names, static fn (string $name): bool => $name !== '')));
        }
        $html = self::section('prisma-academic-course', 'Dades del curs «' . $title . '»', [
            'CODI CURS' => $code, 'HORES' => $course['HORES'] ?? '',
            'DATES' => trim(self::date($course['DATAI'] ?? '') . ' - ' . self::date($course['DATAF'] ?? ''), ' -'),
            'GTAF' => $gtaf, 'TUTOR' => $tutor !== '' ? $tutor : 'No consta',
            'INSCRIPCIONS' => $count, 'ESTAT DEL CURS (WEB)' => self::courseState($course),
            'AULA DE LA MATRÍCULA' => $e['Grup'] ?? '',
            'AULA A L’EDICIÓ' => ($course['SOURCE'] ?? '') === 'CURS'
                ? ($course['AULA_MATCH'] ?? 'No localitzada al registre del curs') : 'No consta',
            'ESTAT TEMPORAL DEL CURS' => IntranetEnrollmentCourseNavigation::timing($course['DATAI'] ?? null, $course['DATAF'] ?? null),
        ], self::renderCampus($campus));
        $fields = [
            'NOM' => 'NOM', 'COGNOMS' => 'COGNOMS', 'DNI' => 'DNI', 'E-MAIL' => 'CORREU',
            'TELÈFON' => 'TELEFON', 'ADREÇA' => 'ADRECA', 'CODI POSTAL' => 'Codi_Postal',
            'POBLACIÓ' => 'Poblacio', 'TREBALLA A' => 'PERFIL', 'TITULACIÓ' => 'Titulacio',
            'DATA INSC' => 'DATA_INSC', 'ID INSCRIPCIÓ' => 'ID',
            'INSCRIPCIÓ' => 'INSCRIT', 'TIPUS INSCRIPCIÓ' => 'TIPUS_INSC', 'AULA OBERTA' => 'PERENNE',
            'INSC MAILING' => 'INSC_MAILING', 'CERTIFICAT' => 'CERTIFICAT',
            'OBS. CERTIFICAT' => 'OBS_CERT', 'GENERAT' => 'GENERAT', 'OBSERVACIONS' => 'OBSERVACIONS',
            'COMENTARIS' => 'COMENTARIS', 'BAIXA [DATA]' => 'DATA_BAIXA', 'BAIXA [MOTIU]' => 'MOTIU_BAIXA',
            'BAIXA [QUI]' => 'QUI_BAIXA',
        ];
        $values = [];
        foreach ($fields as $label => $key) {
            $values[$label] = self::enrollmentValue($key, $e[$key] ?? null);
        }
        $status = (string) ($e['INSCRIT'] ?? '');
        if ($status === 'C' || $status === 'X') {
            $values['CONTEXT DE LA MATRÍCULA'] = $status === 'C'
                ? 'Matrícula d’origen del canvi. Les dades mostren aquesta inscripció, no la de destí.'
                : 'Baixa registrada a WEB. Les dades corresponen a la matrícula donada de baixa.';
            if (self::date($e['DATA_BAIXA'] ?? null) === '') {
                $values['CONTEXT DE LA MATRÍCULA'] .= ' No consta la data de baixa/canvi.';
            }
            $values['CONTEXT DE LA MATRÍCULA'] .= ' Aquest estat no acredita la conciliació PAY/SIF ni l’estat efectiu al Moodle.';
        }
        $html .= self::section('prisma-academic-enrollment', 'Dades personals', $values,
            '<button type="button" class="btn btn-outline-primary prisma-edit-enrollment" style="display:none">'
            . '<i class="material-icons" aria-hidden="true">edit</i> Edita les dades personals</button>', [
                'NOM' => 'nom', 'COGNOMS' => 'cognoms', 'TELÈFON' => 'telefon',
                'ADREÇA' => 'adreca', 'CODI POSTAL' => 'cp', 'POBLACIÓ' => 'poblacio',
                'TREBALLA A' => 'perfil', 'TITULACIÓ' => 'titulacio',
                'OBSERVACIONS' => 'observacions', 'COMENTARIS' => 'comentaris',
            ]);
        return $html . ($paymentHtml ?? ('<div class="my-3 border rounded p-3 text-start" id="prisma-academic-payment-pending">'
            . '<p class="titol-apartat">Dades pagament</p><p class="mb-0">Apartat pendent d’adaptació al nou sistema de pagament.</p></div>'));
    }

    private static function renderCampus(array $campus): string
    {
        $html = '<div class="w-100 d-flex flex-column align-items-center gap-2 my-2">'
            . '<p class="small text-muted mb-0">Seguiment acadèmic al Moodle</p>'
            . '<p class="small text-muted mb-0">Els accessos són de consulta; no acrediten una matrícula activa ni l’alta efectiva al campus.</p>'
            . '<div class="d-flex flex-wrap justify-content-center gap-2">';
        foreach (IntranetEnrollmentCourseNavigation::links($campus) as $link) {
            $label = self::escape($link['label']);
            if ($link['url'] === null) {
                $html .= '<button type="button" class="btn btn-outline-secondary" disabled aria-disabled="true"'
                    . ' title="' . $label . ' no disponible"><i class="' . $link['icon'] . '" aria-hidden="true"></i> '
                    . $label . '</button>';
            } else {
                $html .= '<a class="btn btn-outline-primary" href="' . self::escape($link['url']) . '"'
                    . ' target="_blank" rel="noopener noreferrer" referrerpolicy="no-referrer">'
                    . '<i class="' . $link['icon'] . '" aria-hidden="true"></i> ' . $label . '</a>';
            }
        }
        $html .= '</div>';
        if (($campus['status'] ?? '') === 'unavailable') {
            $html .= '<p class="small text-muted mb-0">No s’ha pogut consultar el Moodle. Les dades de la matrícula continuen disponibles.</p>';
        } elseif (($campus['status'] ?? '') === 'course') {
            $html .= '<p class="small text-muted mb-0">No s’ha trobat l’usuari del Moodle. Els accessos personals no estan disponibles.</p>';
        } elseif (($campus['status'] ?? '') !== 'ready') {
            $html .= '<p class="small text-muted mb-0">Curs no localitzat al Moodle actual.</p>';
        }
        return $html . '<p class="small text-muted mb-0">Consulta de dades del curs a la intranet: pendent de migració de la pantalla a DEV.</p></div>';
    }

    private static function section(string $id, string $title, array $fields, string $extraHtml = '', array $fieldIds = []): string
    {
        $html = '<section id="' . $id . '" class="d-flex flex-column align-items-center my-2">'
            . '<p class="titol-apartat">' . self::escape($title) . '</p>'
            . '<div class="apartat row w-100 text-start">';
        $n = (int) ceil(count($fields) / 2);
        foreach (array_chunk($fields, $n, true) as $column) {
            $html .= '<div class="col-12 col-md-6">';
            foreach ($column as $label => $value) {
                $fieldId = isset($fieldIds[$label]) ? ' id="prisma-academic-field-' . self::escape($fieldIds[$label]) . '"' : '';
                $html .= '<div class="form-group field-wrap mb-2 p-1 w-100"><p class="small text-muted mb-0">'
                    . self::escape($label) . '</p><p' . $fieldId . ' class="form-control no-edit mb-0 text-break" style="white-space:pre-wrap">'
                    . self::escape($value) . '</p></div>';
            }
            $html .= '</div>';
        }
        return $html . '</div>' . $extraHtml . '</section>';
    }
}
