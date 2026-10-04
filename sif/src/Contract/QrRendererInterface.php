<?php

namespace Prisma\Sif\Contract;

interface QrRendererInterface
{
    public function renderPng(string $payload): string;
}
