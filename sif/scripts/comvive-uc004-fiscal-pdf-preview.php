<?php

declare(strict_types=1);

/**
 * DEV only: render the existing immutable ALTA again in the current fiscal
 * template, without modifying its invoice, payment, document job or custody.
 *
 * One-off Comvive CLI, no arguments. The PDF is a PRIVATE preview, not a new
 * legal invoice/document READY. Source invoice number comes from private INI.
 *
 * File: private/previews/uc004/preview-<random>.pdf (0600)
 * Result: private/logs/uc004-fiscal-pdf-preview-last.json (0600)
 */
if (PHP_SAPI !== 'cli' || count($argv ?? []) !== 1) {
    fwrite(STDERR, "UC004_PREVIEW_CLI_ONLY\n");
    exit(1);
}

$root = dirname(__DIR__);
$report = [
    'diagnostic_version' => 'UC004_FISCAL_PDF_PREVIEW_DEV_V2_LOGO',
    'checked_at_utc' => gmdate('Y-m-d\TH:i:s\Z'),
    'mode' => 'PREVIEW_ONLY',
    'environment' => 'development',
    'status' => 'BLOCKED',
    'ok' => false,
    'invoice_number' => null,
    'pdf_relative_path' => null,
];
$savePrivate = static function (string $directory, string $filename, string $bytes,
    bool $replace = false) use ($root): bool {
    $private = $root . '/private';
    $folder = $private . '/' . $directory;
    $target = $folder . '/' . $filename;
    $tmp = null;
    try {
        if (!is_dir($private) || is_link($private)
            || realpath($private) !== $private) {
            return false;
        }
        $segments = explode('/', $directory);
        $current = $private;
        foreach ($segments as $segment) {
            if (preg_match('/^[A-Za-z0-9_-]+$/D', $segment) !== 1) {
                return false;
            }
            $current .= '/' . $segment;
            if (!is_dir($current) && !@mkdir($current, 0700) && !is_dir($current)) {
                return false;
            }
            if (is_link($current) || realpath($current) !== $current) {
                return false;
            }
        }
        if (is_link($target)) {
            return false;
        }
        $tmp = $folder . '/.uc004-preview-' . bin2hex(random_bytes(8));
        $out = @fopen($tmp, 'x');
        if ($out === false) return false;
        try {
            if (!@chmod($tmp, 0600)) return false;
            $offset = 0;
            while ($offset < strlen($bytes)) {
                $written = @fwrite($out, substr($bytes, $offset));
                if (!is_int($written) || $written < 1) return false;
                $offset += $written;
            }
            if (!@fflush($out)) return false;
        } finally {
            fclose($out);
        }
        if ($replace) {
            // Only the bounded diagnostic JSON is replaced, never a PDF preview.
            return @rename($tmp, $target);
        }
        return @link($tmp, $target);
    } catch (\Throwable) {
        return false;
    } finally {
        if ($tmp !== null && is_file($tmp)) @unlink($tmp);
    }
};

