<?php

declare(strict_types=1);

/** Payment command acknowledgement; a failed read cannot undo a confirmed write. */
final class SifPaymentCommandResult
{
    public static function execute(callable $command, ?callable $refresh = null, bool $requireInvoice = false, ?string $expectedInvoiceUuid = null): array
    {
        try {
            $response = $command();
        } catch (Throwable) {
            return self::unconfirmed(502);
        }

        $status = is_array($response) ? ($response['_http_status'] ?? null) : null;
        if (!is_array($response)
            // A 202 Accepted, 204 No Content or partial/nonstandard 2xx
            // response is not proof that money has been committed.
            || !is_int($status) || !in_array($status, [200, 201], true)
            || ($response['ok'] ?? null) !== true
            || !is_string($response['uuid_payment'] ?? null)
            || preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[1-5][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/Di', $response['uuid_payment']) !== 1
            || !is_bool($response['idempotency_reused'] ?? null)
            // Optional server verdicts may be absent in the payment API v1.
            // If present they must not contradict the receipt's ACK: never
            // turn an explicit recovery-required/unconfirmed result into a
            // locally fabricated confirmed CHARGE.
            || (array_key_exists('command_confirmed', $response)
                && $response['command_confirmed'] !== true)
            || (array_key_exists('recovery_required', $response)
                && $response['recovery_required'] !== false)
            || (array_key_exists('mutation_performed', $response)
                && $response['mutation_performed'] !== !$response['idempotency_reused'])
            || ($requireInvoice && (!is_string($response['uuid_factura'] ?? null)
                || preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[1-5][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/Di', $response['uuid_factura']) !== 1))
            // The ordinary payment API may omit uuid_factura. If it returns
            // one, it must match the invoice whose payment was requested.
            // The credit API and ISSUE_AND_PAY use requireInvoice=true.
            || ($expectedInvoiceUuid !== null
                && (!preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[1-5][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/Di', $expectedInvoiceUuid)
                    || (array_key_exists('uuid_factura', $response)
                        && (!is_string($response['uuid_factura'])
                            || strtolower($response['uuid_factura']) !== strtolower($expectedInvoiceUuid)))))
        ) {
            // After dispatch, even an incomplete invoice acknowledgement is
            // ambiguous; never claim SIF rolled back or retry a CHARGE.
            return self::unconfirmed(is_int($status) && $status >= 400 && $status <= 599 ? $status : 502);
        }

        $response['_http_status'] = 200;
        $response['command_confirmed'] = true;
        $response['mutation_performed'] = !$response['idempotency_reused'];
        $response['recovery_required'] = false;
        if ($refresh !== null) {
            $response['workspace'] = null;
            $response['workspace_refresh_required'] = true;
            try {
                $workspace = $refresh();
                if (is_array($workspace) && ($workspace['read_integrity'] ?? null) === true) {
                    $response['workspace'] = $workspace;
                    $response['workspace_refresh_required'] = false;
                }
            } catch (Throwable) {
                // Preserve the acknowledged UUID even if the follow-up read fails.
            }
        }
        return $response;
    }

    private static function unconfirmed(int $status): array
    {
        return [
            '_http_status' => $status,
            'ok' => false,
            'command_confirmed' => false,
            // Once dispatch starts, a timeout/invalid acknowledgement is not rollback evidence.
            'mutation_performed' => null,
            'recovery_required' => true,
            'resolution' => 'PAYMENT_RESULT_UNCONFIRMED',
            'error' => 'Resultat del cobrament no confirmat. Cal consultar el rebut al SIF abans de reintentar; conserveu la mateixa referència i identificador de comanda.',
        ];
    }
}
