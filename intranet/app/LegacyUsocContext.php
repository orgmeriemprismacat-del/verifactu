<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/LegacyInvoiceReadContext.php';

final class LegacyUsocContext
{
    public static function open(): array
    {
        return LegacyInvoiceReadContext::open('/alumnes/mostrar-alumne/');
    }

    public static function persist($user, $intranet): void
    {
        LegacyInvoiceReadContext::persist($user, $intranet);
    }
}
