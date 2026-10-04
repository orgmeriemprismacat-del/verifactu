<?php

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Service\{AeatInvoiceQrUrlBuilder, NativeFiscalDocumentRenderer};
use Prisma\Sif\Tests\Support\{AeatFixtures, Assert};

final class NativeFiscalDocumentRendererTest
{
    public function testRendersVerifiedQrPdfAndXmlFromImmutableAeatSnapshot(): void
    {
        if (PHP_OS_FAMILY === 'Windows') {
            return;
        }

        $dir = sys_get_temp_dir() . '/sif-renderer-' . bin2hex(random_bytes(8));
        mkdir($dir, 0700);

        $qrencode = $dir . '/qrencode';
        $zbar = $dir . '/zbarimg';
        $expectedUrl = 'https://prewww2.aeat.es/wlpl/TIKE-CONT/ValidarQR'
            . '?nif=89890001K&numserie=12345678%2FG33&fecha=01-01-2024&importe=121';

        $matrixRow = str_repeat('#', 21);
        $xpm = "/* XPM */\nstatic char *qrcode[] = {\n"
            . "\"21 21 2 1\",\n"
            . "\"  c #FFFFFF\",\n"
            . "\"# c #000000\",\n"
            . implode(",\n", array_fill(0, 21, "\"" . $matrixRow . "\""))
            . "\n};\n";

        file_put_contents(
            $qrencode,
            "#!/bin/sh\ncat <<'EOF'\n" . $xpm . "EOF\n"
        );
        file_put_contents(
            $zbar,
            "#!/bin/sh\nprintf '%s\\n' '" . str_replace("'", "'\\''", $expectedUrl) . "'\n"
        );
        chmod($qrencode, 0700);
        chmod($zbar, 0700);

        try {
            $snapshot = [
                'invoice' => [
                    'uuid_factura' => '11111111-1111-4111-8111-111111111111',
                    'num_visible' => '12345678/G33',
                    'type' => 'F1',
                    'series' => 'A',
                    'year' => 2024,
                    'issued_at' => '2024-01-01 19:20:30',
                    'invoice_status' => 'ISSUED',
                    'payment_status' => 'PAID',
                    'aeat_status' => 'PENDING',
                ],
                'payload' => [
                    'aeat' => AeatFixtures::snapshot(),
                    'billing' => ['name' => 'CLIENT DE PROVES', 'nif' => '12345678Z'],
                    'totals' => ['total' => '121.00'],
                    'lines' => [[
                        'concept' => 'Formació de prova',
                        'total' => '121.00',
                    ]],
                ],
            ];

            $renderer = new NativeFiscalDocumentRenderer(
                new AeatInvoiceQrUrlBuilder(
                    'https://prewww2.aeat.es/wlpl/TIKE-CONT/ValidarQR'
                ),
                '89890001K',
                'EMISOR DE PRUEBAS',
                $qrencode,
                $zbar,
                36.0
            );

            $qr = $renderer->render($snapshot, ['DOCUMENT_TYPE' => 'QR']);
            Assert::same('png', $qr['extension']);
            Assert::same("\x89PNG\r\n\x1a\n", substr($qr['contents'], 0, 8));

            $pdf = $renderer->render($snapshot, ['DOCUMENT_TYPE' => 'PDF']);
            Assert::same('pdf', $pdf['extension']);
            Assert::same('%PDF-1.4', substr($pdf['contents'], 0, 8));
            Assert::stringContainsString('QR tributario:', $pdf['contents']);
            Assert::stringContainsString('VERI*FACTU', $pdf['contents']);

            $xml = $renderer->render($snapshot, ['DOCUMENT_TYPE' => 'XML']);
            Assert::same('xml', $xml['extension']);
            Assert::stringContainsString('RegistroAlta', $xml['contents']);
        } finally {
            foreach ([$qrencode, $zbar] as $file) {
                if (is_file($file)) {
                    unlink($file);
                }
            }
            if (is_dir($dir)) {
                rmdir($dir);
            }
        }
    }

