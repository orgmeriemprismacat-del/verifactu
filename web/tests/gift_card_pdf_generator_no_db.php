<?php
require_once __DIR__ . '/../app/GiftCardPdfGenerator.php';

function checkGiftCard(bool $ok, string $label): void {
   if (!$ok) throw new RuntimeException($label);
}
$base = 'https://web-dev.prisma.cat';
$html = GiftCardPdfGenerator::renderHtml('CURS-A', 'Curs & tècniques', 'estil-4',
   '<Anna>', "Línia 1\nLínia 2 <b>", "O'Neil", 'ABCDEFGH23', $base);
foreach (['&lt;Anna&gt;', 'Línia 1<br>', 'Línia 2 &lt;b&gt;', 'O&#039;Neil',
   'Curs &amp; tècniques', 'ABCDEFGH23', $base . '/img/regal/val-regal-estil-4.jpg',
   'cnt-curs digital position-absolute tamany-1'] as $expected) {
   checkGiftCard(str_contains($html, $expected), 'Missing: ' . $expected);
}
checkGiftCard(!str_contains($html, '<Anna>'), 'Raw recipient');
checkGiftCard(!str_contains($html, '<b>'), 'Raw dedication');
foreach (range(1, 6) as $style) {
   $generic = GiftCardPdfGenerator::renderHtml('30', 'ignored', 'estil-' . $style, '', '', '', 'ABCDEFGH23', $base);
   checkGiftCard(str_contains($generic, 'Curs de 30 hores'), 'Generic title');
   checkGiftCard(str_contains($generic, 'val-regal-estil-' . $style . '.jpg'), 'Background');
   checkGiftCard(!str_contains($generic, 'ignored'), 'Generic uses hour category');
}
foreach ([0=>'', 22=>'tamany-1', 23=>'tamany-2', 50=>'tamany-2', 51=>'tamany-3', 65=>'tamany-3', 66=>'tamany-4'] as $length => $class) {
   checkGiftCard(GiftCardPdfGenerator::courseTitleSizeClass(str_repeat('a', $length)) === $class, 'Title size ' . $length);
}
// The standalone PDF HTML must contain effective CSS for every emitted size class.
foreach ([1 => 33, 2 => 27, 3 => 20, 4 => 16] as $size => $pixels) {
   $title = str_repeat('a', [1 => 22, 2 => 50, 3 => 65, 4 => 66][$size]);
   $sizedHtml = GiftCardPdfGenerator::renderHtml('CURS-A', $title, 'estil-4', '', '', '', 'ABCDEFGH23', $base);
   checkGiftCard(str_contains($sizedHtml, 'cnt-curs digital position-absolute tamany-' . $size . "'>"), 'Rendered size class ' . $size);
   $selector = preg_quote('.cnt-curs.digital.tamany-' . $size, '~');
   checkGiftCard(preg_match('~' . $selector . '\\s*\\{[^}]*font-size:\\s*' . $pixels . 'px\\s*;[^}]*\\}~', $sizedHtml) === 1, 'PDF CSS size ' . $size);
}
try {
   GiftCardPdfGenerator::renderHtml('30', '', "estil-1' onclick='x", '', '', '', 'ABCDEFGH23', $base);
   throw new RuntimeException('Invalid style accepted');
} catch (InvalidArgumentException $expected) {}
$root = dirname(__DIR__, 2);
$release = $root . '/sif/private/checkout-release/';
$manifest = json_decode(file_get_contents($release . 'release-manifest.json'), true, 512, JSON_THROW_ON_ERROR);
$inventory = json_decode(file_get_contents($root . '/sif/config/pay-domain-deployment.json'), true, 512, JSON_THROW_ON_ERROR);
foreach (['RegalCurs.php', 'GiftCardPdfGenerator.php'] as $file) {
   $hash = hash_file('sha256', $root . '/web/app/' . $file);
   checkGiftCard($hash === hash_file('sha256', $release . $file), 'Mirror ' . $file);
   $matches = array_values(array_filter($manifest['files'], static fn($e) => $e['path'] === $file));
   checkGiftCard(count($matches) === 1 && $matches[0]['sha256'] === $hash, 'Manifest hash ' . $file);
   checkGiftCard(count(array_filter(array_merge($inventory['webFiles'], $inventory['webRuntimeFiles']), static fn($p) => $p === $file)) === 1, 'Deployment inventory ' . $file);
}
$caller = file_get_contents($root . '/web/app/RegalCurs.php');
checkGiftCard(str_contains($caller, 'if (!$giftCutoverEnabled && $reservationCreated) {'), 'Legacy gate');
checkGiftCard(!str_contains($caller, 'new \\Dompdf\\Dompdf'), 'Renderer still in caller');
echo "Gift card renderer HTML/mirror/manifest PASS\n";
