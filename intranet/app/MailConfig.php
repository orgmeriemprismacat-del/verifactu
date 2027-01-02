<?php
/** Configuració permanent del correu de PrisMa. Compatible amb PHP 7.2. */
final class MailConfig {
    // Activar NOMÉS després de validar Google Workspace i les IP de sortida.
    const WORKSPACE_ENABLED = false;
    const WORKSPACE_RELAY_ENABLED = false;
    // Bloqueig global durant la migració. No activar fins a validar l'entorn.
    const SEND_ENABLED = false;
    // Opt-in independent: no habilita enviaments de producció.
    const TEST_SEND_ENABLED = false;
    const TEST_WORKSPACE_ENABLED = false;
    // Llista explícita de bústies internes de prova. Buida = bloqueig.
    const TEST_RECIPIENTS = array();
    const WORKSPACE_HOST = 'smtp-relay.gmail.com';
    const COMVIVE_HOST = 'formacio.prisma.cat';
    const PORT = 587;
    // Opcions: atencio.usuari@formacio.prisma.cat (Comvive) o secretaria@prisma.cat (Workspace).
    const EXTERNAL_FORM_FROM = 'atencio.usuari@formacio.prisma.cat';
    const EXTERNAL_FORM_COMVIVE_FROM = 'atencio.usuari@formacio.prisma.cat';
    const EXTERNAL_FORM_COMVIVE_USER = 'atencio.usuari@formacio.prisma.cat';
    const EXTERNAL_FORM_COMVIVE_PARAM = 'autentificacioNoReplyFormacio';

    /** Recupera només l'autenticació vigent del remitent de formularis.
     * No exposa ni desa les credencials fora de la petició.
     */
    private static function externalFormCredentials() {
        $auth=self::readSmtpProfile(self::EXTERNAL_FORM_COMVIVE_PARAM);
        if ($auth===null || strcasecmp($auth[0],self::EXTERNAL_FORM_COMVIVE_USER)!==0)
            return self::failure('Mail: autenticacio Formacio incorrecta');
        return array($auth[0],$auth[1]);
    }

    /** Retorna la identitat visible i les credencials per als usos de Mail.php. */
    public static function nativeIdentity($from, &$reply) {
        $domain = self::domain($from);
        if ($domain === '') return self::failure('Mail: From invalid');
        if ($domain !== 'prisma.cat' && $domain !== 'formacio.prisma.cat') {
            if ($reply === '') $reply = $from;
            $from = self::EXTERNAL_FORM_FROM;
            if (!in_array($from, array(self::EXTERNAL_FORM_COMVIVE_FROM, 'secretaria@prisma.cat'), true)) {
                return self::failure('Mail: remitent de formularis no configurat');
            }
        }
        if (self::domain($from) === 'prisma.cat') return array($from, $from, '');
        // Compatibilitat amb crides antigues al remitent no-reply de Formacio.
        // El remitent visible ha de coincidir amb el compte autenticat.
        if (strcasecmp($from, 'no-reply@formacio.prisma.cat') === 0) {
            $from = self::EXTERNAL_FORM_COMVIVE_FROM;
        }
        // Mail.php no rep credencials: només el compte acordat pot usar aquest paràmetre.
        if (!in_array(strtolower($from), array(self::EXTERNAL_FORM_COMVIVE_FROM, self::EXTERNAL_FORM_COMVIVE_USER), true)) {
            return self::failure('Mail: Formacio requereix classe SMTP amb credencial propia');
        }
        $auth = self::externalFormCredentials();
        if ($auth === false) return false;
        return array($from, $auth[0], $auth[1]);
    }

    public static function domain($address) {
        $address = trim((string)$address);
        if (!filter_var($address, FILTER_VALIDATE_EMAIL)) return '';
        return strtolower(substr(strrchr($address, '@'), 1));
    }

    /** Migrated Workspace profiles intentionally have no SMTP password;
     * Comvive profiles still require one. Values never leave the server. */
    public static function normalizeSmtpProfile(string $raw): ?array {
        $parts=explode('|',$raw);
        if (count($parts)!==3 || strlen($raw)>1024 || preg_match('/[\x00-\x1f\x7f]/',$raw)) return null;
        $user=trim($parts[0]); $name=trim($parts[2]);
        $domain=self::domain($user);
        if ($name==='' || !in_array($domain,['prisma.cat','formacio.prisma.cat'],true)
            || ($domain==='formacio.prisma.cat' && trim($parts[1])==='')) return null;
        return [$user,$domain==='prisma.cat'?'':$parts[1],$name];
    }

