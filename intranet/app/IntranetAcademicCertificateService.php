<?php
declare(strict_types=1);

require_once __DIR__.'/IntranetAcademicIdentityProjection.php';
require_once __DIR__.'/ConnexioWeb.php';
require_once __DIR__.'/LegacyConnexioWeb.php';
require_once __DIR__.'/IntranetCertificateDevWebWriter.php';

/**
 * Academic certificates from the original Intranet.php template.
 * This service never calls the legacy disk writer or exposes a file path.
 * It has no SIF/fiscal responsibility.
 */
final class IntranetAcademicCertificateService
{
    private const BACKGROUND_URL = 'https://intranet.prisma.cat/img/fons_certificat_prisma_sense_adreca.jpg';
    private const BACKGROUND_FILE = 'fons_certificat_prisma_sense_adreca.jpg';
    private const TYPES = [
        'DIGITAL' => 'D',
        'PAPER' => 'P',
        'APROFITAMENT' => 'A',
        'INSCRIT' => 'I',
        'SOBRE' => '',
    ];

    // Same REGAL entitlement predicate as the original buscarInfoCert query
    // and CUR-019. Apply it both to the read and to the final journal CAS.
    private const GIFT_GUARD = "AND ((UPPER(COALESCE(i.`INSC CURS`, '')) <> 'R' AND UPPER(COALESCE(i.TIPUS_INSC, '')) <> 'R' AND UPPER(COALESCE(i.OBSERVACIONS, '')) NOT LIKE '%CURS REGAL%') OR ((SELECT COUNT(*) FROM regal g WHERE BINARY g.CODI = BINARY i.pag_observacions) = 1 AND EXISTS (SELECT 1 FROM regal g WHERE BINARY g.CODI = BINARY i.pag_observacions AND g.USAT = i.ID AND g.FACT_REL <=> i.FACTURA_RELACIONADA) AND i.A_PAGAR = 0))";

    // The enrollment belongs to exactly one real WEB edition. Do not select
    // an arbitrary row when course/jornada keys collide or are duplicated.
    private const EDITION_JOIN = ' LEFT JOIN curs c ON i.ANY=c.ANY AND i.MES=c.MES AND i.CURS=c.CURS '
        . 'LEFT JOIN jornades j ON i.ANY=j.ANY AND i.MES=j.MES AND i.CURS=j.CODI_CURS ';
    private const EDITION_GUARD = ' AND ((SELECT COUNT(*) FROM curs cc WHERE cc.ANY=i.ANY AND cc.MES=i.MES AND cc.CURS=i.CURS)'
        . '+(SELECT COUNT(*) FROM jornades jj WHERE jj.ANY=i.ANY AND jj.MES=i.MES AND jj.CODI_CURS=i.CURS))=1 ';
    private const EDITION_KIND = "CASE WHEN c.ID_CURS IS NOT NULL THEN 'CURS' ELSE 'JORNADA' END";
    private const ACADEMIC_STATE = "CASE WHEN c.ID_CURS IS NOT NULL THEN c.ESTAT ELSE CAST(j.ESTAT AS CHAR) END";
    private const START_DATE = 'COALESCE(c.DATAI,j.DATAI)';
    private const END_DATE = 'COALESCE(c.DATAF,j.DATAF)';
    private const STATUS_FIELDS = 'i.DNI,i.`INSC CURS`,i.CERTIFICAT,i.A_PAGAR,i.PAGAMENT,'
        . self::ACADEMIC_STATE . ',(' . self::START_DATE . ' > CURRENT_DATE),('
        . self::START_DATE . ' <= CURRENT_DATE AND ' . self::END_DATE . ' >= CURRENT_DATE),('
        . self::END_DATE . ' <= CURRENT_DATE)';

    // Exact server-side snapshot, including NULL distinctly, of the primary
    // academic identity, edition and eligibility fields used by the template.
    private const CONTEXT_SQL = "SHA2(CAST(JSON_ARRAY(HEX(i.DNI),HEX(i.NOM),HEX(i.COGNOMS),"
        . "HEX(i.ADRECA),HEX(i.Codi_Postal),HEX(i.Poblacio),i.ANY,i.MES,i.CURS,i.Grup,"
        . self::EDITION_KIND . ",c.ID_CURS,j.ID,HEX(c.NOM_CURS),HEX(j.TITOL),"
        . "c.HORES,j.HORES,c.DATAI,c.DATAF,j.DATAI,j.DATAF,HEX(i.CERTIFICAT),i.GENERAT,"
        . "c.GTAF,c.FISS,c.CURS_ESCOLAR,c.DATA_RESOL,j.GTAF,j.FISS,j.CURS_ESCOLAR,j.DATA_RESOL,"
        . "i.A_PAGAR,i.PAGAMENT,i.`INSC CURS`,c.ESTAT,j.ESTAT) AS CHAR),256)";

