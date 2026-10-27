<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

/** The same versioned QA content is used by the preview and UC058 composer. */
final class Uc049DevQaInvoiceMailTemplate
{
    /** @return array{subject:string,text:string,html:string,attachment_name:string} */
    public static function render(array $review): array
    {
        Uc049PreviewSummaryPolicy::assertSafe($review);
        $text = $review['text_preview']
            . "\n\nProva interna de DEV: el transport ha de redirigir exclusivament a la bústia QA.\n";
        return [
            'subject' => '[QA] ' . $review['subject_preview'],
            'text' => $text,
            'html' => '<p>' . nl2br(htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')) . '</p>',
            'attachment_name' => 'factura-dev-qa.pdf',
        ];
    }
}
