<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/**
 * Private UC-049 PDF email PREVIEW input; never a command to send.
 * The billing mailbox comes from the frozen fiscal record, not the caller.
 */
final class Uc049PreviewRequest
{
    public static function documentId(array $payload): int
    {
        if (array_keys($payload) !== ['document_id']) {
            throw SifException::validation('UC049 preview accepts document_id only');
        }

        return DocumentDownloadId::fromJson($payload['document_id']);
    }
}
