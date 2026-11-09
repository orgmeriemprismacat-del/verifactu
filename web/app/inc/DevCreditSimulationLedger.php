<?php
declare(strict_types=1);

/**
 * Session-scoped test fixture. NEVER financial credit, SIF, WEB enrollment or Redsys.
 * This intentionally has no repository, database, HTTP or payment dependencies.
 */
final class DevCreditSimulationLedger
{
    private const LIMIT_CENTS = 10000000;
    private const OPERATION_LIMIT = 100;

    public static function parseMoney(mixed $amount): int
    {
        if (!is_string($amount) || !preg_match('/^(0|[1-9][0-9]{0,5})(?:\.([0-9]{1,2}))?$/D', $amount, $match)) {
            throw new DomainException('SIM_MONEY_INVALID');
        }
        $cents = ((int) $match[1] * 100)
            + (int) str_pad($match[2] ?? '0', 2, '0', STR_PAD_RIGHT);
        if ($cents > self::LIMIT_CENTS) {
            throw new DomainException('SIM_MONEY_OUT_OF_RANGE');
        }
        return $cents;
    }

    public static function formatMoney(int $cents): string
    {
        if ($cents < 0 || $cents > self::LIMIT_CENTS) {
            throw new DomainException('SIM_MONEY_OUT_OF_RANGE');
        }
        return intdiv($cents, 100) . '.' . str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }

    public static function reset(array &$state, string $initial): array
    {
        $available = self::parseMoney($initial);
        $state = ['available' => $available, 'operations' => []];
        return ['ok' => true, 'mode' => 'SIMULATION_ONLY', 'balance' => self::formatMoney($available), 'operations' => 0];
    }

    public static function status(array $state): array
    {
        if (!isset($state['available'], $state['operations'])
            || !is_int($state['available']) || !is_array($state['operations'])) {
            throw new DomainException('SIM_SESSION_NOT_INITIALIZED');
        }
        return [
            'ok' => true,
            'mode' => 'SIMULATION_ONLY',
            'balance' => self::formatMoney($state['available']),
            'operations' => count($state['operations']),
        ];
    }

    /**
     * PHP session lock serializes writes from the same browser session.
     * The UUID is an idempotency key: repeat the identical request -> same result.
     * Neither the amount nor the net price is fiscal authority, since this
     * service CANNOT perform a real checkout, registration or money movement.
     */
    public static function consume(
        array &$state,
        string $idempotencyKey,
        string $amount,
        string $net,
        string $expectedAvailable
    ): array {
        self::status($state);
        if (!preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/iD', $idempotencyKey)) {
            throw new DomainException('SIM_OPERATION_ID_INVALID');
        }

        $amountCents = self::parseMoney($amount);
        $netCents = self::parseMoney($net);
        $expectedCents = self::parseMoney($expectedAvailable);
        $fingerprint = hash('sha256', implode('|', [$idempotencyKey, $amountCents, $netCents, $expectedCents]));

        if (isset($state['operations'][$idempotencyKey])) {
            $previous = $state['operations'][$idempotencyKey];
            if (!hash_equals((string) $previous['fingerprint'], $fingerprint)) {
                throw new DomainException('SIM_IDEMPOTENCY_CONFLICT');
            }
            return array_replace($previous['result'], ['idempotency_reused' => true]);
        }

        if ($state['available'] !== $expectedCents) {
            throw new DomainException('SIM_BALANCE_CHANGED_RESET_REQUIRED');
        }
        if ($amountCents <= 0 || $amountCents > $state['available'] || $amountCents > $netCents) {
            throw new DomainException('SIM_AMOUNT_NOT_APPLICABLE');
        }
        if (count($state['operations']) >= self::OPERATION_LIMIT) {
            throw new DomainException('SIM_SESSION_OPERATION_LIMIT');
        }

        $remaining = $state['available'] - $amountCents;
        $result = [
            'ok' => true,
            'mode' => 'SIMULATION_ONLY',
            'operation_id' => $idempotencyKey,
            'balance_before' => self::formatMoney($state['available']),
            'amount_applied' => self::formatMoney($amountCents),
            'balance_after' => self::formatMoney($remaining),
            'card_due_preview' => self::formatMoney($netCents - $amountCents),
            'idempotency_reused' => false,
            'enrollment_created' => false,
            'invoice_created' => false,
            'payment_created' => false,
        ];
        $state['available'] = $remaining;
        $state['operations'][$idempotencyKey] = ['fingerprint' => $fingerprint, 'result' => $result];
        return $result;
    }
}
