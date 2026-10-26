<?php
declare(strict_types=1);
namespace Prisma\Sif\Service;

use Prisma\Sif\Domain\DecimalAmount;
use Prisma\Sif\Exception\SifException;

/** Pure fail-closed UC116 documentary decision -> WEB price projection plan. */
final class DiscountEvidenceCommercialProjectionPolicy
{
    /** @param array<string,mixed> $enrollment @param array<string,mixed> $decision */
    public static function assertBinding(array $enrollment, array $decision): void
    {
        SensitiveDiscountEconomicEffectGuard::assertNoLegacyInvoice($enrollment['FACTURA_RELACIONADA'] ?? null);
        if ((string) ($enrollment['ID'] ?? '') !== (string) ($decision['ID_INSC'] ?? '')
            || (string) ($enrollment['IDPAG'] ?? '') !== (string) ($decision['IDPAG'] ?? '')
            || (string) ($enrollment['TIPUS_DESC'] ?? '') !== (string) ($decision['DISCOUNT_TYPE'] ?? '')
            || !in_array((string) ($enrollment['TIPUS_DESC'] ?? ''), ['5','6','7','8'], true)
            || (string) ($enrollment['VALID_DESC'] ?? '') !== '0'
            || (string) ($enrollment['GENERAT'] ?? '') !== '0'
            || !in_array((string) ($enrollment['INSC CURS'] ?? ''), ['0','1'], true)
            || !in_array((string) ($decision['DECISION'] ?? ''), ['APPROVED','REJECTED'], true)
            || trim((string) ($enrollment['DNI'] ?? '')) === '') {
            throw SifException::conflict('UC116 commercial projection binding changed.');
        }
        if (self::cents($enrollment['PAGAMENT'] ?? null) !== 0 || self::cents($enrollment['A_PAGAR'] ?? null) <= 0) {
            throw SifException::conflict('UC116 documentary enrollment has financial effects.');
        }
        $normalized = strtoupper((string) preg_replace('/[\s.\-]+/u', '', trim((string) $enrollment['DNI'])));
        if (!hash_equals((string) ($decision['SUBJECT_PARTY_KEY'] ?? ''), 'legacy-dni-sha256:' . hash('sha256', $normalized))) {
            throw SifException::conflict('UC116 documentary subject mismatch.');
        }
        if ((string) ($enrollment['CURS'] ?? '') !== (string) ($decision['PRODUCT_CODE'] ?? '')
            || ((string) ($enrollment['ANY'] ?? '') . '/' . str_pad((string) ($enrollment['MES'] ?? ''), 2, '0', STR_PAD_LEFT))
               !== (string) ($decision['PRODUCT_EDITION'] ?? '')) {
            throw SifException::conflict('UC116 documentary course mismatch.');
        }
    }

    /** Calculate a quote, never a charge, from server-validated and unique SQL tariffs. */
    public static function plan(array $enrollment, array $decision, mixed $base, mixed $documentPrice,
        bool $prismaStudentEligible, mixed $prismaStudentPrice): array
    {
        self::assertBinding($enrollment, $decision);
        $original = self::cents($enrollment['A_PAGAR']);
        $baseCents = self::cents($base);
        $documentCents = self::cents($documentPrice);
        if ($baseCents <= 0 || $documentCents <= 0 || $documentCents > $baseCents || $documentCents !== $original) {
            throw SifException::conflict('UC116 documentary price was changed; manual reconfirmation required.');
        }
        $approved = $decision['DECISION'] === 'APPROVED';
        $type = $approved ? (int) $enrollment['TIPUS_DESC'] : ($prismaStudentEligible ? 1 : 0);
        $net = $approved ? $documentCents : ($prismaStudentEligible ? self::cents($prismaStudentPrice) : $baseCents);
        if ($net <= 0 || $net > $baseCents || (!$approved && $prismaStudentEligible && $net === $baseCents)) {
            throw SifException::conflict('UC116 replacement offer has invalid authoritative price.');
        }
        return [
            'decision' => $decision['DECISION'],
            // Manual documentary decision applies the corresponding tariff;
            // the pupil may subsequently request the ordinary cancellation.
            'state' => 'APPLIED',
            'target_type' => $type,
            'original_amount' => DecimalAmount::format($original),
            'base_amount' => DecimalAmount::format($baseCents),
            'target_amount' => DecimalAmount::format($net),
        ];
    }

    private static function cents(mixed $value): int
    {
        if (!is_string($value) && !is_int($value)) {
            throw SifException::conflict('UC116 requires exact authoritative monetary values.');
        }
        try { return DecimalAmount::cents($value); }
        catch (\Throwable $invalid) { throw SifException::conflict('UC116 requires exact authoritative monetary values.'); }
    }
}
