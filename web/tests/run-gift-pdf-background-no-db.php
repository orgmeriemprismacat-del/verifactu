<?php
declare(strict_types=1);

// Run from a complete WEB checkout with its original images, GD and Dompdf.
// No DB, payment, document custody or SMTP.
require_once dirname(__DIR__) . '/app/GiftCardPdfGenerator.php';

function checkGiftBackground(bool $ok, string $message): void
{
    if (!$ok) {
        throw new RuntimeException($message);
    }
}

foreach (range(1, 6) as $number) {
    $style = 'estil-' . $number;
    $args = ['40', '', $style, 'Destinatària', "Dedicatòria\namb accents", 'Remitent', 'TEST-ONLY', 'https://invalid.invalid'];
    $imagePath = PrismaWebLayout::path('img/regal/val-regal-' . $style . '.jpg');
    $image = file_get_contents($imagePath);
    checkGiftBackground(is_string($image), 'Original asset missing: ' . $style);
    $html = GiftCardPdfGenerator::renderHtml(...array_merge($args, [true]));
    $mime = $number <= 3 ? 'image/png' : 'image/jpeg';
    checkGiftBackground(getimagesizefromstring($image)['mime'] === $mime, 'Unexpected original format: ' . $style);
    checkGiftBackground(str_contains($html, 'data:' . $mime . ';base64,' . base64_encode($image)), 'Original bytes not embedded: ' . $style);
    checkGiftBackground(!str_contains($html, 'invalid.invalid'), 'Remote dependency: ' . $style);
    $pdf = GiftCardPdfGenerator::renderPdf(...$args);
    checkGiftBackground(str_starts_with($pdf, '%PDF-'), 'Not a PDF: ' . $style);
    checkGiftBackground(preg_match('~\/Subtype\s*\/Image\b~', $pdf) === 1, 'No embedded image: ' . $style);
}

// Use an unused but syntactically valid style to exercise the missing-asset guard.
$missingStyle = null;
foreach (range(99, 7) as $number) {
    $candidate = 'estil-' . $number;
    if (!is_file(PrismaWebLayout::path('img/regal/val-regal-' . $candidate . '.jpg'))) {
        $missingStyle = $candidate;
        break;
    }
}
checkGiftBackground($missingStyle !== null, 'No missing-style fixture available');
try {
    GiftCardPdfGenerator::renderPdf('40', '', $missingStyle, 'Test', 'Test', 'Test', 'TEST-ONLY', 'https://invalid.invalid');
    throw new LogicException('Missing asset was accepted');
} catch (RuntimeException $e) {
    checkGiftBackground($e->getMessage() === 'GIFT_PDF_BACKGROUND_UNAVAILABLE', 'Unexpected missing-asset failure');
}

echo "OK: six local original backgrounds, no remote URL, and missing asset rejected\n";
