<?php

declare(strict_types=1);
require_once dirname(__DIR__) . '/InvoiceFiscalCaseAccess.php';
require_once dirname(__DIR__) . '/IntranetMutationCsrf.php';
require_once dirname(__DIR__) . '/CreditCreationClient.php';

final class CreditCreationAccess
{
    public static function authorize(bool $ajax): array
    {
        if (getenv('SIF_CREDIT_CREATION_UI_ENABLED') !== '1') throw new RuntimeException('Credit workflow disabled', 503);
        $identity = InvoiceTreatmentReviewRuntime::authorize($ajax);
        InvoiceFiscalCaseAccess::assertCanEdit($identity);
        if ($ajax) IntranetMutationCsrf::assertValid('uc029_credit_creation', $_SERVER);
        return $identity;
    }

    public static function error(Throwable $e): array
    {
        $status = (int) $e->getCode();
        if (!in_array($status, [401,403,404,405,409,413,415,422,429,502,503], true)) $status = 503;
        $message = match ($status) {
            401 => 'Cal iniciar sessió per gestionar saldos.',
            403 => 'No tens permís o la sessió de confirmació ha caducat.',
            409 => 'L’origen no acredita aquest import o la proposta ha canviat. Revisa la liquidació i consulta l’estat. Per a compres compartides o substitucions, utilitza el seu expedient de liquidació.',
            405,413,415,422 => 'Revisa les dades i les referències del dret econòmic.',
            default => 'El servei no està disponible. Conserva la referència del cas i consulta’n l’estat abans de repetir l’alta.',
        };
        return [$status, ['ok' => false, 'error' => $message]];
    }
}
