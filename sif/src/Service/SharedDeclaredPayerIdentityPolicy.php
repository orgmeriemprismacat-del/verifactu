<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/**
 * One classification contract for PACK/GRUP PAY-declared receipt payer.
 *
 * A checkout declaration is not bank-account ownership evidence. Only the
 * unambiguous PERSON/ENTITY document shapes already accepted by settlement
 * can open a *new* shared Redsys intent. Unrecognized documents require
 * REVIEW/manual reconciliation before a card is charged.
 */
final class SharedDeclaredPayerIdentityPolicy
{
    /** @return array{type:string,ref:string} */
    public static function classify(string $rawDocument): array
    {
        $document = strtoupper((string) preg_replace('/[\s.\-]/', '', $rawDocument));
        if (preg_match('/^(?:[0-9]{8}[A-Z]|[XYZ][0-9]{7}[A-Z])$/D', $document)) {
            $type = 'PERSON';
        } elseif (preg_match('/^[ABCDEFGHJKLMNPQRSUVW][0-9]{7}[0-9A-J]$/D', $document)) {
            $type = 'ENTITY';
        } else {
            throw SifException::conflict(
                'PAY payer document has no unambiguous person/entity classification'
            );
        }

        return [
            'type' => $type,
            'ref' => 'DOC-SHA256:' . hash('sha256', $document),
        ];
    }
}
