<?php
declare(strict_types=1);

/**
 * Worker mail contract: PAY private mirror must match WEB's reviewed template
 * and each manifest digest, or a denied-mail worker could send stale wording.
 * Pure files only; never opens DB, SMTP or a payment token.
 */
$root = dirname(__DIR__, 2);
$manifestPath = $root . '/sif/private/checkout-release/release-manifest.json';
$manifest = json_decode((string) file_get_contents($manifestPath), true, 512, JSON_THROW_ON_ERROR);
if (!is_array($manifest['files'] ?? null)) {
    throw new RuntimeException('PAY checkout release manifest unavailable');
}
$count = 0;
foreach (['missatgeTextManeresPagar.php', 'missatgeTextManeresPagar2.php'] as $name) {
    $relative = 'templates/dades/pagaments/' . $name;
    $webPath = $root . '/web/app/' . $relative;
    $mirrorPath = $root . '/sif/private/checkout-release/' . $relative;
    $web = file_get_contents($webPath);
    $mirror = file_get_contents($mirrorPath);
    if (!is_string($web) || !is_string($mirror) || $web !== $mirror) {
        throw new RuntimeException('Private PAY payment email template differs from WEB');
    }
    ++$count;
    $entries = array_values(array_filter($manifest['files'],
        static fn(array $file): bool => ($file['path'] ?? null) === $relative));
    if (count($entries) !== 1
        || ($entries[0]['sha256'] ?? null) !== hash('sha256', $mirror)) {
        throw new RuntimeException('Private PAY payment email manifest hash mismatch');
    }
    ++$count;
    if (substr_count($mirror, '[URL_PAGAMENT]') !== 1
        || !str_contains($mirror, '>Pagar amb targeta</a>')
        || !str_contains($mirror, 'Opció 2. Transferència o ingrés bancari')
        || !str_contains($mirror, 'ES30 2100 4279 21 2200080678')
        || !str_contains($mirror, 'ES04 0182 5117 00 0201534816')) {
        throw new RuntimeException('Worker payment email template lost a required option');
    }
    ++$count;
}
echo "SIF worker payment-mail mirror + SHA256: {$count} PASS / 0 FAIL (no DB/SMTP).\n";
