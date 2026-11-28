<?php
declare(strict_types=1);

// No DB, SMTP, network, or PDF output: validate the packaged font assets.
$root = dirname(__DIR__, 2);
$web = $root . '/web/vendor/dompdf/vendor/dompdf/dompdf/lib/fonts/';
$release = $root . '/sif/private/checkout-release/';
$relative = 'regal/dompdf/vendor/dompdf/dompdf/lib/fonts/';
$pay = $release . $relative;
$manifest = json_decode(file_get_contents($release . 'release-manifest.json'), true, 512, JSON_THROW_ON_ERROR);
$families = [
    'gobold bold' => 'gobold_bold_normal_fbe5634b08a8575f11a91df2dca603c2',
    'gobold cuts' => 'gobold_cuts_normal_843c35ea3623b39650cdbf98f2cd3fd1',
];

function requireFontParity(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

foreach ([$web, $pay] as $directory) {
    $registry = json_decode(file_get_contents($directory . 'installed-fonts.json'), true, 512, JSON_THROW_ON_ERROR);
    foreach ($families as $family => $stem) {
        requireFontParity(($registry[$family]['normal'] ?? null) === $stem, 'Gobold registry mismatch: ' . $directory . $family);
    }
}
foreach ($families as $stem) {
    foreach (['.ttf', '.ufm', '.ufm.json'] as $extension) {
        $file = $stem . $extension;
        requireFontParity(is_file($web . $file) && is_file($pay . $file), 'Missing asset: ' . $file);
        $hash = hash_file('sha256', $web . $file);
        requireFontParity($hash !== false && $hash === hash_file('sha256', $pay . $file), 'WEB/PAY mismatch: ' . $file);
        $matches = array_values(array_filter($manifest['files'], static fn($entry) => $entry['path'] === $relative . $file));
        requireFontParity(count($matches) === 1 && $matches[0]['sha256'] === $hash, 'PAY manifest mismatch: ' . $file);
        if ($extension !== '.ttf') {
            requireFontParity(!str_contains(file_get_contents($web . $file), "\r"), 'Non-LF metrics: ' . $file);
        }
    }
}
// The browser's original TTF and Dompdf's cached TTF must also agree.
foreach (['Bold' => $families['gobold bold'], 'CUTS' => $families['gobold cuts']] as $name => $stem) {
    $source = 'fonts/Gobold_' . $name . '.ttf';
    $webSource = $root . '/web/public/' . $source;
    $paySource = $release . $source;
    requireFontParity(is_file($webSource) && is_file($paySource), 'Missing original font: ' . $source);
    $hash = hash_file('sha256', $webSource);
    requireFontParity($hash !== false && $hash === hash_file('sha256', $paySource), 'Original WEB/PAY font mismatch: ' . $source);
    requireFontParity($hash === hash_file('sha256', $web . $stem . '.ttf'), 'Original/cache font mismatch: ' . $source);
    $matches = array_values(array_filter($manifest['files'], static fn($entry) => $entry['path'] === $source));
    requireFontParity(count($matches) === 1 && $matches[0]['sha256'] === $hash, 'Original PAY manifest mismatch: ' . $source);
}
echo "Gobold WEB/PAY font assets and manifest PASS\n";
