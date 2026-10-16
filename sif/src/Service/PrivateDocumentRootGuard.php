<?php

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/** Fail closed before a document worker can write under the HTTP document root. */
final class PrivateDocumentRootGuard
{
    public static function assertOutsidePublic(string $storageRoot, string $publicRoot): void
    {
        $storage = realpath(trim($storageRoot));
        if ($storage === false || !is_dir($storage) || !is_writable($storage)) {
            throw new \RuntimeException('Private document root is not configured or writable');
        }

        $public = realpath(trim($publicRoot));
        if ($public === false || !is_dir($public)) {
            throw new \RuntimeException('SIF public root could not be resolved');
        }

        $storage = rtrim($storage, DIRECTORY_SEPARATOR) ?: DIRECTORY_SEPARATOR;
        $public = rtrim($public, DIRECTORY_SEPARATOR) ?: DIRECTORY_SEPARATOR;
        $publicPrefix = $public === DIRECTORY_SEPARATOR
            ? DIRECTORY_SEPARATOR
            : $public . DIRECTORY_SEPARATOR;

        if ($storage === $public || str_starts_with($storage, $publicPrefix)) {
            throw SifException::conflict(
                'Private document root must be outside the HTTP document root. '
                . 'For flat PAY FTP deployments, use private/documents next to public/.'
            );
        }
    }
}