    public function testRejectsQrWhenDecodedPayloadDiffersFromAeatUrl(): void
    {
        if (PHP_OS_FAMILY === 'Windows') {
            return;
        }

        $dir = sys_get_temp_dir() . '/sif-renderer-mismatch-' . bin2hex(random_bytes(8));
        mkdir($dir, 0700);

        $qrencode = $dir . '/qrencode';
        $zbar = $dir . '/zbarimg';
        $matrixRow = str_repeat('#', 21);
        $xpm = "/* XPM */\nstatic char *qrcode[] = {\n"
            . "\"21 21 2 1\",\n"
            . "\"  c #FFFFFF\",\n"
            . "\"# c #000000\",\n"
            . implode(",\n", array_fill(0, 21, "\"" . $matrixRow . "\""))
            . "\n};\n";

        file_put_contents(
            $qrencode,
            "#!/bin/sh\ncat <<'EOF'\n" . $xpm . "EOF\n"
        );
        file_put_contents(
            $zbar,
            "#!/bin/sh\nprintf '%s\\n' 'https://example.invalid/wrong-payload'\n"
        );
        chmod($qrencode, 0700);
        chmod($zbar, 0700);

        try {
            $snapshot = [
                'invoice' => [
                    'uuid_factura' => '11111111-1111-4111-8111-111111111111',
                    'num_visible' => '12345678/G33',
                    'type' => 'F1',
                    'series' => 'A',
                    'year' => 2024,
                    'issued_at' => '2024-01-01 19:20:30',
                    'invoice_status' => 'ISSUED',
                    'payment_status' => 'PAID',
                    'aeat_status' => 'PENDING',
                ],
                'payload' => [
                    'aeat' => AeatFixtures::snapshot(),
                    'billing' => ['name' => 'CLIENT DE PROVES', 'nif' => '12345678Z'],
                    'totals' => ['total' => '121.00'],
                    'lines' => [[
                        'concept' => 'Formació de prova',
                        'total' => '121.00',
                    ]],
                ],
            ];

            $renderer = new NativeFiscalDocumentRenderer(
                new AeatInvoiceQrUrlBuilder(
                    'https://prewww2.aeat.es/wlpl/TIKE-CONT/ValidarQR'
                ),
                '89890001K',
                'EMISOR DE PRUEBAS',
                $qrencode,
                $zbar,
                36.0,
                6.0
            );

            Assert::throws(\RuntimeException::class, static function () use (
                $renderer,
                $snapshot
            ): void {
                $renderer->render($snapshot, ['DOCUMENT_TYPE' => 'QR']);
            });
        } finally {
            foreach ([$qrencode, $zbar] as $file) {
                if (is_file($file)) {
                    unlink($file);
                }
            }
            if (is_dir($dir)) {
                rmdir($dir);
            }
        }
    }

    public function testRejectsQrOutsideOfficialPhysicalSizeRange(): void
    {
        Assert::throws(\InvalidArgumentException::class, static function (): void {
            new NativeFiscalDocumentRenderer(
                new AeatInvoiceQrUrlBuilder(
                    'https://prewww2.aeat.es/wlpl/TIKE-CONT/ValidarQR'
                ),
                '89890001K',
                'EMISOR',
                'qrencode',
                'zbarimg',
                29.9
            );
        });
    }

    public function testRejectsQrQuietZoneBelowAeatMinimum(): void
    {
        Assert::throws(\InvalidArgumentException::class, static function (): void {
            new NativeFiscalDocumentRenderer(
                new AeatInvoiceQrUrlBuilder(
                    'https://prewww2.aeat.es/wlpl/TIKE-CONT/ValidarQR'
                ),
                '89890001K',
                'EMISOR',
                'qrencode',
                'zbarimg',
                36.0,
                1.9
            );
        });
    }
}
