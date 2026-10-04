<?php

namespace Prisma\Sif\Service;

use Prisma\Sif\Contract\QrRendererInterface;

/**
 * Runtime QR renderer backed by the standard qrencode CLI.
 * It is invoked without a shell, always at error-correction level M.
 */
final class QrCodeRenderer implements QrRendererInterface
{
    public function __construct(private ?string $binary = null)
    {
        $this->binary = trim((string) ($this->binary ?? getenv('SIF_QRENCODE_BIN') ?: 'qrencode'));
        if ($this->binary === '') {
            throw new \RuntimeException('QR renderer binary is not configured.');
        }
    }

    public function renderPng(string $payload): string
    {
        $payload = trim($payload);
        if ($payload === '' || strlen($payload) > 2048) {
            throw new \InvalidArgumentException('Invalid QR payload.');
        }

        $tmp = tempnam(sys_get_temp_dir(), 'sif-qr-');
        if ($tmp === false) {
            throw new \RuntimeException('Could not allocate QR temporary file.');
        }

        try {
            $command = [
                $this->binary,
                '-l', 'M',
                '-m', '4',
                '-s', '10',
                '-t', 'PNG',
                '-o', $tmp,
                $payload,
            ];
            $pipes = [];
            $process = @proc_open(
                $command,
                [
                    0 => ['pipe', 'r'],
                    1 => ['pipe', 'w'],
                    2 => ['pipe', 'w'],
                ],
                $pipes
            );
            if (!is_resource($process)) {
                throw new \RuntimeException('Could not start qrencode.');
            }
            fclose($pipes[0]);
            $stdout = stream_get_contents($pipes[1]);
            $stderr = stream_get_contents($pipes[2]);
            fclose($pipes[1]);
            fclose($pipes[2]);
            $exit = proc_close($process);
            if ($exit !== 0) {
                throw new \RuntimeException(
                    'qrencode failed' . ($stderr !== '' ? ': ' . trim($stderr) : '')
                );
            }

            $bytes = file_get_contents($tmp);
            if (!is_string($bytes) || !str_starts_with($bytes, "\x89PNG\r\n\x1a\n")) {
                throw new \RuntimeException('qrencode did not produce a valid PNG.');
            }

            return $bytes;
        } finally {
            @unlink($tmp);
        }
    }
}