    public static function id(mixed $value): int
    {
        if (!is_string($value) || preg_match('/^[1-9][0-9]{0,9}$/D', $value) !== 1
            || (int) $value > 2147483647) {
            throw new RuntimeException('Matrícula invàlida', 422);
        }
        return (int) $value;
    }

    public static function type(mixed $value): string
    {
        if (!is_string($value) || !array_key_exists($value, self::TYPES)) {
            throw new RuntimeException('Tipus de certificat desconegut', 422);
        }
        return $value;
    }

    /** One fresh academic read; journal updates use MyISAM-safe compare-and-swap. */
    private static function enrollment(ConnexioWeb|LegacyConnexioWeb|IntranetCertificateDevWebWriter $db, int $id, string $dni): array
    {
        $row=self::legacyEnrollment($db,$id,$dni);
        if (IntranetAcademicIdentityProjection::readable()) {
            $academic=IntranetAcademicIdentityProjection::enrollment($id,$dni);
            $row['projection_revision']=$academic['revision'];
            $row['projection_anchor']=$academic['anchor'];
            $row['academic_dni']=$academic['current']['dni'];
        }
        return $row;
    }

    /** Exact native query also used by the DEV writer's read permission probe. */
    public static function journalEnrollmentSql(): string
    {
        return 'SELECT ' . self::STATUS_FIELDS . ',i.GENERAT,i.`OBS CERT`,'
            . self::EDITION_KIND . ',' . self::CONTEXT_SQL . ' AS identity_snapshot '
            . 'FROM inscripcions i' . self::EDITION_JOIN
            . 'WHERE i.ID=? AND BINARY i.DNI=BINARY ? ' . self::EDITION_GUARD . self::GIFT_GUARD . ' LIMIT 2';
    }

    private static function legacyEnrollment(ConnexioWeb|LegacyConnexioWeb|IntranetCertificateDevWebWriter $db, int $id, string $dni): array
    {
        if ($db instanceof IntranetCertificateDevWebWriter) {
            $rows=$db->readEnrollment($id,$dni);
            if (count($rows)!==1) throw new RuntimeException('Matrícula acadèmica no trobada o ambigua',count($rows)===0?404:409);
            [$storedDni,$inscrit,$certificat,$apagar,$pagament,$estat,$futur,$actiu,$acabat,$generat,$obsCert,$edition,$snapshot]=$rows[0];
        } else {
            $sql = self::journalEnrollmentSql();
            $stmt = $db instanceof ConnexioWeb ? $db->prepareIndependent($sql) : $db->prepare($sql);
            if (!$stmt instanceof mysqli_stmt) throw new RuntimeException('Lectura acadèmica no disponible', 503);
            try {
                if (!$stmt->bind_param('is', $id, $dni) || !$stmt->execute() || !$stmt->store_result()) {
                    throw new RuntimeException('Lectura acadèmica no disponible',503);
                }
                if ($stmt->num_rows!==1) throw new RuntimeException('Matrícula acadèmica no trobada o ambigua',$stmt->num_rows===0?404:409);
                $stmt->bind_result($storedDni, $inscrit, $certificat, $apagar, $pagament,
                    $estat, $futur, $actiu, $acabat, $generat, $obsCert, $edition, $snapshot);
                if ($stmt->fetch() !== true) throw new RuntimeException('Lectura acadèmica incompleta',503);
            } finally { $stmt->close(); }
        }
        if ($storedDni !== $dni || !is_string($snapshot) || preg_match('/^[a-f0-9]{64}$/D',$snapshot)!==1)
            throw new RuntimeException('Lectura acadèmica incompleta',503);
        return [
            'dni' => (string) $storedDni,
            'identity_snapshot' => (string) $snapshot,
            'edition' => (string) $edition,
            'inscrit' => (string) $inscrit,
            'certificat' => trim((string) $certificat),
            'generat' => (int) $generat,
            'apagar' => $apagar === null ? null : (float) $apagar,
            'pagament' => $pagament === null ? null : (float) $pagament,
            'observacio_certificat' => $obsCert === null ? null : (string) $obsCert,
            'estat' => (string) $estat,
            'futur' => (int) $futur === 1,
            'actiu' => (int) $actiu === 1,
            'acabat' => (int) $acabat === 1,
        ];

    }

    /**
     * The same academic states behind the original student-list buttons:
     * INSCRIT for an upcoming/active enrollment, completed certificates
     * only after finishing, with an approved result and no open balance.
     * No user-supplied status, payment amount or type can override this.
     */
    public static function eligible(array $row, string $type): bool
    {
        if (!isset(self::TYPES[$type]) || ($row['dni'] ?? '') === '') return false;
        $inscrit = (string) ($row['inscrit'] ?? '');
        if (!is_numeric($row['apagar'] ?? null) || !is_numeric($row['pagament'] ?? null)) return false;
        $apagar = (float) $row['apagar'];
        $pagat = (float) $row['pagament'];
        if ($type === 'INSCRIT') {
            return in_array($inscrit, ['0', '1'], true)
                && (!empty($row['futur']) || !empty($row['actiu']))
                && ($apagar <= $pagat || $pagat > 0);
        }
        $resultat = mb_strtolower(trim((string) ($row['certificat'] ?? '')), 'UTF-8');
        return $inscrit === '1' && !empty($row['acabat'])
            && $resultat !== '' && $resultat !== 'no aprovat'
            && (string) ($row['estat'] ?? '') !== 'P'
            && ($apagar <= $pagat);
    }

