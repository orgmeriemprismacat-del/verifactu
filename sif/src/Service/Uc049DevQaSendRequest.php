<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/**
 * An explicit manual DEV QA command, not a generic recipient selection.
 * No to/cc/bcc, URL, path, subject or PDF bytes may come from the caller.
 */
final class Uc049DevQaSendRequest
{
    public static function parse(array $body): array
    {
        $keys = array_keys($body);
        sort($keys);
        if ($keys !== ['command_id', 'confirmation', 'document_id']
            || ($body['confirmation'] ?? null) !== 'SEND_DEV_TEST_ONLY'
            || !is_string($body['command_id'] ?? null)
        ) {
            throw SifException::validation('UC049 DEV send requires exact confirmed command');
        }
        $commandId = strtolower($body['command_id']);
        if (preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D', $commandId) !== 1) {
            throw SifException::validation('UC049 DEV command identifier must be UUIDv4');
        }
        return [
            'document_id' => DocumentDownloadId::fromJson($body['document_id']),
            'command_id' => $commandId,
        ];
    }
}