try {
    $report['stage'] = 'CONFIG';
    $config = require $root . '/config/sif.php';
    if (($config['env'] ?? null) !== 'development'
        || getenv('SIF_ENV') !== 'development'
        || ($config['aeat']['mode'] ?? '') !== 'test') {
        throw new \RuntimeException('DEV_ONLY');
    }
    if (getenv('SIF_UC004_DEV_PDF_PREVIEW_ENABLED') !== '1') {
        throw new \RuntimeException('PREVIEW_FLAG_OFF');
    }
    $invoiceNumber = trim((string) getenv('SIF_UC004_DEV_PDF_PREVIEW_INVOICE'));
    if (preg_match('/^A20[0-9]{2}\/[0-9]{6}$/D', $invoiceNumber) !== 1) {
        throw new \RuntimeException('INVOICE_NUMBER_INVALID');
    }
    $report['invoice_number'] = $invoiceNumber;
    require_once $root . '/src/autoload.php';
    if (!class_exists(\Prisma\Sif\Service\PrismaBrandedTfpdfInvoiceLayout::class)) {
        throw new \RuntimeException('V2_RENDERER_UNAVAILABLE');
    }

    // Make missing private brand assets visible through a safe Comvive JSON,
    // without exposing filesystem paths or font bytes.
    $report['stage'] = 'BRAND_ASSETS';
    $assetsRoot = $root . '/private/assets';
    $brandDir = $root . '/resources/branding';
    $logoPath = $brandDir . '/logo_prisma_sense_subtitol.png';
    clearstatcache(true, $logoPath);
    $logoPresent = is_file($logoPath);
    $logoReadable = $logoPresent && is_readable($logoPath);
    $logoLink = is_link($logoPath);
    $logoCanonical = $logoPresent && realpath($logoPath) === $logoPath;
    $logoBytes = $logoReadable ? @filesize($logoPath) : false;
    $logoInfo = $logoReadable && !$logoLink ? @getimagesize($logoPath) : false;
    $logoHeader = $logoReadable && !$logoLink
        ? @file_get_contents($logoPath, false, null, 0, 26) : false;
    $logoRgba = is_string($logoHeader)
        && strlen($logoHeader) === 26
        && str_starts_with($logoHeader, "\x89PNG\r\n\x1a\n")
        && ord($logoHeader[25]) === 6;
    $logoSha = $logoReadable && !$logoLink && is_int($logoBytes)
        && $logoBytes <= 1500000
        ? @hash_file('sha256', $logoPath) : false;
    $logoMatchesOwnerUpload = is_string($logoSha) && hash_equals(
        'd439346a8f6b8b75e296dce9be90e0bc03ab91af007e33bdc2d12ff4705e3ea2',
        $logoSha
    );
    $logoReady = is_dir($root . '/resources')
        && !is_link($root . '/resources')
        && is_dir($brandDir) && !is_link($brandDir)
        && $logoPresent && $logoReadable && !$logoLink && $logoCanonical
        && is_int($logoBytes) && $logoBytes > 0 && $logoBytes <= 1500000
        && is_array($logoInfo) && ($logoInfo['mime'] ?? '') === 'image/png'
        && (int) ($logoInfo[0] ?? 0) >= 120
        && (int) ($logoInfo[1] ?? 0) >= 35
        && $logoRgba;

    // All diagnostics are stored in the already private JSON. No credentials,
    // absolute filesystem paths, image bytes or full SHA are disclosed.
    $report['logo_diagnostics'] = [
        'expected_relative_path' => 'resources/branding/logo_prisma_sense_subtitol.png',
        'script_parent_directory_name' => basename($root),
        'resources_dir_exists' => is_dir($root . '/resources'),
        'branding_dir_exists' => is_dir($brandDir),
        'logo_exists_at_expected_path' => file_exists($logoPath),
        'logo_is_file' => $logoPresent,
        'logo_readable' => $logoReadable,
        'logo_is_symlink' => $logoLink,
        'logo_canonical_path_matches' => $logoCanonical,
        'logo_size_bytes' => is_int($logoBytes) ? $logoBytes : null,
        'logo_png_mime' => is_array($logoInfo) ? ($logoInfo['mime'] ?? null) : null,
        'logo_width' => is_array($logoInfo) ? ($logoInfo[0] ?? null) : null,
        'logo_height' => is_array($logoInfo) ? ($logoInfo[1] ?? null) : null,
        'logo_rgba' => $logoRgba,
        'logo_matches_user_uploaded_png' => $logoMatchesOwnerUpload,
        'original_logo_factura_exists' =>
            is_file($brandDir . '/logo_factura.png'),
        'misnamed_logo_factura_hyphen_exists' =>
            is_file($brandDir . '/logo-factura.png'),
        'old_preview_path_logo_factura_would_work' =>
            is_file($brandDir . '/logo_factura.png')
            && is_readable($brandDir . '/logo_factura.png'),
    ];
    $fonts = $assetsRoot . '/fonts';
    $fontReady = static function (string $path): bool {
        if (!is_file($path) || !is_readable($path) || is_link($path)) return false;
        $size = filesize($path);
        if (!is_int($size) || $size < 10000 || $size > 4000000) return false;
        $h = @fopen($path, 'rb');
        if ($h === false) return false;
        try { $head = fread($h, 4); } finally { fclose($h); }
        return $head === "\x00\x01\x00\x00" || $head === 'true';
    };
    $report['brand_assets'] = [
        'logo_prisma_png_ready' => $logoReady,
        'roboto_regular_ttf_ready' => $fontReady($fonts . '/Roboto-Regular.ttf'),
        'roboto_bold_ttf_ready' => $fontReady($fonts . '/Roboto-Bold.ttf'),
    ];
    if (in_array(false, $report['brand_assets'], true)) {
        throw new \RuntimeException('BRAND_ASSETS_NOT_READY');
    }

    $report['stage'] = 'SIF_READ';
    $db = \Prisma\Sif\Database\ConnectionFactory::make($config);
    if ($db->inTransaction()
        || $db->query('SELECT DATABASE()')->fetchColumn() !== 'sif_dev') {
        throw new \RuntimeException('WRONG_DATABASE');
    }
    $stmt = $db->prepare(
        "SELECT UUID_FACTURA, ESTAT_FACTURA, ESTAT_AEAT
         FROM factura
         WHERE NUM_VISIBLE = ? AND TIPUS_FACTURA = 'F1'
         LIMIT 2"
    );
    if (!$stmt instanceof \PDOStatement || $stmt->execute([$invoiceNumber]) !== true) {
        throw new \RuntimeException('SOURCE_READ_FAILED');
    }
    $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);
    if (!is_array($rows) || count($rows) !== 1
        || ($rows[0]['ESTAT_FACTURA'] ?? null) !== 'ISSUED') {
        throw new \RuntimeException('INVOICE_NOT_UNIQUE_OR_NOT_ISSUED');
    }
    $uuid = (string) $rows[0]['UUID_FACTURA'];
    $snapshot = (new \Prisma\Sif\Repository\InvoiceDocumentSnapshotRepository())
        ->loadFrozen($db, $uuid);
    if (($snapshot['invoice']['num_visible'] ?? null) !== $invoiceNumber) {
        throw new \RuntimeException('FROZEN_INVOICE_MISMATCH');
    }

    $report['stage'] = 'RENDER';
    $documents = $config['documents'] ?? [];
    $issuer = $config['issuer'] ?? [];
    $renderer = new \Prisma\Sif\Service\VerifactuFiscalPdfRenderer(
        \Prisma\Sif\Service\PdfEngineFactory::fromConfig($documents),
        \Prisma\Sif\Service\QrCodePngEncoderFactory::lazyFromConfig($documents),
        new \Prisma\Sif\Service\AeatInvoiceQrUrlBuilder(
            (string) ($documents['verifactu_qr_base_url'] ?? ''),
            (string) ($documents['qr_spec_version'] ?? '0.5.0')
        ),
        (string) ($issuer['nif'] ?? ''),
        (string) ($issuer['name'] ?? ''),
        (int) ($documents['qr_size_mm'] ?? 35)
    );
    $rendered = $renderer->render($snapshot, ['DOCUMENT_TYPE' => 'PDF']);
    $bytes = $rendered['contents'] ?? null;
    if (!is_string($bytes) || ($rendered['extension'] ?? null) !== 'pdf'
        || strlen($bytes) < 1000 || strlen($bytes) > 20971520
        || !str_starts_with($bytes, '%PDF-')
        || preg_match('/%%EOF[ \t\r\n]*\z/', $bytes) !== 1) {
        throw new \RuntimeException('INVALID_RENDERED_PDF');
    }

    $report['stage'] = 'PRIVATE_PREVIEW';
    $fileName = 'preview-' . str_replace('/', '-', $invoiceNumber)
        . '-' . bin2hex(random_bytes(8)) . '.pdf';
    if (!$savePrivate('previews/uc004', $fileName, $bytes)) {
        throw new \RuntimeException('PRIVATE_PREVIEW_WRITE_FAILED');
    }

    $report['pdf_relative_path'] = 'private/previews/uc004/' . $fileName;
    $report['sha256'] = hash('sha256', $bytes);
    $report['size_bytes'] = strlen($bytes);
    $report['stage'] = 'FINISHED';
    $report['status'] = 'PREVIEW_GENERATED_NO_SIF_WRITE';
    $report['ok'] = true;
} catch (\Throwable) {
    // No SQL/SMTP/AEAT exception messages or private directory paths.
    $report['error_code'] = match ($report['stage'] ?? 'CONFIG') {
        'CONFIG' => 'PREVIEW_CONFIG_OR_RENDERER_UNAVAILABLE',
        'BRAND_ASSETS' => 'PREVIEW_BRAND_ASSETS_NOT_READY',
        'SIF_READ' => 'PREVIEW_INVOICE_OR_SNAPSHOT_UNAVAILABLE',
        'RENDER' => 'PREVIEW_PDF_RENDER_FAILED',
        'PRIVATE_PREVIEW' => 'PREVIEW_PRIVATE_OUTPUT_FAILED',
        default => 'PREVIEW_FAILED',
    };
    $report['status'] = 'BLOCKED';
}

$report['finished_at_utc'] = gmdate('Y-m-d\TH:i:s\Z');
$report['stage'] = $report['stage'] ?? 'UNKNOWN';
if (!$savePrivate('logs', 'uc004-fiscal-pdf-preview-last.json',
    json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE
        | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n", true)) {
    fwrite(STDERR, "UC004_PREVIEW_PRIVATE_REPORT_UNAVAILABLE\n");
    exit(1);
}
echo json_encode([
    'ok' => $report['ok'],
    'status' => $report['status'],
], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES), PHP_EOL;
exit($report['ok'] ? 0 : 1);
