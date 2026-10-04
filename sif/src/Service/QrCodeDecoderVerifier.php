<?php

namespace Prisma\Sif\Service;

use Prisma\Sif\Contract\QrDecoderVerifierInterface;

/** Decodes generated QR PNG bytes with zbarimg and verifies the exact fiscal URL round-trip. */
final class QrCodeDecoderVerifier implements QrDecoderVerifierInterface
{
    public function __construct(private ?string $binary = null)
    {
        $this->binary = trim((string) ($this->binary ?? getenv('SIF_ZBARIMG_BIN') ?: 'zbarimg'));
        if ($this->binary === '') {
            throw new \RuntimeException('QR decoder binary is not configured.');
        }
    }

    public function assertDecodesTo(string $pngBytes, string $expectedPayload): void
    {
        if (!str_starts_with($pngBytes, "\x89PNG\r\n\x1a\n")) {
            throw new \InvalidArgumentException('QR verification requires PNG bytes.');
        }

        $tmp = tempnam(sys_get_temp_dir(), 'sif-qr-verify-');
        if ($tmp === false || file_put_contents($tmp, $pngBytes) !== strlen($pngBytes)) {
            if (is_string($tmp)) {
                @unlink($tmp);
            }
            throw new \RuntimeException('Could not persist temporary QR for decoding.');
        }

        try {
            $pipes = [];
            $process = @proc_open(
                [$this->binary, '--quiet', '--raw', $tmp],
                [
                    0 => ['pipe', 'r'],
                    1 => ['pipe', 'w'],
                    2 => ['pipe', 'w'],
                ],
                $pipes
            );
            if (!is_resource($process)) {
                throw new \RuntimeException('Could not start zbarimg.');
            }
            fclose($pipes[0]);
            $stdout = stream_get_contents($pipes[1]);
            $stderr = stream_get_contents($pipes[2]);
            fclose($pipes[1]);
            fclose($pipes[2]);
            $exit = proc_close($process);
            if ($exit !== 0) {
                throw new \RuntimeException(
                    'zbarimg failed' . ($stderr !== '' ? ': ' . trim($stderr) : '')
                );
            }

            if (rtrim((string) $stdout, "\r\n") !== $expectedPayload) {
                throw new \RuntimeException('Generated QR does not decode to the expected AEAT URL.');
            }
        } finally {
            @unlink($tmp);
        }
    }
}
