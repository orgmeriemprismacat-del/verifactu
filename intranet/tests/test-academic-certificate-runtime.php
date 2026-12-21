<?php
declare(strict_types=1);

/**
 * Read-only runtime smoke test for the academic PDF adapter.
 * Run via private PHP CLI / Comvive cron after staging the PR, never via HTTP.
 * Uses synthetic names only, never accesses student data, invoices or SIF.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(2);
}

$check = static function (bool $condition, string $label): void {
    if (!$condition) throw new RuntimeException($label);
};
$root = dirname(__DIR__);
$checks = 0;
try {
    foreach (['dom', 'mbstring', 'gd', 'mysqli'] as $ext) {
        $check(extension_loaded($ext), 'EXT_' . strtoupper($ext));
        ++$checks;
    }

    $public = realpath($root . '/public');
    $private = realpath($root . '/private');
    $check(is_string($public) && is_dir($public), 'PUBLIC_ROOT');
    $check(is_string($private) && is_dir($private) && !is_link($root . '/private')
        && $private !== $public && !str_starts_with($private, $public . DIRECTORY_SEPARATOR),
        'PRIVATE_ROOT');
    $checks += 2;

    $background = $root . '/public/img/fons_certificat_prisma_sense_adreca.jpg';
    $bytes = @file_get_contents($background);
    $check(is_file($background) && !is_link($background) && is_string($bytes)
        && strlen($bytes) > 1000 && strlen($bytes) < 500000
        && str_starts_with($bytes, "\xFF\xD8\xFF"), 'LOCAL_JPEG');
    ++$checks;

    // Dompdf must be available under the private application tree.
    $autoload = $root . '/vendor/autoload.php';
    $check(is_file($autoload) && is_readable($autoload) && !is_link($autoload), 'PRIVATE_VENDOR');
    require_once $autoload;
    $check(class_exists(\Dompdf\Dompdf::class) && class_exists(\Dompdf\Options::class),
        'DOMPDF_CLASSES');
    $checks += 2;

    // Same strictly-private writable cache layout as the application service.
    $cache = $private . '/cache';
    $target = $cache . '/dompdf';
    foreach ([$cache, $target] as $folder) {
        if (!is_dir($folder)) $check(@mkdir($folder, 0700), 'CACHE_CREATE');
        $real = realpath($folder);
        $check(!is_link($folder) && is_string($real)
            && str_starts_with($real, $private . DIRECTORY_SEPARATOR)
            && is_writable($real), 'CACHE_PRIVATE_WRITABLE');
        ++$checks;
    }

    require_once $root . '/app/IntranetAcademicCertificateService.php';
    $date = new DateTimeImmutable('2026-11-20', new DateTimeZone('Europe/Madrid'));
    $check(IntranetAcademicCertificateService::appendJournal(null, 'DIGITAL', $date)
        === '20/11/2026 (D)', 'ACADEMIC_JOURNAL');
    ++$checks;

    // Synthetic PDF with accents and the exact local background data URI.
    // No personal data and no PDF file written to public storage.
    $backgroundUri = 'data:image/jpeg;base64,' . base64_encode($bytes);
    $html = '<!DOCTYPE html><html><head><meta charset="UTF-8"></head><body>'
        . '<div style="font-family:DejaVu Sans;'
        . "background-image:url('" . $backgroundUri . "');"
        . 'height:680px;padding:50px">'
        . '<h1>Certificat acadèmic · prova tècnica</h1>'
        . '<p>Àngels, Núria, Martí, Il·lustració, educació i formació.</p>'
        . '</div></body></html>';
    // Match the adapter's libxml UTF-8 conversion, not just Dompdf input.
    $document = new DOMDocument('1.0', 'UTF-8');
    $parsed = $document->loadHTML('<?xml encoding="UTF-8"?>' . $html,
        LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
    $check($parsed && str_contains((string) $document->textContent, 'Àngels, Núria, Martí, Il·lustració'),
        'UTF8_DOM_TEXT');
    ++$checks;
    foreach (iterator_to_array($document->childNodes) as $node) {
        if ($node instanceof DOMProcessingInstruction) $document->removeChild($node);
    }
    $html = $document->saveHTML() ?: '';
    $check($html !== '' && !str_contains($html, '<?xml'), 'SANITIZED_HTML');
    ++$checks;

    $options = new \Dompdf\Options();
    $options->set('isRemoteEnabled', false);
    $options->set('isPhpEnabled', false);
    $options->set('isJavascriptEnabled', false);
    $options->set('chroot', $public);
    $options->set('tempDir', $target);
    $options->set('fontCache', $target);
    $options->set('defaultFont', 'DejaVu Sans');
    $dompdf = new \Dompdf\Dompdf($options);
    $dompdf->setPaper('A4', 'portrait');
    $dompdf->loadHtml($html, 'UTF-8');
    $dompdf->render();
    $pdf = $dompdf->output();
    $check(is_string($pdf) && str_starts_with($pdf, '%PDF-')
        && strlen($pdf) > 1000 && strlen($pdf) < 5 * 1024 * 1024,
        'SYNTHETIC_PDF');
    ++$checks;

    echo 'ACADEMIC_CERTIFICATE_RUNTIME: PASS (' . $checks
        . ' local checks; synthetic PDF, no HTTP or WEB DB)' . PHP_EOL;
} catch (Throwable $error) {
    // Do not print absolute paths, credentials or student data into cron mail.
    $label = preg_match('/^[A-Z0-9_]+$/D', $error->getMessage()) === 1
        ? $error->getMessage()
        : get_class($error);
    echo 'ACADEMIC_CERTIFICATE_RUNTIME: FAIL [' . $label . ']' . PHP_EOL;
    exit(1);
}
