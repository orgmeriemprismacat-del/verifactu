<?php
declare(strict_types=1);

final class PendingCourseDelivery
{
    // CUR010 ENROLLMENT_ID requires ID last. Retain the original gift checks.
    private const MARK = <<<'SQL'
UPDATE inscripcions SET correu_pendent_inici_gen=? WHERE `ANY`=? AND MES=? AND CURS=? AND BINARY CORREU=BINARY ? AND `INSC CURS`='0' AND COALESCE(correu_pendent_inici_gen,0)=0
AND EXISTS (SELECT 1 FROM curs c WHERE c.`ANY`=inscripcions.`ANY` AND c.MES=inscripcions.MES AND c.CURS=inscripcions.CURS AND c.ESTAT='P')
AND ((UPPER(COALESCE(inscripcions.`INSC CURS`, '')) <> 'R' AND UPPER(COALESCE(inscripcions.TIPUS_INSC, '')) <> 'R' AND UPPER(COALESCE(inscripcions.OBSERVACIONS, '')) NOT LIKE '%CURS REGAL%') OR ((SELECT COUNT(*) FROM regal g WHERE BINARY g.CODI = BINARY inscripcions.pag_observacions) = 1 AND EXISTS (SELECT 1 FROM regal g WHERE BINARY g.CODI = BINARY inscripcions.pag_observacions AND g.USAT = inscripcions.ID AND g.FACT_REL <=> inscripcions.FACTURA_RELACIONADA) AND inscripcions.A_PAGAR = 0)) AND ID=?
SQL;

    public static function channel(): string
    {
        $env = getenv('SIF_ENV');
        $host = ['development'=>'intranet-dev.prisma.cat','preproduction'=>'intranet-pre.prisma.cat',
            'production'=>'intranet.prisma.cat'][$env] ?? null;
        if (!$host || !in_array($_SERVER['HTTP_HOST'] ?? '', [$host,$host.':443'], true)
            || getenv('SIF_NOTIFICATION_SMTP_ENABLED') !== '1') return '';
        if ($env === 'development') return MailConfig::tpvIncidentQaRecipient() ? 'qa' : '';
        return MailConfig::SEND_ENABLED ? 'natural' : '';
    }

    public static function unavailableReason(): string
    {
        if (getenv('SIF_NOTIFICATION_SMTP_ENABLED') !== '1') return 'L’SMTP de notificacions està desactivat a DEV.';
        if (!MailConfig::tpvIncidentQaRecipient()) return 'Falta una bústia de proves vàlida a DEV.';
        return 'El canal de correu no està disponible en aquest entorn.';
    }

    public static function deadline(string $date, string $hour): string
    {
        $zone = new DateTimeZone('Europe/Madrid');
        $raw = "$date $hour";
        if (!preg_match('/^\d{4}-\d{2}-\d{2} (0[89]|1[0-8]):00$/D', $raw)
            || !($value = DateTimeImmutable::createFromFormat('!Y-m-d H:i', $raw, $zone))
            || $value->format('Y-m-d H:i') !== $raw || $value <= new DateTimeImmutable('now', $zone)) {
            throw new InvalidArgumentException('CUR013_DEADLINE', 422);
        }
        return $value->format('d/m/Y').' a les '.$hour;
    }

    public static function token(array $course, string $type, array $person, string $secret): string
    {
        return hash_hmac('sha256', serialize([$course['ANY'],$course['MES'],$course['CURS'],
            $course['NOM_CURS'],$course['DATAI'],$type,$person]), $secret);
    }

