<?php

namespace Prisma\Sif\Contract;

interface QrCodePayloadDecoderInterface
{
    public function decode(string $pngBytes): string;
}
