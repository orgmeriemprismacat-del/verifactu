<?php
declare(strict_types=1);

/**
 * Sanitized diagnostics for INTRA DEV payment-link actions.
 * Never expose or log exception messages, tokens, actor IDs or payment details.
 */
final class IntranetPaymentLinkFailure
{
    public static function reason(Throwable $error, string $stage): string
    {
        $message = $error->getMessage();
        if ($message === 'SIF internal API is not configured'
            || $message === 'Unexpected signed payment link block path'
            || $message === 'Payment link block URL must use the configured SIF endpoint'
            || $message === 'SIF internal API requires HTTPS'
            || $message === 'Invalid SIF internal API URL') {
            return 'SIF_CLIENT_CONFIG';
        }
        if (str_starts_with($message, 'Could not reach SIF internal API')
            || $message === 'Could not initialize SIF HTTP client') {
            return 'SIF_TRANSPORT';
        }
        if ($message === 'Invalid SIF internal API response') {
            return 'SIF_RESPONSE_INVALID';
        }
        if ($message === 'Preparació del deute de baixes desactivada'
            || $message === 'Publicació de deute de baixa no habilitada') {
            return 'FEATURE_DISABLED';
        }
        if (str_starts_with($stage, 'SIF_')) {
            return 'SIF_ACTION_UNAVAILABLE';
        }
        return 'INTRANET_RUNTIME_UNAVAILABLE';
    }

    public static function publicMessage(string $reason, string $reference): string
    {
        $description = match ($reason) {
            'SIF_CLIENT_CONFIG' => 'La connexió amb el SIF no està configurada correctament.',
            'SIF_TRANSPORT' => 'No s’ha pogut establir la comunicació amb el SIF.',
            'SIF_RESPONSE_INVALID' => 'La resposta del SIF no s’ha pogut interpretar.',
            'FEATURE_DISABLED' => 'Aquesta operació encara no està habilitada.',
            'SIF_ACTION_UNAVAILABLE' => 'El SIF no ha pogut confirmar el resultat. Comprova’n l’estat abans de repetir l’operació.',
            default => 'La gestió d’enllaços de la intranet no està disponible.',
        };
        // The 16-hex reference is generated server side and contains no user data.
        return $description . ' Referència: ' . $reference
            . '. Contacta amb suport.informatic@prisma.cat.';
    }
}
