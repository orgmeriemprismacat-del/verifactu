<?php
declare(strict_types=1);

require_once __DIR__.'/IntranetPendingCourseMailComposer.php';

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
        return IntranetPendingCourseMailComposer::composeGeneral($course,$type,$person,$deadline);
    }

    // Exclusive creation persists across requests and PHP workers on the same hosting.
    // A crash leaves a claim for manual review, never an automatic retry.
    public static function once(string $file, callable $send): string
    {
        $handle = @fopen($file, 'xb');
        if (!$handle) {
            clearstatcache(true,$file);
            if (is_link($file)) return 'review';
            if (!file_exists($file)) return 'storage';
            return is_file($file) && @file_get_contents($file) === 'sent' ? 'duplicate' : 'review';
        }
        try {
            $result = $send();
            // These outcomes certify that SMTP was not attempted.
            if (in_array($result,['blocked','stale','storage'],true)) {
                return @unlink($file) ? $result : 'review';
            }
            if (in_array($result,['sent','duplicate'],true)
                && fwrite($handle,'sent') === 4 && fflush($handle)) return $result;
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

    /** One stable reservation per edition and recipient, irrespective of how
     * mysqli represents integer columns. Recognize historical typed filenames
     * from the original reader, without collapsing zero-padded string codes. */
    private static function claimPaths(array $course, string $type, array $person, bool $create = false): array
    {
        $dir = self::storageDirectory(rtrim(dirname(__DIR__),'/').'/private',$create);
        $raw = [getenv('SIF_ENV'),$course['ANY'],$course['MES'],$course['CURS'],$type,
            $type === 'students' ? $person['ID'] : $person['DNI']];
        $canonical = array_map('strval',$raw);
        $variants = [$canonical];
        foreach ([1,2,3,5] as $idx) {
            $value = $canonical[$idx];
            if (!preg_match('/^(0|[1-9][0-9]*)$/D',$value) || (string)(int)$value !== $value) continue;
            foreach ($variants as $variant) {
                $variant[$idx] = (int)$value;
                $variants[] = $variant;
            }
        }
        $path = static fn(array $key) => $dir.'/'.hash('sha256',serialize($key)).'.state';
        $first = $path($canonical);
        $old = $path($raw);
        return ['canonical'=>$first,'raw'=>$old,'legacy'=>array_values(array_diff(
            array_unique([...array_map($path,$variants),$old]),[$first]))];
    }

    private static function claimStatus(array $paths): string
    {
        $sent = false;
        foreach ($paths as $path) {
            clearstatcache(true,$path);
            if (is_link($path)) return 'review';
            if (!file_exists($path)) continue;
            if (!is_file($path) || @file_get_contents($path)!=='sent') return 'review';
            $sent = true;
        }
        return $sent ? 'duplicate' : '';
    }

    public static function previous(array $course, string $type, array $person): string
    {
        try {
            $paths = self::claimPaths($course,$type,$person);
            $status = self::claimStatus([$paths['canonical'],...$paths['legacy']]);
        } catch (RuntimeException) { return 'Emmagatzematge d’avisos no disponible'; }
        if ($status === 'review') return 'Cal revisar l’enviament';
        if ($status === '') return self::claimStatus([$paths['canonical'].'.copy'])!=='' ? 'Cal revisar el resguard' : '';
        return getenv('SIF_ENV') === 'development' ? 'Enviat a proves' : 'Ja avisat/da';
    }

    public static function dispatch(array $input, string $secret, array $signature = ['Secretaria de PrisMa','Secretaria']): string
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
                return self::deliver($course,$type,$person,$deadline,$email,$channel,$signature);
            }
        }
        return 'stale';
    }

    /** Shared composer, signature, envelope and transport for normal and isolated QA pairs. */
    private static function prepareMailPair(array $course, string $type, array $person, string $deadline,
        string $email, ?string $qa, array $signature): array|string
    {
        $profile = MailConfig::readSmtpProfile('autentificacioSecretaria');
        if (!$profile) return 'profile';
        [$from,$password,$name] = $profile;
        require_once __DIR__.'/IntranetPrivateDependencies.php';
        try { [$subject,$body] = self::message($course,$type,$person,$deadline); }
        catch (InvalidArgumentException $e) { return 'stale'; }
        try {
            $body = IntranetPendingCourseMailComposer::signedHtml($body,$signature);
            $mails = [];
            $role = $type==='students' ? 'Alumne' : 'Tutor/a';
            $recipientName = trim($person['NOM'].' '.($person['COGNOMS']??''));
            foreach (['copy','notice'] as $part) {
                $mail = IntranetPrivateDependencies::newMailer();
                $mail->CharSet = 'UTF-8';
                $ready = $qa ? MailConfig::configureTpvIncidentQa($mail,$from,$password,$from,$qa)
                    : MailConfig::configure($mail,$from,$password,$from);
                $copy = $part==='copy';
                if (!$ready || !$mail->setFrom($from,$name)
                    || !$mail->addReplyTo($qa ?? ($copy ? $email : $from),$qa ? 'QA DEV' : ($copy ? $recipientName : $name))
                    || !$mail->addAddress($qa ?? ($copy ? 'resguard.secretaria@formacio.prisma.cat' : $email),
                        $qa ? 'QA DEV' : ($copy ? $name : $recipientName))) return 'blocked';
                $mail->Subject = ($qa ? '[DEV QA CUR013] '.($copy ? 'Resguard de Secretaria · ' : '').$role.' · ' : '').$subject;
                $mail->msgHTML($body);
                $mails[$part] = $mail;
            }
        } catch (Throwable $e) { return 'mailer'; }
        return $mails;
    }

    /** Fixed, one-shot QA cases. Call only from the authenticated CUR013
     * POST (WRITE + origin + CSRF). No enrolment IDs, data writes or natural channel. */
    public static function runQaVariant(string $case, array $signature): string
    {
        if (!in_array($case,['entity','response'],true) || self::channel()!=='qa') return 'blocked';
        $qa=MailConfig::tpvIncidentQaRecipient();
        if ($qa===null) return 'blocked';
        try {
            $dir=self::storageDirectory(rtrim(dirname(__DIR__),'/').'/private',false);
            // Separate namespace: cannot collide with the hashed real enrolment claims.
            $path=$dir.'/qa-variants-20261230-'.$case.'.state';
            $status=self::claimStatus([$path]);
            if ($status!=='') return $status;
            if (self::claimStatus([$path.'.copy'])!=='') return 'review';
        } catch (RuntimeException) { return 'storage'; }

        $date=new DateTimeImmutable('today',new DateTimeZone('Europe/Madrid'));
        $start=$date->modify('+14 days');
        $deadline=self::deadline($date->modify('+7 days')->format('Y-m-d'),'12:00');
        $label=$case==='entity' ? 'Pagament d’entitat' : 'Resposta prèvia';
        $course=['ANY'=>$start->format('Y'),'MES'=>$start->format('m'),'CURS'=>'QA-CUR013',
            'NOM_CURS'=>'PROVA FICTÍCIA CUR013 · '.$label,'DATAI'=>$start->format('Y-m-d')];
        $person=['NOM'=>'Persona fictícia','COGNOMS'=>'QA '.$label,'CORREU'=>'alumne-prova@example.invalid',
            'PAGAMENT'=>$case==='entity' ? '60.00' : '0','ENTITAT'=>$case==='entity' ? 'Entitat fictícia QA' : '',
            'legacy_response'=>$case==='response'];
        if (IntranetPendingCourseMailComposer::generalVariant('students',$person)!=='two') return 'stale';
        $mails=self::prepareMailPair($course,'students',$person,$deadline,$person['CORREU'],$qa,$signature);
        if (is_string($mails)) return $mails;
        try { self::storageDirectory(rtrim(dirname(__DIR__),'/').'/private',true); }
        catch (RuntimeException) { return 'storage'; }
        return self::once($path,static function() use ($path,$mails,$qa) {
            if (self::channel()!=='qa' || MailConfig::tpvIncidentQaRecipient()!==$qa) return 'blocked';
            $copy=self::once($path.'.copy',static fn()=>MailConfig::sendCur013($mails['copy'],$qa));
            if ($copy!=='sent') return $copy==='duplicate' ? 'review' : $copy;
            // Do not retry a partially accepted pair or switch mailbox mid-run.
            if (self::channel()!=='qa' || MailConfig::tpvIncidentQaRecipient()!==$qa) return 'review';
            return MailConfig::sendCur013($mails['notice'],$qa)==='sent' ? 'sent' : 'review';
        });
    }

    private static function deliver(array $course, string $type, array $person, string $deadline,
        string $email, string $channel, array $signature): string
    {
        $qa = $channel === 'qa' ? MailConfig::tpvIncidentQaRecipient() : null;
        if ($channel === 'qa' && !$qa) return 'blocked';
        try {
            // Previous confirmed or uncertain delivery takes precedence over a
            // subsequent outage of the profile or mailer.
            $paths = self::claimPaths($course,$type,$person);
            $status = self::claimStatus([$paths['canonical'],...$paths['legacy']]);
            if ($status !== '') return $status;
        } catch (RuntimeException) { return 'storage'; }
        $mails = self::prepareMailPair($course,$type,$person,$deadline,$email,$qa,$signature);
        if (is_string($mails)) return $mails;
        try { $paths = self::claimPaths($course,$type,$person,true); }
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
            $send = static function() use ($mails,$qa,$mark,$course,$person,$type,$channel,$paths) {
                if (self::channel() !== $channel) return 'blocked';
                // Recheck the approved edition and recipient after reserving, before SMTP.
                $fresh = PendingCourseNotices::read(new ConnexioWeb(),[$course['ANY'],$course['MES'],$course['CURS']]);
                $group = reset($fresh);
                $id = $type === 'students' ? $person['ID'] : $person['DNI'];
                if (count($fresh)!==1 || !empty($group['review']) || $group['course']!==$course
                    || ($group[$type][$id]??null)!==$person) return 'stale';
                // Old canonical/typed notice reservations are respected above.
                // New pairs reserve the resguard independently, then the notice.
                // A partially accepted pair is never retried automatically.
                $copy = self::once($paths['canonical'].'.copy',static fn()=>MailConfig::sendCur013($mails['copy'],$qa));
                if ($copy!=='sent') {
                    // A previously accepted copy with no complete pair needs reconciliation.
                    return $copy==='duplicate' ? 'review' : $copy;
                }
                $fresh = PendingCourseNotices::read(new ConnexioWeb(),[$course['ANY'],$course['MES'],$course['CURS']]);
                $group = reset($fresh);
                if (self::channel()!==$channel || count($fresh)!==1 || !empty($group['review'])
                    || $group['course']!==$course || ($group[$type][$id]??null)!==$person) return 'review';
                $result = MailConfig::sendCur013($mails['notice'],$qa);
                if ($result !== 'sent') return 'review';
                if (!$mark) return 'sent';
                // Do not mark an enrolment that changed edition or recipient during SMTP.
                $groups = PendingCourseNotices::read(new ConnexioWeb(),[$course['ANY'],$course['MES'],$course['CURS']]);
                $group = reset($groups);
                if (count($groups)!==1 || !empty($group['review']) || ($group[$type][$person['ID']] ?? null) !== $person) return 'review';
                return $mark->execute() && $mark->affected_rows === 1 ? 'sent' : 'review';
            };
            return self::once($paths['canonical'],static function() use ($paths,$send) {
                $previous = self::claimStatus($paths['legacy']);
                if ($previous !== '') return $previous;
                // Mirror the current legacy key when different, so a rollback
                // to the previous reader still sees its reservation.
                return $paths['raw'] === $paths['canonical']
                    ? $send()
                    : self::once($paths['raw'],$send);
            });
        } finally {
            if ($writer) $writer->desconectarBD();
        }
    }
}
