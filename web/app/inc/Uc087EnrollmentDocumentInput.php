<?php
declare(strict_types=1);
require_once __DIR__ . '/../PrismaWebLayout.php';


require_once PrismaWebLayout::path('inc/Uc087StudentDocument.php');

/**
 * Admission input during the typed-document cutover. Missing classification
 * never authorizes a new enrollment: it may only reach the existing private
 * receipt/product replay before requireTypedForNewEnrollment() rejects it.
 */
final class Uc087EnrollmentDocumentInput
{
    public static function isLegacyReplayRequest(array $request): bool
    {
        // Explicit empty/null/partial fields are typed requests, not a legacy
        // fallback. Do not hide invalid classification by dropping these keys.
        return !array_key_exists('tipus_document', $request)
            && !array_key_exists('pais_emissor_document', $request);
    }

    /** @return array{type:string,country:string,number:string}|null */
    public static function fromRequest(array $request): ?array
    {
        if (!self::isLegacyReplayRequest($request)) {
            return Uc087StudentDocument::fromRequest($request);
        }
        $rawDocument = $request['dni'] ?? null;
        if (!is_string($rawDocument) || trim($rawDocument) === ''
            || strlen(trim($rawDocument)) > 30
            || preg_match('/[^\x20-\x7e]/', $rawDocument) === 1) {
            throw new InvalidArgumentException('UC087_LEGACY_DOCUMENT_INVALID');
        }
        // Keep the original POST and legacy Text normalization unchanged so
        // the original capability's payload hash can still be verified.
        return null;
    }

    /** Must run after the proven-replay return and before any new side effect. */
    public static function requireTypedForNewEnrollment(?array $student): void
    {
        if ($student === null) {
            throw new InvalidArgumentException('UC087_DOCUMENT_FIELDS_REQUIRED', 422);
        }
    }
}
