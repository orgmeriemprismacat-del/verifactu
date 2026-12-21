<?php
declare(strict_types=1);

/**
 * Pure academic HTML sanitizer regression. Private PHP CLI only.
 * No actual student, WEB database, secrets, PDF engine, or HTTP.
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit(2); }
if (!extension_loaded('dom')) {
    echo 'ACADEMIC_HTML_SANITIZER: FAIL [DOM_EXTENSION_MISSING]' . PHP_EOL;
    exit(1);
}
require_once dirname(__DIR__) . '/app/IntranetAcademicCertificateService.php';

$checked = 0;
$check = static function (bool $condition, string $label) use (&$checked): void {
    if (!$condition) throw new RuntimeException($label);
    ++$checked;
};
try {
    $method = new ReflectionMethod(IntranetAcademicCertificateService::class, 'sanitizePdfHtml');
    $sanitize = static function (string $html, string $type, ?string $uri = null) use ($method): string {
        return (string) $method->invoke(null, $html, $type, $uri);
    };

    $legitimate = '<html><head><style>html { margin: 0; } body { margin: 0 7mm; }</style>'
        . '</head><body><div style="font-weight: bold">Àngels, Núria, Martí · formació</div>'
        . '<style>@import url(https://example.invalid/evil.css)</style>'
        . '<script>alert("untrusted")</script><svg><text>vector</text></svg>'
        . '<img src="https://example.invalid/evil.png"></body></html>';
    $clean = $sanitize($legitimate, 'DIGITAL');
    $check(str_contains($clean, 'Àngels, Núria, Martí'), 'UTF8_CATALAN');
    $check(str_contains($clean, 'html { margin: 0; } body { margin: 0 7mm; }'),
        'ORIGINAL_HEAD_MARGIN');
    $check(str_contains($clean, 'font-weight: bold'), 'SAFE_INLINE_FONT');
    $check(!str_contains($clean, 'example.invalid'), 'REMOTE_SOURCE_DROPPED');
    $check(!str_contains($clean, 'untrusted'), 'SCRIPT_DROPPED');
    $check(!str_contains($clean, '<svg'), 'SVG_DROPPED');
    $check(!str_contains($clean, '<?xml'), 'NO_ENCODING_PI');

    $trusted = 'data:image/jpeg;base64,' . base64_encode("\xFF\xD8\xFF" . str_repeat('a', 50));
    $html = '<html><head><style>html{margin:0;}body{margin:0 7mm;}</style></head>'
        . '<body><div style="background-repeat:no-repeat;'
        . "background-image:url('" . $trusted . "');" . 'color:#111">Fons correcte</div>'
        . '<p style="background-image:url(https://example.invalid/malicious.jpg)">Maliciós</p>'
        . "<p style=\"background-image:url('" . $trusted . "');"
        . 'background:url(file:///etc/passwd)">Fons barrejat</p>'
        . '<p style="background-image:url(data:image/jpeg;base64,dW50cnVzdGVk)">Fons fals</p>'
        . '</body></html>';
    $cleanImage = $sanitize($html, 'DIGITAL', $trusted);
    $check(str_contains($cleanImage, $trusted), 'VETTED_BACKGROUND_PRESERVED');
    $check(!str_contains($cleanImage, 'example.invalid'), 'OTHER_IMAGE_URL_REMOVED');
    $check(!str_contains($cleanImage, 'file:///'), 'LOCAL_FILE_URL_REMOVED');
    $check(!str_contains($cleanImage, 'dW50cnVzdGVk'), 'UNTRUSTED_DATA_URI_REMOVED');
    $check(str_contains($cleanImage, 'Fons correcte') && str_contains($cleanImage, 'Fons barrejat'),
        'ACADEMIC_TEXT_RETAINED');

    $envelope = '<html><head><style>html { margin: 0; }'
        . ' body { margin: 60mm 8mm 0mm 120mm; }</style></head>'
        . '<body><p>Sobre per a Núria</p></body></html>';
    $cleanEnvelope = $sanitize($envelope, 'SOBRE');
    $check(str_contains($cleanEnvelope, '60mm 8mm 0mm 120mm'), 'ENVELOPE_MARGIN');
    $check(str_contains($cleanEnvelope, 'Sobre per a Núria'), 'ENVELOPE_TEXT');

    echo 'ACADEMIC_HTML_SANITIZER: PASS (' . $checked
        . ' checks; no DB, PDF or real student)' . PHP_EOL;
} catch (Throwable $error) {
    $label = preg_match('/^[A-Z0-9_]+$/D', $error->getMessage()) === 1
        ? $error->getMessage() : get_class($error);
    echo 'ACADEMIC_HTML_SANITIZER: FAIL [' . $label . ']' . PHP_EOL;
    exit(1);
}