    public static function message(array $course, string $type, array $person, string $deadline): array
    {
        $title = trim(preg_replace('/[[:cntrl:]]+/u', ' ', $course['NOM_CURS'].' ('.$course['MES'].'/'.$course['ANY'].')'));
        $escape = static fn($s) => htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $student = $type === 'students';
        $body = '<p>Hola, '.$escape((string)$person['NOM']).',</p><p>Encara no podem confirmar l’inici del curs <strong>'
            .$escape($title).'</strong>. Les inscripcions continuen obertes i estem esperant que es confirmi el grup.</p>'
            .'<p>Decidirem si el curs comença com a màxim el <strong>'.$escape($deadline).'</strong>.</p>';
        if ($student) {
            $body .= '<p>Si l’edició s’anul·la, et contactarem per oferir-te un canvi de curs o ajornar la inscripció a una altra convocatòria.';
            if ((float)$person['PAGAMENT'] > 0 && trim((string)$person['ENTITAT']) === '') {
                $body .= ' També podràs demanar la devolució de l’import que has pagat.';
            }
            $body .= '</p>';
        } else {
            $body .= '<p>T’avisarem tan aviat com tinguem la decisió perquè puguis organitzar la tutoria.</p>';
        }
        return ['Curs pendent de començar · '.$title, $body.'<p>Gràcies i fins aviat,<br>Secretaria de PrisMa</p>'];
    }

    // Exclusive creation persists across requests and PHP workers on the same hosting.
    // A crash leaves a claim for manual review, never an automatic retry.
    public static function once(string $file, callable $send): string
    {
        $handle = @fopen($file, 'xb');
        if (!$handle) {
            if (!is_file($file) || is_link($file)) return 'blocked';
            return @file_get_contents($file) === 'sent' ? 'duplicate' : 'review';
        }
        try {
            $result = $send();
            if ($result === 'blocked') {
                return @unlink($file) ? 'blocked' : 'review';
            }
            if ($result === 'sent' && fwrite($handle, 'sent') === 4 && fflush($handle)) return 'sent';
            return 'review';
        } catch (Throwable $e) {
            return 'review';
        } finally {
            fclose($handle);
        }
    }

    private static function storageDirectory(string $private, bool $create): string
    {
        $dir = $private.'/cur013';
        if (realpath($private) !== $private || !is_dir($private) || is_link($dir)) {
            throw new RuntimeException('CUR013_STORAGE',503);
        }
        if (!is_dir($dir)) {
            if (file_exists($dir) || !is_writable($private)) throw new RuntimeException('CUR013_STORAGE',503);
            if (!$create) return $dir;
            if (!@mkdir($dir,0700) && !is_dir($dir)) throw new RuntimeException('CUR013_STORAGE',503);
        }
        if (is_link($dir) || realpath($dir) !== $dir || !is_readable($dir) || !is_writable($dir)) {
            throw new RuntimeException('CUR013_STORAGE',503);
        }
        return $dir;
    }

    public static function storageAvailable(): bool
    {
        try { self::storageDirectory(rtrim(dirname(__DIR__),'/').'/private',false); return true; }
        catch (RuntimeException) { return false; }
    }

    private static function claimPath(array $course, string $type, array $person, bool $create = true): string
    {
        $dir = self::storageDirectory(rtrim(dirname(__DIR__),'/').'/private',$create);
        // Keep the existing key format to preserve prior reservations.
        $key = [getenv('SIF_ENV'),$course['ANY'],$course['MES'],$course['CURS'],$type,
            $type === 'students' ? $person['ID'] : $person['DNI']];
        return $dir.'/'.hash('sha256',serialize($key)).'.state';
    }

    public static function previous(array $course, string $type, array $person): string
    {
        try { $path = self::claimPath($course,$type,$person,false); }
        catch (RuntimeException) { return 'Emmagatzematge d’avisos no disponible'; }
        if (is_link($path)) return 'Cal revisar l’enviament';
        if (!file_exists($path)) return '';
        if (!is_file($path) || @file_get_contents($path) !== 'sent') return 'Cal revisar l’enviament';
        return getenv('SIF_ENV') === 'development' ? 'Enviat a proves' : 'Ja avisat/da';
    }

