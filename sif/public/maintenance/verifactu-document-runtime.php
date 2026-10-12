<?php

require dirname(__DIR__, 2) . '/src/autoload.php';
require dirname(__DIR__, 2) . '/config/load-runtime-secrets.php';

use Prisma\Sif\Service\AeatInvoiceQrUrlBuilder;
use Prisma\Sif\Service\PdfEngineFactory;
use Prisma\Sif\Service\PdfQrReadbackVerifier;
use Prisma\Sif\Service\PrivateDocumentStore;
use Prisma\Sif\Service\PrivateDocumentWriter;
use Prisma\Sif\Service\QrCodePngEncoderFactory;
use Prisma\Sif\Service\VerifactuDocumentRuntimeVerifier;
use Prisma\Sif\Service\ZbarCliQrDecoder;

header('Cache-Control: no-store, private, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: no-referrer');
header(
    "Content-Security-Policy: default-src 'none'; "
    . "style-src 'unsafe-inline'; script-src 'self'; img-src data:; "
    . "connect-src 'self'; form-action 'self'; base-uri 'none'; frame-ancestors 'none'"
);
header('X-Robots-Tag: noindex, nofollow, noarchive');

$method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
if (!in_array($method, ['GET', 'POST'], true)) {
    http_response_code(405);
    header('Allow: GET, POST');
    echo 'Method not allowed';
    return;
}

$https = (
    (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off')
    || (string) ($_SERVER['SERVER_PORT'] ?? '') === '443'
    || strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https'
);

if (!$https) {
    http_response_code(400);
    echo 'HTTPS is required for the runtime verifier.';
    return;
}

$sifRoot = dirname(__DIR__, 2);

try {
    $tokenFile = runtimeVerificationTokenPath($sifRoot);
} catch (Throwable $exception) {
    http_response_code(500);
    echo 'Runtime verifier private token location is ambiguous.';
    return;
}

$token = is_readable($tokenFile) ? trim((string) file_get_contents($tokenFile)) : '';
$tokenReady = strlen($token) >= 32;

if ($method === 'GET') {
    header('Content-Type: text/html; charset=utf-8');
    renderPage($tokenReady, null, null, null);
    return;
}

$action = strtolower(trim((string) ($_POST['action'] ?? 'run')));

if ($action === 'browser-decode') {
    // A browser decoding the original PNG cannot certify the final PDF.
    http_response_code(410);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['ok' => false, 'error' => 'Final-PDF optical readback is mandatory']);
    return;
}

$submittedToken = (string) ($_POST['token'] ?? '');
if (!$tokenReady || $submittedToken === '' || !hash_equals($token, $submittedToken)) {
    http_response_code(403);
    header('Content-Type: text/html; charset=utf-8');
    renderPage($tokenReady, null, 'Token de verificació incorrecte o no configurat.', null);
    return;
}

@chmod($tokenFile, 0600);

$result = null;
$error = null;
$browserState = null;

