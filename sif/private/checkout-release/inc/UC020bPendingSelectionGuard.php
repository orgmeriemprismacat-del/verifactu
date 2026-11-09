<?php

declare(strict_types=1);

/**
 * UC-020b public request selection boundary. No entitlement and no pricing.
 * A sensitive provisional application cannot silently combine discounts,
 * partial payment, credit, gift or another category. Any unapproved variant
 * is rejected before taking UC-107 academic mutex or touching WEB database.
 */
final class UC020bPendingSelectionGuard
{
    public static function assertCompatible(array $posted, int $type): void
    {
        if (!in_array($type, [5,6,7,8], true)) {
            throw new RuntimeException('UC020B_DOCUMENTARY_TYPE_REQUIRED', 422);
        }
        foreach (['promocioAplicada','promocioATrobadaplicada',
            'saldoSeleccionat','importSaldoSollicitat'] as $unsupported) {
            if (($posted[$unsupported] ?? '') !== '') {
                throw new RuntimeException('UC020B_PENDING_COMBINATIONS_NOT_APPROVED', 409);
            }
        }
        if (($posted['aplicarSaldo'] ?? '0') !== '0'
            || !in_array(($posted['pagFrac'] ?? 'no'), ['no','No','NO','0'], true)
            || !in_array(($posted['novell'] ?? 'no'), ['no','No','NO','0'], true)) {
            throw new RuntimeException('UC020B_PENDING_COMBINATIONS_NOT_APPROVED', 409);
        }
        $selection = [
            5 => 'checkDiscapacitat',
            6 => 'checkFamNum',
            7 => 'checkFamMono',
            8 => 'checkVictViolencia',
        ];
        foreach ($selection as $candidate => $field) {
            $expected = $candidate === $type ? '1' : '0';
            if (($posted[$field] ?? '0') !== $expected) {
                throw new RuntimeException('UC020B_PENDING_SELECTION_INCOHERENT', 409);
            }
        }
        foreach (['checkUSOC','checkCarnet','checkNovell'] as $field) {
            if (($posted[$field] ?? '0') !== '0') {
                throw new RuntimeException('UC020B_PENDING_SELECTION_INCOHERENT', 409);
            }
        }
    }
}
