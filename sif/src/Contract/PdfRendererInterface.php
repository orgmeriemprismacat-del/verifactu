<?php

namespace Prisma\Sif\Contract;

interface PdfRendererInterface
{
    public function render(string $html): string;
}
