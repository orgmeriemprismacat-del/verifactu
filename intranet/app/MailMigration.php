<?php
/** Contingència temporal de correu. No desa credencials. */
class MailMigration {
    const ENABLED = true;
    const START = '2026-12-14 07:00:00'; // YYYY-MM-DD HH:MM:SS, Europe/Madrid
    const END = '2026-12-15 07:00:00';   // Final exclusiu, Europe/Madrid
    // const SMTP_HOST = 'smtp.gmail.com';
    // const SMTP_USER = 'inscripcions.prisma@gmail.com';
    // const SMTP_PARAM = 'autentificacioMigracioGmail';
    const SMTP_HOST = 'formacio.prisma.cat';
    const SMTP_USER = 'inscripcions@formacio.prisma.cat';
    const SMTP_PARAM = 'autentificacioInscripcioCopiaInscripcionsFormacio';

    public static function active() {
        if (!self::ENABLED) return false;
        $tz = new DateTimeZone('Europe/Madrid');
        $start = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', self::START, $tz);
        $end = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', self::END, $tz);
        if (!$start || !$end || $start->format('Y-m-d H:i:s') !== self::START ||
            $end->format('Y-m-d H:i:s') !== self::END || $end <= $start) {
            throw new RuntimeException('Finestra de migracio de correu incorrecta');
        }
        $now = new DateTimeImmutable('now', $tz);
        return $now >= $start && $now < $end;
    }

    public static function map($address) {
        $map = array(
            'suport.informatic@prisma.cat' => 'meriem.prisma.cat@gmail.com',
            'gestio@prisma.cat' => 'inscripcions.prisma@gmail.com',
            'secretaria@prisma.cat' => 'inscripcions.prisma@gmail.com',
            'suport@prisma.cat' => 'suport.prisma.cat@gmail.com',
            'facturacio@prisma.cat' => 'inscripcions.prisma@gmail.com'
        );
        $key = strtolower(trim($address));
        return isset($map[$key]) ? $map[$key] : $address;
    }

    public static function requiresSmtpMigration($username) {
        return in_array(strtolower(trim($username)), array(
            'secretaria@prisma.cat',
            'gestio@prisma.cat',
            'facturacio@prisma.cat'
        ), true);
    }

    private static function credentials() {
        static $auth = null;
        if ($auth !== null) return $auth;
        require_once __DIR__ . '/ConnexioBBDD_PreparedStatment.php';
        $db = new ConnexioBBDDSTMT();
        $db->connectarBD();
        try {
            $stmt = $db->prepare('SELECT VALOR FROM params WHERE TIPUS=? AND DATAI<=CURRENT_TIMESTAMP AND (DATAF IS NULL OR DATAF>=CURRENT_TIMESTAMP)');
            if (!$stmt) throw new RuntimeException('No es pot consultar SMTP temporal');
            try {
                $key = self::SMTP_PARAM;
                $stmt->bind_param('s', $key);
                if (!$stmt->execute()) throw new RuntimeException('No es pot consultar SMTP temporal');
                $stmt->bind_result($value);
                if ($stmt->fetch() !== true) throw new RuntimeException('No hi ha autenticacio SMTP temporal vigent');
                $parts = explode('|', $value);
                if ($stmt->fetch() !== null) throw new RuntimeException('Autenticacio SMTP temporal ambigua o error de lectura');
                if (count($parts) < 2 || strcasecmp(trim($parts[0]), self::SMTP_USER) !== 0 || $parts[1] === '') {
                    throw new RuntimeException('Autenticacio SMTP temporal incorrecta');
                }
                $auth = array(trim($parts[0]), $parts[1]);
            } finally {
                $db->closeStmt();
            }
        } finally {
            $db->desconectarBD();
        }
        return $auth;
    }

    private static function fallback($mailer, &$username, &$password, &$from) {
        list($username, $password) = self::credentials();
        $mailer->Host = self::SMTP_HOST;
        $mailer->Port = 587;
        $mailer->SMTPSecure = 'tls';
        $mailer->SMTPAuth = true;
        $from = $username;
    }

    /** Abans de Username, Password, setFrom, addReplyTo i addAddress. */
    public static function smtp($mailer, &$username, &$password, &$from, &$reply, &$to) {
        if (!self::active()) return;
        $to = self::map($to);
        // Reply-To es conserva sempre. Només el username decideix el canvi SMTP.
        if (self::requiresSmtpMigration($username)) {
            self::fallback($mailer, $username, $password, $from);
        }
    }

    /** Llista simple de bústies: adreça o Nom <adreça>, com en el Mail original. */
    private static function addresses($list) {
        $out = array();
        foreach (preg_split('/,(?=(?:[^\"]*\"[^\"]*\")*[^\"]*$)/', $list) as $item) {
            $item = trim($item);
            if ($item === '') continue;
            $name = '';
            $address = $item;
            if (preg_match('/^(.*?)<([^<>]+)>$/D', $item, $m)) {
                $name = trim($m[1], " \t\"");
                $address = trim($m[2]);
            }
            if (!filter_var($address, FILTER_VALIDATE_EMAIL)) {
                throw new RuntimeException('Adreca de correu no valida');
            }
            $address = self::map($address);
            $key = strtolower($address);
            if (!isset($out[$key])) $out[$key] = array($address, $name);
        }
        return array_values($out);
    }

    /** Mail no té autenticació SMTP explícita: conserva el transport i les capçaleres. */
    public static function native($to, $subject, $body, $headers) {
        if (!self::active()) return mb_send_mail($to, $subject, $body, $headers);
        return mb_send_mail(self::mapList($to), $subject, $body, $headers);
    }

    private static function mapList($list) {
        // Si no hi ha cap adreça del mapa, no alterem la llista original.
        if (!preg_match('/(?<![a-z0-9.!#$%&\'*+\/=?^_`{|}~@-])(?:suport\.informatic|gestio|secretaria|suport|facturacio)@prisma\.cat(?![a-z0-9.@_-])/i', $list)) return $list;
        $items = array();
        foreach (self::addresses($list) as $r) {
            $items[] = $r[1] === '' ? $r[0] : '"' . addcslashes($r[1], '\\"') . '" <' . $r[0] . '>';
        }
        return implode(', ', $items);
    }
}
