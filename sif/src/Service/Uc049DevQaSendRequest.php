<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/**
 * A fixed manual invoice command, with scope selected by the server route.
 * No to/cc/bcc, URL, path, subject or PDF bytes may come from the caller.
 */
final class Uc049DevQaSendRequest
{
    public static function parse(array $body, string $scope = Uc049InvoiceMailScope::QA): array
    {
        $definition = Uc049InvoiceMailScope::definition($scope);
        $keys = array_keys($body);
        sort($keys);
        if ($keys !== ['command_id', 'confirmation', 'document_id']
            || ($body['confirmation'] ?? null) !== $definition['send_confirmation']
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
