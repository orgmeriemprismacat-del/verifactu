<?php

namespace Prisma\Sif\Service;

use Prisma\Sif\Contract\QrCodePayloadDecoderInterface;
use Prisma\Sif\Exception\SifException;

final class ZbarCliQrDecoder implements QrCodePayloadDecoderInterface
{
    public function __construct(private string $binary = '/usr/bin/zbarimg')
    {
        $this->binary = trim($this->binary);
        if ($this->binary === '' || !is_file($this->binary) || !is_executable($this->binary)) {
            throw new \RuntimeException('zbarimg binary is not available');
        }
    }

    public function decode(string $pngBytes): string
    {
        if (!str_starts_with($pngBytes, "\x89PNG\r\n\x1a\n")) {
            throw SifException::validation('QR decode input is not a PNG');
        }

        $tmp = tempnam(sys_get_temp_dir(), 'sif-qr-decode-');
        if ($tmp === false) {
            throw new \RuntimeException('Could not create QR decode temporary file');
        }
        $png = $tmp . '.png';
        @unlink($tmp);
        if (file_put_contents($png, $pngBytes, LOCK_EX) !== strlen($pngBytes)) {
            @unlink($png);
            throw new \RuntimeException('Could not persist QR decode input');
        }
        @chmod($png, 0600);

        $pipes = [];
        $process = proc_open(
            [$this->binary, '--quiet', '--raw', '--set', 'disable', '--set', 'qrcode.enable', $png],
            [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes
        );
        if (!is_resource($process)) {
            @unlink($png);
            throw new \RuntimeException('Could not start zbarimg');
        }

        fclose($pipes[0]);
        $stdout = stream_get_contents($pipes[1]);
        $stderr = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $exit = proc_close($process);
        @unlink($png);

        $decoded = rtrim((string) $stdout, "\r\n");
        if ($exit !== 0 || $decoded === '') {
            throw SifException::conflict('QR decode failed: ' . trim((string) $stderr));
        }

        return $decoded;
    }
}
