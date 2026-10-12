<?php
declare(strict_types=1);

/**
 * Sandbox-only bridge for historical V1 callbacks. It binds the unsigned
 * MerchantURL path/query identity to the SIF-independent server checkout.
 * It DOES NOT provide a payment ledger, replay lock or fiscal authorization.
 */
final class TallerLegacyCallbackToken
{
    private const MAX_AGE = 172800; // 48h; later callbacks need manual review.

    public static function issue(int $idpag, string $order, int $cents, string $fraction): string
    {
        self::assertFields($idpag, $order, $cents, $fraction);
        $expires = time() + self::MAX_AGE;
        return 't1.' . $expires . '.' . self::mac($idpag, $order, $cents, $fraction, $expires);
    }

    public static function verify(array $query, string $signedOrder, int $signedCents): int
    {
        $id = $query['idPag'] ?? null;
        $fraction = $query['frac'] ?? null;
        $value = $query['proof'] ?? null;
        if (!is_string($id) || !preg_match('/^[1-9][0-9]{0,11}$/D', $id)
            || !is_string($fraction) || !is_string($value)
            || !preg_match('/^t1\\.([1-9][0-9]{0,11})\\.([a-f0-9]{64})$/D', $value, $m)) {
            throw new RuntimeException('TALLER_LEGACY_CALLBACK_PROOF_REQUIRED');
        }
        $idpag = (int) $id;
        $expires = (int) $m[1];
        self::assertFields($idpag, $signedOrder, $signedCents, $fraction);
        if ($expires <= time() || $expires > time() + self::MAX_AGE + 60) {
            throw new RuntimeException('TALLER_LEGACY_CALLBACK_PROOF_EXPIRED');
        }
        if (!hash_equals(self::mac($idpag, $signedOrder, $signedCents, $fraction, $expires), $m[2])) {
            throw new RuntimeException('TALLER_LEGACY_CALLBACK_PROOF_MISMATCH');
        }
        return $idpag;
    }

    private static function assertFields(int $idpag, string $order, int $cents, string $fraction): void
    {
        if ($idpag <= 0 || $cents <= 0 || $cents > 999999999
            || !preg_match('/^[0-9]{4,12}$/D', $order)
            || !in_array($fraction, ['0', '1'], true)) {
            throw new RuntimeException('TALLER_LEGACY_CALLBACK_PROOF_FIELDS_INVALID');
        }
    }

    private static function mac(int $idpag, string $order, int $cents, string $fraction, int $expires): string
    {
        $secret = trim((string) getenv('SIF_UC014_TALLER_CALLBACK_HMAC_SECRET'));
        if (strlen($secret) < 32 || str_contains($secret, '<') || str_contains($secret, '>')) {
            throw new RuntimeException('TALLER_LEGACY_CALLBACK_PROOF_SECRET_REQUIRED');
        }
        return hash_hmac('sha256', implode('|', [
            'UC014_TALLER_LEGACY_CALLBACK_V1', $idpag, $order, $cents, $fraction, $expires,
        ]), $secret);
    }
}