    /** UI hint only: the preview and download independently authorize and re-read. */
    public static function availableModes(string $dni): array
    {
        $db = new ConnexioWeb();
        $db->connectarBD();
        try {
            if (!$db->connexio instanceof mysqli || !$db->connexio->set_charset('utf8mb4')) throw new RuntimeException('Lectura acadèmica no disponible',503);
            $sql = 'SELECT i.ID,' . self::STATUS_FIELDS . ' FROM inscripcions i' . self::EDITION_JOIN
                . 'WHERE BINARY i.DNI=BINARY ? ' . self::EDITION_GUARD . self::GIFT_GUARD;
            $stmt = $db->prepareIndependent($sql);
            if (!$stmt instanceof mysqli_stmt) throw new RuntimeException('Lectura acadèmica no disponible',503);
            try {
                if (!$stmt->bind_param('s',$dni) || !$stmt->execute()
                    || !$stmt->bind_result($id,$storedDni,$inscrit,$certificat,$apagar,$pagament,$estat,$futur,$actiu,$acabat)) {
                    throw new RuntimeException('Lectura acadèmica no disponible',503);
                }
                $modes = [];
                while (($fetched = $stmt->fetch()) === true) {
                    $row = ['dni'=>$storedDni,'inscrit'=>$inscrit,'certificat'=>$certificat,
                        'apagar'=>$apagar,'pagament'=>$pagament,'estat'=>$estat,
                        'futur'=>(int)$futur===1,'actiu'=>(int)$actiu===1,'acabat'=>(int)$acabat===1];
                    $modes[(int)$id] = self::availableMode($row);
                }
                if ($fetched === false) throw new RuntimeException('Lectura acadèmica no disponible',503);
                return $modes;
            } finally { $stmt->close(); }
        } finally { if ($db->connexio instanceof mysqli) $db->desconectarBD(); }
    }

    public static function availableMode(array $row): ?string
    {
        // On the last day both original date ranges can overlap. Prefer the
        // final certificate only if the real academic result allows it.
        if (self::eligible($row,'DIGITAL')) return 'FINAL';
        if (self::eligible($row,'INSCRIT')) return 'INSCRIT';
        return null;
    }

    /** Same exact WEB source and gift guard as the eligibility read. */
    public static function jornadaDocumentSql(): string
    {
        return 'SELECT j.TITOL,j.ANY,j.CODI_CURS,j.MES,i.Grup,j.HORES,j.GTAF,j.FISS,j.CURS_ESCOLAR,'
            . 'j.DATAI,j.DATAF,j.DATA_RESOL,i.CERTIFICAT,i.NOM,i.COGNOMS,i.DNI,i.`OBS CERT` '
            . 'FROM inscripcions i' . self::EDITION_JOIN . 'WHERE i.ID=? AND j.ID IS NOT NULL '
            . self::EDITION_GUARD . self::GIFT_GUARD;
    }

    public static function assertEligible(int $id, string $type, string $dni): array
    {
        $db = new ConnexioWeb();
        $db->connectarBD();
        try {
            if (!$db->connexio instanceof mysqli || !$db->connexio->set_charset('utf8mb4')) throw new RuntimeException('Lectura acadèmica no disponible',503);
            $row = self::enrollment($db, $id, $dni);
            if (!self::eligible($row, $type)) {
                throw new RuntimeException('Aquest certificat no està disponible per a la matrícula', 403);
            }
            return $row;
        } finally {
            if ($db->connexio instanceof mysqli) $db->desconectarBD();
        }
    }

    public static function sameCertificateContext(array $expected, array $current): bool
    {
        unset($expected['observacio_certificat'], $current['observacio_certificat']);
        return $expected === $current;
    }

    private static function assertSameContext(array $expected, array $current): void
    {
        if (!self::sameCertificateContext($expected, $current)) {
            throw new RuntimeException('Les dades del certificat han canviat. Torna a consultar la matrícula.', 409);
        }
    }

