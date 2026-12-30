<?php
declare(strict_types=1);

/**
 * The body of the ORIGINAL individual "curs pendent de començar" reminder.
 * All personal/edition details are loaded from WEB in a private controller.
 * No email is delivered and no payment URL is invented here.
 */
final class IntranetPendingCourseMailComposer
{
    private const DAYS = [
        1 => 'dilluns', 2 => 'dimarts', 3 => 'dimecres', 4 => 'dijous',
        5 => 'divendres', 6 => 'dissabte', 7 => 'diumenge',
    ];
    private const MONTHS = [
        1 => 'gener', 2 => 'febrer', 3 => 'març', 4 => 'abril',
        5 => 'maig', 6 => 'juny', 7 => 'juliol', 8 => 'agost',
        9 => 'setembre', 10 => 'octubre', 11 => 'novembre', 12 => 'desembre',
    ];

    public static function composeIndividual(array $row, ?DateTimeImmutable $now = null): array
    {
        $id = $row['ID'] ?? null;
        if ((!is_int($id) && !is_string($id))
            || preg_match('/^[1-9][0-9]{0,9}$/D', (string) $id) !== 1
            || (float) $id > 2147483647) {
            throw new RuntimeException('PENDING_COURSE_MAIL_INVALID_ENROLLMENT', 422);
        }
        $course = (string) ($row['CURS'] ?? '');
        if (($row['ESTAT'] ?? null) !== 'P'
            || (string) ($row['INSC CURS'] ?? '') !== '0'
            || !in_array($row['correu_pendent_inici'] ?? null, [null, '', '0', 0], true)
            || preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]{0,31}$/D', $course) !== 1
            || str_contains($course, '0')) {
            throw new RuntimeException('PENDING_COURSE_MAIL_NOT_ELIGIBLE', 409);
        }
        $recipient = trim((string) ($row['CORREU'] ?? ''));
        if (strlen($recipient) > 254 || filter_var($recipient, FILTER_VALIDATE_EMAIL) === false
            || preg_match('/[\r\n]/', $recipient) === 1) {
            throw new RuntimeException('PENDING_COURSE_MAIL_RECIPIENT_INVALID', 422);
        }
        $name = trim((string) ($row['NOM'] ?? ''));
        $title = trim((string) ($row['NOM_CURS'] ?? ''));
        $month = trim((string) ($row['MES'] ?? ''));
        $year = (string) ($row['ANY'] ?? '');
        if ($name === '' || strlen($name) > 200
            || $title === '' || strlen($title) > 350
            || preg_match('/^20[0-9]{2}$/D', $year) !== 1
            || preg_match('/^(0?[1-9]|1[0-2])$/D', $month) !== 1
            || preg_match('/[\r\n]/', $title) === 1) {
            throw new RuntimeException('PENDING_COURSE_MAIL_EDITION_INVALID', 422);
        }

        $startString = (string) ($row['DATAI'] ?? '');
        if (preg_match('/^([0-9]{4}-[0-9]{2}-[0-9]{2})(?:[ T][0-9]{2}:[0-9]{2}:[0-9]{2})?$/D',
            $startString, $matches) !== 1) {
            throw new RuntimeException('PENDING_COURSE_MAIL_DATE_INVALID', 422);
        }
        $timezone = new DateTimeZone('Europe/Madrid');
        $start = DateTimeImmutable::createFromFormat('!Y-m-d', $matches[1], $timezone);
        if (!$start || $start->format('Y-m-d') !== $matches[1]) {
            throw new RuntimeException('PENDING_COURSE_MAIL_DATE_INVALID', 422);
        }
        $offset = in_array((int) $start->format('N'), [1, 2], true) ? 4 : 2;
        $opening = $start->modify('-' . $offset . ' days');
        $today = ($now ?? new DateTimeImmutable('now', $timezone))->setTimezone($timezone);
        $openingPassed = $opening->format('Y-m-d') < $today->format('Y-m-d');
        $startLong = self::dateLong($start);
        $weekdayOpen = self::DAYS[(int) $opening->format('N')];
        $esc = static fn(string $value): string => htmlspecialchars(
            $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'
        );
        $subject = 'Curs ' . $title . ' pendent de començar (' . $month . '/' . $year . ')';
        if (strlen($subject) > 490) {
            throw new RuntimeException('PENDING_COURSE_MAIL_SUBJECT_TOO_LONG', 422);
        }
        $nameSafe = $esc($name);
        $titleSafe = $esc($title);
        // Composed from original sendMsgAvisCursosPendents() language; malformed
        // historical HTML and relative "demà" wording are normalized so that
        // retain the action for pending editions even after the opening date, without promising a past date.
        $message = '<p>Benvolgut/da ' . $nameSafe . ',</p>'
            . ($openingPassed
                ? '<p>El dia ' . $esc(self::dateLong($opening)) . ' teníem previst obrir l’apartat general dels cursos amb inici previst ' . self::article($start)
                : '<p>Aquest ' . $weekdayOpen . ' tenim previst obrir l’apartat general dels cursos que comencen ' . self::article($start))
            . '<strong>' . $esc($startLong) . '</strong>.</p>'
            . '<p>Atès el baix nombre de participants en l’edició del curs '
            . '<strong style="color:#496baa">' . $titleSafe . '</strong> a què t’has matriculat, '
            . 'no et podem garantir que aquesta es pugui realitzar. '
            . 'Tot i això, les inscripcions segueixen obertes, de manera que encara '
            . 'es poden anar afegint companys al curs.</p>'
            . '<p><strong>Ens posem en contacte amb tu a través del correu electrònic '
            . self::mailLink($recipient) . ' '
            . 'per demanar-te que ens confirmis si estàs interessat/da a fer el curs, '
            . 'per tal de tenir-te en compte a l’hora de formar el grup.</strong></p>'
            . ($openingPassed
                ? '<p>Tan aviat com tinguem una decisió, t’informarem per correu electrònic de si el curs tira endavant.</p>'
                : '<p>Esperem que ' . ($today->modify('+1 day')->format('Y-m-d') < $opening->format('Y-m-d')
                    ? 'entre demà i ' . $weekdayOpen : 'com a màxim el dia ' . $esc(self::dateLong($opening)))
                    . ' et puguem informar que el curs tira endavant; en cas contrari, contactarem amb tu via correu electrònic.</p>');

