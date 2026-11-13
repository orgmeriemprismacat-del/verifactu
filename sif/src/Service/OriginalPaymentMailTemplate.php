<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

/**
 * Payment-confirmation wording and PrisMa branding retained from:
 * original/web/realitzaPagamentAutomatic.php
 * original/web/realitzaPagamentPackAutomatic.php
 * original/web/realitzaPagamentGrupAutomatic.php
 * original/web/MailSMTPComvive.php
 *
 * Only confirmed SIF payment/outbox fields may enter this template. In
 * particular, current enrollment dates, campus credentials, discounts and
 * fiscal receiver names must not be invented from mutable WEB state.
 *
 * The original wording/layout is restored while the existing fiscal PDF
 * attachment is supplied by the worker separately (not forged in HTML).
 */
final class OriginalPaymentMailTemplate
{
    /**
     * @return array{subject:string,html:string,text:string}
     */
    public static function course(array $payload, string $recipientName): array
    {
        $course = self::plain($payload['course_title'] ?? null);
        $order = self::plain($payload['ds_order'] ?? null);
        $amount = self::plain($payload['payment_amount'] ?? null);
        $number = self::plain($payload['num_visible'] ?? null);
        $status = $payload['payment_status'] ?? null;
        if ($course === '' || $order === '' || $amount === '' || $number === ''
            || !in_array($status, ['PAID', 'PARTIALLY_PAID'], true)) {
            throw new \InvalidArgumentException('Original course mail requires frozen confirmed payment fields');
        }
        $usoc = ($payload['source_type'] ?? '') === 'USOC_ALUMNE';
        if ($usoc) UsocStudentPaymentNoticeVerifier::assertPayload($payload);
        $academic = self::academic($payload);
        $dates = self::period($academic);
        $whenText = $dates === null ? '' :
            ' que es realitza del dia ' . $dates[0] . ' al dia ' . $dates[1];
        $whenHtml = $dates === null ? '' :
            ' que es realitza del dia <strong>' . self::esc($dates[0])
            . '</strong> al dia <strong>' . self::esc($dates[1]) . '</strong>';

        $textIntro = 'Hem rebut correctament el pagament de la matrícula del curs «'
            . $course . '»' . $whenText . '.';
        $htmlIntro = 'Hem rebut correctament el pagament de la matrícula del curs '
            . '<strong style="color:#496baa">' . self::esc($course)
            . '</strong>' . $whenHtml . '.';
        $balance = $usoc
            ? 'La teva quota d’alumne de 10,00 € ha quedat pagada. Aquest rebut no acredita el pagament de la quota de l’entitat USOC ni la liquidació total del curs.'
            : ($status === 'PAID'
                ? 'Després d’aquest cobrament, la matrícula del curs ha quedat pagada en la seva totalitat.'
                : 'Després d’aquest cobrament, queda pendent de pagar '
                    . self::plain($payload['remaining_after'] ?? null) . ' €'
                    . (self::plain($payload['contract_total'] ?? null) !== ''
                        ? ' dels ' . self::plain($payload['contract_total']) . ' € de matrícula.'
                        : ' de matrícula.'));
        $details = [
            'N. de comanda' => $order,
            'Concepte' => 'Matrícula del curs ' . $course,
            'Import' => $amount . ' €',
            'Resultat' => 'Acceptat',
            'Factura' => $number,
        ];
        return self::build(
            'Confirmació matrícula ' . $course . ' | ' . $order,
            $recipientName, $htmlIntro, $textIntro,
            $details, $balance,
            '<p>Si és el teu primer curs amb nosaltres, rebràs les indicacions '
                . 'd’accés al campus virtual pels canals habituals. '
                . 'Si ja tens usuari, continua utilitzant les teves credencials. '
                . 'Si no les recordes, pots '
                . '<a href="https://campus.prisma.cat/login/forgot_password.php">'
                . 'recuperar la contrasenya</a>.</p>',
            "Si és el teu primer curs amb nosaltres, rebràs les indicacions d’accés al campus virtual."
                . "\nSi ja tens usuari, pots recuperar la contrasenya a "
                . "https://campus.prisma.cat/login/forgot_password.php.",
            'T’adjuntem la factura corresponent a aquest cobrament.',
            'T’adjuntem la factura corresponent a aquest cobrament.'
        );
    }


