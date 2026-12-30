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
        if ($opening->format('Y-m-d') < $today->format('Y-m-d')) {
            throw new RuntimeException('PENDING_COURSE_MAIL_OPENING_DATE_PASSED', 409);
        }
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
        $mailSafe = $esc($recipient);
        // Composed from original sendMsgAvisCursosPendents() language; malformed
        // historical HTML and relative "demà" wording are normalized so that
        // the prepared draft cannot promise an already-passed opening date.
        $message = '<p>Benvolgut/da ' . $nameSafe . ',</p>'
            . '<p>Aquest ' . $weekdayOpen
            . ' tenim previst obrir l’apartat general dels cursos que comencen el '
            . '<strong>' . $esc($startLong) . '</strong>.</p>'
            . '<p>Atès el baix nombre de participants en l’edició del curs '
            . '<strong style="color:#496baa">' . $titleSafe . '</strong> a què t’has matriculat, '
            . 'no et podem garantir que aquesta es pugui realitzar. '
            . 'Tot i això, les inscripcions segueixen obertes, de manera que encara '
            . 'es poden anar afegint companys al curs.</p>'
            . '<p>Ens posem en contacte amb tu a través del correu electrònic '
            . '<a href="mailto:' . $mailSafe . '">' . $mailSafe . '</a> '
            . 'per demanar-te que ens confirmis si estàs interessat/da a fer el curs, '
            . 'per tal de tenir-te en compte a l’hora de formar el grup.</p>'
            . '<p>Esperem que et puguem informar abans de l’obertura de l’aula '
            . 'si el curs tira endavant; en cas contrari, contactarem amb tu per correu electrònic.</p>';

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

    private static function dateLong(DateTimeImmutable $date): string
    {
        return (int) $date->format('j') . ' de '
            . self::MONTHS[(int) $date->format('n')] . ' de ' . $date->format('Y');
    }
}
