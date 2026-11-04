<?php
declare(strict_types=1);
require_once __DIR__ . '/../PrismaWebLayout.php';

require_once PrismaWebLayout::path('inc/Uc087StudentDocument.php');

/** Academic GRUP participant metadata; legacy positions 0–10 stay unchanged. */
final class Uc087GroupStudentDocument
{
    /** @return array{type:string,country:string,number:string} */
    public static function fromParticipant(array $row): array
    {
        $document = Uc087StudentDocument::fromRequest([
            'dni' => $row[2] ?? null,
            'tipus_document' => $row[11] ?? null,
            'pais_emissor_document' => $row[12] ?? null,
        ]);
        // Staging already canonicalizes once. An old or altered session must
        // be corrected before a new enrollment, never silently reclassified.
        if ($document['number'] !== ($row[2] ?? null)
            || $document['type'] !== ($row[11] ?? null)
            || $document['country'] !== ($row[12] ?? null)) {
            throw new InvalidArgumentException('UC087_GROUP_DOCUMENT_CHANGED');
        }
        return $document;
    }

    /** @return array<string,array{type:string,country:string,number:string}> */
    public static function map(array $participants): array
    {
        $documents = [];
        foreach ($participants as $row) {
            if (!is_array($row)) throw new InvalidArgumentException('UC087_GROUP_DOCUMENT_REQUIRED');
            $document = self::fromParticipant($row);
            $number = $document['number'];
            if (isset($documents[$number]) && $documents[$number] !== $document) {
                throw new RuntimeException('UC087_ACADEMIC_DOCUMENT_IDENTITY_COLLISION');
            }
            // Same-number/same-class duplicates remain subject to the original
            // UC107 duplicate batch key; do not redefine the academic identity.
            $documents[$number] = $document;
        }
        return $documents;
    }
}