    public static function dispatch(array $input, string $secret): string
    {
        $channel = self::channel();
        if (!$channel || $channel !== ($input['channel'] ?? null)) return 'blocked';
        foreach (['date','hour','token','year','month','code'] as $name) {
            if (!is_string($input[$name] ?? null) || strlen($input[$name]) > 100) {
                throw new InvalidArgumentException('CUR013_INPUT',400);
            }
        }
        $deadline = self::deadline($input['date'],$input['hour']);
        $edition = [$input['year'],$input['month'],$input['code']];
        $groups = PendingCourseNotices::read(new ConnexioWeb(), $edition);
        if (count($groups) !== 1) return 'stale';
        $group = reset($groups);
        if (!empty($group['review'])) return 'stale';
        $course = $group['course'];
        foreach (['students','tutors'] as $type) {
            foreach ($group[$type] as $person) {
                if (!hash_equals(self::token($course,$type,$person,$secret),$input['token'])) continue;
                $email = trim((string)$person['CORREU']);
                if (!in_array($person['avisat'] ?? null,[null,'','0',0],true) || !filter_var($email,FILTER_VALIDATE_EMAIL)) return 'stale';
                return self::deliver($course,$type,$person,$deadline,$email,$channel);
            }
        }
        return 'stale';
    }

    private static function deliver(array $course, string $type, array $person, string $deadline,
        string $email, string $channel): string
    {
        $qa = $channel === 'qa' ? MailConfig::tpvIncidentQaRecipient() : null;
        if ($channel === 'qa' && !$qa) return 'blocked';
        $profile = MailConfig::readSmtpProfile('autentificacioSecretaria');
        if (!$profile) return 'profile';
        [$from,$password,$name] = $profile;
        require_once __DIR__.'/IntranetPrivateDependencies.php';
        try { $mail = IntranetPrivateDependencies::newMailer(); }
        catch (RuntimeException) { return 'mailer'; }
        $mail->CharSet = 'UTF-8';
        $ready = $qa ? MailConfig::configureTpvIncidentQa($mail,$from,$password,$from,$qa)
            : MailConfig::configure($mail,$from,$password,$from);
        if (!$ready || !$mail->setFrom($from,$name) || !$mail->addReplyTo($qa ?? $from)
            || !$mail->addAddress($qa ?? $email)) return 'blocked';
        [$subject,$body] = self::message($course,$type,$person,$deadline);
        $mail->Subject = ($qa ? '[DEV QA CUR013] '.($type === 'students' ? 'Alumne · ' : 'Tutor/a · ') : '').$subject;
        $mail->msgHTML($body);
        try { $file = self::claimPath($course,$type,$person); }
        catch (RuntimeException) { return 'storage'; }
        $writer = null;
        $mark = null;
        try {
            if (!$qa && $type === 'students') {
                require_once __DIR__.'/LegacyConnexioWeb.php';
                $writer = new LegacyConnexioWeb();
                $writer->connectarBD();
                $mark = $writer->prepare(self::MARK);
                $flag = 1;
                $id = (int)$person['ID'];
                if (!$mark || !$mark->bind_param('issssi',$flag,$course['ANY'],$course['MES'],$course['CURS'],$person['CORREU'],$id)) return 'blocked';
            }
            return self::once($file, static function() use ($mail,$qa,$mark,$course,$person,$type,$channel) {
                if (self::channel() !== $channel) return 'blocked';
                // Recheck the approved edition and recipient after reserving, before SMTP.
                $fresh = PendingCourseNotices::read(new ConnexioWeb(),[$course['ANY'],$course['MES'],$course['CURS']]);
                $group = reset($fresh);
                $id = $type === 'students' ? $person['ID'] : $person['DNI'];
                if (count($fresh)!==1 || !empty($group['review']) || $group['course']!==$course
                    || ($group[$type][$id]??null)!==$person) return 'blocked';
                $result = MailConfig::sendCur013($mail,$qa);
                if ($result !== 'sent' || !$mark) return $result;
                // Do not mark an enrolment that changed edition or recipient during SMTP.
                $groups = PendingCourseNotices::read(new ConnexioWeb(),[$course['ANY'],$course['MES'],$course['CURS']]);
                $group = reset($groups);
                if (count($groups)!==1 || !empty($group['review']) || ($group[$type][$person['ID']] ?? null) !== $person) return 'review';
                return $mark->execute() && $mark->affected_rows === 1 ? 'sent' : 'review';
            });
        } finally {
            if ($writer) $writer->desconectarBD();
        }
    }
}
