<?php
declare(strict_types=1);

/**
 * Pure presentation policy for historic and current WEB discount metadata.
 * VALID_DESC records a WEB value, not proof of a SIF review or a payable right.
 */
final class UC116DiscountSummary
{
    public static function present(array $row): array
    {
        $id = filter_var($row['ID'] ?? null, FILTER_VALIDATE_INT);
        $idpag = filter_var($row['IDPAG'] ?? null, FILTER_VALIDATE_INT);
        $type = trim((string) ($row['TIPUS_DESC'] ?? ''));
        $valid = trim((string) ($row['VALID_DESC'] ?? ''));
        $course = trim((string) ($row['CURS'] ?? ''));
        // Old enrollments can have NULL IDPAG or unclassified validation.
        // Show the missing information rather than inventing a new payment
        // identifier or a SIF decision.
        if (!$id || $id < 1 || strlen($course) > 80) {
            throw new RuntimeException('UC116_DISCOUNT_WEB_STATE_UNAVAILABLE', 409);
        }
        $knownType = preg_match('/^[0-9]{1,2}$/D', $type) === 1;
        $knownStatus = in_array($valid, ['0','1','2'], true);
        $labels = [
            '0' => 'Tarifa ordinària',
            '1' => 'Alumne PrisMa',
            '4' => 'Afiliació USOC',
            // Històric confirmat al codi Intranet original; these are
            // restricted-role metadata, never a link to sensitive evidence.
            '5' => 'Discapacitat superior al 33%',
            '6' => 'Família nombrosa',
            '7' => 'Família monoparental',
            '8' => 'Víctima de violència de gènere',
        ];
        $states = [
            '0' => 'Pendent de validació al WEB',
            '1' => 'Validat al WEB',
            '2' => 'Denegat al WEB',
        ];
        // No name, DNI, private evidence URL, document hash, or SIF UUID.
        return [
            'id_insc' => (int) $id,
            'idpag' => $idpag === false || $idpag === null ? null : (int) $idpag,
            'course' => $course === '' ? 'Curs no disponible al registre' : $course,
            'edition' => (string) ($row['ANY'] ?? '') . '/' . (string) ($row['MES'] ?? ''),
            'discount_type' => $knownType ? (int) $type : null,
            'discount_label' => !$knownType ? 'Descompte no classificat al WEB' : ($labels[$type] ?? 'Descompte WEB · tipus ' . $type),
            'validation_status' => $knownStatus ? (int) $valid : null,
            'validation_label' => $knownStatus ? $states[$valid] : 'Estat històric no classificat',
            'payable_recorded' => self::amount($row['A_PAGAR'] ?? null),
            'paid_recorded' => self::amount($row['PAGAMENT'] ?? null),
            'source' => 'WEB_INSCRIPCIONS',
            'sif_documentary_provenance' => 'NOT_VERIFIED_BY_THIS_READ',
            'may_pay' => false,
            'may_decide' => false,
        ];
    }

    private static function amount(mixed $raw): ?string
    {
        if (!is_string($raw) && !is_int($raw) && !is_float($raw)) return null;
        $value = trim((string) $raw);
        // Stored monetary values are displayed as-is, not recalculated using
        // today's tariff (which would rewrite the historical commercial fact).
        return preg_match('/^[0-9]{1,10}(?:\.[0-9]{1,2})?$/D', $value) ? $value : null;
    }
}