    /** @return array{subject:string,html:string,text:string} */
    public static function pack(array $payload, string $recipientName, string $amount, array $visibleInvoices): array
    {
        $title = self::plain($payload['pack_title'] ?? null);
        $order = self::plain($payload['ds_order'] ?? null);
        $amount = self::plain($amount);
        if ($title === '' || $order === '' || $amount === '') {
            throw new \InvalidArgumentException('Original pack mail requires confirmed receipt fields');
        }
        $academic = self::academic($payload);
        $courses = $academic['courses'] ?? [];
        if (!is_array($courses) || !array_is_list($courses) || count($courses) > 100) {
            throw new \InvalidArgumentException('Invalid frozen pack course list');
        }
        $courseHtml = '';
        $courseText = '';
        if ($courses !== []) {
            $courseHtml = '<ul style="list-style:square;margin:0 0 20px 28px;padding:0;">';
            $lines = [];
            foreach ($courses as $item) {
                if (!is_array($item)) {
                    throw new \InvalidArgumentException('Invalid frozen pack course');
                }
                $name = self::plain($item['title'] ?? null);
                if ($name === '') {
                    throw new \InvalidArgumentException('Missing frozen pack course title');
                }
                $period = self::period($item);
                $datesText = $period === null ? '' :
                    ' — del ' . $period[0] . ' al ' . $period[1];
                $courseHtml .= '<li style="margin-top:8px;line-height:24px;"><strong>'
                    . self::esc($name) . '</strong>'
                    . ($period === null ? '' : ' — del <strong>' . self::esc($period[0])
                        . '</strong> al <strong>' . self::esc($period[1]) . '</strong>')
                    . '</li>';
                $lines[] = '• ' . $name . $datesText;
            }
            $courseHtml .= '</ul>';
            $courseText = implode("\n", $lines);
        }
        $details = [
            'N. de comanda' => $order,
            'Concepte' => 'Matrícula del pack ' . $title,
            'Import' => $amount . ' €',
            'Resultat' => 'Acceptat',
        ];
        $numberList = array_values(array_filter(array_map(self::plain(...), $visibleInvoices)));
        if ($numberList !== []) $details['Factures relacionades'] = implode(', ', $numberList);
        return self::build(
            'Confirmació matrícula ' . $title . ' | ' . $order,
            $recipientName,
            'Hem rebut correctament el pagament de la matrícula del '
                . '<em>pack</em> <strong style="color:#496baa">'
                . self::esc($title) . '</strong>'
                . ($courses === [] ? '.' : ', que consta dels cursos següents:'),
            'Hem rebut correctament el pagament de la matrícula del pack «'
                . $title . '»'
                . ($courses === [] ? '.' : ', que consta dels cursos següents:'),
            $details,
            'Aquest rebut correspon al cobrament confirmat del pack. '
                . 'Si has fraccionat el pagament, els imports pendents es gestionaran '
                . 'segons les condicions de la matrícula.',
            '<p>Per accedir als cursos del pack, utilitza les dades habituals '
                . 'del <a href="https://campus.prisma.cat/">campus virtual</a>. '
                . 'Si és la primera vegada que estudies amb nosaltres, rebràs '
                . 'les indicacions d’accés corresponents.</p>',
            'Per accedir als cursos del pack, utilitza les dades habituals '
                . 'del campus virtual. Si és la primera vegada, rebràs '
                . 'les indicacions d’accés corresponents.',
            $numberList === [] ? '' : 'Les factures adjuntes corresponen exclusivament '
                . 'als documents fiscals autoritzats per a aquest destinatari.',
            $numberList === [] ? '' : 'Les factures adjuntes corresponen exclusivament '
                . 'als documents fiscals autoritzats per a aquest destinatari.',
            $courseHtml, $courseText
        );
    }


    /** @return array{subject:string,html:string,text:string} */
    public static function group(array $payload, string $recipientName): array
    {
        $order = self::plain($payload['ds_order'] ?? null);
        $amount = self::plain($payload['receipt_amount'] ?? null);
        if ($order === '' || $amount === '') {
            throw new \InvalidArgumentException('Original group mail requires confirmed receipt fields');
        }
        $academic = self::academic($payload);
        $title = self::plain($academic['course_title'] ?? null);
        $dates = self::period($academic);
        $whenText = $dates === null ? '' :
            ' que es realitza del dia ' . $dates[0] . ' al dia ' . $dates[1];
        $whenHtml = $dates === null ? '' :
            ' que es realitza del dia <strong>' . self::esc($dates[0])
            . '</strong> al dia <strong>' . self::esc($dates[1]) . '</strong>';
        $introHtml = $title === ''
            ? 'Hem rebut correctament el pagament de la matrícula del '
                . '<strong style="color:#496baa">grup</strong>.'
            : 'Hem rebut correctament el pagament de la matrícula del curs '
                . '<strong style="color:#496baa">' . self::esc($title)
                . '</strong>' . $whenHtml . '.';
        $introText = $title === ''
            ? 'Hem rebut correctament el pagament de la matrícula del grup.'
            : 'Hem rebut correctament el pagament de la matrícula del curs «'
                . $title . '»' . $whenText . '.';
        $details = [
            'N. de comanda' => $order,
            'Concepte' => $title === '' ? 'Pagament de matrícula de grup'
                : 'Matrícula del curs ' . $title . ' (grup)',
            'Import' => $amount . ' €',
            'Resultat' => 'Acceptat',
        ];
        return self::build(
            'Confirmació matrícula ' . ($title === '' ? 'grup' : $title) . ' | ' . $order,
            $recipientName, $introHtml, $introText,
            $details,
            'Aquest missatge confirma el cobrament registrat, però no acredita '
                . 'necessàriament la liquidació de tot el deute del grup.',
            '<p>Les factures individuals dels participants es mantenen '
                . 'disponibles únicament als canals fiscals autoritzats.</p>',
            'Les factures individuals dels participants es consulten '
                . 'únicament als canals fiscals autoritzats.',
            '', ''
        );
    }


