<?php

namespace Prisma\Sif\Service;

use Prisma\Sif\Contract\QrCodePngEncoderInterface;
use Prisma\Sif\Exception\SifException;

final class QrencodeCliPngEncoder implements QrCodePngEncoderInterface
{
    public function __construct(private string $binary = '/usr/bin/qrencode')
    {
        $this->binary = trim($this->binary);
        if ($this->binary === '' || !is_file($this->binary) || !is_executable($this->binary)) {
            throw new \RuntimeException('qrencode binary is not available');
        }
    }

    public function encode(string $payload, string $errorCorrection = 'M'): string
    {
        $payload = trim($payload);
        $level = strtoupper(trim($errorCorrection));
        if ($payload === '' || !in_array($level, ['L', 'M', 'Q', 'H'], true)) {
            throw SifException::validation('Invalid QR payload or error-correction level');
        }

        $tmp = tempnam(sys_get_temp_dir(), 'sif-qr-');
        if ($tmp === false) {
            throw new \RuntimeException('Could not create QR temporary file');
        }
        $png = $tmp . '.png';
        @unlink($tmp);

        $pipes = [];
        $process = proc_open(
            [$this->binary, '-l', $level, '-m', '4', '-s', '8', '-o', $png, '--', $payload],
            [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes
        );

        if (!is_resource($process)) {
            throw new \RuntimeException('Could not start qrencode');
        }

        fclose($pipes[0]);
        $stdout = stream_get_contents($pipes[1]);
        $stderr = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $exit = proc_close($process);

        try {
            if ($exit !== 0 || !is_file($png)) {
                throw new \RuntimeException('qrencode failed: ' . trim((string) ($stderr ?: $stdout)));
            }
            $bytes = file_get_contents($png);
            if ($bytes === false || !str_starts_with($bytes, "\x89PNG\r\n\x1a\n")) {
                throw SifException::conflict('QR encoder did not produce a valid PNG');
            }
            return $bytes;
        } finally {
            @unlink($png);
        }
    }
}