        // This is an ORIGINAL-course-reminder body and does not include
        // payment methods, links, the footer, or an SMTP delivery claim.
        return [
            'id_insc' => (int) $id,
            'recipient' => $recipient,
            'subject' => $subject,
            'body_html' => $message,
            'body_text' => html_entity_decode(
                str_replace(['</p>', '<p>'], ["\n\n", ''], strip_tags($message, '<p>')),
                ENT_QUOTES | ENT_HTML5, 'UTF-8'
            ),
            'course' => $course,
            'edition_month' => $month,
            'edition_year' => $year,
            'opening_date' => $opening->format('Y-m-d'),
            'source' => 'LEGACY_PENDING_COURSE_WEB',
            'email_sent' => false,
        ];
    }

    /** Original saveObservacionsInscripcio acknowledgement, independent
     * of the reminder flag. A past opening cannot be promised again. */
    public static function composeResponse(array $row, ?DateTimeImmutable $now=null): array
    {
        $id=(int)($row['ID']??0);
        $title=trim((string)($row['NOM_CURS']??''));
        $name=trim((string)($row['NOM']??''));
        $email=trim((string)($row['CORREU']??''));
        $code=(string)($row['CURS']??'');
        $year=(string)($row['ANY']??''); $month=(string)($row['MES']??'');
        if ($id<1 || ($row['ESTAT']??null)!=='P' || (string)($row['INSC CURS']??'')!=='0'
            || !preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]{0,31}$/D',$code) || str_contains($code,'0')
            || !preg_match('/^20[0-9]{2}$/D',$year) || !preg_match('/^(0?[1-9]|1[0-2])$/D',$month)
            || $name==='' || $title==='' || strlen($title)>350 || preg_match('/[\x00-\x1f\x7f]/',$title)
            || strlen($email)>254 || !filter_var($email,FILTER_VALIDATE_EMAIL)) {
            throw new RuntimeException('RESPONSE_MAIL_SCOPE',409);
        }
        foreach (['A_PAGAR','PAGAMENT'] as $field) {
            $value=$row[$field]??null;
            if ($value!==null && $value!=='' && (!is_numeric($value) || !is_finite((float)$value) || (float)$value<0)) {
                throw new RuntimeException('RESPONSE_MAIL_PAYMENT_REVIEW',422);
            }
        }
        $zone=new DateTimeZone('Europe/Madrid');
        if (!preg_match('/^([0-9]{4}-[0-9]{2}-[0-9]{2})(?:[ T][0-9]{2}:[0-9]{2}:[0-9]{2})?$/D',(string)($row['DATAI']??''),$matches)
            || !($start=DateTimeImmutable::createFromFormat('!Y-m-d',$matches[1],$zone)) || $start->format('Y-m-d')!==$matches[1]) {
            throw new RuntimeException('RESPONSE_MAIL_DATE',422);
        }
        $open=$start->modify(in_array((int)$start->format('N'),[1,2],true)?'-4 days':'-2 days');
        $today=($now??new DateTimeImmutable('now',$zone))->setTimezone($zone)->format('Y-m-d');
        $when=$open->format('Y-m-d')>$today ? 'Entre avui i '.self::DAYS[(int)$open->format('N')]
            : ($open->format('Y-m-d')===$today?'Avui':'Tan aviat com tinguem una decisió,');
        $pending=(float)$row['A_PAGAR']>(float)$row['PAGAMENT'];
        $subject='Resposta enregistrada | Curs pendent de començar ('.$title.')';
        $body='<p>Benvolgut/da '.self::escape($name).',</p>'
            ."<p>T’informem que hem rebut la teva resposta conforme estàs interessat/da en fer el curs "
            .'<strong style="color:#496baa">'.self::escape($title).'</strong>.</p>'
            .'<p>'.$when.' ens posarem en contacte amb tu a través del correu electrònic '
            .self::mailLink($email).' per confirmar-te si el curs tira endavant o no.</p>'
            .($pending?"<p>Pots esperar a la confirmació per fer l'ingrés.</p>":'')
            .'<p>Salutacions ben cordials,</p>';
        return ['id_insc'=>$id,'course'=>$code,'edition_year'=>$year,'edition_month'=>$month,'recipient'=>$email,
            'subject'=>$subject,'body_html'=>$body,'pending_payment'=>$pending];
    }

    /** One authoritative classification for the review UI and actual template. */
    public static function generalVariant(string $type, array $person): string
    {
        if ($type === 'tutors') return 'tutor';
        if ($type !== 'students') throw new InvalidArgumentException('CUR013_MESSAGE_DATA',422);
        $entity = trim((string)($person['ENTITAT']??''));
        $amount = $person['PAGAMENT']??null;
        if ($amount!==null && $amount!=='' && (!is_numeric($amount) || (float)$amount<0 || !is_finite((float)$amount))) {
            throw new InvalidArgumentException('CUR013_MESSAGE_PAYMENT',422);
        }
        if ($entity !== '') return 'two';
        if ((float)$amount > 0) return 'three';
        if (!is_bool($person['legacy_response']??null)) throw new InvalidArgumentException('CUR013_OBSERVATIONS_REVIEW',422);
        return $person['legacy_response'] ? 'two' : 'interest';
    }

    /** Original general notices (student variants and tutor). The selected
     * deadline replaces the old relative deadline so the confirmation is truthful. */
    public static function composeGeneral(array $course, string $type, array $person, string $deadline): array
    {
        $title = trim((string)$course['NOM_CURS']);
        $month = (string)$course['MES'];
        $year = (string)$course['ANY'];
        $name = trim((string)$person['NOM']);
        $email = trim((string)$person['CORREU']);
        $zone = new DateTimeZone('Europe/Madrid');
        if (!preg_match('/^([0-9]{4}-[0-9]{2}-[0-9]{2})(?:[ T][0-9]{2}:[0-9]{2}:[0-9]{2})?$/D',
            (string)($course['DATAI']??''),$matches)) throw new InvalidArgumentException('CUR013_MESSAGE_DATA',422);
        $raw = $matches[1];
        $start = DateTimeImmutable::createFromFormat('!Y-m-d',$raw,$zone);
        $limit = DateTimeImmutable::createFromFormat('!d/m/Y H:i',str_replace(' a les ',' ',$deadline),$zone);
        if (!in_array($type,['students','tutors'],true) || $title==='' || $name===''
            || preg_match('/[\x00-\x1f\x7f]/',$title)
            || !filter_var($email,FILTER_VALIDATE_EMAIL)
            || !preg_match('/^20[0-9]{2}$/D',$year) || !preg_match('/^(0?[1-9]|1[0-2])$/D',$month)
            || !$start || $start->format('Y-m-d')!==$raw
            || !$limit || $limit->format('d/m/Y').' a les '.$limit->format('H:i')!==$deadline) {
            throw new InvalidArgumentException('CUR013_MESSAGE_DATA',422);
        }
        $variant = self::generalVariant($type,$person);
        $subject = 'Curs '.$title.' pendent de començar ('.$month.'/'.$year.')';
        if (strlen($subject)>490) throw new InvalidArgumentException('CUR013_MESSAGE_DATA',422);
        $courseName = '<strong style="color:#496baa">'.self::escape($title).'</strong>';
        $greeting = '<p>'.($type==='tutors'?'Hola ':'Benvolgut/da ').self::escape($name).',</p>';
        // Keep the original Date typography and the legacy hour labels (8h…18h)
        // in the actual email, while retaining validated HH:MM for the POST.
        $legacyDateText = static fn(DateTimeImmutable $date): string =>
            str_replace('’', "'", self::dateLong($date));
        $legacyArticle = static fn(DateTimeImmutable $date): string =>
            str_replace('’', "'", self::article($date));
        $monthName = str_replace('’', "'", self::monthArticle((int)$month));
        $startText = $legacyArticle($start).'<strong>'.self::escape($legacyDateText($start)).'</strong>';
        $hourLabel = $limit->format('i') === '00' ? $limit->format('G').'h' : $limit->format('H:i');
        $limitText = $legacyArticle($limit).'<strong>'.self::escape($legacyDateText($limit)).'</strong> a les '.$hourLabel;
        $untilText = str_starts_with($limitText,'el ') ? 'al '.substr($limitText,3) : 'a '.$limitText;
        $closing = '<p>Moltes gràcies per endavant, i estem en contacte.</p>';
        if ($variant==='tutor') {
            return [$subject,$greeting
                .'<p>Avui teníem previst obrir l\'apartat general de l\'edició '.$monthName.' del curs '.$courseName
                .', però estem a l\'espera de més inscripcions i que les persones que encara no han fet el pagament ens confirmin si realitzaran el curs. '
                .'A partir de llavors valorarem si tira endavant o hem d’anul·lar l’edició.</p>'
                .'<p>Esperem com a màxim fins '.$untilText.' per decidir si comencem el curs</p>'.$closing];
        }
        $paid = $variant === 'three';
        if ($variant === 'interest') {
            return [$subject,$greeting
                .'<p>Avui tenim previst obrir l\'apartat general dels cursos que comencen '.$startText
                .', però atès el baix nombre de participants en l’edició del curs, no et podem garantir que aquesta es pugui realitzar. '
                .'Tot i això, les inscripcions continuen obertes, de manera que encara es poden anar afegint companys al curs.</p>'
                .'<p>Ens tornem a posar en contacte amb tu a través del correu electrònic '.self::mailLink($email)
                .' per demanar-te que <strong>ens confirmis si estàs interessat/da a fer el curs</strong> '.$courseName
                .' al qual t\'has matriculat, per tal de tenir-te en compte a l’hora de formar el grup.</p>'
                .'<p>Esperem que com a màxim '.$limitText.' et puguem informar que el curs tira endavant; en cas contrari, contactarem amb tu per via correu electrònic.</p>'.$closing];
        }
        $li = '<li style="margin-top:8px;line-height:24px">';
        return [$subject,$greeting
            .'<p>Avui teníem previst obrir l\'apartat general de l\'edició '.$monthName.' del curs '.$courseName
            .' a la què t\'has inscrit, però estem a l\'espera que les persones que encara no han fet el pagament ens confirmin si realitzaran el curs. '
            .'A partir de llavors valorarem si tira endavant o hem d’anul·lar l’edició.</p>'
            .'<p>Esperem com a màxim fins '.$untilText.' per decidir si comencem el curs; en cas negatiu, contactarem amb tu a través del correu electrònic '
            .self::mailLink($email).' per a oferir-te '.($paid?'TRES':'DUES').' possibilitats:</p>'
            .'<ol style="margin-bottom:20px;margin-left:30px;padding:0">'
            .$li.'Canviar la teva inscripció a un altre curs que comenci '.$startText.'.</li>'
            .$li.'Posposar la inscripció a la convocatòria d\'un altre mes.</li>'
            .($paid?$li.'Recuperar el que has pagat.</li>':'').'</ol>'.$closing];
    }

    /** Pure signing: no SMTP construction or connection. */
    public static function signatureFor(Usuari $user): array
    {
        return [trim($user->getNom()->get().' '.$user->getCognom()->get()),trim($user->getDepart()->get())];
    }

    public static function signedHtml(string $body, array $signature): string
    {
        require_once __DIR__.'/Text.php';
        require_once __DIR__.'/MailSMTPComvive.php';
        return $body.MailSMTPComvive::signatura(self::escape($signature[0]),self::escape($signature[1]))->get();
    }

    private static function escape(string $value): string
    {
        return htmlspecialchars($value,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
    }

    private static function mailLink(string $email): string
    {
        $at = strrpos($email,'@');
        $href = self::escape(rawurlencode(substr($email,0,$at)).substr($email,$at));
        $safe = self::escape($email);
        return '<a href="mailto:'.$href.'" style="font-weight:bold;text-decoration:none;color:#496baa">'.$safe.'</a>';
    }

    private static function article(DateTimeImmutable $date): string
    {
        return in_array((int)$date->format('j'),[1,11],true) ? 'l’' : 'el ';
    }

    private static function monthArticle(int $month): string
    {
        return (in_array($month,[4,8,10],true) ? 'd’' : 'de ').self::MONTHS[$month];
    }

    private static function dateLong(DateTimeImmutable $date): string
    {
        return (int)$date->format('j').' '.self::monthArticle((int)$date->format('n')).' del '.$date->format('Y');
    }
}
