<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Domain\DecimalAmount;
use Prisma\Sif\Exception\SifException;

/**
 * UC-116 denied documentary price offer acceptance precondition.
 *
 * Pure guard: DOES NOT update WEB, issue payment links or charge anything.
 * The caller must authenticate the real enrollee using the private UC-107
 * confirmation capability, lock WEB + the projection and obtain a fresh quote.
 */
final class DiscountEvidenceDenialAcceptancePolicy
{
    /**
     * @return array{enrollment_id:int,idpag:int,target_type:int,target_amount:string,request_id:string}
     */
    public static function assertAcceptable(
        array $enrollment,
        array $projection,
        array $trustedQuote,
        string $requestId,
        string $validatedSubjectKey
    ): array {
        if (!preg_match('/^[A-Za-z0-9._:-]{8,120}$/D', $requestId)
            || !preg_match('/^legacy-dni-sha256:[a-f0-9]{64}$/D', $validatedSubjectKey)) {
            throw SifException::validation('UC116 authenticated acceptance binding missing.');
        }
        SensitiveDiscountEconomicEffectGuard::assertNoLegacyInvoice($enrollment['FACTURA_RELACIONADA'] ?? null);
        $id = (int) ($enrollment['ID'] ?? 0);
        $idpag = (int) ($enrollment['IDPAG'] ?? 0);
        $document = strtoupper((string) preg_replace('/[\s.\-]+/u', '', trim((string) ($enrollment['DNI'] ?? ''))));
        if ($id < 1 || $idpag < 1 || $document === ''
            || !hash_equals($validatedSubjectKey, 'legacy-dni-sha256:'.hash('sha256', $document))
            || !in_array((string) ($enrollment['TIPUS_DESC'] ?? ''), ['5','6','7','8'], true)
            || (string) ($enrollment['VALID_DESC'] ?? '') !== '0'
            || (string) ($enrollment['GENERAT'] ?? '') !== '0'
            || !in_array((string) ($enrollment['INSC CURS'] ?? ''), ['0','1'], true)
            || (string) ($projection['ID_INSC'] ?? '') !== (string) $id
            || (string) ($projection['IDPAG'] ?? '') !== (string) $idpag
            || (string) ($projection['ORIGINAL_TYPE'] ?? '') !== (string) $enrollment['TIPUS_DESC']
            || (string) ($projection['DECISION'] ?? '') !== 'REJECTED'
            || (string) ($projection['STATE'] ?? '') !== 'AWAITING_RECONFIRMATION'
            || !preg_match('/^[a-f0-9-]{36}$/D', (string) ($projection['UUID_VALIDATION'] ?? ''))
            || !in_array((int) ($projection['TARGET_TYPE'] ?? -1), [0,1], true)) {
            throw SifException::conflict('UC116 denied offer cannot be accepted for this enrollment.');
        }
        try {
            $paid = DecimalAmount::cents($enrollment['PAGAMENT'] ?? null);
            $old = DecimalAmount::cents($enrollment['A_PAGAR'] ?? null);
            $savedOld = DecimalAmount::cents($projection['ORIGINAL_AMOUNT'] ?? null);
            $savedAmount = DecimalAmount::cents($projection['TARGET_AMOUNT'] ?? null);
            $currentAmount = DecimalAmount::cents($trustedQuote['net_amount'] ?? null);
        } catch (\Throwable) {
            throw SifException::conflict('UC116 offer requires precise, current monetary values.');
        }
        if ($paid !== 0 || $old <= 0 || $savedOld !== $old || $savedAmount <= 0
            || $savedAmount !== $currentAmount
            || (int) ($projection['TARGET_TYPE'] ?? -1) !== (int) ($trustedQuote['discount_type'] ?? -1)
            || (string) ($projection['REQUEST_ID'] ?? '') === ''
            || ($trustedQuote['requires_reconfirmation'] ?? null) !== true) {
            throw SifException::conflict('UC116 denied offer changed or payment was already started.');
        }
        return [
            'enrollment_id' => $id,
            'idpag' => $idpag,
            'target_type' => (int) $projection['TARGET_TYPE'],
            'target_amount' => DecimalAmount::format($currentAmount),
            'request_id' => $requestId,
        ];
    }
}