    /**
     * @param array<string,string> $details
     * @return array{subject:string,html:string,text:string}
     */
    private static function build(
        string $subject,
        string $recipientName,
        string $introHtml,
        string $introText,
        array $details,
        string $balance,
        string $extraHtml,
        string $extraText,
        string $invoiceHtml,
        string $invoiceText,
        string $afterIntroHtml = '',
        string $afterIntroText = ''
    ): array {
        $name = self::plain($recipientName);
        $salutation = $name !== '' ? 'Benvolgut/da ' . $name . ',' : 'Benvolgut/da,';
        $detailsHtml = '<div style="background:#e8ecf5;border:1px solid #D7DEEE;'
            . 'border-radius:2px;padding:5px 25px;margin-bottom:20px;">';
        $detailText = [];
        foreach ($details as $label => $value) {
            $value = self::plain($value);
            if ($value === '') continue;
            $detailsHtml .= '<p><strong>' . self::esc($label) . ':</strong> '
                . self::esc($value) . '</p>';
            // Plain text deliberately uses EUR so mail readers without HTML
            // and existing receipt tests agree on the currency.
            $detailText[] = $label . ': ' . str_replace(' €', ' EUR', $value);
        }
        $detailsHtml .= '</div>';
        $html = '<!doctype html><html lang="ca"><body>'
            . '<div style="font:15px/1.6 Arial,Helvetica,sans-serif;color:#30343b;">'
            . '<p>' . self::esc($salutation) . '</p>'
            . '<p>' . $introHtml . '</p>'
            . $afterIntroHtml
            . $detailsHtml
            . '<p>' . self::esc($balance) . '</p>'
            . $extraHtml
            . ($invoiceHtml === '' ? '' : '<p>' . self::esc($invoiceHtml) . '</p>')
            . '<p>Per a qualsevol consulta, no dubtis a posar-te en contacte '
                . 'amb nosaltres.</p>'
            . '<p style="margin:0 0 4px 0;">Salutacions ben cordials,</p>'
            . self::signature()
            . '</div></body></html>';
        $text = $salutation . "\n\n" . $introText
            . ($afterIntroText === '' ? '' : "\n\n" . $afterIntroText)
            . "\n\n" . implode("\n", $detailText)
            . "\n\n" . $balance . "\n\n" . $extraText
            . ($invoiceText === '' ? '' : "\n\n" . $invoiceText)
            . "\n\nPer a qualsevol consulta, no dubtis a posar-te en contacte amb nosaltres."
            . "\n\nSalutacions ben cordials,\n"
            . "Departament de Formació\n"
            . "Associació per al Desenvolupament Infantil i Familiar PrisMa\n"
            . "972 21 75 65 - 678 12 36 87\nhttps://www.prisma.cat\n";
        return ['subject' => $subject, 'html' => $html, 'text' => $text];
    }

    /** @return array<string,mixed> */
    private static function academic(array $payload): array
    {
        $raw = $payload['mail_details'] ?? [];
        if (!is_array($raw)) {
            throw new \InvalidArgumentException('Frozen payment academic details malformed');
        }
        return $raw;
    }

    /** @return array{string,string}|null */
    private static function period(array $source): ?array
    {
        $start = self::longDate($source['start_date'] ?? null);
        $end = self::longDate($source['end_date'] ?? null);
        return $start !== '' && $end !== '' ? [$start, $end] : null;
    }

