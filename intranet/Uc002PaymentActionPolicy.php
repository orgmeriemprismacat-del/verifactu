<?php

declare(strict_types=1);

/**
 * Explicit command boundary for the UC-002 Intranet controller.
 * A browser-supplied action must never become a generic CHARGE by fallback.
 */
final class Uc002PaymentActionPolicy
{
    public static function normalize(array $input): string
    {
        $raw = array_key_exists('action', $input)
            ? $input['action']
            : 'REGISTER_PAYMENT';
        if (!is_string($raw)) {
            throw new InvalidArgumentException('Acció de cobrament no vàlida', 422);
        }

        $action = strtoupper(trim($raw));
        if (!in_array($action, ['REGISTER_PAYMENT', 'ISSUE_AND_PAY'], true)) {
            throw new InvalidArgumentException('Acció de cobrament no admesa a UC-002', 422);
        }

        return $action;
    }
}
