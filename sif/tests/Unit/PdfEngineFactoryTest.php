<?php

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Service\PdfEngineFactory;
use Prisma\Sif\Service\TfpdfPdfEngine;
use Prisma\Sif\Tests\Support\Assert;

final class PdfEngineFactoryTest
{
    public function testDefaultsToBundledTfpdfEngine(): void
    {
        $engine = PdfEngineFactory::fromConfig([]);

        Assert::same(TfpdfPdfEngine::class, get_class($engine));
    }
}
