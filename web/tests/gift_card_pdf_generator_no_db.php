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
   checkGiftCard(str_contains($html, $expected) || str_contains(str_replace("<br>\n", ' ', $html), $expected), 'Missing: ' . $expected);
}
checkGiftCard(!str_contains($html, 'sytle='), 'Invalid HTML style attribute');
checkGiftCard(str_contains($html, "class='cnt-nom digital position-absolute' style='font-size: 30px;"), 'Recipient inline style');
checkGiftCard(str_contains($html, '<meta charset="UTF-8">'), 'Explicit UTF-8 HTML');
$unicode = GiftCardPdfGenerator::renderHtml('CURS-A', 'Educació i l·lenguatge', 'estil-4',
   'Núria Àngels', 'Gràcies, il·lusió, qüestió i força!', 'Joël', 'ABCDEFGH23', $base);
foreach (['Educació i l·lenguatge', 'Núria Àngels', 'Gràcies, il·lusió, qüestió i força!', 'Joël'] as $expected) {
   checkGiftCard(str_contains(str_replace("<br>\n", ' ', $unicode), $expected), 'UTF-8 text: ' . $expected);
}
$renderer = file_get_contents(__DIR__ . '/../app/GiftCardPdfGenerator.php');
checkGiftCard(str_contains($renderer, "\$dompdf->load_html(\$html, 'UTF-8');"), 'Explicit Dompdf encoding');
checkGiftCard(!str_contains($html, '<Anna>'), 'Raw recipient');
checkGiftCard(!str_contains($html, '<b>'), 'Raw dedication');
foreach (range(1, 6) as $style) {
   $generic = GiftCardPdfGenerator::renderHtml('30', 'ignored', 'estil-' . $style, '', '', '', 'ABCDEFGH23', $base);
   checkGiftCard(str_contains(str_replace("<br>\n", ' ', $generic), 'Curs de 30 hores'), 'Generic title');
   checkGiftCard(str_contains($generic, 'val-regal-estil-' . $style . '.jpg'), 'Background');
   checkGiftCard(!str_contains($generic, 'ignored'), 'Generic uses hour category');
}
foreach ([0=>'', 22=>'tamany-1', 23=>'tamany-2', 50=>'tamany-2', 51=>'tamany-3', 65=>'tamany-3', 66=>'tamany-4'] as $length => $class) {
   checkGiftCard(GiftCardPdfGenerator::courseTitleSizeClass(str_repeat('a', $length)) === $class, 'Title size ' . $length);
   foreach (['é', 'ç', 'ï', '·', '🎁'] as $character) {
      checkGiftCard(GiftCardPdfGenerator::courseTitleSizeClass(str_repeat($character, $length)) === $class,
         'UTF-8 title size ' . $character . ' ' . $length);
   }
   if ($length > 0) {
      checkGiftCard(GiftCardPdfGenerator::courseTitleSizeClass(str_repeat('a', $length - 1) . 'ó') === $class,
         'Mixed UTF-8 title size ' . $length);
   }
}
$accentedTitle = str_repeat('a', 21) . 'ó';
$accentedHtml = GiftCardPdfGenerator::renderHtml('CURS-A', $accentedTitle, 'estil-4', '', '', '', 'ABCDEFGH23', $base);
checkGiftCard(str_contains($accentedHtml, "cnt-curs digital position-absolute tamany-1' style="), 'Rendered UTF-8 title size');
checkGiftCard(GiftCardPdfGenerator::courseTitleSizeClass(str_repeat('a', 21) . "\xFF") === 'tamany-1', 'Malformed UTF-8 replacement');
// The standalone PDF HTML must contain effective CSS for every emitted size class.
foreach ([1 => 33, 2 => 27, 3 => 20, 4 => 16] as $size => $pixels) {
   $title = str_repeat('a', [1 => 22, 2 => 50, 3 => 65, 4 => 66][$size]);
   $sizedHtml = GiftCardPdfGenerator::renderHtml('CURS-A', $title, 'estil-4', '', '', '', 'ABCDEFGH23', $base);
   checkGiftCard(str_contains($sizedHtml, 'cnt-curs digital position-absolute tamany-' . $size . "' style="), 'Rendered size class ' . $size);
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


$short = GiftCardPdfGenerator::textLayout('Anna', 'Gràcies!', 'Joan', 'Curs de 30 hores');
checkGiftCard($short['recipient']['size'] === 30 && $short['dedication']['size'] === 22, 'Short text retains original sizes');
$wide = str_repeat('W', 48);
$fitted = GiftCardPdfGenerator::textLayout($wide, str_repeat('Àngels ', 24), 'Joan', 'Curs de 30 hores');
checkGiftCard($fitted['recipient']['size'] < 30, 'Wide recipient shrinks');
checkGiftCard(str_replace("\n", '', $fitted['recipient']['text']) === $wide, 'No loss of long-word characters');
checkGiftCard($fitted['dedication']['height'] + $fitted['sender']['height'] + 6 <= 150, 'Dedication and sender share budget');
checkGiftCard(str_contains(GiftCardPdfGenerator::previewText($fitted['recipient']), 'cqw'), 'Preview scales with card');
try {
   GiftCardPdfGenerator::textLayout('Anna', str_repeat('W', 2000), 'Joan', 'Curs de 30 hores');
   throw new RuntimeException('Oversized dedication accepted');
} catch (InvalidArgumentException $expected) {
   checkGiftCard($expected->getMessage() === 'GIFT_CARD_TEXT_OVERFLOW_dedication', 'Oversized dedication rejected');
}

$endpoint = 'ajax/enviarInscripcioRegal.php';
$endpointHash = hash_file('sha256', $root . '/web/public/' . $endpoint);
checkGiftCard($endpointHash === hash_file('sha256', $release . $endpoint), 'Reservation endpoint mirror');
$matches = array_values(array_filter($manifest['files'], static fn($e) => $e['path'] === $endpoint));
checkGiftCard(count($matches) === 1 && $matches[0]['sha256'] === $endpointHash, 'Reservation endpoint manifest');
echo "Gift card renderer HTML/mirror/manifest/layout PASS\n";
