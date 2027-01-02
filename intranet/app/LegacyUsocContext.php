<?php

declare(strict_types=1);

require_once __DIR__ . '/LegacyInvoiceReadContext.php';

final class LegacyUsocContext
{
    public static function open(): array
    {
        $context=LegacyInvoiceReadContext::open('/alumnes/mostrar-alumne/');
        if (session_status()!==PHP_SESSION_ACTIVE || session_id()==='') {
            throw new RuntimeException('La sessió ha caducat. Torna a iniciar sessió.',401);
        }
        return $context;
    }

    public static function persist($user, $intranet): void
    {
        LegacyInvoiceReadContext::persist($user, $intranet);
    }
}
