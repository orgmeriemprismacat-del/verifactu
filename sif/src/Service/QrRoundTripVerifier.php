<?php

namespace Prisma\Sif\Service;

use Prisma\Sif\Contract\QrCodePayloadDecoderInterface;
use Prisma\Sif\Contract\QrCodePngEncoderInterface;
use Prisma\Sif\Exception\SifException;

final class QrRoundTripVerifier
{
    public function __construct(
        private QrCodePngEncoderInterface $encoder,
        private QrCodePayloadDecoderInterface $decoder
    ) {
    }

    public function verify(string $payload): array
    {
        $png = $this->encoder->encode($payload, 'M');
        $decoded = $this->decoder->decode($png);
        if (!hash_equals($payload, $decoded)) {
            throw SifException::conflict('QR round-trip decoded payload differs from source URL');
        }

        return [
            'ok' => true,
            'error_correction' => 'M',
            'payload_hash' => hash('sha256', $decoded),
            'png_hash' => hash('sha256', $png),
            'png_size' => strlen($png),
        ];
    }
}
