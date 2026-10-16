<?php

declare(strict_types=1);

/**
 * TEMPORARY: synthetic rendering/custody probe, no database or AEAT HTTP.
 * Remove from FTP once executed. Never deploy on production.
 */
require dirname(__DIR__, 2) . '/src/autoload.php';
require dirname(__DIR__, 2) . '/config/load-runtime-secrets.php';

use Prisma\Sif\Contract\PdfEngineInterface;
use Prisma\Sif\Service\AeatInvoiceQrUrlBuilder;
use Prisma\Sif\Service\PdfEngineFactory;
use Prisma\Sif\Service\QrCodePngEncoderFactory;
use Prisma\Sif\Service\VerifactuFiscalPdfRenderer;
use Prisma\Sif\Service\PrivateDocumentWriter;
use Prisma\Sif\Service\PrivateDocumentStore;

header('Cache-Control: no-store, private, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: no-referrer');
header('X-Robots-Tag: noindex, nofollow, noarchive');
header("Content-Security-Policy: default-src 'none'; form-action 'self'; base-uri 'none'; frame-ancestors 'none'");

$environment = strtolower(trim((string) (getenv('SIF_ENV') ?: '')));
if (!in_array($environment, ['development', 'dev', 'test', 'preproduction', 'preprod'], true)) {
    http_response_code(404);
    exit('Not found');
}
$isHttps = (
    (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off')
    || (string) ($_SERVER['SERVER_PORT'] ?? '') === '443'
);
if (!$isHttps) {
    http_response_code(400);
    exit('HTTPS required');
}

$method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
if (!in_array($method, ['GET', 'POST'], true)) {
    header('Allow: GET, POST');
    http_response_code(405);
    exit('Method not allowed');
}

$sifRoot = dirname(__DIR__, 2);
$tokenFile = $sifRoot . '/private/config/runtime-verification.token';
$token = is_file($tokenFile) && is_readable($tokenFile)
    ? trim((string) file_get_contents($tokenFile)) : '';
if ($method === 'GET') {
    header('Content-Type: text/html; charset=UTF-8');
    $enabled = strlen($token) >= 32;
    echo '<!doctype html><html lang="ca"><head><meta charset="UTF-8">'
        . '<title>Prova sintètica PDF fiscal PrisMa</title></head><body>'
        . '<h1>Prova sintètica PDF fiscal — sense factura real</h1>'
        . '<p>No utilitza MySQL, no emet factures i no envia res a l’AEAT.</p>'
        . ($enabled ? '<form method="post" autocomplete="off">'
            . '<label>Token privat temporal: <input type="password" name="token" required minlength="32"></label>'
            . '<label> Modalitat: <select name="variant">'
            . '<option value="F1">F1 exempta</option>'
            . '<option value="R1-I">R1 per diferències</option>'
            . '<option value="R1-S">R1 per substitució</option>'
            . '<option value="F1-MULTI">F1 multipàgina (100 línies)</option>'
            . '<option value="UNIT">Unitàries PHP del PDF (sense MySQL)</option>'
            . '</select></label>'
            . '<label><input type="checkbox" name="custody" value="1">'
            . ' Guardar PDF i manifest en custòdia privada per verificar-los localment</label>'
            . '<button type="submit">Generar PDF sintètic</button></form>'
            : '<p>Falta private/config/runtime-verification.token (mínim 32 caràcters).</p>')
        . '<p>El token es consumeix en descarregar el PDF. Creeu-ne un de nou per a cada prova.'
        . ' Elimineu aquest endpoint per FTP quan hàgiu acabat.</p></body></html>';
    exit;
}

$providedToken = (string) ($_POST['token'] ?? '');
$variant = (string) ($_POST['variant'] ?? '');
if (strlen($token) < 32 || $providedToken === '' || !hash_equals($token, $providedToken)) {
    http_response_code(403);
    exit('Forbidden');
}
if (!in_array($variant, ['F1', 'R1-I', 'R1-S', 'F1-MULTI', 'UNIT'], true)) {
    http_response_code(422);
    exit('Invalid synthetic variant');
}

try {
    if ($variant === 'UNIT') {
        // Run only the two hard-coded pure unit classes. No dynamic include
        // paths, arbitrary class names, DB, filesystem writes or AEAT calls.
        require_once $sifRoot . '/tests/bootstrap.php';
        require_once $sifRoot . '/tests/Unit/VerifactuFiscalPdfRendererTest.php';
        require_once $sifRoot . '/tests/Unit/FiscalIssuerAddressSnapshotTest.php';
        $classes = [
            \Prisma\Sif\Tests\Unit\VerifactuFiscalPdfRendererTest::class,
            \Prisma\Sif\Tests\Unit\FiscalIssuerAddressSnapshotTest::class,
        ];
        $checks = [];
        foreach ($classes as $class) {
            $test = new $class();
            $reflection = new ReflectionClass($test);
            foreach ($reflection->getMethods(ReflectionMethod::IS_PUBLIC) as $methodInfo) {
                if (!str_starts_with($methodInfo->getName(), 'test')) {
                    continue;
                }
                $label = $reflection->getShortName() . '::' . $methodInfo->getName();
                try {
                    $methodInfo->invoke($test);
                    $checks[] = ['test' => $label, 'passed' => true];
                } catch (Throwable $e) {
                    $checks[] = [
                        'test' => $label,
                        'passed' => false,
                        'error' => $e->getMessage(),
                    ];
                }
            }
        }
        $passed = count($checks) > 0
            && !in_array(false, array_column($checks, 'passed'), true);
        $removed = false;
        if ($passed) {
            $removed = @unlink($tokenFile);
            $passed = $removed;
        }

        http_response_code($passed ? 200 : 422);
        header('Content-Type: application/json; charset=UTF-8');
        echo json_encode([
            'ok' => $passed,
            'check' => 'synthetic_pdf_fiscal_unit',
            'environment' => $environment,
            'php_version' => PHP_VERSION,
            'tests' => $checks,
            'one_time_token_removed' => $removed,
            'note' => 'No MySQL, AEAT, billing or document custody invoked',
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        exit;
    }

    $config = require $sifRoot . '/config/sif.php';
    $documents = (array) ($config['documents'] ?? []);
    $issuer = (array) ($config['issuer'] ?? []);
    $issuerNif = strtoupper(trim((string) ($issuer['nif'] ?? '')));
    $issuerName = trim((string) ($issuer['name'] ?? ''));

    $frozenIssuer = [
        'name' => $issuerName,
        'nif' => $issuerNif,
        'address' => trim((string) (getenv('SIF_ISSUER_ADDRESS') ?: '')),
        'postal_code' => trim((string) (getenv('SIF_ISSUER_POSTAL_CODE') ?: '')),
        'city' => trim((string) (getenv('SIF_ISSUER_CITY') ?: '')),
        'province' => trim((string) (getenv('SIF_ISSUER_PROVINCE') ?: '')),
        'country' => trim((string) (getenv('SIF_ISSUER_COUNTRY') ?: '')),
    ];

    $when = new DateTimeImmutable('now', new DateTimeZone('Europe/Madrid'));
    $day = $when->format('d-m-Y');
    $number = 'TEST-À-' . $when->format('Y') . '-' . $variant . '-000001';
    $rectifying = str_starts_with($variant, 'R1');
    $isDifference = $variant === 'R1-I';
    $base = $isDifference ? '-40.00' : ($rectifying ? '80.00' : '120.00');
    $type = $rectifying ? 'R1' : 'F1';

    $record = [
        'IDFactura' => [
            'IDEmisorFactura' => $issuerNif,
            'NumSerieFactura' => $number,
            'FechaExpedicionFactura' => $day,
        ],
        'NombreRazonEmisor' => $issuerName,
        'TipoFactura' => $type,
        'ImporteTotal' => $base,
        'CuotaTotal' => '0.00',
        'Desglose' => ['DetalleDesglose' => [[
            'Impuesto' => '01',
            'ClaveRegimen' => '01',
            'OperacionExenta' => 'E1',
            'BaseImponibleOimporteNoSujeto' => $base,
        ]]],
    ];

    $payload = [
        'type' => $type,
        'billing' => [
            'name' => 'DESTINATARI SINTÈTIC',
            'nif' => '00000000T',
            'address' => 'Carrer fictici 1',
            'cp' => '08001',
            'city' => 'Barcelona',
            'province' => 'Barcelona',
            'country' => 'ES',
        ],
        'lines' => [[
            'concept' => 'PROVA SINTÈTICA — cap servei real',
            'quantity' => '1.00',
            'unit_price' => $base,
            'base' => $base,
            'taxable_base' => $base,
            'iva_regim' => 'EXEMPT',
            'iva_pct' => '0.00',
            'iva_import' => '0.00',
            'exemption_reason' => 'E1',
            'total' => $base,
        ]],
        'totals' => [
            'taxable_base' => $base,
            'iva_regim' => 'EXEMPT',
            'exemption_reason' => 'E1',
            'iva_import' => '0.00',
            'total' => $base,
        ],
        'fiscal_snapshot' => ['issuer' => $frozenIssuer],
    ];
    if ($rectifying) {
        $record['TipoRectificativa'] = $isDifference ? 'I' : 'S';
        $record['FacturasRectificadas'] = [
            'IDFacturaRectificada' => [['NumSerieFactura' => 'TEST-ORIGINAL-000001']],
        ];
        if (!$isDifference) {
            $record['ImporteRectificacion'] = [
                'BaseRectificada' => '120.00',
                'CuotaRectificada' => '0.00',
            ];
        }
        $payload['rectification'] = [
            'mode' => $isDifference ? 'DIFERENCIES' : 'SUBSTITUCIO',
            'reason' => 'CORRECCIO_SINTETICA',
            'original_invoice_uuid' => 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa',
            'original_invoice_number' => 'TEST-ORIGINAL-000001',
            'invoices' => [[
                'number' => 'TEST-ORIGINAL-000001',
                'issue_date' => '01-10-2026',
            ]],
        ];
        if (!$isDifference) {
            $payload['rectification']['original_amounts'] = [
                'taxable_base' => '120.00',
                'iva_import' => '0.00',
            ];
        }
    }
    if ($variant === 'F1-MULTI') {
        $line = $payload['lines'][0];
        foreach (['unit_price', 'base', 'taxable_base', 'total'] as $field) {
            $line[$field] = '1.20';
        }
        $payload['lines'] = array_fill(0, 100, $line);
    }
    $payload['aeat'] = ['record' => $record];

    $engine = PdfEngineFactory::fromConfig($documents);
    $watermarked = new class($engine) implements PdfEngineInterface {
        public function __construct(private PdfEngineInterface $engine) {}
        public function renderHtml(string $html): string
        {
            $html = str_replace(
                '<h1>',
                '<h1>PROVA SINTÈTICA — SENSE VALIDESA FISCAL | ',
                $html
            );
            return $this->engine->renderHtml($html);
        }
    };
    $renderer = new VerifactuFiscalPdfRenderer(
        $watermarked,
        QrCodePngEncoderFactory::fromConfig($documents),
        new AeatInvoiceQrUrlBuilder(
            (string) ($documents['verifactu_qr_base_url'] ?? ''),
            (string) ($documents['qr_spec_version'] ?? '0.5.0')
        ),
        $issuerNif,
        $issuerName,
        (int) ($documents['qr_size_mm'] ?? 35)
    );
    $output = $renderer->render(
        ['invoice' => [
            'type' => $type, 'num_visible' => $number,
            'issued_at' => $when->format('Y-m-d H:i:s'),
        ], 'payload' => $payload],
        ['DOCUMENT_TYPE' => 'PDF']
    );

    $pdf = (string) ($output['contents'] ?? '');
    if (!str_starts_with($pdf, '%PDF-') || !str_contains($pdf, '%%EOF')) {
        throw new RuntimeException('Invalid synthetic PDF output');
    }
    if (($_POST['custody'] ?? '') === '1') {
        $configuredRoot = trim((string) ($documents['root'] ?? ''));
        $root = $configuredRoot === '' ? false : realpath($configuredRoot);
        $public = realpath($sifRoot . '/public');
        if ($root === false || $public === false || $root === $public
            || str_starts_with(str_replace('\\', '/', $root) . '/', str_replace('\\', '/', $public) . '/')) {
            throw new RuntimeException('Custody requires a configured document directory outside public/');
        }
        $writer = new PrivateDocumentWriter($root, (int) ($documents['max_bytes'] ?? 20971520));
        $store = new PrivateDocumentStore($root, (int) ($documents['max_bytes'] ?? 20971520));
        $folder = 'runtime-checks/pdf-qr-' . bin2hex(random_bytes(12));
        $filename = 'PROVA-SINTETICA-' . $variant . '.pdf';
        $stored = $writer->writeVerified($folder . '/' . $filename, $pdf);
        $reopened = $store->readVerified($stored['storage_key'], $stored['hash']);
        if ($reopened !== $pdf || strlen($reopened) !== $stored['size']) {
            throw new RuntimeException('Custodied PDF differs from generated bytes');
        }
        $url = (new AeatInvoiceQrUrlBuilder(
            (string) ($documents['verifactu_qr_base_url'] ?? ''),
            (string) ($documents['qr_spec_version'] ?? '0.5.0')
        ))->build($issuerNif, $number, $when, $base)['url'];
        $manifest = json_encode([
            'scope' => 'SYNTHETIC_RENDER_AND_PRIVATE_CUSTODY_ONLY',
            'optical_verification' => 'NOT_VERIFIED',
            'database_worker' => 'NOT_EXECUTED',
            'pdf_engine' => get_class($engine),
            'php_version' => PHP_VERSION,
            'documents' => [[
                'file' => $filename, 'sha256' => $stored['hash'],
                'bytes' => $stored['size'], 'expected_url' => $url,
                'qr_size_mm' => (int) ($documents['qr_size_mm'] ?? 35),
            ]],
        ], JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        $writer->writeVerified($folder . '/manifest.json', $manifest);
        // The response is the exact reopened custody bytes, never a re-render.
        $pdf = $reopened;
        header('X-SIF-Synthetic-Custody: ' . $folder);
        header('X-SIF-PDF-SHA256: ' . $stored['hash']);
    }
    if (!@unlink($tokenFile)) {
        throw new RuntimeException('Could not consume private one-time token');
    }

    header('Content-Type: application/pdf');
    header('Content-Disposition: attachment; filename="PROVA-SINTETICA-' . $variant . '.pdf"');
    header('Content-Length: ' . strlen($pdf));
    echo $pdf;
} catch (Throwable $error) {
    error_log('SIF synthetic PDF visual check failed: ' . $error->getMessage());
    http_response_code(500);
    header('Content-Type: text/plain; charset=UTF-8');
    echo 'SYNTHETIC_PDF_FAILED: ' . $error->getMessage();
}
