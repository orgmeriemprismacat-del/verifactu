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

        $textIntro = 'Hem rebut correctament el pagament de la matrícula del curs «'
            . $course . '».';
        $htmlIntro = 'Hem rebut correctament el pagament de la matrícula del curs '
            . '<strong style="color:#496baa">' . self::esc($course) . '</strong>.';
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
                . self::esc($title) . '</strong>.',
            'Hem rebut correctament el pagament de la matrícula del pack «'
                . $title . '».',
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
                . 'als documents fiscals autoritzats per a aquest destinatari.'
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
        $details = [
            'N. de comanda' => $order,
            'Concepte' => 'Pagament de matrícula de grup',
            'Import' => $amount . ' €',
            'Resultat' => 'Acceptat',
        ];
        return self::build(
            'Confirmació matrícula grup | ' . $order,
            $recipientName,
            'Hem rebut correctament el pagament de la matrícula del '
                . '<strong style="color:#496baa">grup</strong>.',
            'Hem rebut correctament el pagament de la matrícula del grup.',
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
        string $invoiceText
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
            $detailText[] = $label . ': ' . $value;
        }
        $detailsHtml .= '</div>';
        $html = '<!doctype html><html lang="ca"><body>'
            . '<div style="font:15px/1.6 Arial,Helvetica,sans-serif;color:#30343b;">'
            . '<p>' . self::esc($salutation) . '</p>'
            . '<p>' . $introHtml . '</p>'
            . $detailsHtml
            . '<p>' . self::esc($balance) . '</p>'
            . $extraHtml
            . ($invoiceHtml === '' ? '' : '<p>' . self::esc($invoiceHtml) . '</p>')
            . '<p>Per a qualsevol consulta, no dubtis a posar-te en contacte '
                . 'amb nosaltres.</p>'
            . '<p>Salutacions ben cordials,</p>'
            . self::signature()
            . '</div></body></html>';
        $text = $salutation . "\n\n" . $introText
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

    private static function signature(): string
    {
        // Original MailSMTPComvive signature, retained with HTTPS social links.
        return '<div style="font:13px/1.5 Arial,Helvetica,sans-serif;">'
            . 'Departament de Formació<br>'
            . 'Associació per al Desenvolupament Infantil i Familiar PrisMa<br>'
            . '972 21 75 65 - 678 12 36 87<br>'
            . '<a style="color:#496baa;text-decoration:none;" '
            . 'href="https://www.prisma.cat">www.prisma.cat</a><br>'
            . '<div style="padding-top:6px;border-bottom:1px solid #7a7a7b;'
            . 'padding-bottom:6px;max-width:352px;">'
            . '<a href="https://www.instagram.com/prisma.educacio/">Instagram</a> · '
            . '<a href="https://www.youtube.com/channel/UCy5M8DYXgHm5IjI4MIUCXqg">YouTube</a> · '
            . '<a href="https://www.facebook.com/PrisMaFormacio">Facebook</a> · '
            . '<a href="https://x.com/PrisMaFormacio">X</a> · '
            . '<a href="https://www.tiktok.com/@prisma.educacio">TikTok</a>'
            . '</div>'
            . '<p style="font-size:10px;text-align:justify;">Aquest missatge '
            . 'es dirigeix exclusivament al seu destinatari. Si no és així, '
            . 'comunica’ns-ho i esborra’l. Pots consultar l’'
            . '<a href="https://www.prisma.cat/avis-legal">avís legal</a> '
            . 'i exercir els teus drets de protecció de dades a '
            . 'atencio.usuari@formacio.prisma.cat.</p></div>';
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