try {
    $config = require $sifRoot . '/config/sif.php';
    $documents = $config['documents'] ?? [];
    $issuer = $config['issuer'] ?? [];

    $storageRoot = trim((string) ($documents['root'] ?? ''));
    $maxBytes = (int) ($documents['max_bytes'] ?? 20971520);

    $zbarBinary = trim((string) ($documents['zbarimg_binary'] ?? '/usr/bin/zbarimg'));
    $decoder = (
        $zbarBinary !== ''
        && is_file($zbarBinary)
        && is_executable($zbarBinary)
    ) ? new ZbarCliQrDecoder($zbarBinary) : null;

    $verifier = new VerifactuDocumentRuntimeVerifier(
        new AeatInvoiceQrUrlBuilder(
            (string) ($documents['verifactu_qr_base_url'] ?? ''),
            (string) ($documents['qr_spec_version'] ?? '0.5.0')
        ),
        QrCodePngEncoderFactory::fromConfig($documents),
        $decoder,
        PdfEngineFactory::fromConfig($documents),
        new PrivateDocumentWriter($storageRoot, $maxBytes),
        new PrivateDocumentStore($storageRoot, $maxBytes),
        (string) ($issuer['nif'] ?? ''),
        (int) ($documents['qr_size_mm'] ?? 35),
        $storageRoot,
        runtimePublicRoot($sifRoot),
        new PdfQrReadbackVerifier(
            (string) ($documents['pdfinfo_binary'] ?? '/usr/bin/pdfinfo'),
            (string) ($documents['pdftoppm_binary'] ?? '/usr/bin/pdftoppm'),
            (string) ($documents['pdfimages_binary'] ?? '/usr/bin/pdfimages'),
            $zbarBinary
        )
    );

    $result = $verifier->verify();

    if (($result['ok'] ?? false) === true && $decoder !== null) {
        $tokenRemoved = @unlink($tokenFile);
        $result['http_verifier'] = [
            'executed_over_https' => true,
            'server_qr_decoder' => true,
            'final_pdf_optical_readback' => true,
            'browser_decode_required' => false,
            'final_pass' => true,
            'one_time_token_removed' => $tokenRemoved,
        ];
    } elseif (($result['ok'] ?? false) === true) {
        $browser = is_array($result['_browser'] ?? null) ? $result['_browser'] : [];
        unset($result['_browser']);

        $base64 = (string) ($browser['qr_png_base64'] ?? '');
        $expectedHash = strtolower((string) ($browser['expected_payload_hash'] ?? ''));

        if ($base64 === '' || preg_match('/^[0-9a-f]{64}$/D', $expectedHash) !== 1) {
            throw new RuntimeException('Browser QR verification artifact is incomplete');
        }

        $challenge = $expectedHash . '.' . hash_hmac(
            'sha256',
            'browser-decode|' . $expectedHash,
            $token
        );

        setcookie('sif_vf_qr_verify', $challenge, [
            'expires' => time() + 600,
            'path' => '/',
            'secure' => true,
            'httponly' => true,
            'samesite' => 'Strict',
        ]);

        $browserState = [
            'image_data_uri' => 'data:image/png;base64,' . $base64,
        ];

        $result['http_verifier'] = [
            'executed_over_https' => true,
            'server_qr_decoder' => false,
            'browser_decode_required' => true,
            'final_pass' => false,
            'one_time_token_removed' => false,
        ];
    }
} catch (Throwable $exception) {
    $error = $exception->getMessage();
}

header('Content-Type: text/html; charset=utf-8');
renderPage($tokenReady, $result, $error, $browserState);

function runtimeVerificationTokenPath(string $sifRoot): string
{
    $candidates = [
        $sifRoot . '/private/config/runtime-verification.token',
        dirname($sifRoot) . '/private/config/runtime-verification.token',
    ];

    $existing = array_values(array_filter($candidates, 'is_file'));
    if (count($existing) > 1) {
        throw new RuntimeException('Ambiguous runtime verifier token location');
    }

    return $existing[0] ?? $candidates[0];
}

function runtimePublicRoot(string $sifRoot): string
{
    $documentRoot = trim((string) ($_SERVER['DOCUMENT_ROOT'] ?? ''));
    if ($documentRoot !== '' && realpath($documentRoot) !== false) {
        return $documentRoot;
    }

    return $sifRoot . '/public';
}

