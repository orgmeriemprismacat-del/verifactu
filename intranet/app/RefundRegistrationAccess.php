<?php

declare(strict_types=1);

/** UC-028 reuses the reviewed session, read and edit boundaries of UC-029. */
final class RefundRegistrationAccess
{
    public const CSRF_SCOPE = 'uc028_refund_registration';

    public static function authorize(bool $ajax): array
    {
        if (getenv('SIF_REFUND_REGISTRATION_UI_ENABLED') !== '1') {
            throw new RuntimeException('Refund registration channel disabled', 503);
        }
        if ($ajax && ($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
            throw new RuntimeException('POST required', 405);
        }
        foreach (['InvoiceFiscalCaseAccess.php', 'IntranetMutationCsrf.php'] as $file) {
            if (!is_file(dirname(__DIR__) . '/' . $file)) {
                throw new RuntimeException('Refund identity dependency unavailable', 503);
            }
            require_once dirname(__DIR__) . '/' . $file;
        }
        // This refreshes the session and roles, and checks origin/AJAX for POST.
        // Neither actor nor permissions are read from the request body.
        $identity = InvoiceTreatmentReviewRuntime::authorize($ajax);
        InvoiceFiscalCaseAccess::assertCanEdit($identity);
        if ($ajax) {
            IntranetMutationCsrf::assertValid(self::CSRF_SCOPE, $_SERVER);
        }
        return $identity;
    }

    public static function headers(): void
    {
        header('Cache-Control: private, no-store, max-age=0');
        header('Pragma: no-cache');
        header('X-Content-Type-Options: nosniff');
        header('Referrer-Policy: same-origin');
    }

    public static function error(Throwable $error): array
    {
        $status = (int) $error->getCode();
        if (!in_array($status, [400, 401, 403, 404, 405, 409, 413, 415, 422, 429, 502, 503], true)) {
            $status = 503;
        }
        $message = match ($status) {
            401 => 'La sessió ha caducat. Torna a iniciar sessió i consulta el cas original.',
            403 => 'No tens permís per registrar aquesta devolució o la sessió de confirmació ha caducat.',
            404 => 'No s’ha trobat cap evidència o cas autoritzat amb aquesta referència.',
            409 => 'La prova, els fons o la proposta han canviat. Conserva la referència i consulta el cas abans de tornar a confirmar.',
            413 => 'La petició supera la mida permesa.',
            400, 405, 415, 422 => 'Revisa la referència de la prova, el motiu i la decisió de devolució.',
            429 => 'Hi ha massa peticions. Espera i consulta el cas original abans de repetir l’operació.',
            default => 'El servei no ha confirmat el resultat. Conserva la referència del cas i consulta’n l’estat abans de repetir l’operació.',
        };
        return [$status, ['ok' => false, 'error' => $message]];
    }
}
