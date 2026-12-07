<?php

declare(strict_types=1);

/**
 * UC-020b public request selection boundary. No entitlement and no pricing.
 * A provisional documentary request may record a future installment plan
 * but never start a partial payment. It cannot silently combine discounts,
 * credit, gift or another category. Any unapproved variant is rejected
 * before taking the UC-107 academic mutex or touching the WEB database.
 */
final class UC020bPendingSelectionGuard
{
    /**
     * Installment selection is a future payment preference, not collection.
     * Accept only the exact WEB string literals; reject arrays and booleans.
     */
    public static function installmentRequested(array $posted): int
    {
        $raw=$posted['pagFrac']??'no';
        if(in_array($raw,['no','No','NO','0'],true))return 0;
        if(in_array($raw,['yes','Yes','YES','1'],true))return 1;
        throw new RuntimeException('UC020B_PENDING_COMBINATIONS_NOT_APPROVED',409);
    }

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
        // Record the plan only. A pending documentary discount may never
        // authorize payment, invoices, credits or combined promotions.
        self::installmentRequested($posted);
        if (($posted['aplicarSaldo'] ?? '0') !== '0'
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
