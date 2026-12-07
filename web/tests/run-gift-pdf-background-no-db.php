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

$root = dirname(__DIR__, 2);
$mirror = $root . '/sif/private/checkout-release/';
$manifest = json_decode(file_get_contents($mirror . 'release-manifest.json'), true, 512, JSON_THROW_ON_ERROR);
$inventory = json_decode(file_get_contents($root . '/sif/config/pay-domain-deployment.json'), true, 512, JSON_THROW_ON_ERROR);
$assetsOnly = in_array('--assets-only', $argv ?? [], true);
function verifyGiftMirror(string $source, string $logical, string $mirror, array $manifest, array $inventory): void
{
    $hash = hash_file('sha256', $source);
    checkGiftBackground(is_string($hash) && $hash === hash_file('sha256', $mirror . $logical), 'Mirror hash differs: ' . $logical);
    $matches = array_values(array_filter($manifest['files'], static fn($e) => $e['path'] === $logical));
    checkGiftBackground(count($matches) === 1 && $matches[0]['sha256'] === $hash, 'Manifest hash differs: ' . $logical);
    checkGiftBackground(count(array_filter(array_merge($inventory['webFiles'], $inventory['webRuntimeFiles']), static fn($p) => $p === $logical)) === 1, 'Deployment inventory differs: ' . $logical);
}
verifyGiftMirror(dirname(__DIR__) . '/app/GiftCardPdfGenerator.php', 'GiftCardPdfGenerator.php', $mirror, $manifest, $inventory);

foreach (range(1, 6) as $number) {
    $style = 'estil-' . $number;
    $args = ['40', '', $style, 'Destinatària', "Dedicatòria\namb accents", 'Remitent', 'TEST-ONLY', 'https://invalid.invalid'];
    $imagePath = PrismaWebLayout::path('img/regal/val-regal-' . $style . '.jpg');
    $image = file_get_contents($imagePath);
    checkGiftBackground(is_string($image), 'Original asset missing: ' . $style);
    $mime = $number <= 3 ? 'image/png' : 'image/jpeg';
    checkGiftBackground(getimagesizefromstring($image)['mime'] === $mime, 'Unexpected original format: ' . $style);
    verifyGiftMirror($imagePath, 'img/regal/val-regal-' . $style . '.jpg', $mirror, $manifest, $inventory);
    if ($assetsOnly) {
        continue;
    }
    $html = GiftCardPdfGenerator::renderHtml(...array_merge($args, [true]));
    checkGiftBackground(strpos($html, 'data:' . $mime . ';base64,') < strpos($html, '</style>'), 'Data URI must be in stylesheet for Dompdf blob preprocessing');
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

echo $assetsOnly ? "OK: original asset types, mirror hashes, manifest and missing asset guard\n" : "OK: six local original backgrounds, no remote URL, and missing asset rejected\n";