    /** Read one current profile using the environment-bound read connection.
     * This never opens the legacy writer or returns an ambiguous row. */
    public static function readSmtpProfile(string $key): ?array {
        if (!in_array($key,['autentificacioSecretaria','autentificacioGestio',
            'autentificacioCoordinacio','autentificacioConsultes','autentificacioPagament',
            self::EXTERNAL_FORM_COMVIVE_PARAM],true)) return null;
        require_once __DIR__.'/ConnexioWeb.php';
        $db=new ConnexioWeb();
        try {
            $db->connectarBD();
            $stmt=$db->prepare('SELECT VALOR FROM params WHERE TIPUS=? AND DATAI<=CURRENT_TIMESTAMP AND (DATAF IS NULL OR DATAF>=CURRENT_TIMESTAMP) LIMIT 2');
            if (!$stmt->bind_param('s',$key) || !$stmt->execute() ||
                !$stmt->bind_result($raw) || $stmt->fetch()!==true) return null;
            $profile=self::normalizeSmtpProfile((string)$raw);
            return $stmt->fetch()===null ? $profile : null;
        } catch (Throwable $e) { return null; }
        finally { $db->desconectarBD(); }
    }

    public static function configure($mailer, $username, $password, $from) {
        $domain = self::domain($username);
        $fromDomain = self::domain($from);
        if (!in_array($domain, array('prisma.cat', 'formacio.prisma.cat'), true)) {
            return self::failure('compte SMTP no configurat');
        }
        if (!in_array($fromDomain, array('prisma.cat', 'formacio.prisma.cat'), true)) {
            return self::failure('remitent no autoritzat');
        }
        if ($domain === 'prisma.cat') {
            if (!(self::WORKSPACE_ENABLED && self::WORKSPACE_RELAY_ENABLED) && !(self::TEST_WORKSPACE_ENABLED && self::testMode())) return self::failure('Workspace encara no activat');
            if ($fromDomain !== 'prisma.cat') return self::failure('remitent fora del domini Workspace');
        } elseif (!is_string($password) || $password === '') {
            return self::failure('falta credencial Comvive');
        }
        return self::applyTransport($mailer,$username,$password,$from,$domain);
    }

    /** One transport implementation for the general and the restricted QA paths. */
    private static function applyTransport($mailer,$username,$password,$from,$domain): bool {
        $mailer->isSMTP();
        $mailer->Port = self::PORT;
        $mailer->SMTPSecure = 'tls';
        $mailer->SMTPDebug = 0;
        $mailer->Debugoutput = 'error_log';
        $mailer->AuthType = '';
        // PHPMailer 5.2.9 no exposa SMTPOptions; PHP 7.2 verifica TLS per defecte.
        if (property_exists($mailer, 'SMTPOptions')) {
            $mailer->SMTPOptions = array('ssl' => array(
                'verify_peer' => true, 'verify_peer_name' => true, 'allow_self_signed' => false
            ));
        }
        if ($domain === 'prisma.cat') {
            $mailer->Host = self::WORKSPACE_HOST;
            $mailer->SMTPAuth = false;
            $mailer->Username = '';
            $mailer->Password = '';
            $mailer->Helo = 'prisma.cat';
            // MAIL FROM explícit: no substituir-lo pel compte d'autenticació.
            $mailer->Sender = trim($from);
        } else {
            $mailer->Host = self::COMVIVE_HOST;
            $mailer->SMTPAuth = true;
            $mailer->Username = trim($username);
            $mailer->Password = $password;
        }
        return true;
    }

    /** Sense credencials, destinataris ni continguts al log. */
    public static function failure($reason) {
        error_log('MailConfig: ' . $reason);
        return false;
    }

    private static function testMode() {
        return self::TEST_SEND_ENABLED && in_array(getenv('SIF_ENV'),
            array('development', 'test', 'preproduction'), true);
    }

