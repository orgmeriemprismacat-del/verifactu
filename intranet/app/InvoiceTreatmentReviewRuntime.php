<?php
declare(strict_types=1);

/** Reuses UC-001/007 read gates; deliberately exposes no mutation method. */
final class InvoiceTreatmentReviewRuntime
{
    public static function authorize(bool $ajax): array
    {
        if (getenv('SIF_UC001_INVOICE_PAGE_ENABLED') !== '1' || getenv('SIF_UC007_QUERY_ENABLED') !== '1') {
            throw new RuntimeException('Invoice read channel disabled', 503);
        }
        foreach (['Uc001ReadChannelGate.php', 'SifInvoiceReadContext.php',
            'LegacyInvoiceMutationAuthorization.php', 'SifInternalApiClient.php',
            'InvoiceTreatmentContextProjection.php',
            'InvoiceTreatmentReview.php'] as $file) {
            if (!is_file(dirname(__DIR__) . '/' . $file)) throw new RuntimeException('Read dependency missing', 503);
            require_once dirname(__DIR__) . '/' . $file;
        }
        Uc001ReadChannelGate::assertReady('SIF_UC007_QUERY_ENABLED');
        if ($ajax) LegacyInvoiceMutationAuthorization::assertSameOrigin();
        [$actor, $roles] = SifInvoiceReadContext::authenticate();
        // The fixed, allowlisted query endpoint repeats per-invoice authorization.
        Uc001ReadChannelGate::assertSifTarget((string) getenv('SIF_INTERNAL_API_URL'),
            (string) (getenv('SIF_INTERNAL_API_SIGNED_PATH') ?: '/api/factures/query.php'));
        return [$actor, $roles];
    }

    public static function view(string $actor, array $roles, string $uuid): array
    {
        return (new SifInternalApiClient())->viewInvoice($actor, $roles, $uuid);
    }

    public static function search(string $actor, array $roles, string $number): array
    {
        // Fixed exact criterion and bounded limit. No browser-provided scope.
        return (new SifInternalApiClient())->searchInvoices($actor, $roles, ['num_visible' => $number], 2);
    }

    public static function error(Throwable $error): array
    {
        $status = (int) $error->getCode();
        if (!in_array($status, [401, 403, 404, 405, 409, 413, 415, 422, 502, 503], true)) $status = 503;
        $message = match ($status) {
            401 => 'Cal iniciar sessió per consultar la factura.',
            403 => 'No tens permís per consultar aquesta factura.',
            404 => 'No s’ha trobat la factura.',
            405 => 'Mètode de consulta no admès.',
            409 => 'La cerca no identifica una única factura coherent. Revisa el número o consulta per UUID.',
            413, 415, 422 => 'Revisa l’identificador de factura i torna-ho a provar.',
            default => 'La revisió de la factura no està disponible. Torna-ho a provar més tard.',
        };
        return [$status, ['ok' => false, 'error' => $message]];
    }
}
