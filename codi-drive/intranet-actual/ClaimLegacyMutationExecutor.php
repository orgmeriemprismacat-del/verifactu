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
        $uuidNotification = trim((string) (
            $prepared['notification']['uuid_notification'] ?? ''
        ));
        if ($uuidEvent === '' || $uuidNotification === '') {
            throw new RuntimeException(
                'El SIF no ha retornat la traça/outbox de reclamació.',
                502
            );
        }

        $deliveryClaim = $lifecycle->claimDelivery(
            $user,
            $uuidNotification
        );
        if (($deliveryClaim['should_send'] ?? false) !== true) {
            throw new RuntimeException(
                self::deliveryBlockedMessage(
                    (string) ($deliveryClaim['reason'] ?? 'DELIVERY_BLOCKED')
                ),
                409
            );
        }

        $uuidAttempt = trim((string) (
            $deliveryClaim['uuid_delivery_attempt'] ?? ''
        ));
        if ($uuidAttempt === '') {
            throw new RuntimeException(
                'El SIF no ha retornat l’intent d’enviament.',
                502
            );
        }

        try {
            $legacyResult = (string) $mutation();
            if (stripos($legacyResult, 'error') !== false) {
                throw new RuntimeException(
                    'El writer legacy ha retornat un error.',
                    500
                );
            }
        } catch (Throwable $legacyError) {
            try {
                $lifecycle->completeDelivery(
                    $user,
                    $uuidNotification,
                    $uuidAttempt,
                    false,
                    'LEGACY_MUTATION_OR_SMTP_FAILED'
                );
            } catch (Throwable) {
                // Preserve the original failure. SENDING is intentionally
                // ambiguous and cannot be reclaimed automatically.
            }

            try {
                $lifecycle->complete(
                    $user,
                    $uuidEvent,
                    false,
                    [
                        'legacy_status' => 'ERROR',
                        'error_class' => get_class($legacyError),
                        'error_code' => (string) $legacyError->getCode(),
                        'uuid_notification' => $uuidNotification,
                        'uuid_delivery_attempt' => $uuidAttempt,
                    ]
                );
            } catch (Throwable) {
                // Preserve the original legacy failure. The REQUESTED event
                // remains a durable ambiguity guard if completion also fails.
            }

            throw $legacyError;
        }

        try {
            $delivery = $lifecycle->completeDelivery(
                $user,
                $uuidNotification,
                $uuidAttempt,
                true
            );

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
                    'delivery_mode' => 'OUTBOX_GATED_LEGACY_SMTP',
                    'uuid_notification' => $uuidNotification,
                    'uuid_delivery_attempt' => $uuidAttempt,
                    'delivery_status' => (string) (
                        $delivery['status'] ?? 'UNKNOWN'
                    ),
                    'academic_follow_up_required' =>
                        strtoupper($stage) === 'FINAL',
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

    private static function deliveryBlockedMessage(string $reason): string
    {
        return match (strtoupper(trim($reason))) {
            'ALREADY_SENT' =>
                'La notificació ja consta enviada; no es repetirà.',
            'AMBIGUOUS_IN_FLIGHT_REQUIRES_REVIEW' =>
                'Hi ha un enviament anterior amb resultat ambigu. Cal revisar-lo abans de repetir.',
            'FAILED_REQUIRES_REVIEW' =>
                'L’enviament anterior ha fallat i requereix revisió manual.',
            'NOT_DUE_YET' =>
                'La notificació encara no és reclamable.',
            default =>
                'El SIF ha bloquejat l’enviament per protegir-lo de duplicats.',
        };
    }

    private static function blockedMessage(string $reason): string
    {
        return match (strtoupper(trim($reason))) {
            'EXTENSION_ACTIVE' =>
                'Hi ha una pròrroga activa; no es pot enviar aquesta reclamació.',
            'NO_OUTSTANDING_DEBT' =>
                'La inscripció ja no té cap import pendent.',
            'POLICY_CONTEXT_MISSING' =>
                'Falten dades canòniques per validar aquesta reclamació.',
            'ENROLLMENT_NOT_ACTIVE' =>
                'La inscripció no es troba en l’estat actiu exigit per aquesta fase.',
            'FIRST_REQUIRES_ZERO_PAYMENT' =>
                'La primera reclamació només correspon quan encara no hi ha cap pagament registrat.',
            'FIRST_ALREADY_CLAIMED' =>
                'La primera reclamació ja consta registrada.',
            'FIRST_WINDOW_NOT_REACHED' =>
                'Encara no s’ha obert la finestra de la primera reclamació.',
            'COURSE_END_WINDOW_NOT_OPEN' =>
                'Encara no s’ha obert la finestra del recordatori de fi de curs.',
            'COURSE_END_WINDOW_EXPIRED' =>
                'La finestra del recordatori de fi de curs ja ha finalitzat.',
            'COURSE_END_ALREADY_CLAIMED' =>
                'El recordatori de fi de curs ja consta registrat.',
            'FINAL_WINDOW_NOT_REACHED' =>
                'Encara no s’ha obert la finestra de reclamació final.',
            'DEFAULTER_STATE_REQUIRED' =>
                'La inscripció encara no consta en estat de morositat.',
            'DEFAULTER_ENTITY_REQUIRED' =>
                'Aquesta acció correspon només a una morositat d’entitat.',
            'DEFAULTER_NO_CERT_REQUIRED' =>
                'Aquesta acció correspon només a un alumne sense certificat.',
            'DEFAULTER_CERT_REQUIRED' =>
                'Aquesta acció correspon només a un alumne amb certificat.',
            'PREVIOUS_NOTICE_REQUIRED' =>
                'No consta cap reclamació anterior que permeti repetir l’avís.',
            'REPEAT_WINDOW_NOT_REACHED' =>
                'Encara no han transcorregut 30 dies des de l’última reclamació.',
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
