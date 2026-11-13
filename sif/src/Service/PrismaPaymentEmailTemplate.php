<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

/**
 * Presentation-only version of PrisMa's original payment confirmation:
 * personalised greeting, blue order box and Formacio signature.
 *
 * Never reads source systems, determines an addressee, selects invoices,
 * dispatches SMTP or changes fiscal/payment state. Callers must prove
 * the committed payment and attachment authorisation beforehand.
 */
final class PrismaPaymentEmailTemplate
{
    /**
     * @param array<string,string> $details Human-readable, trusted labels and
     *        untrusted values: every value is escaped before insertion.
     * @param list<string> $notes Plain-text paragraphs, also escaped.
     * @return array{html:string,text:string}
     */
    public static function compose(
        string $recipientName,
        string $introPrefix,
        string $highlightedTitle,
        string $introSuffix,
        array $details,
        array $notes = [],
        bool $campusInformation = false
    ): array {
        $name = trim($recipientName);
        $salutation = $name === '' ? 'Benvolgut/da,' : 'Benvolgut/da ' . $name . ',';
        $intro = $introPrefix . $highlightedTitle . $introSuffix;
        $text = $salutation . "\n\n" . $intro . "\n\n";

        $html = '<!doctype html><html lang="ca"><body style="margin:0;padding:0;'
            . 'font:14px/1.6 Arial,Helvetica,sans-serif;color:#333333">'
            . '<p>' . self::escape($salutation) . '</p>'
            . '<p>' . self::escape($introPrefix)
            . '<strong style="color:#496baa">' . self::escape($highlightedTitle) . '</strong>'
            . self::escape($introSuffix) . '</p>'
            . '<div style="background-color:#e8ecf5;border:1px solid #D7DEEE;'
            . 'border-radius:2px;padding:5px 25px;margin:0 0 20px 0">';

        foreach ($details as $label => $value) {
            if (!is_string($label) || !is_string($value) || trim($value) === '') {
                continue;
            }
            $html .= '<p><strong>' . self::escape($label) . ':</strong> '
                . self::escape($value) . '</p>';
            $text .= $label . ': ' . $value . "\n";
        }
        $html .= '</div>';
        $text .= "\n";

        foreach ($notes as $note) {
            if (!is_string($note) || trim($note) === '') {
                continue;
            }
            $html .= '<p>' . self::escape($note) . '</p>';
            $text .= $note . "\n\n";
        }

        if ($campusInformation) {
            // Generic, academically addressed guidance. The fiscal email
            // receiver is NOT necessarily the learner's WEB contact.
            $html .= '<p><strong>Informació d’accés al campus virtual</strong></p>'
                . '<p>Si és la primera vegada que fas un curs amb nosaltres,'
                . ' les dades d’accés es comuniquen al correu acadèmic de l’alumne.'
                . ' Si ja tens un usuari, pots continuar utilitzant-lo.</p>'
                . '<p>Si no recordes la contrasenya, pots'
                . ' <a href="https://campus.prisma.cat/login/forgot_password.php"'
                . ' style="color:#496baa">recuperar-la aquí</a>.'
                . ' Quan l’aula estigui disponible, la trobaràs al bloc'
                . ' «Els meus cursos».</p>';
            $text .= "Informació d'accés al campus virtual:\n"
                . "Les dades d'accés per a alumnes nous es comuniquen al correu acadèmic. "
                . "Si ja tens usuari, pots continuar utilitzant-lo.\n"
                . "Recuperació de contrasenya: https://campus.prisma.cat/login/forgot_password.php\n"
                . "Quan l'aula estigui disponible, la trobaràs a «Els meus cursos».\n\n";
        }

        $html .= '<p>Per a qualsevol consulta, no dubtis a posar-te'
            . ' en contacte amb nosaltres.</p>'
            . '<p>Salutacions ben cordials,</p>'
            . '<div style="font:13px/1.5 Arial,Helvetica,sans-serif">'
            . 'Departament de Formació<br>'
            . 'Associació per al Desenvolupament Infantil i Familiar PrisMa<br>'
            . '972 21 75 65 - 678 12 36 87<br>'
            . '<a style="color:#496baa;text-decoration:none"'
            . ' href="https://www.prisma.cat">www.prisma.cat</a><br>'
            . '<div style="border-bottom:1px solid #7a7a7b;'
            . 'padding:6px 0;max-width:352px">'
            . '<a href="https://www.instagram.com/prisma.educacio/" style="color:#496baa">Instagram</a>'
            . ' · <a href="https://www.youtube.com/channel/UCy5M8DYXgHm5IjI4MIUCXqg"'
            . ' style="color:#496baa">YouTube</a>'
            . ' · <a href="https://www.facebook.com/PrisMaFormacio" style="color:#496baa">Facebook</a>'
            . '</div>'
            . '<p style="font-size:10px;line-height:1.5">'
            . 'Aquest missatge s’adreça exclusivament a la persona destinatària.'
            . ' Si l’has rebut per error, comunica’ns-ho i elimina’l.'
            . ' Pots consultar la informació sobre protecció de dades a'
            . ' <a href="https://www.prisma.cat/avis-legal">l’avís legal</a>.'
            . '</p></div></body></html>';

        $text .= "Per a qualsevol consulta, no dubtis a posar-te en contacte amb nosaltres.\n\n"
            . "Salutacions ben cordials,\n"
            . "Departament de Formació\n"
            . "Associació per al Desenvolupament Infantil i Familiar PrisMa\n"
            . "972 21 75 65 - 678 12 36 87\nwww.prisma.cat\n";

        return ['html' => $html, 'text' => $text];
    }

    public static function euros(string $amount): string
    {
        $amount = trim($amount);
        if (preg_match('/^(?:0|[1-9][0-9]{0,9})(?:\.[0-9]{1,2})?$/D', $amount) !== 1) {
            throw new \InvalidArgumentException('Payment mail amount is not canonical');
        }
        [$euros, $cents] = array_pad(explode('.', $amount, 2), 2, '0');
        return $euros . ',' . str_pad($cents, 2, '0') . ' €';
    }

    public static function validDate(string $date): ?string
    {
        if (preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2}$/D', $date) !== 1) {
            return null;
        }
        $parsed = \DateTimeImmutable::createFromFormat('!Y-m-d', $date);
        return $parsed instanceof \DateTimeImmutable && $parsed->format('Y-m-d') === $date
            ? $parsed->format('d/m/Y') : null;
    }

    public static function courseSubject(string $title, string $order): string
    {
        // The source is a frozen server-side title, not an SMTP header.
        // Nevertheless, strip control characters before PHPMailer sees it.
        $title = trim((string) preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $title));
        return 'Confirmació matrícula ' . $title . ' | ' . $order;
    }

    private static function escape(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
