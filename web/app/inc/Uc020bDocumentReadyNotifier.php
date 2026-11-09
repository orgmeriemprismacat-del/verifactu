<?php
declare(strict_types=1);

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
        if (getenv('SIF_ENV') !== 'development'
            || getenv('WEB_DB_NAME') !== 'web_dev'
            || strtolower((string)($_SERVER['HTTP_HOST'] ?? '')) !== 'web-dev.prisma.cat'
            || getenv('WEB_UC020B_EVIDENCE_UPLOAD_DEV_ENABLED') !== '1'
            || $idInsc <= 0 || preg_match('/^[a-f0-9]{64}$/D', $requestHash) !== 1) {
            throw new RuntimeException('UC020B_NOTICE_CONTEXT_REJECTED', 503);
        }
        if ($db->inTransaction() || $db->query('SELECT DATABASE()')->fetchColumn() !== 'web_dev') {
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
                    i.TIPUS_DESC,i.VALID_DESC,i.PAGAMENT,i.GENERAT,
                    i.FACTURA_RELACIONADA,r.REQUEST_HASH
             FROM uc020b_pending_enrollment_request r
             JOIN inscripcions i ON i.ID=r.ID_INSC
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
            $subject = $kind === 'STUDENT'
                ? 'PrisMa · Sol·licitud d’inscripció pendent de verificació'
                : 'PrisMa · Sol·licitud pendent de revisar';
            require_once PrismaWebLayout::path('Text.php');
            require_once PrismaWebLayout::path('MailSMTPComvive.php');
            $mail = new MailSMTPComvive(
                $cred[0], $cred[1], 'Secretaria PrisMa', $from,
                'Secretaria PrisMa', 'secretaria@prisma.cat',
                $kind === 'STUDENT' ? 'Alumne/a' : 'Secretaria PrisMa',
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
        $fields = explode('|', $rows[0]);
        if (count($fields)<2 || trim($fields[0])==='' || $fields[1]==='') {
            throw new RuntimeException('UC020B_NOTICE_SMTP_CREDENTIALS_INVALID',503);
        }
        return [$fields[0],$fields[1]];
    }

    /** Generic text, never disclose documentary discount type, protected
     * status, document bytes, fiscal data or a payment authorization/link.
     * @param array<string,mixed> $enrollment
     */
    public static function message(array $enrollment, string $kind): string
    {
        if (!in_array($kind, self::KINDS, true)) {
            throw new InvalidArgumentException('UC020B_NOTICE_KIND_INVALID');
        }
        $id=(int)($enrollment['ID']??0);
        $course=htmlspecialchars((string)($enrollment['CURS']??''),ENT_QUOTES,'UTF-8');
        if ($kind==='STUDENT') {
            // Same sequence as the original documentary-discount confirmation:
            // greeting, receipt, staff review, conditional reservation/payment.
            // No identifying/sensitive data, grant, payment URL or document.
            return '<p>Benvolgut/da,</p>'
                .'<p>Hem rebut la teva sol·licitud d’inscripció i el document acreditatiu.</p>'
                .'<p>Secretaria revisarà la documentació i el descompte sol·licitat.</p>'
                .'<p>Un cop s’hagi validat, acabarem el procés de reserva de la plaça '
                .'i t’enviarem les indicacions per fer el pagament amb el descompte.</p>'
                .'<p>De moment no has de fer cap pagament. No hi ha plaça reservada ni factura.</p>'
                .'<p>Per a qualsevol consulta, no dubtis a posar-te en contacte amb Secretaria PrisMa.</p>';
        }
        return '<p>Hi ha una sol·licitud de matrícula pendent de verificació documental.</p>'
            .'<p>Referència interna: '.htmlspecialchars((string)$id,ENT_QUOTES,'UTF-8').'. '
            .'Curs: '.$course.'.</p>'
            .'<p>Consulteu el cas per la via administrativa autoritzada; '
            .'no s’adjunten documents ni s’autoritza cap pagament.</p>';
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
