<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

/**
 * Shared, email-client-safe PrisMa AEAT incident/resolution body.
 * No SMTP or database access; all runtime text is escaped before HTML.
 * The corporate signature continues to come from OriginalPaymentMailTemplate.
 */
final class AeatIncidentMailTemplate
{
    public static function body(string $message): string
    {
        $lines = preg_split('/\r?\n/u', $message);
        if (!is_array($lines) || $lines === []) {
            throw new \InvalidArgumentException('Invalid AEAT mail template text');
        }
        $lead = trim((string) array_shift($lines));
        $resolved = str_starts_with($lead, 'La incidència AEAT consta RESOLTA');
        $title = $resolved ? 'Incidència AEAT resolta' : 'Incidència AEAT detectada';
        $escape = static fn (string $value): string =>
            htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

        // Match the blue information panel already used in PrisMa mail.
        $html = '<div style="background:#e8ecf5;border:1px solid #D7DEEE;'
            . 'border-radius:2px;padding:18px 25px;margin-bottom:20px;">'
            . '<p style="margin:0 0 8px 0;color:#496baa;font-size:12px;'
            . 'font-weight:bold;letter-spacing:.4px;">SIF PRISMA · AEAT</p>'
            . '<h2 style="margin:0 0 10px 0;font:600 21px/1.3 Arial,Helvetica,sans-serif;'
            . 'color:#243a62;">' . $escape($title) . '</h2>'
            . '<p style="margin:0;color:#30343b;">' . $escape($lead) . '</p></div>';

        $rows = '';
        $paragraphs = '';
        foreach ($lines as $line) {
            $line = trim((string) $line);
            if ($line === '') {
                continue;
            }
            if (preg_match('/^([^:]{2,80}):[ \t]*(.+)$/uD', $line, $parts) === 1) {
                $rows .= '<tr>'
                    . '<td style="padding:7px 16px 7px 0;vertical-align:top;'
                    . 'color:#496baa;font-weight:bold;border-bottom:1px solid #e5eaf3;">'
                    . $escape(trim($parts[1])) . '</td>'
                    . '<td style="padding:7px 0;vertical-align:top;'
                    . 'border-bottom:1px solid #e5eaf3;overflow-wrap:anywhere;">'
                    . $escape(trim($parts[2])) . '</td></tr>';
                continue;
            }
            $paragraphs .= '<p style="margin:12px 0;color:#30343b;">'
                . $escape($line) . '</p>';
        }
        if ($rows !== '') {
            $html .= '<table role="presentation" cellpadding="0" cellspacing="0" '
                . 'style="width:100%;border-collapse:collapse;font:14px/1.5 Arial,Helvetica,sans-serif;'
                . 'margin-bottom:18px;">' . $rows . '</table>';
        }
        return $html . $paragraphs;
    }
}
