<?php

namespace Prisma\Sif\Contract;

interface QrDecoderVerifierInterface
{
    public function assertDecodesTo(string $pngBytes, string $expectedPayload): void;
}
