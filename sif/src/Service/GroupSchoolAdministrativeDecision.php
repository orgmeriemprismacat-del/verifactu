<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/** A finance operator's recorded decision; never a bank or fiscal approval. */
final class GroupSchoolAdministrativeDecision
{
    public function fromRequest(array $record, string $authenticatedActor): array
    {
        $keys = ['school_party_ref', 'authorization_ref', 'decision_version',
            'statement', 'tax_recipient_resolution'];
        if (array_diff(array_keys($record), $keys) !== []
            || array_diff($keys, array_keys($record)) !== []
            || $authenticatedActor === '' || strlen($authenticatedActor) > 120
            || !is_int($record['decision_version']) || $record['decision_version'] < 1
            || $record['tax_recipient_resolution'] !== 'PRESERVE_ORIGINAL') {
            throw SifException::validation('Invalid administrative school decision or fiscal recipient');
        }
        foreach (['school_party_ref' => 120, 'authorization_ref' => 120,
            'statement' => 2000] as $key => $limit) {
            if (!is_string($record[$key]) || trim($record[$key]) === ''
                || strlen($record[$key]) > $limit
                || preg_match('/[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]/', $record[$key])) {
                throw SifException::validation('Missing school identity or administrative evidence');
            }
            $record[$key] = trim($record[$key]);
        }
        // Stable field order and server-authenticated actor: caller cannot
        // supply an actor, debt amount, evidence hash or reconciliation flag.
        $canonical = [];
        foreach ($keys as $key) {
            $canonical[$key] = $record[$key];
        }
        $evidence = hash('sha256', json_encode([
            'actor' => $authenticatedActor, 'decision' => $canonical,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
        return [
            'school_party_ref' => $canonical['school_party_ref'],
            'authorization_ref' => $canonical['authorization_ref'],
            'decision_version' => $canonical['decision_version'],
            'authorized_actor' => $authenticatedActor,
            'evidence_sha256' => $evidence,
            'scope' => 'ALL_UNPAID',
            'tax_recipient_resolution' => 'PRESERVE_ORIGINAL',
            'administrative_record' => $canonical,
        ];
    }
}
