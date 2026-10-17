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
        $type = (string) ($row['TIPUS_DESC'] ?? '');
        $valid = (string) ($row['VALID_DESC'] ?? '');
        $course = trim((string) ($row['CURS'] ?? ''));
        if (!$id || $id < 1 || !$idpag || $idpag < 1
            || !preg_match('/^[0-9]{1,2}$/D', $type)
            || !in_array($valid, ['0','1','2'], true)
            || $course === '' || strlen($course) > 80) {
            throw new RuntimeException('UC116_DISCOUNT_WEB_STATE_UNAVAILABLE', 409);
        }
        $labels = [
            '0' => 'Tarifa ordinària',
            '1' => 'Alumne PrisMa',
            '4' => 'Afiliació USOC',
            '5' => 'Descompte documental · tipus 5',
            '6' => 'Descompte documental · tipus 6',
            '7' => 'Descompte documental · tipus 7',
            '8' => 'Descompte documental · tipus 8',
        ];
        $states = [
            '0' => 'Pendent de validació al WEB',
            '1' => 'Validat al WEB',
            '2' => 'Denegat al WEB',
        ];
        // No name, DNI, private evidence URL, document hash, or SIF UUID.
        return [
            'id_insc' => (int) $id,
            'idpag' => (int) $idpag,
            'course' => $course,
            'edition' => (string) ($row['ANY'] ?? '') . '/' . (string) ($row['MES'] ?? ''),
            'discount_type' => (int) $type,
            'discount_label' => $labels[$type] ?? 'Descompte WEB · tipus ' . $type,
            'validation_status' => (int) $valid,
            'validation_label' => $states[$valid],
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
