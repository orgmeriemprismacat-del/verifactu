<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/**
 * Original WEB TPV staff ticket, rendered only from a frozen signed intent.
 * Gestió and Suport receive separate outbox notices but identical ticket data.
 * No fiscal document, SMTP side effect or mutable WEB lookup belongs here.
 */
final class CourseLegacyPaymentInternalTicket
{
    /** @return array{subject:string,html:string,text:string} */
    public static function render(
        array $snapshot,
        string $order,
        string $title,
        string $amount,
        string $response,
        string $paidAt,
        string $role,
        mixed $remaining,
        mixed $total
    ): array {
        if (!in_array($role, ['GESTIO', 'SUPORT'], true)
            || preg_match('/^[0-9]{4}[A-Za-z0-9]{0,8}$/D', $order) !== 1
            || preg_match('/^[0-9]{4}$/D', $response) !== 1
            || !CourseLegacyNoticePolicy::isValidMoney($amount)) {
            throw SifException::conflict('Unverified original TPV ticket identity');
        }
        $date = \DateTimeImmutable::createFromFormat(
            '!Y-m-d H:i:s', $paidAt, new \DateTimeZone('Europe/Madrid')
        );
        if (!$date instanceof \DateTimeImmutable
            || $date->format('Y-m-d H:i:s') !== $paidAt) {
            throw SifException::conflict('Original TPV ticket lacks confirmed bank time');
        }
        $inscription = $snapshot['inscription'] ?? null;
        if (!is_array($inscription)) {
            throw SifException::conflict('Original TPV ticket lacks signed enrollment');
        }
        $code = self::clean($inscription['CURS'] ?? null, 50);
        $dni = self::clean($inscription['DNI'] ?? null, 40);
        $firstName = self::clean($inscription['NOM'] ?? null, 150);
        $surname = self::clean($inscription['COGNOMS'] ?? null, 200);
        $name = trim($firstName . ' ' . $surname);
        $email = self::clean($inscription['CORREU'] ?? null, 190);
        if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            $email = '';
        }
        if ($code === '' || self::clean($title, 250) === '') {
            throw SifException::conflict('Original TPV ticket course unavailable');
        }

        $payer = $snapshot['declared_payer'] ?? null;
        $payerDocument = '';
        if (is_array($payer) && ($payer['source'] ?? null) === 'PAY_CHECKOUT_DECLARED') {
            $candidate = self::clean($payer['document'] ?? null, 30);
            if (preg_match('/^[A-Z0-9.\/\- ]{3,30}$/D', $candidate) === 1) {
                $payerDocument = $candidate;
            }
        }
        $concept = $payerDocument === '' ? $title : $payerDocument . ' | ' . $title;
        $subject = 'Pagament TPV: '
            . ($dni === '' ? '' : $dni . ' | ')
            . $code . ' | ' . $order . ' | ' . $date->format('Y-m-d')
            . ' · ' . $role . ' · PrisMa';

        $fields = [
            'Nom Alumne' => $name,
            'DNI' => $dni,
            'Correu electrònic' => $email,
            'N. de comanda' => $order,
            'Data i hora' => $date->format('d/m/Y H:i:s'),
            'Concepte' => $concept,
            'Import' => self::money($amount) . ' €',
            'Resultat' => $response,
        ];
        if (CourseLegacyNoticePolicy::isValidMoney($remaining)
            && CourseLegacyNoticePolicy::isValidMoney($total)
            && CourseLegacyNoticePolicy::cents($remaining) > 0
            && CourseLegacyNoticePolicy::cents($remaining) <= CourseLegacyNoticePolicy::cents($total)) {
            $fields['Pendent de pagar'] = self::money($remaining)
                . ' de ' . self::money($total) . ' €';
        }
        $html = '<p>Dades del pagament:</p><div style="background-color: #e8ecf5;'
            . ' border: 1px solid #D7DEEE; border-radius: 2px; padding: 25px;'
            . ' margin-bottom: 20px">';
        $text = "Dades del pagament:\n";
        foreach ($fields as $label => $value) {
            if ($value === '') continue;
            $html .= '<p><strong>' . self::esc($label) . ':</strong> '
                . self::esc($value) . '</p>';
            $text .= $label . ': ' . $value . "\n";
        }
        $html .= '</div>' . OriginalPaymentMailTemplate::corporateSignatureHtml();
        $text .= "\n" . OriginalPaymentMailTemplate::corporateSignatureText();
        return ['subject' => $subject, 'html' => $html, 'text' => $text];
    }

    private static function clean(mixed $raw, int $max): string
    {
        if (!is_string($raw)) return '';
        $value = trim($raw);
        return strlen($value) <= $max
            && preg_match('/[\x00-\x1F\x7F]/', $value) !== 1 ? $value : '';
    }

    private static function money(mixed $value): string
    {
        $cents = CourseLegacyNoticePolicy::cents($value);
        $whole = (string) intdiv($cents, 100);
        $minor = $cents % 100;
        return $minor === 0 ? $whole : $whole . ',' . str_pad((string) $minor, 2, '0', STR_PAD_LEFT);
    }

    private static function esc(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
