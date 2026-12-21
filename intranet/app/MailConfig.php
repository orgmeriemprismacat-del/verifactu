<?php
/** Configuració permanent del correu de PrisMa. Compatible amb PHP 7.2. */
final class MailConfig {
    // Activar NOMÉS després de validar Google Workspace i les IP de sortida.
    const WORKSPACE_ENABLED = false;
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
        require_once __DIR__ . '/ConnexioBBDD_PreparedStatment.php';
        $db = new ConnexioBBDDSTMT();
        $db->connectarBD();
        try {
            $stmt = $db->prepare('SELECT VALOR FROM params WHERE TIPUS=? AND DATAI<=CURRENT_TIMESTAMP AND (DATAF IS NULL OR DATAF>=CURRENT_TIMESTAMP)');
            if (!$stmt) return self::failure('Mail: consulta autenticacio Formacio fallida');
            try {
                $key = self::EXTERNAL_FORM_COMVIVE_PARAM;
                if (!$stmt->bind_param('s', $key) || !$stmt->execute() || !$stmt->bind_result($value)) {
                    return self::failure('Mail: consulta autenticacio Formacio fallida');
                }
                if ($stmt->fetch() !== true) return self::failure('Mail: autenticacio Formacio no vigent');
                $parts = explode('|', (string)$value);
                if ($stmt->fetch() !== null) return self::failure('Mail: autenticacio Formacio ambigua o error de lectura');
                if (count($parts) < 2 || strcasecmp(trim($parts[0]), self::EXTERNAL_FORM_COMVIVE_USER) !== 0 || $parts[1] === '') {
                    return self::failure('Mail: autenticacio Formacio incorrecta');
                }
                return array(trim($parts[0]), $parts[1]);
            } finally {
                $db->closeStmt();
            }
        } finally {
            $db->desconectarBD();
        }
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
            if (!self::WORKSPACE_ENABLED) return self::failure('Workspace encara no activat');
            if ($fromDomain !== 'prisma.cat') return self::failure('remitent fora del domini Workspace');
        } elseif (!is_string($password) || $password === '') {
            return self::failure('falta credencial Comvive');
        }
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

    public static function send($mailer) {
        try {
            if (!$mailer->send()) return self::failure('enviament SMTP fallit');
            error_log('MailConfig: resultat=OK; transport=' .
                ($mailer->Host === self::WORKSPACE_HOST ? 'Workspace' : 'Comvive'));
            return true;
        } catch (Throwable $e) {
            return self::failure('excepcio durant enviament SMTP');
        }
    }
}
