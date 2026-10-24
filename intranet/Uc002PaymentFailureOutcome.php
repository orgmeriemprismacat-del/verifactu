<?php
declare(strict_types=1);

/**
 * UC-002 response for an unexpected controller failure, distinct from the
 * typed SIF command acknowledgement. No fiscal mutation or transport here.
 *
 * Once a dispatch has started, a later exception cannot prove that the
 * remote CHARGE was rolled back. Preserve the original command for review.
 */
final class Uc002PaymentFailureOutcome
{
    public static function fromThrowable(Throwable $error, bool $dispatchStarted): array
    {
        if ($dispatchStarted) {
            return [
                '_http_status' => 502,
                'ok' => false,
                'command_confirmed' => false,
                'mutation_performed' => null,
                'recovery_required' => true,
                'resolution' => 'PAYMENT_RESULT_UNCONFIRMED',
                'error' => 'Resultat del cobrament no confirmat. Consulteu el rebut al SIF abans de reintentar i conserveu la referència i la comanda originals.',
            ];
        }
        $code = (int) $error->getCode();
        $status = $code >= 400 && $code <= 599 ? $code : 500;
        return [
            '_http_status' => $status,
            'ok' => false,
            'command_confirmed' => false,
            'mutation_performed' => false,
            'recovery_required' => false,
            // The browser releases an in-flight command after HTTP 503
            // ONLY when this precise pre-dispatch boundary is proven.
            ...($status === 503 ? [
                'status' => 'UNAVAILABLE',
                'boundary' => 'UC002_PRE_DISPATCH_503',
            ] : []),
            // A client may release a failed command only with explicit
            // proof that no fiscal dispatch started. Unmarked 4xx is not proof.
            ...($status >= 400 && $status < 500 ? [
                'boundary' => 'UC002_PRE_DISPATCH_NO_MUTATION',
            ] : []),
            'error' => $status >= 500
                ? 'No s’ha pogut executar el cobrament SIF'
                : $error->getMessage(),
        ];
    }
}
