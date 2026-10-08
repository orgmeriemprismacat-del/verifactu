<?php

require_once __DIR__ . '/ClaimLegacyMutationLifecycle.php';

final class ClaimLegacyMutationExecutor
{
    public static function execute(
        $user,
        $intranet,
        int $idInsc,
        string $stage,
        string $requestId,
        string $reasonCode,
        callable $mutation
    ): string {
        if (getenv('SIF_DEBT_CLAIM_LIFECYCLE_ENABLED') !== '1') {
            return (string) $mutation();
        }

        if (!is_object($intranet)
            || !method_exists($intranet, '__getDebtClaimLegacyContext')
        ) {
            throw new RuntimeException(
                'No es pot obtenir el context de reclamació.',
                500
            );
        }

        $context = $intranet->__getDebtClaimLegacyContext($idInsc);
        if (!is_array($context)) {
            throw new RuntimeException(
                'Context de reclamació no vàlid.',
                500
            );
        }
        $context['reason_code'] = strtoupper(trim($reasonCode));

        $lifecycle = new ClaimLegacyMutationLifecycle();
        $prepared = $lifecycle->prepare(
            $user,
            $idInsc,
            $stage,
            $requestId,
            $context
        );

        if (($prepared['allowed'] ?? false) !== true) {
            throw new RuntimeException(
                self::blockedMessage((string) ($prepared['reason'] ?? 'BLOCKED')),
                409
            );
        }

        if (($prepared['should_execute'] ?? false) !== true) {
            $reason = strtoupper(trim((string) ($prepared['reason'] ?? '')));
            if (in_array(
                $reason,
                ['ALREADY_APPLIED', 'ALREADY_STAGE_APPLIED'],
                true
            )) {
                return 'OK';
            }

            throw new RuntimeException(
                self::blockedMessage($reason),
                409
            );
        }

        $uuidEvent = trim((string) (
            $prepared['event']['uuid_event'] ?? ''
        ));
        if ($uuidEvent === '') {
            throw new RuntimeException(
                'El SIF no ha retornat l’event de reclamació.',
                502
            );
        }

        try {
            $legacyResult = (string) $mutation();
        } catch (Throwable $legacyError) {
            try {
                $lifecycle->complete(
                    $user,
                    $uuidEvent,
                    false,
                    [
                        'legacy_status' => 'ERROR',
                        'error_class' => get_class($legacyError),
                        'error_code' => (string) $legacyError->getCode(),
                    ]
                );
            } catch (Throwable) {
                // Preserve the original legacy failure. The REQUESTED event
                // remains a durable ambiguity guard if completion also fails.
            }

            throw $legacyError;
        }

        try {
            $lifecycle->complete(
                $user,
                $uuidEvent,
                true,
                [
                    'legacy_status' => 'OK',
                    'legacy_result_hash' => hash(
                        'sha256',
                        $legacyResult
                    ),
                    'delivery_mode' => 'LEGACY_DIRECT_SMTP',
                ]
            );
        } catch (Throwable $completionError) {
            throw new RuntimeException(
                'La reclamació pot haver-se aplicat, però no s’ha pogut '
                . 'confirmar al SIF. Cal revisió abans de repetir-la.',
                502,
                $completionError
            );
        }

        return $legacyResult;
    }

    private static function blockedMessage(string $reason): string
    {
        return match (strtoupper(trim($reason))) {
            'EXTENSION_ACTIVE' =>
                'Hi ha una pròrroga activa; no es pot enviar aquesta reclamació.',
            'REPEAT_WINDOW_NOT_REACHED' =>
                'Encara no ha transcorregut el termini per repetir la reclamació.',
            'AMBIGUOUS_IN_FLIGHT_REQUIRES_REVIEW' =>
                'Hi ha una reclamació anterior amb resultat ambigu. Cal revisar-la abans de repetir.',
            'FAILED_REQUIRES_NEW_REQUEST', 'CASE_REVIEW_REQUIRED',
            'REVIEW_REQUIRED' =>
                'La reclamació requereix revisió manual abans de continuar.',
            default =>
                'El SIF ha bloquejat la reclamació per protegir la idempotència.',
        };
    }
}
