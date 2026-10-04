<?php

namespace Prisma\Sif\Service;

use Prisma\Sif\Contract\PdfEngineInterface;

final class DompdfPdfEngine implements PdfEngineInterface
{
    public function __construct(?string $autoloadPath = null)
    {
        if (!class_exists('Dompdf\\Dompdf') && !class_exists('DOMPDF') && $autoloadPath !== null) {
            $autoloadPath = trim($autoloadPath);
            if ($autoloadPath !== '' && is_file($autoloadPath)) {
                require_once $autoloadPath;
            }
        }

        if (!class_exists('Dompdf\\Dompdf') && !class_exists('DOMPDF')) {
            throw new \RuntimeException('Dompdf is not available');
        }
    }

    public function renderHtml(string $html): string
    {
        if (class_exists('Dompdf\\Dompdf')) {
            $dompdf = new \Dompdf\Dompdf();
            $dompdf->setPaper('A4', 'portrait');
            $dompdf->loadHtml($html, 'UTF-8');
            $dompdf->render();
            $bytes = $dompdf->output();
        } else {
            $dompdf = new \DOMPDF();
            $dompdf->set_paper('A4', 'portrait');
            $dompdf->load_html($html, 'UTF-8');
            $dompdf->render();
            $bytes = $dompdf->output();
        }

        if (!is_string($bytes) || !str_starts_with($bytes, '%PDF-')) {
            throw new \RuntimeException('Dompdf did not produce a PDF');
        }

        return $bytes;
    }
}