    private static function longDate(mixed $value): string
    {
        if ($value === null) return '';
        if (!is_string($value)
            || preg_match('/^([0-9]{4})-([0-9]{2})-([0-9]{2})$/D', $value, $match) !== 1
            || !checkdate((int) $match[2], (int) $match[3], (int) $match[1])) {
            throw new \InvalidArgumentException('Invalid frozen academic date in payment mail');
        }
        $month = (int) $match[2];
        $months = [
            1 => 'gener', 2 => 'febrer', 3 => 'març', 4 => 'abril',
            5 => 'maig', 6 => 'juny', 7 => 'juliol', 8 => 'agost',
            9 => 'setembre', 10 => 'octubre', 11 => 'novembre', 12 => 'desembre',
        ];
        $name = $months[$month];
        return (int) $match[3] . ' '
            . (in_array($month, [4, 8, 10], true) ? 'd’' : 'de ')
            . $name . ' de ' . $match[1];
    }

    /**
     * Same corporate signature as the WEB/checkout MailSMTPComvive original.
     * The full body and this contact block inherit one font and line-height;
     * only the legal paragraph deliberately uses the original small print.
     * The five icons are the real Prisma PNG assets, not word-only links.
     */
    private static function signature(): string
    {
        return '<div style="margin:0;padding:0;text-align:left;">'
            . 'Departament de Formació<br>'
            . 'Associació per al Desenvolupament Infantil i Familiar PrisMa<br>'
            . '972 21 75 65 - 678 12 36 87<br>'
            . '<a href="https://www.prisma.cat" '
            . 'style="color:#496baa;text-decoration:none;font-size:16px;">'
            . 'www.prisma.cat</a>'
            . '<div style="padding-top:6px;padding-bottom:6px;'
            . 'border-bottom:1px solid #7a7a7b;max-width:352px;'
            . 'text-align:left;">'
            . self::socialIcon(
                'Instagram', 'instagram',
                'https://www.instagram.com/prisma.educacio/'
            )
            . self::socialIcon(
                'YouTube', 'youtube',
                'https://www.youtube.com/channel/UCy5M8DYXgHm5IjI4MIUCXqg'
            )
            . self::socialIcon(
                'Facebook', 'facebook',
                'https://www.facebook.com/PrisMaFormacio'
            )
            . self::socialIcon(
                'X', 'x', 'https://x.com/PrisMaFormacio'
            )
            . self::socialIcon(
                'TikTok', 'tiktok',
                'https://www.tiktok.com/@prisma.educacio'
            )
            . '</div>'
            . '<p style="font-size:10px;line-height:1.5;'
            . 'text-align:justify;margin:8px 0 0 0;">'
            . 'Aquest missatge es dirigeix exclusivament al seu destinatari; '
            . 'si no és així, et preguem que ens ho comuniquis i l’esborris. '
            . 'La informació tractada pot ser confidencial i no està permesa '
            . 'la seva comunicació, reproducció o distribució. '
            . 'De conformitat amb el que disposa la normativa vigent en '
            . 'protecció de dades (<em>RGPD</em> i <em>LOPD</em>), '
            . 'les teves dades personals estan incorporades als nostres fitxers '
            . 'amb la finalitat de dur a terme correctament les gestions '
            . 'acadèmiques i administratives i mantenir el contacte amb tu '
            . 'per via correu electrònic. '
            . 'En qualsevol moment pots exercir els teus drets d’accés, '
            . 'rectificació, cancel·lació i oposició escrivint a '
            . 'l’Associació per al Desenvolupament Infantil i Familiar PrisMa '
            . 'a atencio.usuari@prisma.cat. '
            . 'Consulta l’<a href="https://www.prisma.cat/avis-legal" '
            . 'style="color:#496baa;">Avís legal</a> '
            . 'per a més informació.</p></div>';
    }

    /** Only code-owned, literal icons and destinations may reach this helper. */
    private static function socialIcon(
        string $label, string $imageName, string $link
    ): string {
        return '<a href="' . self::esc($link) . '" title="'
            . self::esc($label) . '" target="_blank" '
            . 'style="display:inline-block;vertical-align:middle;'
            . 'text-decoration:none;margin-right:6px;">'
            . '<img src="https://www.prisma.cat/img/social/firma/'
            . self::esc($imageName) . '.png" alt="' . self::esc($label)
            . '" border="0" height="28" '
            . 'style="height:28px;max-height:28px;border:0;'
            . 'display:inline-block;vertical-align:middle;">'
            . '</a>';
    }

    private static function plain(mixed $value): string
    {
        if (!is_string($value) && !is_int($value)) return '';
        $text = trim((string) $value);
        if (strlen($text) > 500 || preg_match('/[\x00-\x1F\x7F]/', $text) === 1) {
            throw new \InvalidArgumentException('Invalid confirmed payment mail field');
        }
        return $text;
    }

    private static function esc(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