    /** No redirigim correus: tots els destinataris han de ser de prova. */
    private static function testRecipientsAllowed($mailer) {
        $allowed = array();
        foreach (self::TEST_RECIPIENTS as $address) {
            if (!in_array(self::domain($address), array('prisma.cat', 'formacio.prisma.cat'), true)) return false;
            $allowed[] = strtolower(trim($address));
        }
        $count = 0;
        foreach (array('getToAddresses', 'getCcAddresses', 'getBccAddresses') as $method) {
            if (!is_callable(array($mailer, $method))) return false;
            $rows = $mailer->$method();
            if (!is_array($rows)) return false;
            foreach ($rows as $row) {
                if (!is_array($row) || !isset($row[0]) || !is_string($row[0]) ||
                    !in_array(strtolower(trim($row[0])), $allowed, true)) return false;
                ++$count;
            }
        }
        return $count > 0;
    }

    /**
     * FAC-001 only: the explicitly approved manual internal incident channel
     * uses the existing runtime notification QA gate, not the disabled legacy
     * bulk-mail test constants. Never enables the generic send() method.
     */
    public static function tpvIncidentQaRecipient(): ?string {
        if (getenv('SIF_ENV') !== 'development' || getenv('SIF_NOTIFICATION_SMTP_ENABLED') !== '1') return null;
        $qa = self::tpvIncidentQaValue();
        return in_array(self::domain($qa), ['prisma.cat','formacio.prisma.cat'], true) ? $qa : null;
    }

    private static function tpvIncidentQaValue(): string {
        $value=trim((string)getenv('SIF_DEV_SMTP_TEST_RECIPIENT'));
        // In FastCGI getenv() may still give the empty SAPI placeholder
        // even after putenv() loaded the private INTRA runtime file.
        return $value!==''?$value:trim((string)getenv('SIF_DEV_SMTP_TEST_RECIPIENT',true));
    }

    /** Distinguish configuration absence from rejection without revealing values. */
    public static function tpvIncidentQaDiagnostic(): string {
        return self::tpvIncidentQaValue()===''?'SMTP_QA_RECIPIENT_MISSING':'SMTP_QA_RECIPIENT_INVALID';
    }

    /** Configure only the already authorized manual DEV QA channel.
     * Workspace uses the existing IP-authorized relay, not password auth.
     * No change to WORKSPACE/TEST/SEND constants or configure()/send() gates. */
    public static function configureTpvIncidentQa($mailer,string $username,string $password,string $from,string $qa): bool {
        $current=self::tpvIncidentQaRecipient();
        $domain=self::domain($username);
        if ($current===null || !hash_equals($current,$qa)
            || strcasecmp(trim($username),trim($from))!==0
            || !in_array($domain,['prisma.cat','formacio.prisma.cat'],true)
            || ($domain==='formacio.prisma.cat' && $password==='')) return false;
        return self::applyTransport($mailer,$username,$password,$from,$domain);
    }

    /** Single QA recipient, existing provider-specific TLS transport.
     * No arbitrary subject, attachment, or other recipient. Generic gates unchanged. */
    public static function sendTpvIncidentQa($mailer, string $qa): string {
        $current = self::tpvIncidentQaRecipient();
        if ($current === null || !hash_equals($current,$qa)) return 'blocked';
        try {
            $to=$mailer->getToAddresses();
            if (count($to)!==1 || !isset($to[0][0]) || strcasecmp($to[0][0],$qa)!==0
                || $mailer->getCcAddresses()!==[] || $mailer->getBccAddresses()!==[]
                || $mailer->getAttachments()!==[]
                || $mailer->SMTPSecure!=='tls' || (int)$mailer->Port!==self::PORT
                || !preg_match('/^\[DEV QA\] Incidència Analitzador TPV · (?:(?:Registrat al SIF|Evidència pendent|Només a GESTIÓ|Possible coincidència|No registrat|Pendent|Discrepància|Duplicat|No comprovat|Per revisar|Ignorat) · )?[a-f0-9]{16}$/D',$mailer->Subject))
                return 'blocked';
            $domain=self::domain($mailer->From);
            if ($domain==='prisma.cat') {
                if ($mailer->Host!==self::WORKSPACE_HOST || $mailer->SMTPAuth!==false
                    || $mailer->Username!=='' || $mailer->Password!==''
                    || $mailer->Helo!=='prisma.cat' || strcasecmp($mailer->Sender,$mailer->From)!==0)
                    return 'blocked';
            } elseif ($domain==='formacio.prisma.cat') {
                if ($mailer->Host!==self::COMVIVE_HOST || $mailer->SMTPAuth!==true
                    || self::domain($mailer->Username)!=='formacio.prisma.cat'
                    || strcasecmp($mailer->From,$mailer->Username)!==0) return 'blocked';
            } else return 'blocked';
        } catch (Throwable $e) { return 'blocked'; }
        try {
            return $mailer->send() ? 'sent' : 'review';
        } catch (Throwable $e) { return 'review'; }
    }

