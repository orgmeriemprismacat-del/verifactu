<?php
declare(strict_types=1);

/**
 * SELECT-only WEB bridge for UC-023. Never accepts IDPAG as browser truth:
 * it comes from the canonical enrollment row and SIF independently verifies
 * the exact CURS_PAYMENT immutable source. Shared IDPAG is NOT an enrollment.
 */
final class Uc023WebEnrollmentIdpagReader
{
    public function lookup(object $db, mixed $id): array
    {
        $idInsc = self::positive($id);
        $stmt = $db->prepare('SELECT ID, IDPAG FROM inscripcions WHERE ID = ? LIMIT 2');
        if (!$stmt || $stmt->bind_param('i', $idInsc) !== true
            || $stmt->execute() !== true || $stmt->store_result() !== true) {
            throw new RuntimeException('No es pot rellegir la matrícula WEB', 503);
        }
        if ($stmt->num_rows !== 1) {
            throw new RuntimeException('La matrícula WEB falta o és ambigua', 409);
        }
        if ($stmt->bind_result($actualId, $idpag) !== true
            || $stmt->fetch() !== true) {
            throw new RuntimeException('La matrícula WEB és incompleta', 503);
        }
        if (self::positive($actualId) !== $idInsc) {
            throw new RuntimeException('La identitat de matrícula WEB ha canviat', 409);
        }
        return ['id_insc'=>$idInsc, 'idpag'=>self::positive($idpag),
            'origin'=>'WEB_ENROLLMENT_READ_ONLY', 'payment_authorized'=>false];
    }

    private static function positive(mixed $v): int
    {
        if (!is_string($v) && !is_int($v)) {
            throw new InvalidArgumentException('ID matrícula/pagament invàlid', 422);
        }
        $raw = (string) $v;
        $max = (string) PHP_INT_MAX;
        if (preg_match('/^[1-9][0-9]*$/D', $raw) !== 1
            || strlen($raw) > strlen($max)
            || (strlen($raw) === strlen($max) && strcmp($raw, $max) > 0)) {
            throw new InvalidArgumentException('ID matrícula/pagament invàlid', 422);
        }
        return (int) $raw;
    }
}
