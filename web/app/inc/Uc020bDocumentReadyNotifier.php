<?php
declare(strict_types=1);
require_once __DIR__ . '/WebRuntimeSecrets.php';

/**
 * Only invoked AFTER UC116 has positively acknowledged READY and content hash.
 * Three distinct, durable, one-shot notifications restore the original WEB
 * student + Secretaria + inscripcions flow without issuing payment links.
 *
 * SMTP may accept a message and then time out: SENDING/REVIEW_REQUIRED is
 * NEVER automatically retried. A staff member must reconcile uncertain sends.
 */
final class Uc020bDocumentReadyNotifier
{
    private const KINDS = ['INSCRIPCIONS','SECRETARIA','STUDENT'];
    private const ADDRESS_INSCRIPCIONS = 'inscripcions@formacio.prisma.cat';
    private const ADDRESS_SECRETARIA = 'resguard.secretaria@formacio.prisma.cat';

    /** Private diagnostic: never expose SMTP credentials, SQL or personal data. */
    public static function reason(Throwable $error): string
    {
        $allowlisted = [
            'UC020B_NOTICE_CONTEXT_REJECTED',
            'UC020B_NOTICE_WEB_DATABASE_REJECTED',
            'UC020B_NOTICE_RECEIPT_NOT_PENDING',
            'UC020B_NOTICE_OUTBOX_NOT_READY',
            'UC020B_NOTICE_OUTBOX_UNIQUE_REQUIRED',
            'UC020B_NOTICE_DEV_MAIL_MODE_INVALID',
            'UC020B_NOTICE_ACK_UNCERTAIN',
        ];
        $candidate = $error->getMessage();
        if (in_array($candidate, $allowlisted, true)) {
            // The only emitted value is one of the literal allowlist entries.
            return $candidate;
        }
        if ($error instanceof PDOException) {
            return 'UC020B_NOTICE_DATABASE_UNAVAILABLE';
        }
        return 'UC020B_NOTICE_UNCLASSIFIED';
    }

    /** @return array{status:string,notification_sent:bool} */
    public static function dispatch(PDO $db, int $idInsc, string $requestHash): array
    {
        if (!in_array(getenv('SIF_ENV'), ['development', 'preproduction'], true)
            || WebRuntimeSecrets::databaseValue('WEB_DB_NAME') !== (getenv('SIF_ENV') === 'preproduction' ? 'web_pre' : 'web_dev')
            || strtolower((string)($_SERVER['HTTP_HOST'] ?? '')) !== (getenv('SIF_ENV') === 'preproduction' ? 'web-pre.prisma.cat' : 'web-dev.prisma.cat')
            || getenv('WEB_UC020B_EVIDENCE_UPLOAD_DEV_ENABLED') !== '1'
            || $idInsc <= 0 || preg_match('/^[a-f0-9]{64}$/D', $requestHash) !== 1) {
            throw new RuntimeException('UC020B_NOTICE_CONTEXT_REJECTED', 503);
        }
        if ($db->inTransaction() || $db->query('SELECT DATABASE()')->fetchColumn() !== (getenv('SIF_ENV') === 'preproduction' ? 'web_pre' : 'web_dev')) {
            throw new RuntimeException('UC020B_NOTICE_WEB_DATABASE_REJECTED', 503);
        }
        $enrollment = self::verifiedEnrollment($db, $idInsc, $requestHash);
        self::assertOutbox($db);
        foreach (self::KINDS as $kind) {
            $insert = $db->prepare(
                "INSERT INTO uc020b_document_ready_notification
                 (ID_INSC, RECIPIENT_KIND, STATUS)
                 VALUES (?, ?, 'PENDING')
                 ON DUPLICATE KEY UPDATE ID_INSC=ID_INSC"
            );
            $insert->execute([$idInsc, $kind]);
        }
        // Do not acquire a send claim without an explicitly isolated DEV mode.
        $mode = strtolower(trim((string)(getenv('WEB_DEV_SMTP_MODE') ?: '')));
        if (!in_array($mode, ['mock','sink','redirect'], true)
            || ($mode === 'redirect' && !self::validEmail(
                (string)(getenv('WEB_DEV_SMTP_TEST_RECIPIENT') ?: '')
            ))) {
            throw new RuntimeException('UC020B_NOTICE_DEV_MAIL_MODE_INVALID', 503);
        }
        foreach (self::KINDS as $kind) {
            self::dispatchOne($db, $idInsc, $kind, $enrollment, $mode);
        }
        $read = $db->prepare(
            'SELECT RECIPIENT_KIND,STATUS FROM uc020b_document_ready_notification WHERE ID_INSC=?'
        );
        $read->execute([$idInsc]);
        $statuses = [];
        foreach ($read->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $statuses[(string)$row['RECIPIENT_KIND']] = (string)$row['STATUS'];
        }
        $all = static fn(string $status): bool =>
            count($statuses) === count(self::KINDS)
            && count(array_filter($statuses, static fn(string $v): bool => $v === $status))
                === count(self::KINDS);

        if ($all('MOCKED')) {
            return ['status'=>'MOCKED', 'notification_sent'=>false];
        }
        if ($all('SENT')) {
            return ['status'=>$mode === 'redirect' ? 'DEV_REDIRECTED' : 'ACCEPTED',
                // DEV redirect/sink do not prove arrival in the learner's mailbox.
                'notification_sent'=>false];
        }
        return ['status'=>'PENDING', 'notification_sent'=>false];
    }

