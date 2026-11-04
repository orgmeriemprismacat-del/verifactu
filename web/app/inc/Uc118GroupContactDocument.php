<?php
declare(strict_types=1);
require_once __DIR__ . '/../PrismaWebLayout.php';
require_once PrismaWebLayout::path('inc/Uc087StudentDocument.php');

/**
 * UC118: typed identity of the GROUP CONTACT / school.
 *
 * This is NOT the student's academic identity and is NOT fiscal consent.
 * PAY re-asks the payer and fiscal recipient independently before any intent.
 */
final class Uc118GroupContactDocument
{
    /**
     * @return array{number:string,type:string,country:string}
     */
    public static function fromRequest(
        string $enrollmentType, mixed $number, mixed $type, mixed $issuer
    ): array {
        if (!in_array($enrollmentType, ['grup', 'centre-escolar'], true)
            || !is_string($number) || !is_string($type) || !is_string($issuer)) {
            throw new InvalidArgumentException('UC118_CONTACT_DOCUMENT_FIELDS_INVALID');
        }
        if ($enrollmentType === 'centre-escolar') {
            // The existing school form captures the organisation's CIF/NIF,
            // not an invented personal document of its contact person.
            $canonical = strtoupper((string) preg_replace('/[\s.\-]+/u', '', trim($number)));
            if ($type !== 'CIF' || strtoupper(trim($issuer)) !== 'ES'
                || preg_match('/^[A-Z][0-9]{7}[A-Z0-9]$/D', $canonical) !== 1) {
                throw new InvalidArgumentException('UC118_CONTACT_CIF_INVALID');
            }
            return ['number'=>$canonical, 'type'=>'CIF', 'country'=>'ES'];
        }
        // Reuse the same 5 academic document classes and ISO issuer catalogue
        // as the course enrollment form, not PAY's fiscal IDOtro classification.
        return Uc087StudentDocument::fromRequest([
            'dni'=>$number, 'tipus_document'=>$type,
            'pais_emissor_document'=>$issuer,
        ]);
    }
}