    /** The existing UC071 DEV-only notice owner uses this scoped transport.
     * Keep its durable claim, identity and QA binding; do not unlock generic mail. */
    public static function configureCourseChangeQa($mailer,string $username,string $password,string $qa): bool {
        return self::configureTpvIncidentQa($mailer,$username,$password,$username,$qa)
            && !in_array(strtolower($qa),['inscripcions@formacio.prisma.cat',
                'resguard.secretaria@formacio.prisma.cat','resguard.gestio@prisma.cat'],true);
    }

    public static function sendCourseChangeQa($mailer,string $qa): string {
        if (!preg_match('/^\[DEV UC071\] [^\r\n]+$/D',$mailer->Subject)
            || !preg_match('/^<uc071\.[a-f0-9]{64}@prisma\.cat>$/D',$mailer->MessageID)) return 'blocked';
        return self::sendRestrictedQa($mailer,$qa);
    }

    /** CUR010 already has an explicit notification QA gate in its owner.
     * Reply-To and To both remain the configured internal QA inbox. */
    public static function configureCur010Qa($mailer,string $username,string $password,string $qa): bool {
        return self::configureTpvIncidentQa($mailer,$username,$password,$username,$qa);
    }
    public static function validateCur010Qa($mailer,string $qa): bool {
        return preg_match('/^\[DEV QA CUR010\] [^\r\n]+$/D',$mailer->Subject)===1
            && self::validRestrictedQa($mailer,$qa);
    }
    public static function sendCur010Qa($mailer,string $qa): string {
        if (!self::validateCur010Qa($mailer,$qa)) return 'blocked';
        return self::sendRestrictedQa($mailer,$qa);
    }

    /** CUR013 uses the existing restricted QA channel. Natural delivery retains
     * the global SMTP and provider switches, including in PRE. */
    public static function sendCur013($mailer, ?string $qa): string {
        if (getenv('SIF_NOTIFICATION_SMTP_ENABLED') !== '1') return 'blocked';
        if ($qa !== null) {
            if (!preg_match('/^\[DEV QA CUR013\] [^\r\n]+$/D', $mailer->Subject)) return 'blocked';
            return self::sendRestrictedQa($mailer, $qa);
        }
        if (!self::SEND_ENABLED || !in_array(getenv('SIF_ENV'), ['preproduction','production'], true)
            || !in_array($mailer->Host, [self::WORKSPACE_HOST,self::COMVIVE_HOST], true)
            || ($mailer->Host === self::WORKSPACE_HOST && (!self::WORKSPACE_ENABLED || !self::WORKSPACE_RELAY_ENABLED))
            || count($mailer->getToAddresses()) !== 1 || $mailer->getCcAddresses() || $mailer->getBccAddresses()
            || $mailer->getAttachments() || $mailer->SMTPSecure !== 'tls' || (int)$mailer->Port !== self::PORT
            || !preg_match('/^Curs [^\r\n]+ pendent de començar \((?:0?[1-9]|1[0-2])\/20[0-9]{2}\)$/D', $mailer->Subject)) return 'blocked';
        try { return $mailer->send() === true ? 'sent' : 'review'; }
        catch (Throwable $e) { return 'review'; }
    }

    /** CUR012 never uses natural recipients or the generic production sender. */
    public static function sendCur012Qa($mailer,string $qa): string {
        if (preg_match('/^\[DEV QA CUR012\] [^\r\n]+$/D',$mailer->Subject)!==1) return 'blocked';
        return self::sendRestrictedQa($mailer,$qa);
    }

