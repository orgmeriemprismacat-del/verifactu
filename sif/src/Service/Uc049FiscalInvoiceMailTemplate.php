<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

/** Invoice issued notice, independent of payment state and transport. */
final class Uc049FiscalInvoiceMailTemplate
{
    public static function render(array $review): array
    {
        Uc049PreviewSummaryPolicy::assertSafe($review);
        return [
            'subject' => $review['subject_preview'],
            'text' => $review['text_preview'],
            'html' => '<p>' . nl2br(htmlspecialchars($review['text_preview'],
                ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')) . '</p>',
            'attachment_name' => 'factura.pdf',
        ];
    }
}