    /** @return array<string,mixed> */
    private static function verifiedEnrollment(PDO $db, int $id, string $hash): array
    {
        $stmt = $db->prepare(
            'SELECT i.ID,i.NOM,i.COGNOMS,i.CORREU,i.CURS,i.ANY,i.MES,
                    i.DNI,i.POBLACIO,i.TIPUS_DESC,i.VALID_DESC,i.PAGAMENT,i.GENERAT,
                    i.FACTURA_RELACIONADA,r.REQUEST_HASH,
                    i.ADRECA,i.Codi_Postal,i.PERFIL,i.TITULACIO,
                    i.TELEFON,i.COMENTARIS,i.INSC_MAILING,i.CONEGUT,i.DATA_INSC,
                    r.GROSS_AMOUNT,r.NET_AMOUNT,c.NOM_CURS,c.DATAI,c.DATAF
             FROM uc020b_pending_enrollment_request r
             JOIN inscripcions i ON i.ID=r.ID_INSC
             LEFT JOIN curs c ON c.ANY=i.ANY AND c.MES=i.MES AND c.CURS=i.CURS
             WHERE r.ID_INSC=? AND r.REQUEST_HASH=? LIMIT 2'
        );
        $stmt->execute([$id,$hash]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        if (count($rows)!==1 || (int)$rows[0]['ID']!==$id
            || !hash_equals($hash, (string)$rows[0]['REQUEST_HASH'])
            || !in_array((int)$rows[0]['TIPUS_DESC'], [5,6,7,8], true)
            || (int)$rows[0]['VALID_DESC']!==0
            || (float)$rows[0]['PAGAMENT']!==0.0
            || (int)$rows[0]['GENERAT']!==0
            || !in_array((string)($rows[0]['FACTURA_RELACIONADA'] ?? ''), ['','0'], true)
            || !self::validEmail((string)$rows[0]['CORREU'])) {
            throw new RuntimeException('UC020B_NOTICE_RECEIPT_NOT_PENDING',409);
        }
        return $rows[0];
    }

    private static function assertOutbox(PDO $db): void
    {
        $stmt = $db->prepare(
            'SELECT ID_INSC,RECIPIENT_KIND,STATUS,CLAIM_UUID,ATTEMPTED_AT,
                    ACCEPTED_AT,LAST_ERROR_CODE FROM uc020b_document_ready_notification LIMIT 0'
        );
        $stmt->execute();
        $check = $db->prepare(
            "SELECT ENGINE FROM information_schema.TABLES
             WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='uc020b_document_ready_notification'"
        );
        $check->execute();
        if (strtoupper((string)$check->fetchColumn()) !== 'INNODB') {
            throw new RuntimeException('UC020B_NOTICE_OUTBOX_NOT_READY',503);
        }
        // The full, non-prefix PRIMARY (ID_INSC, RECIPIENT_KIND) is the
        // cross-request exactly-once claim domain. A superficially similar
        // table with a weaker index must not authorize SMTP side effects.
        $keys = $db->query(
            "SELECT NON_UNIQUE,SEQ_IN_INDEX,COLUMN_NAME,SUB_PART
             FROM information_schema.STATISTICS
             WHERE TABLE_SCHEMA=DATABASE()
               AND TABLE_NAME='uc020b_document_ready_notification'
               AND INDEX_NAME='PRIMARY'
             ORDER BY SEQ_IN_INDEX"
        )->fetchAll(PDO::FETCH_ASSOC);
        if (count($keys)!==2
            || (string)$keys[0]['NON_UNIQUE']!=='0'
            || (string)$keys[0]['SEQ_IN_INDEX']!=='1'
            || $keys[0]['COLUMN_NAME']!=='ID_INSC'
            || $keys[0]['SUB_PART']!==null
            || (string)$keys[1]['NON_UNIQUE']!=='0'
            || (string)$keys[1]['SEQ_IN_INDEX']!=='2'
            || $keys[1]['COLUMN_NAME']!=='RECIPIENT_KIND'
            || $keys[1]['SUB_PART']!==null) {
            throw new RuntimeException('UC020B_NOTICE_OUTBOX_UNIQUE_REQUIRED',503);
        }
    }

    /** @param array<string,mixed> $enrollment */
    private static function dispatchOne(
        PDO $db, int $id, string $kind, array $enrollment, string $mode
    ): void {
        $claim = self::uuidV4();
        $update = $db->prepare(
            "UPDATE uc020b_document_ready_notification
             SET STATUS='SENDING',CLAIM_UUID=?,ATTEMPTED_AT=UTC_TIMESTAMP(6),
                 LAST_ERROR_CODE=NULL
             WHERE ID_INSC=? AND RECIPIENT_KIND=?
               AND STATUS='PENDING' AND CLAIM_UUID IS NULL"
        );
        $update->execute([$claim,$id,$kind]);
        if ($update->rowCount() !== 1) {
            // SENT, MOCKED, SENDING or REVIEW_REQUIRED: no automatic resend.
            return;
        }
        $outcome = 'REVIEW_REQUIRED';
        $code = 'UC020B_NOTICE_DELIVERY_UNCONFIRMED';
        try {
            // DEV mock records an explicit non-delivery. Do not load SMTP
            // credentials or construct a network client in this mode.
            if ($mode === 'mock') {
                $outcome = 'MOCKED';
                $code = '';
            } else {
            $cred = self::credentials($db, $kind === 'INSCRIPCIONS'
                ? 'autentificacioInscripcioCopiaInscripcionsFormacio'
                : 'autentificacioInscripcio');
            $to = $kind === 'STUDENT' ? (string)$enrollment['CORREU']
                : ($kind === 'SECRETARIA' ? self::ADDRESS_SECRETARIA : self::ADDRESS_INSCRIPCIONS);
            $from = $kind === 'INSCRIPCIONS' ? self::ADDRESS_INSCRIPCIONS : 'secretaria@prisma.cat';
            $subject = self::subject($enrollment, $kind);
            $studentName = self::safeHeaderText(
                trim((string)($enrollment['NOM'] ?? '') . ' ' . (string)($enrollment['COGNOMS'] ?? '')),
                120
            );
            require_once PrismaWebLayout::path('Text.php');
            require_once PrismaWebLayout::path('MailSMTPComvive.php');
            $mail = new MailSMTPComvive(
                $cred[0], $cred[1], 'Secretaria PrisMa', $from,
                $kind === 'STUDENT' ? 'Secretaria PrisMa' : ($studentName ?: 'Secretaria PrisMa'),
                $kind === 'STUDENT' ? 'secretaria@prisma.cat' : (string)$enrollment['CORREU'],
                $kind === 'STUDENT' ? ($studentName ?: 'Alumne/a') : 'Secretaria PrisMa',
                $to, $subject, self::message($enrollment, $kind)
            );
            $outcome = $mail->enviat() === true ? 'SENT' : 'REVIEW_REQUIRED';
            $code = $outcome === 'REVIEW_REQUIRED' ? 'UC020B_NOTICE_SMTP_NOT_ACCEPTED' : '';
            }
        } catch (Throwable) {
            // A sender exception can follow remote SMTP acceptance. No retry.
            $outcome = 'REVIEW_REQUIRED';
            $code = 'UC020B_NOTICE_SMTP_OUTCOME_UNCERTAIN';
        }
        $ack = $db->prepare(
            "UPDATE uc020b_document_ready_notification
             SET STATUS=?, CLAIM_UUID=NULL,
                 ACCEPTED_AT=CASE WHEN ? IN ('SENT','MOCKED')
                     THEN UTC_TIMESTAMP(6) ELSE NULL END, LAST_ERROR_CODE=?
             WHERE ID_INSC=? AND RECIPIENT_KIND=? AND STATUS='SENDING' AND CLAIM_UUID=?"
        );
        $ack->execute([$outcome,$outcome,$code === '' ? null : $code,$id,$kind,$claim]);
        if ($ack->rowCount()!==1) {
            throw new RuntimeException('UC020B_NOTICE_ACK_UNCERTAIN',503);
        }
    }

    /** @return array{0:string,1:string} */
    private static function credentials(PDO $db, string $kind): array
    {
        $query = $db->prepare(
            'SELECT VALOR FROM params
             WHERE TIPUS=? AND DATAI<=CURRENT_TIMESTAMP
               AND (DATAF IS NULL OR DATAF>=CURRENT_TIMESTAMP) LIMIT 2'
        );
        $query->execute([$kind]);
        $rows = $query->fetchAll(PDO::FETCH_COLUMN);
        if (count($rows)!==1 || !is_string($rows[0])) {
            throw new RuntimeException('UC020B_NOTICE_SMTP_CREDENTIALS_UNAVAILABLE',503);
        }
        require_once __DIR__ . '/../MailConfig.php';
        $fields = \Prisma\Mail\MailConfig::parameterProfile($rows[0], $kind);
        if ($fields === null) {
            throw new RuntimeException('UC020B_NOTICE_SMTP_CREDENTIALS_INVALID',503);
        }
        return [$fields[0],$fields[1]];
    }

    /**
     * Neutral subject for each recipient. The + O marker on the short
     * internal message never exposes a document or the review reason.
     *
     * @param array<string,mixed> $enrollment
     */
    public static function subject(array $enrollment, string $kind): string
    {
        if (!in_array($kind, self::KINDS, true)) {
            throw new InvalidArgumentException('UC020B_NOTICE_KIND_INVALID');
        }
        if ($kind === 'INSCRIPCIONS') {
            $code = self::safeHeaderText((string)($enrollment['CURS'] ?? ''), 30);
            $edition = self::safeHeaderText((string)($enrollment['MES'] ?? ''), 10);
            return trim('Inscripció ' . $code . ' ' . $edition . ' + O');
        }
        $subject = 'Inscripció al curs ' . self::courseTitle($enrollment);
        if ($kind === 'SECRETARIA') {
            $subject .= ' ' . self::registrationDate($enrollment);
        }
        return $subject;
    }

    /**
     * Restore the original PrisMa documentary-discount email template and
     * its category-specific explanation for the intended learner and the
     * authorized Secretaria copy (owner's explicit instruction 11/11/2026).
     * Complete WEB enrollments reuse the original long and short templates,
     * including identity and the server-verified provisional tariff. Historical
     * incomplete receipts keep a truthful minimal copy. Never include proof
     * bytes, payment tokens or links before approval; internal reference is
     * added only to Secretaria and Inscripcions.
     *
     * @param array<string,mixed> $enrollment
     */
    public static function message(array $enrollment, string $kind): string
    {
        if (!in_array($kind, self::KINDS, true)) {
            throw new InvalidArgumentException('UC020B_NOTICE_KIND_INVALID');
        }
        $id = (int)($enrollment['ID'] ?? 0);
        $courseTitle = self::courseTitle($enrollment);

        if ($kind === 'INSCRIPCIONS') {
            // Administrative receipt: reuses the original short registration
            // template where the original WEB fields are actually available.
            // Pending approval must NEVER include an IDPAG/payment URL.
            // The short template escapes each field once.
            return self::administrativeCopy($enrollment, $id, $courseTitle);
        }

        $course = htmlspecialchars($courseTitle, ENT_QUOTES, 'UTF-8');
        // Reuse the exact original student/Secretaria email template. Its
        // HTML footer/signature is still appended by MailSMTPComvive.
        require_once dirname(__DIR__) . '/PrismaWebLayout.php';
        require_once PrismaWebLayout::path('Template.php');
        $firstName = htmlspecialchars(trim((string)($enrollment['NOM'] ?? '')), ENT_QUOTES, 'UTF-8');
        $fullName = htmlspecialchars(
            trim((string)($enrollment['NOM'] ?? '') . ' ' . (string)($enrollment['COGNOMS'] ?? '')),
            ENT_QUOTES, 'UTF-8'
        );
        $dates = self::courseDates($enrollment);
        $templates = new Template();
        // New WEB-DEV receipts now persist the same source fields as the
        // original form. Historical pending rows lack them; keep a truthful
        // minimal fallback rather than inventing names, prices or addresses.
        $extended=self::hasOriginalFields($enrollment);
        if ($extended) {
            $details=$templates->getTemplate_Dades_RequadreDadesPersonalsCurs(1);
            $details=strtr($details, [
                '[NOM_ALUMNE]' => $firstName,
                '[COG_ALUMNE]' => htmlspecialchars((string)$enrollment['COGNOMS'],ENT_QUOTES,'UTF-8'),
                '[DNI_ALUMNE]' => htmlspecialchars((string)$enrollment['DNI'],ENT_QUOTES,'UTF-8'),
                '[EMAIL_ALUMNE]' => htmlspecialchars((string)$enrollment['CORREU'],ENT_QUOTES,'UTF-8'),
                '[TEL_ALUMNE]' => htmlspecialchars((string)$enrollment['TELEFON'],ENT_QUOTES,'UTF-8'),
                '[TITOL]' => $course,
                '[DATAI_DATAF]' => htmlspecialchars($dates,ENT_QUOTES,'UTF-8'),
                '[PAY_ORIG_ALUMNE]' => htmlspecialchars((string)$enrollment['GROSS_AMOUNT'],ENT_QUOTES,'UTF-8'),
                '[PAY_DESC_ALUMNE]' => htmlspecialchars((string)$enrollment['NET_AMOUNT'],ENT_QUOTES,'UTF-8'),
                '[MOTIU_DESCOMPTE_ALUMNE]' => htmlspecialchars(
                    self::documentaryDiscountReason((int)$enrollment['TIPUS_DESC']),ENT_QUOTES,'UTF-8'
                ),
            ]);
        } else {
            $details = "<div style='background-color:#e8ecf5;border:1px solid #d7deee;"
                . "border-radius:2px;padding:5px 25px;margin-bottom:20px'>";
            if ($fullName !== '') $details .= '<p><strong>Nom:</strong> '.$fullName.'</p>';
            $details .= '<p><strong>Curs en línia:</strong> '.$course.'</p>';
            if ($dates !== '') {
                $details .= '<p><strong>Dates:</strong> '
                    .htmlspecialchars($dates,ENT_QUOTES,'UTF-8').'</p>';
            }
            $details .= '</div>';
        }

        // Recover the explanation from original/web/ajax/enviarInscripcio.php.
        // The approved status is still pending; this describes only the
        // requested discount and the evidence to be checked by Secretaria.
        $discountType = (int)($enrollment['TIPUS_DESC'] ?? 0);
        $discountReason = self::documentaryDiscountReason($discountType);
        $discountIntro = $discountType === 8
            ? 'per la situació de víctima de violència de gènere'
            : 'per ser titular d’un ' . $discountReason;
        $intro = '<p>Hem rebut la teva sol·licitud amb les dades següents i '
            . 'des de PrisMa validarem els documents que ens has enviat '
            . 'per aplicar els descomptes ' . $discountIntro . '.</p>';

        $body = $templates->getTemplate_Inscripcions_EnviamentInscripcioAmbDescompte(false);
        $body = str_replace(
            ['[NOM_ALUMNE]', '[TEXT_INTRO_CAS_DESCOMPTE]', '[TEXT_DADES_ALUMNECURS]'],
            [$firstName, $intro, $details],
            $body
        );
        if ($firstName === '') {
            $body = str_replace('Benvolgut/da ,', 'Benvolgut/da,', $body);
        }
        if ($kind === 'SECRETARIA') {
            // Not visible in the student copy; reference helps match outbox.
            $body = '<p><strong>Referència interna:</strong> ' . $id . '</p>' . $body;
        }
        return $body;
    }

    /** @param array<string,mixed> $enrollment */
    private static function hasOriginalFields(array $enrollment): bool
    {
        foreach (['DNI','CORREU','TELEFON','POBLACIO','ADRECA','Codi_Postal','PERFIL',
            'TITULACIO','CONEGUT','INSC_MAILING','GROSS_AMOUNT','NET_AMOUNT'] as $field) {
            if (!isset($enrollment[$field]) || trim((string)$enrollment[$field])==='') {
                return false;
            }
        }
        return in_array((string)$enrollment['INSC_MAILING'],['0','1','X'],true)
            && preg_match('/^[0-9]+(?:\\.[0-9]{1,2})?$/D',(string)$enrollment['GROSS_AMOUNT'])===1
            && preg_match('/^[0-9]+(?:\\.[0-9]{1,2})?$/D',(string)$enrollment['NET_AMOUNT'])===1;
    }

    /** @param array<string,mixed> $enrollment */
    private static function administrativeCopy(array $enrollment, int $id, string $course): string
    {
        if (!self::hasOriginalFields($enrollment)) {
            return '<p><strong>Inscripció pendent de verificació documental.</strong></p>'
                . '<p><strong>Referència interna:</strong> ' . $id . '.</p>'
                . '<p><strong>Curs:</strong> '
                . htmlspecialchars($course, ENT_QUOTES, 'UTF-8') . '.</p>'
                . '<p>Secretaria ha de revisar el cas per la via administrativa autoritzada. '
                . 'No s’adjunta cap document ni s’autoritza cap pagament.</p>';
        }
        require_once dirname(__DIR__).'/PrismaWebLayout.php';
        require_once PrismaWebLayout::path('Template.php');
        $templates=new Template();
        $mailing=match ((string)$enrollment['INSC_MAILING']) {
            'X'=>'Registred','1'=>'Yes',default=>'No',
        };
        $body=$templates->getTemplate_Inscripcions_EnviamentInscripcioShort(
            'C',(string)$enrollment['CURS'],'','',$mailing,(int)$enrollment['TIPUS_DESC'],'No',
            false
        );
        $values=[
            '[NOM_ALUMNE]'=>$enrollment['NOM']??'',
            '[COG_ALUMNE]'=>$enrollment['COGNOMS']??'',
            '[DNI_ALUMNE]'=>$enrollment['DNI']??'',
            '[EMAIL_ALUMNE]'=>$enrollment['CORREU']??'',
            '[TEL_ALUMNE]'=>$enrollment['TELEFON']??'',
            '[ADRECA_ALUMNE]'=>$enrollment['ADRECA']??'',
            '[CP_ALUMNE]'=>$enrollment['Codi_Postal']??'',
            '[POBLACIO_ALUMNE]'=>$enrollment['POBLACIO']??'',
            '[PERFIL_ALUMNE]'=>$enrollment['PERFIL']??'',
            '[TITULACIO_ALUMNE]'=>$enrollment['TITULACIO']??'',
            '[TITOL]'=>$course,
            '[DATAI_DATAF]'=>self::courseDates($enrollment),
            '[CONEGUT_ALUMNE]'=>$enrollment['CONEGUT']??'',
            '[PAY_DESC_ALUMNE]'=>$enrollment['NET_AMOUNT']??'',
            '[COMENTARIS_ALUMNE]'=>$enrollment['COMENTARIS']??'',
            '[TEXT_NOVELL]'=>'no',
            '[IDPAG_PAY]'=>'',
            '[URL_PAGAMENT]'=>'',
        ];
        foreach ($values as $key=>$value) {
            $values[$key]=htmlspecialchars((string)$value,ENT_QUOTES,'UTF-8');
        }
        $body=strtr($body,$values);
        return '<p><strong>Referència interna:</strong> '.$id.'. '
            .'Pendent de validació documental; encara no s’autoritza cap pagament.</p>'
            .$body;
    }

    /** @param array<string,mixed> $enrollment */
    /** The original internal subject uses the enrollment instant, not upload/send time. */
    private static function registrationDate(array $enrollment): string
    {
        $date = $enrollment['DATA_INSC'] ?? null;
        if (!is_string($date)
            || preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/D', $date) !== 1) {
            return date('d-m-Y H:i');
        }
        try {
            $at = DateTimeImmutable::createFromFormat(
                '!Y-m-d H:i:s', $date, new DateTimeZone('UTC')
            );
            if (!($at instanceof DateTimeImmutable)
                || $at->format('Y-m-d H:i:s') !== $date) {
                return date('d-m-Y H:i');
            }
            return $at->setTimezone(new DateTimeZone('Europe/Madrid'))->format('d-m-Y H:i');
        } catch (Throwable) {
            return date('d-m-Y H:i');
        }
    }

    /** Description of the documentary discount requested, never approval. */
    private static function documentaryDiscountReason(int $type): string
    {
        return match ($type) {
            5 => 'carnet de discapacitat',
            6 => 'carnet de família nombrosa',
            7 => 'carnet de família monoparental',
            8 => 'situació de víctima de violència de gènere',
            default => throw new InvalidArgumentException('UC020B_NOTICE_DISCOUNT_TYPE_INVALID'),
        };
    }

    /** @param array<string,mixed> $enrollment */
    private static function courseTitle(array $enrollment): string
    {
        $title = trim((string)($enrollment['NOM_CURS'] ?? ''));
        if ($title === '') {
            $title = trim((string)($enrollment['CURS'] ?? ''));
        }
        // Legacy WEB titles may have one or two HTML entity encoding layers.
        // Normalize them to plain text, then strip tags before output.
        for ($i = 0; $i < 2; ++$i) {
            $decoded = html_entity_decode($title, ENT_QUOTES | ENT_HTML5, 'UTF-8');
            if ($decoded === $title) break;
            $title = $decoded;
        }
        return self::safeHeaderText($title === '' ? 'el curs' : $title, 190);
    }

    private static function safeHeaderText(string $text, int $maxLength): string
    {
        $plain = trim(preg_replace('/[\\x00-\\x1f\\x7f]+/u', ' ', strip_tags($text)) ?? '');
        // Limit header length without assuming the mbstring extension exists.
        if (strlen($plain) > $maxLength) {
            $chars = preg_split('//u', $plain, -1, PREG_SPLIT_NO_EMPTY);
            if (!is_array($chars)) return '';
            $short = '';
            foreach ($chars as $char) {
                if (strlen($short) + strlen($char) > $maxLength) break;
                $short .= $char;
            }
            $plain = $short;
        }
        return $plain;
    }

    /** @param array<string,mixed> $enrollment */
    private static function courseDates(array $enrollment): string
    {
        // Keep the long Catalan date wording from original/web/ajax/enviarInscripcio.php.
        $valid = static function(mixed $value): string {
            if (!is_string($value) ||
                preg_match('/^\d{4}-\d{2}-\d{2}/D', $value) !== 1) {
                return '';
            }
            $day = substr($value, 0, 10);
            $date = DateTimeImmutable::createFromFormat('!Y-m-d', $day);
            return $date instanceof DateTimeImmutable && $date->format('Y-m-d') === $day
                ? $day : '';
        };
        $start = $valid($enrollment['DATAI'] ?? null);
        $end = $valid($enrollment['DATAF'] ?? null);
        if ($start === '' || $end === '') return '';

        require_once dirname(__DIR__) . '/PrismaWebLayout.php';
        require_once PrismaWebLayout::path('Date.php');
        $from = new Date($start);
        $to = new Date($end);
        if ($from->getAny() !== $to->getAny()) {
            return $from->getPronomDel() . $from->getDataLlarga() . ' '
                . $to->getPronomAl() . $to->getDataLlarga();
        }
        if ($from->getMes() !== $to->getMes()) {
            return $from->getPronomDel() . (int)$from->getDia() . ' '
                . $from->getNomMesArticle() . ' '
                . $to->getPronomAl() . $to->getDataLlarga();
        }
        return $from->getPronomDel() . (int)$from->getDia() . ' '
            . $to->getPronomAl() . $to->getDataLlarga();
    }

    private static function validEmail(string $email): bool
    {
        return $email!=='' && strlen($email)<=254
            && filter_var($email,FILTER_VALIDATE_EMAIL)!==false
            && strpbrk($email,"\r\n")===false;
    }

    private static function uuidV4(): string
    {
        $raw=random_bytes(16);
        $raw[6]=chr((ord($raw[6])&0x0f)|0x40);
        $raw[8]=chr((ord($raw[8])&0x3f)|0x80);
        $hex=bin2hex($raw);
        return substr($hex,0,8).'-'.substr($hex,8,4).'-'
            .substr($hex,12,4).'-'.substr($hex,16,4).'-'.substr($hex,20,12);
    }
}