    /** Original template, exact single documentary slot; no fiscal or journal mutation. */
    public static function academicTemplate(string $html,string $type,array $expected): string
    {
        if ($type==='SOBRE'||!isset($expected['academic_dni'])||$expected['academic_dni']===$expected['dni']) return $html;
        $escape=static fn(string $v):string=>htmlspecialchars($v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
        $prefix=', amb DNI <strong>';
        $before=$prefix.$escape($expected['dni']).'</strong>';
        $after=$prefix.$escape($expected['academic_dni']).'</strong>';
        $html=str_replace($before,$after,$html,$count);
        if ($count!==1) throw new RuntimeException('Camp documental del certificat no verificat',503);
        return $html;
    }

    /**
     * Bind the actual original document text (including FISS/GTAF, resolution,
     * signature, dates and address), not just the primary enrollment row.
     * The preview and print templates differ in layout but not in their text.
     * Refuse a missing or ambiguous legacy rendering, including empty envelopes.
     */
    public static function documentDigest(string $html, string $type): string
    {
        self::type($type);
        if (trim($html) === '' || strlen($html) > 300000) {
            throw new RuntimeException('Plantilla del certificat no disponible', 503);
        }
        $doc = new DOMDocument('1.0', 'UTF-8');
        $old = libxml_use_internal_errors(true);
        try {
            if (!$doc->loadHTML('<?xml encoding="UTF-8"?>' . $html,
                LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING)) {
                throw new RuntimeException('Plantilla del certificat no disponible', 503);
            }
            $xp = new DOMXPath($doc);
            $documents = $xp->query('/html/body/div');
            if ($documents->length !== 1) {
                throw new RuntimeException('Plantilla del certificat buida o ambigua', 503);
            }
            $document = $documents->item(0);
            $paragraphs = [];
            foreach ($xp->query('.//p', $document) as $paragraph) {
                $value = trim(preg_replace('/\s+/u', ' ', $paragraph->textContent) ?? '');
                if ($value !== '') $paragraphs[] = $value;
            }
            $title = $type === 'INSCRIT' ? "CERTIFICAT D'INSCRIPCIÓ" : "CERTIFICAT D'ASSISTÈNCIA I APROFITAMENT";
            if ($type === 'SOBRE') {
                // A blank legacy print wrapper is long enough to look like HTML.
                $recipient = $xp->query('./p/strong', $document);
                if (count($paragraphs) !== 1 || $recipient->length !== 1
                    || trim($recipient->item(0)->textContent) === '') {
                    throw new RuntimeException('Destinatari del sobre no disponible', 503);
                }
            } elseif (!in_array($title, $paragraphs, true) || count($paragraphs) < 6
                || !in_array('CERTIFICO,', $paragraphs, true)) {
                throw new RuntimeException('Contingut del certificat no disponible', 503);
            }
            // Preserve paragraph boundaries and line breaks in the envelope:
            // textContent alone can merge the address and postal lines.
            $text = [];
            foreach ($xp->query('.//p', $document) as $paragraph) {
                $copy = $paragraph->cloneNode(true);
                foreach (iterator_to_array($copy->getElementsByTagName('br')) as $br) {
                    $br->parentNode->replaceChild($doc->createTextNode("\n"), $br);
                }
                $text[] = array_map(static fn(string $line): string => trim(preg_replace('/\s+/u', ' ', $line) ?? ''),
                    explode("\n", $copy->textContent));
            }
            // The print/preview wrappers have identical template paragraphs;
            // original formatting whitespace is normalized, not field values.
            return hash('sha256', json_encode([$type, $paragraphs,
                $type === 'SOBRE' ? $text : []], JSON_THROW_ON_ERROR));
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($old);
        }
    }

    /** Fingerprint of the reviewed academic context, not an authorization. */
    public static function previewContext(int $id,string $type,array $expected,string $documentDigest): string
    {
        unset($expected['observacio_certificat']);
        return hash('sha256',json_encode([$id,$type,$expected,$documentDigest],JSON_THROW_ON_ERROR));
    }

    /** Reviewed historical context is required even with the projection gate off.
     * Revision zero denotes the original WEB identity, not an unchecked request. */
    public static function assertPreviewContext(int $id,string $type,array $expected,int $revision,string $context,string $documentDigest): void
    {
        if ($revision !== ($expected['projection_revision']??0)
            || !hash_equals(self::previewContext($id,$type,$expected,$documentDigest),$context)) {
            throw new RuntimeException('Les dades del certificat han canviat. Torna a previsualitzar-lo.',409);
        }
    }

    public static function preview(Intranet $intranet, int $id, string $type, string $dni): string
    {
        $expected = self::assertEligible($id, $type, $dni);
        // False preserves the legacy on-screen layout and causes no writes.
        $html = $intranet->generaCertificat($id, $type, false, false, $expected['edition']);
        if (!is_string($html) || trim($html) === '' || strlen($html) > 300000) {
            throw new RuntimeException('Previsualització del certificat no disponible', 503);
        }
        require_once __DIR__ . '/IntranetStudentConsultationAccess.php';
        $current = self::assertEligible($id, $type, $dni);
        self::assertSameContext($expected, $current);
        $html=self::academicTemplate($html,$type,$expected);
        $documentDigest = self::documentDigest($html, $type);
        // Preserve the server-issued context even when OBS CERT is empty.
        // The original modal did not show an empty observations panel.
        $journal = (string)($current['observacio_certificat'] ?? '');
        $attributes = ' data-academic-revision="'.(int)($current['projection_revision']??0)
            .'" data-academic-context="'.self::previewContext($id,$type,$current,$documentDigest).'"';
        $journalHtml = trim($journal) === ''
            ? '<section class="prisma-certificate-journal" hidden'.$attributes.'></section>'
            : '<section class="prisma-certificate-journal border rounded p-2 mb-3"'.$attributes
                .'><strong>Observacions de certificació</strong><p class="mb-0">'
                . htmlspecialchars($journal, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'</p></section>';
        return $journalHtml . IntranetStudentConsultationAccess::readOnlyHtml($html, 'certificate');
    }

    /** @return non-empty-string */
    private static function backgroundImage(): string
    {
        $path = dirname(__DIR__) . '/public/img/' . self::BACKGROUND_FILE;
        if (!is_file($path) || is_link($path) || !is_readable($path)) {
            throw new RuntimeException('Fons del certificat no disponible', 503);
        }
        $raw = file_get_contents($path);
        if (!is_string($raw) || strlen($raw) < 1000 || strlen($raw) > 500000
            || substr($raw, 0, 3) !== "\xFF\xD8\xFF") {
            throw new RuntimeException('Fons del certificat invàlid', 503);
        }
        return 'data:image/jpeg;base64,' . base64_encode($raw);
    }

    /** Only approved private autoload paths; no request-selectable library. */
    private static function requireDompdf(): void
    {
        if (class_exists(\Dompdf\Dompdf::class, false)
            && class_exists(\Dompdf\Options::class, false)) return;
        $root = dirname(__DIR__);
        $public = realpath($root . '/public');
        foreach ([
            $root . '/private/vendor/dompdf/autoload.inc.php',
            $root . '/private/vendor/autoload.php',
            $root . '/lib/dompdf/autoload.inc.php',
            $root . '/vendor/autoload.php',
        ] as $candidate) {
            $file = realpath($candidate);
            if ($file === false || !is_file($file) || !is_readable($file)
                || is_link($candidate)
                || ($public !== false && str_starts_with($file, $public . DIRECTORY_SEPARATOR))) {
                continue;
            }
            require_once $file;
            if (class_exists(\Dompdf\Dompdf::class)
                && class_exists(\Dompdf\Options::class)) return;
        }
        throw new RuntimeException('Dompdf privat no disponible a INTRA DEV', 503);
    }

    private static function privateCacheDirectory(): string
    {
        $root = dirname(__DIR__);
        $private = realpath($root . '/private');
        $public = realpath($root . '/public');
        if ($private === false || $public === false || !is_dir($private)
            || $private === $public || str_starts_with($private, $public . DIRECTORY_SEPARATOR)
            || is_link($root . '/private')) {
            throw new RuntimeException('Directori privat de certificats no disponible', 503);
        }
        $cache = $private . '/cache';
        $target = $cache . '/dompdf';
        foreach ([$cache, $target] as $folder) {
            if (!is_dir($folder) && !@mkdir($folder, 0700)) {
                throw new RuntimeException('No es pot preparar la memòria temporal privada', 503);
            }
            if (is_link($folder)) throw new RuntimeException('Directori temporal no segur', 503);
            $real = realpath($folder);
            if ($real === false || !str_starts_with($real, $private . DIRECTORY_SEPARATOR)
                || !is_writable($real)) {
                throw new RuntimeException('Directori temporal privat no disponible', 503);
            }
        }
        return (string) realpath($target);
    }

    /**
     * Pure HTML sanitizer for the original academic print template.
     * DOM/UTF-8 only; no DB queries, PDF engine, secrets or disk I/O.
     * The optional trusted image is generated by backgroundImage(), never
     * accepted from a request or a student/course database column.
     */
    private static function sanitizePdfHtml(
        string $html, string $type, ?string $trustedBackgroundUri
    ): string {
        // The original template has no dynamic scripts. Defend against HTML
        // stored in historic student/course fields before PDF generation.
        $doc = new DOMDocument('1.0', 'UTF-8');
        $old = libxml_use_internal_errors(true);
        try {
            // The legacy print HTML omits a charset meta tag. libxml otherwise
            // guesses Latin-1 and mangles Catalan names and certificate text.
            if (!$doc->loadHTML('<?xml encoding="UTF-8"?>' . $html,
                LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING)) {
                throw new RuntimeException('HTML acadèmic invàlid', 503);
            }
            // Remove the encoding hint before passing sanitized HTML to Dompdf.
            foreach (iterator_to_array($doc->childNodes) as $rootNode) {
                if ($rootNode instanceof DOMProcessingInstruction) {
                    $doc->removeChild($rootNode);
                }
            }
            $xp = new DOMXPath($doc);
            // Historic names/course labels may contain HTML. Never allow
            // embedded CSS, SVG, media or interactive markup from those fields
            // to become executable/style-bearing PDF document content.
            foreach (iterator_to_array($xp->query(
                '//script | //iframe | //object | //embed | //form | //link | //img '
                . '| //svg | //math | //base | //meta | //video | //audio '
                . '| //source | //picture | //template | //input | //textarea '
                . '| //select | //button | //frame | //frameset'
            )) as $node) {
                $node->parentNode?->removeChild($node);
            }
            // The original generator has exactly one fixed CSS style in HEAD.
            // Preserve only its known A4/envelope margins; drop injected style
            // elements even if HTML parsing moved them into HEAD.
            $expectedCss = $type === 'SOBRE'
                ? 'html{margin:0;}body{margin:60mm8mm0mm120mm;}'
                : 'html{margin:0;}body{margin:07mm;}';
            $head = $doc->getElementsByTagName('head')->item(0);
            foreach (iterator_to_array($xp->query('//style')) as $styleNode) {
                $compactCss = preg_replace('/\\s+/', '', strtolower($styleNode->textContent));
                if ($styleNode->parentNode !== $head || $compactCss !== $expectedCss) {
                    $styleNode->parentNode?->removeChild($styleNode);
                }
            }
            foreach (iterator_to_array($xp->query('//*[@*]')) as $node) {
                foreach (iterator_to_array($node->attributes) as $attribute) {
                    $name = strtolower($attribute->name);
                    $value = $attribute->value;
                    $styleWithoutTrustedImage = $value;
                    if ($name === 'style' && is_string($trustedBackgroundUri)) {
                        $styleWithoutTrustedImage = str_replace([
                            "url('" . $trustedBackgroundUri . "')",
                            'url("' . $trustedBackgroundUri . '")',
                            'url(' . $trustedBackgroundUri . ')',
                        ], '', $value);
                    }
                    if (str_starts_with($name, 'on')
                        || in_array($name, ['src', 'href', 'action'], true)
                        || ($name === 'style' && preg_match(
                            '/url\\s*\\(|expression\\s*\\(|@import|javascript:|-moz-binding|behavior\\s*:|[<>]/i',
                            $styleWithoutTrustedImage
                        ) === 1)) {
                        $node->removeAttributeNode($attribute);
                    }
                }
            }
            $html = $doc->saveHTML() ?: '';
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($old);
        }
        if ($html === '') throw new RuntimeException('HTML del certificat buit', 503);
        return $html;
    }

    /** @return non-empty-string PDF bytes, without publicly stored documents. */
    public static function pdf(Intranet $intranet, int $id, string $type, string $dni, array $expected, int $revision, string $context): string
    {
        self::assertSameContext($expected, self::assertEligible($id, $type, $dni));
        // The optional fourth parameter preserves the original *print* HTML,
        // and expressly avoids the original UPDATE and file_put_contents.
        $html = $intranet->generaCertificat($id, $type, true, true, $expected['edition']);
        if (!is_string($html) || strlen($html) < 100 || strlen($html) > 300000) {
            throw new RuntimeException('Plantilla del certificat no disponible', 503);
        }
        $html=self::academicTemplate($html,$type,$expected);
        self::assertPreviewContext($id, $type, $expected, $revision, $context, self::documentDigest($html, $type));
        self::requireDompdf();
        $cache = self::privateCacheDirectory();
        $trustedBackgroundUri = null;
        if (str_contains($html, self::BACKGROUND_URL)) {
            $trustedBackgroundUri = self::backgroundImage();
            $html = str_replace(self::BACKGROUND_URL, $trustedBackgroundUri, $html);
        }
        $html = self::sanitizePdfHtml($html, $type, $trustedBackgroundUri);
        $options = new \Dompdf\Options();
        $options->set('isRemoteEnabled', false);
        $options->set('isPhpEnabled', false);
        $options->set('isJavascriptEnabled', false);
        $options->set('chroot', dirname(__DIR__) . '/public');
        $options->set('tempDir', $cache);
        // Keep Dompdf's bundled, licensed DejaVu font directory readable;
        // put generated font metrics/cache only in private storage.
        $options->set('fontCache', $cache);
        $options->set('defaultFont', 'DejaVu Sans');
        $pdf = new \Dompdf\Dompdf($options);
        if ($type === 'SOBRE') $pdf->setPaper([0, 0, 311.75, 623.51], 'landscape');
        else $pdf->setPaper('A4', 'portrait');
        $pdf->loadHtml($html, 'UTF-8');
        $pdf->render();
        $bytes = $pdf->output();
        if (!is_string($bytes) || !str_starts_with($bytes, '%PDF-')
            || strlen($bytes) > 5 * 1024 * 1024) {
            throw new RuntimeException('No s’ha generat un PDF vàlid', 503);
        }
        self::assertSameContext($expected, self::assertEligible($id, $type, $dni));
        return $bytes;
    }

    /**
     * Pure formatter for the original academic journal. Keep it testable
     * without a DB or PDF engine, and constrain it to WEB VARCHAR(150).
     */
    public static function appendJournal(?string $original, string $type, DateTimeImmutable $date): string
    {
        $suffix = self::TYPES[$type] ?? null;
        if (!is_string($suffix) || $suffix === '') {
            throw new RuntimeException('Tipus de certificat invàlid', 422);
        }
        $note = $date->format('d/m/Y') . ' (' . $suffix . ')';
        $before = (string) $original;
        $after = $before === '' ? $note : $before . ' - ' . $note;
        // web_dev.inscripcions.`OBS CERT` is VARCHAR(150)
        // (web/database/bootstrap/web_dev_2026-10-10.sql).
        if (mb_strlen($after, 'UTF-8') > 150) {
            throw new RuntimeException('Històric de certificats complet; revisió necessària', 409);
        }
        return $after;
    }

    /**
     * Open the original certificate journal owner without an enrollment read
     * or write. Used both by the download and the private DEV preflight.
     */
    public static function openJournalWriter(): LegacyConnexioWeb|IntranetCertificateDevWebWriter
    {
        try {
            IntranetRuntimeEnvironment::load();
            $db = getenv('SIF_ENV') === 'development'
                ? new IntranetCertificateDevWebWriter()
                : new LegacyConnexioWeb('CERTIFICATE');
        } catch (Throwable $error) {
            throw new RuntimeException('CERTIFICATE_WEB_WRITER_CONFIG', 503, $error);
        }
        try {
            $db->connectarBD();
        } catch (Throwable $error) {
            $code = match ($error->getMessage()) {
                'INTRA_MYSQL_CONFIGURATION_INVALID', 'Dedicated WEB configuration changed' =>
                    'CERTIFICATE_WEB_WRITER_CONFIG',
                'INTRA_MYSQL_CONNECT_FAILED', 'INTRA_MYSQL_CHARSET_FAILED' =>
                    'CERTIFICATE_WEB_WRITER_CONNECT',
                default => 'CERTIFICATE_WEB_WRITER_VERIFY',
            };
            // Both connectors close rejected sessions, including a failed
            // EXPLAIN against the existing canonical DEV account.
            try { $db->desconectarBD(); } catch (Throwable $ignored) {}
            throw new RuntimeException($code, 503, $error);
        }
        return $db;
    }

    /** One canonical CAS builder for production execution and DEV EXPLAIN.
     * Only the original two business predicates share the OBS CERT update. */
    public static function journalUpdateSql(string $type, ?string $anchor = null): string
    {
        if (!isset(self::TYPES[$type]) || $type === 'SOBRE') {
            throw new RuntimeException('Tipus de certificat invàlid',422);
        }
        // The predicates below mirror eligible() and the original course
        // statuses. Both are rechecked atomically in the UPDATE statement.
        if ($type === 'INSCRIT') {
            $eligibilitySql = "i.`INSC CURS` IN ('0','1') "
                . "AND (" . self::START_DATE . " > CURRENT_DATE "
                . "OR (" . self::START_DATE . " <= CURRENT_DATE AND " . self::END_DATE . " >= CURRENT_DATE)) "
                . "AND (i.A_PAGAR <= i.PAGAMENT OR i.PAGAMENT > 0)";
        } else {
            $eligibilitySql = "i.`INSC CURS` = '1' "
                . "AND " . self::END_DATE . " <= CURRENT_DATE "
                . "AND TRIM(COALESCE(i.CERTIFICAT,'')) <> '' "
                . "AND LOWER(TRIM(i.CERTIFICAT)) <> 'no aprovat' "
                . "AND COALESCE(" . self::ACADEMIC_STATE . ",'') <> 'P' "
                . "AND i.A_PAGAR <= i.PAGAMENT";
        }
        $updateSql = 'UPDATE inscripcions AS i' . self::EDITION_JOIN
            . 'SET i.`OBS CERT` = ? '
            . 'WHERE i.ID = ? AND BINARY i.DNI=BINARY ? AND (BINARY CONVERT(i.`OBS CERT` USING utf8mb4) <=> BINARY ?) AND '
            . self::CONTEXT_SQL . '=? AND '
            . 'i.PAGAMENT IS NOT NULL AND i.A_PAGAR IS NOT NULL AND ' . $eligibilitySql . self::EDITION_GUARD . self::GIFT_GUARD;
        if ($anchor !== null) {
            // Only the four fixed source-column combinations permitted by
            // the academic projection can be used in the SQL.
            $allowed = [];
            foreach ([[],['TIPUS_DOCUMENT'],['PAIS_EMISSOR_DOCUMENT'],['TIPUS_DOCUMENT','PAIS_EMISSOR_DOCUMENT']] as $columns) {
                $allowed[] = IntranetAcademicIdentityProjection::sourceColumns($columns)['anchor'];
            }
            if (!in_array($anchor,$allowed,true)) throw new RuntimeException('Invalid certificate projection anchor',503);
            $updateSql .= ' AND COALESCE((SELECT MAX(p.REVISION) FROM academic_identity_projection_history p WHERE p.ENROLLMENT_ID=i.ID),0)=?'
                . ' AND '.$anchor.'=?';
        }
        return $updateSql;
    }

    /**
     * Preserve the original OBS CERT journal, only after PDF render.
     * The source WEB bootstrap uses MyISAM for inscripcions and curs:
     * BEGIN / FOR UPDATE are not effective on these tables. Use one atomic
     * compare-and-swap UPDATE with the academic eligibility predicate.
     */
    public static function recordDownload(int $id, string $type, string $dni, array $expected): void
    {
        if ($type === 'SOBRE') {
            // Legacy envelope never writes OBS CERT; verify that its
            // academic recipient remains eligible at delivery time.
            self::assertSameContext($expected, self::assertEligible($id, $type, $dni));
            return;
        }
        $suffix = self::TYPES[$type] ?? null;
        if (!is_string($suffix) || $suffix === '') {
            throw new RuntimeException('Tipus de certificat invàlid', 422);
        }

        $db = self::openJournalWriter();
        try {
            $anchorSql = null;
            if ($db instanceof IntranetCertificateDevWebWriter) {
                if (isset($expected['projection_revision'])) {
                    $db->acquireProjectionLock();
                    $anchorSql = $db->projectionAnchor();
                }
            } else {
                if (!$db->connexio instanceof mysqli || !$db->connexio->set_charset('utf8mb4')) throw new RuntimeException('Registre acadèmic no disponible',503);
                if (isset($expected['projection_revision'])) {
                    $lock=$db->connexio->query("SELECT GET_LOCK('prisma:academic-identity-projection',3) AS acquired");
                    if (!$lock instanceof mysqli_result) throw new RuntimeException('Registre acadèmic no disponible',503);
                    try { $acquired=$lock->fetch_assoc(); } finally { $lock->free(); }
                    if ((int)($acquired['acquired']??0)!==1) throw new RuntimeException('Hi ha una correcció acadèmica en curs',409);
                    $anchorSql = IntranetAcademicIdentityProjection::sourceAnchorSql($db->connexio);
                }
            }
            $updateSql = self::journalUpdateSql($type,$anchorSql);
            // Three attempts permit an independent concurrent certificate
            // download to append its journal entry without losing history.
            for ($attempt = 1; $attempt <= 3; ++$attempt) {
                $row = self::enrollment($db, $id, $dni);
                if (!self::eligible($row, $type)) {
                    throw new RuntimeException('El certificat ja no està disponible', 409);
                }
                self::assertSameContext($expected, $row);
                $identitySnapshot = $row['identity_snapshot'];
                $original = $row['observacio_certificat'];
                $date = new DateTimeImmutable('now', new DateTimeZone('Europe/Madrid'));
                $after = self::appendJournal($original, $type, $date);
                if ($db instanceof IntranetCertificateDevWebWriter) {
                    if ($db->appendJournal($type,$after,$id,$dni,$original,$identitySnapshot,
                        $expected['projection_revision']??null,$expected['projection_anchor']??null)===1) return;
                    continue;
                }
                $stmt = $db->prepare($updateSql);
                if (!$stmt instanceof mysqli_stmt) {
                    throw new RuntimeException('No es pot registrar el certificat', 503);
                }
                try {
                    // <=> compares NULL safely without losing legacy state.
                    if (isset($expected['projection_revision'])) {
                        $revision=$expected['projection_revision'];
                        $anchor=$expected['projection_anchor'];
                        $stmt->bind_param('sisssis', $after, $id, $dni, $original, $identitySnapshot,$revision,$anchor);
                    } else $stmt->bind_param('sisss', $after, $id, $dni, $original, $identitySnapshot);
                    if (!$stmt->execute()) {
                        throw new RuntimeException('No es pot registrar el certificat', 503);
                    }
                    if ($stmt->affected_rows === 1) {
                        return;
                    }
                } finally {
                    $stmt->close();
                }
            }
            throw new RuntimeException('El registre del certificat ha canviat; torna a provar', 409);
        } finally {
            if ($db instanceof IntranetCertificateDevWebWriter) {
                $db->desconectarBD(); // releases its private projection lock, if any
            } elseif ($db->connexio instanceof mysqli) {
                if (isset($expected['projection_revision'])) { try { $db->connexio->query("SELECT RELEASE_LOCK('prisma:academic-identity-projection')"); } catch (Throwable $ignored) {} }
                $db->desconectarBD();
            }
        }
    }

    public static function filename(int $id, string $type): string
    {
        $type = self::type($type);
        return 'certificat-' . $id . '-' . strtolower($type) . '.pdf';
    }
}
