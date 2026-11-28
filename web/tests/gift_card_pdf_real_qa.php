<?php
declare(strict_types=1);

/**
 * QA only: renders real Dompdf with synthetic cards, no DB/SMTP/flags.
 * Run from a complete checkout: SIF_ENV=development php web/tests/gift_card_pdf_real_qa.php web
 * Modes: web | pay-mirror | pay-bridge (requires candidate PaidGiftCardRenderer and SIF_PAY_WEB_ROOT).
 * Never deploy this file into a public document root.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
$mode = $argv[1] ?? '';
$env = (string) getenv('SIF_ENV');
$hosts = ['development' => 'web-dev.prisma.cat', 'preproduction' => 'web-pre.prisma.cat'];
if ($argc !== 2 || !in_array($mode, ['web', 'pay-mirror', 'pay-bridge'], true) || !isset($hosts[$env])) {
    fwrite(STDERR, "Usage: SIF_ENV=development|preproduction php gift_card_pdf_real_qa.php web|pay-mirror|pay-bridge\n");
    exit(2);
}
foreach (['dom', 'mbstring', 'gd'] as $extension) {
    if (!extension_loaded($extension)) {
        fwrite(STDERR, "BLOCKED: required PHP extension " . $extension . " missing\n");
        exit(2);
    }
}
$repo = dirname(__DIR__, 2);
$base = 'https://' . $hosts[$env];
$webApp = $repo . '/web/app';
$mirror = $repo . '/sif/private/checkout-release';
$entry = $mode === 'web' ? $webApp : $mirror;
if ($mode === 'pay-bridge') {
    $bridge = $repo . '/sif/src/Service/PaidGiftCardRenderer.php';
    if (!is_file($bridge)) {
        fwrite(STDERR, "BLOCKED: #2032 bridge not present in this checkout\n");
        exit(2);
    }
    require_once $bridge;
    $render = new \Prisma\Sif\Service\PaidGiftCardRenderer();
} else {
    require_once $entry . '/GiftCardPdfGenerator.php';
    $render = static fn(array $card): string => GiftCardPdfGenerator::renderPdf(
        $card['course_code'], $card['course_title'], $card['style'],
        $card['recipient'], $card['dedication'], $card['sender'], $card['code'], $base
    );
}
if (getenv('SIF_ENV') !== $env) {
    fwrite(STDERR, "BLOCKED: bootstrap changed the declared environment\n");
    exit(2);
}

$out = rtrim(sys_get_temp_dir(), DIRECTORY_SEPARATOR) . '/uc017-qa-' . bin2hex(random_bytes(12));
if (!mkdir($out, 0700)) {
    fwrite(STDERR, "Cannot create private QA evidence directory\n");
    exit(2);
}
$report = ['environment' => $env, 'mode' => $mode, 'php' => PHP_VERSION,
    'web_base' => $base, 'assets' => [], 'cases' => [], 'result' => 'INCOMPLETE'];
$failed = false;
$context = stream_context_create([
    'http' => ['timeout' => 12, 'follow_location' => 0, 'ignore_errors' => false],
    'ssl' => ['verify_peer' => true, 'verify_peer_name' => true],
]);
$names = ['Educació inclusiva', 'Comunicació i llenguatge a l’aula',
    'Estratègies d’acompanyament emocional a l’aula i a casa',
    'Estratègies per a la inclusió, la convivència i el desenvolupament emocional',
    'Atenció a la diversitat i pràctica educativa', 'Aprenentatge i educació emocional'];
foreach (range(1, 6) as $style) {
    $name = 'val-regal-estil-' . $style . '.jpg';
    $local = $repo . '/web/public/img/regal/' . $name;
    // The originals use .jpg names, but designs 1–3 contain PNG bytes.
    // Compare the actual format and exact bytes, not the extension or HTTP MIME.
    // Match the generator's 10 MiB size bound; reject redirects and login HTML.
    $maxBytes = 10 * 1024 * 1024;
    $remote = @file_get_contents($base . '/img/regal/' . $name, false, $context, 0, $maxBytes + 1);
    $localHash = is_file($local) ? hash_file('sha256', $local) : false;
    $localInfo = is_file($local) ? @getimagesize($local) : false;
    $img = is_string($remote) && strlen($remote) <= $maxBytes ? @getimagesizefromstring($remote) : false;
    $localType = is_array($localInfo) ? ($localInfo[2] ?? null) : null;
    $remoteType = is_array($img) ? ($img[2] ?? null) : null;
    $assetOk = is_string($remote) && strlen($remote) <= $maxBytes
        && in_array($localType, [IMAGETYPE_JPEG, IMAGETYPE_PNG], true)
        && $remoteType === $localType
        && is_string($localHash) && hash_equals($localHash, hash('sha256', $remote));
    $report['assets'][] = ['style' => $style, 'ok' => $assetOk,
        'expected_sha256' => $localHash ?: null,
        'remote_sha256' => is_string($remote) ? hash('sha256', $remote) : null,
        'expected_image_type' => $localType,
        'remote_image_type' => $remoteType,
        'dimensions' => is_array($img) ? [$img[0], $img[1]] : null];
    if (!$assetOk) {
        $failed = true;
        echo "FAIL: original background unavailable or differs: " . $name . "\n";
    }
    foreach (['hours', 'course'] as $kind) {
        $id = sprintf('style-%d-%s', $style, $kind);
        $card = ['course_code' => $kind === 'hours' ? '30' : 'QA-COURSE',
            'course_title' => $names[$style - 1], 'style' => 'estil-' . $style,
            'recipient' => 'Àngela QA', 'dedication' => "Gràcies per l'acompanyament!\nMolta il·lusió.",
            'sender' => 'Joan QA', 'code' => sprintf('QA%08d', $style * 10 + ($kind === 'course' ? 1 : 0))];
        $warnings = [];
        set_error_handler(static function (int $severity, string $message, string $file, int $line) use (&$warnings): bool {
            if (!(error_reporting() & $severity)) return true;
            $warnings[] = ['severity' => $severity, 'file' => basename($file), 'line' => $line];
            return true;
        });
        try {
            $bytes = $render($card);
            if (!str_starts_with($bytes, '%PDF-') || !str_ends_with(rtrim($bytes), '%%EOF') || strlen($bytes) < 1024) {
                throw new RuntimeException('Invalid PDF framing');
            }
            $path = $out . '/' . $id . '.pdf';
            if (file_put_contents($path, $bytes, LOCK_EX) !== strlen($bytes) || !chmod($path, 0600)) {
                throw new RuntimeException('Could not write private evidence');
            }
            $report['cases'][] = ['id' => $id, 'result' => 'RENDERED_NOT_VISUALLY_VALIDATED',
                'sha256' => hash('sha256', $bytes), 'size' => strlen($bytes), 'warnings' => $warnings,
                'expected' => ['recipient' => $card['recipient'], 'sender' => $card['sender'],
                    'dedication' => $card['dedication'], 'code' => $card['code'],
                    'title' => $kind === 'hours' ? 'Curs de 30 hores' : $card['course_title']]];
            if ($warnings !== []) $failed = true;
            echo "RENDERED (review required): " . $id . "\n";
        } catch (Throwable $e) {
            $failed = true;
            $report['cases'][] = ['id' => $id, 'result' => 'RENDER_FAILED',
                'exception_type' => get_class($e), 'warnings' => $warnings];
            echo "FAIL: " . $id . "\n";
        } finally {
            restore_error_handler();
        }
    }
}
$report['result'] = $failed ? 'RENDER_OR_PREFLIGHT_FAILURE' : 'RENDERED_REQUIRES_PDF_AND_VISUAL_QA';
$json = json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
if (file_put_contents($out . '/report.json', $json . "\n", LOCK_EX) === false
    || !chmod($out . '/report.json', 0600)) {
    fwrite(STDERR, "FAIL: report not written\n");
    exit(1);
}
echo "Evidence: " . $out . "\n" . $report['result'] . "\n";
exit($failed ? 1 : 0);
