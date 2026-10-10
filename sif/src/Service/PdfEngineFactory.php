<?php

namespace Prisma\Sif\Service;

use Prisma\Sif\Contract\PdfEngineInterface;
use Prisma\Sif\Exception\SifException;

final class PdfEngineFactory
{
    public static function fromConfig(array $documents): PdfEngineInterface
    {
        $mode = strtolower(trim((string) ($documents['pdf_engine'] ?? 'tfpdf')));

        if ($mode === 'tfpdf') {
            return new TfpdfPdfEngine(
                (string) ($documents['tfpdf_library'] ?? self::bundledLibraryPath()),
                (string) ($documents['tfpdf_font_directory'] ?? self::bundledFontDirectory())
            );
        }

        if ($mode === 'dompdf') {
            return new DompdfPdfEngine(($documents['dompdf_autoload'] ?? '') ?: null);
        }

        if ($mode === 'auto') {
            try {
                return new DompdfPdfEngine(($documents['dompdf_autoload'] ?? '') ?: null);
            } catch (\Throwable) {
                return new TfpdfPdfEngine(
                    (string) ($documents['tfpdf_library'] ?? self::bundledLibraryPath()),
                    (string) ($documents['tfpdf_font_directory'] ?? self::bundledFontDirectory())
                );
            }
        }

        throw SifException::validation('Unsupported PDF engine mode');
    }

    private static function bundledLibraryPath(): string
    {
        return dirname(__DIR__, 2) . '/vendor/tfpdf/tfpdf.php';
    }

    private static function bundledFontDirectory(): string
    {
        return dirname(__DIR__, 2) . '/vendor/tfpdf/font/unifont';
    }
}