function browserDecodeConfirmation(bool $tokenReady, string $token, string $tokenFile): void
{
    header('Content-Type: application/json; charset=utf-8');

    if (
        !$tokenReady
        || strtolower((string) ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '')) !== 'xmlhttprequest'
    ) {
        http_response_code(403);
        echo json_encode(['ok' => false, 'error' => 'Browser verification is not authorised']);
        return;
    }

    $cookie = (string) ($_COOKIE['sif_vf_qr_verify'] ?? '');
    $parts = explode('.', $cookie, 2);
    $expectedHash = strtolower((string) ($parts[0] ?? ''));
    $providedHmac = strtolower((string) ($parts[1] ?? ''));

    if (
        preg_match('/^[0-9a-f]{64}$/D', $expectedHash) !== 1
        || preg_match('/^[0-9a-f]{64}$/D', $providedHmac) !== 1
    ) {
        http_response_code(403);
        echo json_encode(['ok' => false, 'error' => 'Browser verification challenge is invalid']);
        return;
    }

    $expectedHmac = hash_hmac('sha256', 'browser-decode|' . $expectedHash, $token);
    if (!hash_equals($expectedHmac, $providedHmac)) {
        http_response_code(403);
        echo json_encode(['ok' => false, 'error' => 'Browser verification challenge does not match']);
        return;
    }

    $decodedPayload = (string) ($_POST['decoded_payload'] ?? '');
    if ($decodedPayload === '' || strlen($decodedPayload) > 4096) {
        http_response_code(400);
        echo json_encode(['ok' => false, 'error' => 'Decoded QR payload is invalid']);
        return;
    }

    $decodedHash = hash('sha256', $decodedPayload);
    if (!hash_equals($expectedHash, $decodedHash)) {
        http_response_code(409);
        echo json_encode(['ok' => false, 'error' => 'Decoded QR payload differs from generated URL']);
        return;
    }

    $tokenRemoved = @unlink($tokenFile);

    setcookie('sif_vf_qr_verify', '', [
        'expires' => time() - 3600,
        'path' => '/',
        'secure' => true,
        'httponly' => true,
        'samesite' => 'Strict',
    ]);

    echo json_encode([
        'ok' => true,
        'decoded_url_matches' => true,
        'payload_hash' => $decodedHash,
        'confirmed_at_utc' => gmdate('c'),
        'one_time_token_removed' => $tokenRemoved,
    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
}

function renderPage(
    bool $tokenReady,
    ?array $result,
    ?string $error,
    ?array $browserState
): void {
    $escape = static fn (string $value): string => htmlspecialchars(
        $value,
        ENT_QUOTES | ENT_SUBSTITUTE,
        'UTF-8'
    );

    $browserPending = $result !== null
        && ($result['ok'] ?? false) === true
        && is_array($browserState);

    $status = $browserPending
        ? 'PENDENT DECODIFICACIÓ'
        : (($result !== null && ($result['ok'] ?? false) === true)
            ? 'PASS'
            : ($error !== null ? 'FAIL' : 'READY'));

    $json = $result !== null
        ? json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)
        : null;

    echo '<!doctype html><html lang="ca"><head><meta charset="UTF-8">';
    echo '<meta name="viewport" content="width=device-width,initial-scale=1">';
    echo '<title>Verificació runtime VERI*FACTU</title>';
    echo '<style>';
    echo 'body{font-family:system-ui,sans-serif;max-width:980px;margin:40px auto;padding:0 20px;line-height:1.45}';
    echo 'code,pre{font-family:ui-monospace,monospace}pre{white-space:pre-wrap;overflow-wrap:anywhere;background:#f5f5f5;padding:16px;border-radius:8px}';
    echo '.card{border:1px solid #ddd;border-radius:10px;padding:18px;margin:18px 0}';
    echo 'input{width:min(100%,620px);padding:10px}button{padding:10px 16px;margin-top:10px}';
    echo '#qr-runtime-probe{width:240px;height:240px;image-rendering:pixelated}';
    echo '</style></head><body>';

    echo '<h1>Verificació runtime PDF + QR VERI*FACTU</h1>';
    echo '<p>Estat: <strong id="runtime-status">' . $escape($status) . '</strong></p>';

    if (!$tokenReady && $result === null) {
        echo '<div class="card"><p><strong>Falta activar el verificador.</strong></p>';
        echo '<p>Crea per FTP <code>sif/private/config/runtime-verification.token</code> ';
        echo 'amb una cadena aleatòria d\'almenys 32 caràcters. No el pugis a Git.</p></div>';
    }

    if ($error !== null) {
        echo '<div class="card"><p><strong>La verificació ha fallat.</strong></p>';
        echo '<pre>' . $escape($error) . '</pre>';
        echo '<p>El token es conserva perquè puguis corregir el problema i repetir la prova.</p></div>';
    }

    if ($browserPending) {
        echo '<div class="card">';
        echo '<p><strong>Generació server-side: PASS.</strong> El servidor no té <code>zbarimg</code>; ';
        echo 'la decodificació independent es completa ara al navegador amb una llibreria local.</p>';
        echo '<img id="qr-runtime-probe" alt="QR sintètic de verificació" src="'
            . $escape((string) $browserState['image_data_uri']) . '">';
        echo '<p id="browser-decode-status">Decodificant QR…</p>';
        echo '</div>';
        echo '<script src="vendor/jsQR.js" defer></script>';
        echo '<script src="verifactu-document-runtime.js" defer></script>';
    } elseif ($result !== null && ($result['ok'] ?? false) === true) {
        echo '<div class="card"><p><strong>PASS.</strong> QR, decodificació, PDF i custòdia privada han passat el gate runtime.</p>';
        echo '<p>Si el servidor ha pogut eliminar el token, el verificador queda desactivat automàticament.</p></div>';
    }

    if ($result !== null) {
        echo '<h2>Evidència JSON</h2><pre id="evidence-json">' . $escape((string) $json) . '</pre>';
    }

    if ($result === null) {
        echo '<div class="card"><form method="post" autocomplete="off">';
        echo '<input type="hidden" name="action" value="run">';
        echo '<label for="token"><strong>Token temporal</strong></label><br>';
        echo '<input id="token" name="token" type="password" required minlength="32" autocomplete="one-time-code"><br>';
        echo '<button type="submit">Executar verificació</button>';
        echo '</form></div>';
    }

    echo '<p><small>Aquesta pàgina no mostra credencials, claus ni paths físics. ';
    echo 'Després d\'un PASS, elimina també aquest endpoint del servidor quan ja no el necessitis.</small></p>';
    echo '</body></html>';
}
