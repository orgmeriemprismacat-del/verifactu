<?php

namespace Prisma\Sif\Contract;

/**
 * An independent reader must rasterize the FINAL PDF, not the source PNG.
 * An unavailable decoder is a failed verification, never a positive result.
 */
interface PdfQrReadbackVerifierInterface
{
    public function verify(string $pdfBytes, string $expectedUrl, int $expectedSizeMm): array;
}
