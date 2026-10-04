<?php

namespace Prisma\Sif\Contract;

interface QrCodePngEncoderInterface
{
    public function encode(string $payload, string $errorCorrection = 'M'): string;
}
