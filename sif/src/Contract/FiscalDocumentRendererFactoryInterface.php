<?php

namespace Prisma\Sif\Contract;

interface FiscalDocumentRendererFactoryInterface
{
    public function create(array $config): FiscalDocumentRendererInterface;
}
