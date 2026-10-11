<?php

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Service\PhpQrCodePngEncoder;
use Prisma\Sif\Service\TfpdfPdfEngine;
use Prisma\Sif\Tests\Support\Assert;

final class TfpdfPdfEngineTest
{
    public function testRendersUtf8InvoiceAndEmbeddedQrWithoutDompdf(): void
    {
        $sifRoot = dirname(__DIR__, 2);
        $qr = new PhpQrCodePngEncoder(
            $sifRoot . '/vendor/phpqrcode/phpqrcode.php'
        );

        $payload = 'https://prewww2.aeat.es/wlpl/TIKE-CONT/ValidarQR'
            . '?nif=G00000000&numserie=TEST-UTF8-%C3%80-001&fecha=10-10-2026&importe=120.00';
        $png = $qr->encode($payload, 'M');

        $engine = new TfpdfPdfEngine(
            $sifRoot . '/vendor/tfpdf/tfpdf.php',
            $sifRoot . '/vendor/tfpdf/font/unifont'
        );

        $html = '<!doctype html><html><head><meta charset="UTF-8"><style>'
            . '.qr img{width:35mm;height:35mm}'
            . '</style></head><body>'
            . '<h1>Factura À-2026-0001</h1>'
            . '<div class="meta"><strong>Associació PrisMa</strong> — G00000000<br>'
            . 'Data d’emissió: 2026-10-10<br><br>'
            . '<strong>Destinatari:</strong> José Núñez — 12345678Z<br>'
            . 'Carrer de la Pau, 1 · Barcelona</div>'
            . '<table><tbody><tr><td>Formació avançada</td><td>1</td><td>120.00</td><td>120.00</td></tr></tbody></table>'
            . '<p><strong>Total factura: 120.00 €</strong></p>'
            . '<div class="qr"><div class="qr-label">QR tributario:</div>'
            . '<img src="data:image/png;base64,' . base64_encode($png) . '">'
            . '<div class="vf">VERI*FACTU</div></div>'
            . '</body></html>';

        $pdf = $engine->renderHtml($html);

        Assert::same('%PDF-', substr($pdf, 0, 5));
        Assert::stringContainsString('%%EOF', $pdf);
        Assert::stringContainsString('/Subtype /Image', $pdf);
        Assert::same(true, strlen($pdf) > 5000);
        // Cross a clock tick and change the host timezone: neither may affect
        // bytes that an interrupted worker must verify against private custody.
        sleep(2);
        $timezone = date_default_timezone_get();
        try {
            date_default_timezone_set('Pacific/Auckland');
            $retried = (new TfpdfPdfEngine(
                $sifRoot . '/vendor/tfpdf/tfpdf.php',
                $sifRoot . '/vendor/tfpdf/font/unifont'
            ))->renderHtml($html);
            Assert::same($pdf, $retried);
            Assert::same(hash('sha256', $pdf), hash('sha256', $retried));
            Assert::same(false, str_contains($pdf, '/CreationDate'));
        } finally {
            date_default_timezone_set($timezone);
        }
    }

    public function testRendersRuntimeProbeHtml(): void
    {
        $sifRoot = dirname(__DIR__, 2);
        $qr = new PhpQrCodePngEncoder(
            $sifRoot . '/vendor/phpqrcode/phpqrcode.php'
        );
        $png = $qr->encode('https://example.test/qr?x=1', 'M');

        $engine = new TfpdfPdfEngine(
            $sifRoot . '/vendor/tfpdf/tfpdf.php',
            $sifRoot . '/vendor/tfpdf/font/unifont'
        );

        $html = '<!doctype html><html><head><meta charset="UTF-8"><style>'
            . '.qr{width:35mm;height:35mm}'
            . '</style></head><body>'
            . '<strong>QR tributario:</strong><br>'
            . '<img class="qr" src="data:image/png;base64,' . base64_encode($png) . '"><br>'
            . '<strong>VERI*FACTU</strong>'
            . '</body></html>';

        $pdf = $engine->renderHtml($html);

        Assert::same('%PDF-', substr($pdf, 0, 5));
        Assert::stringContainsString('%%EOF', $pdf);
    }
}
