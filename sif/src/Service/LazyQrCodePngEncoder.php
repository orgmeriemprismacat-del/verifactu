<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Contract\QrCodePngEncoderInterface;

/** Resolves only on demand; failed initialization is never cached. */
final class LazyQrCodePngEncoder implements QrCodePngEncoderInterface
{
    private ?QrCodePngEncoderInterface $encoder = null;

    /** @param \Closure(): QrCodePngEncoderInterface $factory */
    public function __construct(private \Closure $factory)
    {
    }

    public function encode(string $payload, string $errorCorrection = 'M'): string
    {
        $this->encoder ??= ($this->factory)();

        return $this->encoder->encode($payload, $errorCorrection);
    }
}