    private static function validRestrictedQa($mailer,string $qa): bool {
        $current=self::tpvIncidentQaRecipient();
        if ($current===null || !hash_equals($current,$qa)) return false;
        try {
            $to=$mailer->getToAddresses();
            $reply=$mailer->getReplyToAddresses();
            $reply=array_values($reply);
            if (count($to)!==1 || strcasecmp($to[0][0]??'', $qa)!==0 ||
                count($reply)!==1 || strcasecmp($reply[0][0]??'', $qa)!==0 ||
                $mailer->getCcAddresses()!==[] || $mailer->getBccAddresses()!==[] ||
                $mailer->getAttachments()!==[] || $mailer->SMTPSecure!=='tls' ||
                (int)$mailer->Port!==self::PORT) return false;
            $domain=self::domain($mailer->From);
            if ($domain==='prisma.cat') {
                if ($mailer->Host!==self::WORKSPACE_HOST || $mailer->SMTPAuth!==false ||
                    $mailer->Username!=='' || $mailer->Password!=='' ||
                    $mailer->Helo!=='prisma.cat' || strcasecmp($mailer->Sender,$mailer->From)!==0) return false;
            } elseif ($domain==='formacio.prisma.cat') {
                if ($mailer->Host!==self::COMVIVE_HOST || $mailer->SMTPAuth!==true ||
                    trim($mailer->Password)==='' || strcasecmp($mailer->From,$mailer->Username)!==0) return false;
            } else return false;
        } catch (Throwable $e) { return false; }
        return true;
    }

    private static function sendRestrictedQa($mailer,string $qa): string {
        if (!self::validRestrictedQa($mailer,$qa)) return 'blocked';
        try { return $mailer->send()===true?'sent':'review'; }
        catch (Throwable $e) { return 'review'; }
    }

    public static function sendUsocCancellation(array $message,string $email,?string $qa): string {
        if (getenv('SIF_NOTIFICATION_SMTP_ENABLED')!=='1' || !filter_var($email,FILTER_VALIDATE_EMAIL)
            || ($qa===null && (getenv('SIF_ENV')!=='preproduction' || !self::SEND_ENABLED))
            || ($qa!==null && $qa!==self::tpvIncidentQaRecipient())) return 'blocked';
        $profile=self::readSmtpProfile('autentificacioSecretaria');
        if (!$profile) return 'blocked';
        [$from,$password,$name]=$profile;
        require_once __DIR__.'/IntranetPrivateDependencies.php';
        $mail=IntranetPrivateDependencies::newMailer();
        $mail->CharSet='UTF-8';
        $ready=$qa ? self::configureTpvIncidentQa($mail,$from,$password,$from,$qa)
            : self::configure($mail,$from,$password,$from);
        if (!$ready || !$mail->setFrom($from,$name) || !$mail->addReplyTo($qa??$from)
            || !$mail->addAddress($qa??$email)) return 'blocked';
        $mail->Subject=($qa?'[DEV QA UC013] ':'').$message['subject'];
        $mail->msgHTML($message['body'].$message['signature']);
        if ($qa) return self::sendRestrictedQa($mail,$qa);
        if (count($mail->getToAddresses())!==1 || $mail->getCcAddresses() || $mail->getBccAddresses()
            || $mail->getAttachments() || $mail->SMTPSecure!=='tls' || (int)$mail->Port!==self::PORT) return 'blocked';
        return $mail->send()===true?'sent':'review';
    }

    public static function send($mailer) {
        try {
            if (self::testMode()) {
                if (!self::testRecipientsAllowed($mailer)) return self::failure('destinataris de prova no autoritzats');
                if ($mailer->Host === self::WORKSPACE_HOST && !self::TEST_WORKSPACE_ENABLED) return self::failure('Workspace de prova bloquejat');
                if (!in_array($mailer->Host, array(self::WORKSPACE_HOST, self::COMVIVE_HOST), true)) return self::failure('transport de prova no autoritzat');
            } elseif (!self::SEND_ENABLED || getenv('SIF_ENV') !== 'production') {
                return self::failure('enviament SMTP bloquejat per configuracio o entorn');
            }
            if (!in_array($mailer->Host, array(self::WORKSPACE_HOST, self::COMVIVE_HOST), true)) return self::failure('transport no autoritzat');
            if (!self::testMode() && $mailer->Host === self::WORKSPACE_HOST && (!self::WORKSPACE_ENABLED || !self::WORKSPACE_RELAY_ENABLED)) return self::failure('relay Workspace bloquejat');
            if (!$mailer->send()) return self::failure('enviament SMTP fallit');
            error_log('MailConfig: resultat=OK; transport=' .
                ($mailer->Host === self::WORKSPACE_HOST ? 'Workspace' : 'Comvive'));
            return true;
        } catch (Throwable $e) {
            return self::failure('excepcio durant enviament SMTP');
        }
    }
}
