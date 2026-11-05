<?php

declare(strict_types=1);

final class Uc001HistoricalDocumentRuntime
{
    public static function authorize(bool $ajax): array
    {
        foreach (['SIF_UC001_INVOICE_PAGE_ENABLED', 'SIF_UC007_QUERY_ENABLED', 'SIF_UC080_DOCUMENT_ENABLED'] as $flag) {
            if (getenv($flag) !== '1') {
                throw new RuntimeException('Historical reader is disabled', 503);
            }
        }
        foreach (['Uc001ReadChannelGate.php', 'SifInvoiceReadContext.php',
            'LegacyInvoiceMutationAuthorization.php', 'SifInternalApiClient.php',
            'SifInternalDocumentClient.php', 'Uc001HistoricalDocumentReader.php',
            'Uc001HistoricalFullReadGate.php'] as $file) {
            if (!is_file(dirname(__DIR__) . '/' . $file)) {
                throw new RuntimeException('Historical reader dependency unavailable', 503);
            }
            require_once dirname(__DIR__) . '/' . $file;
        }
        Uc001ReadChannelGate::assertReady('SIF_UC007_QUERY_ENABLED');
        Uc001ReadChannelGate::assertReady('SIF_UC080_DOCUMENT_ENABLED');
        if ($ajax) {
            LegacyInvoiceMutationAuthorization::assertSameOrigin();
        }
        [$actor, $roles] = SifInvoiceReadContext::authenticate();
        // INTRANET and PAY/SIF can be deployed on separate hosts. Authenticate
        // locally with refreshed roles; PAY repeats authorization on every
        // signed search, view and download request.
        Uc001HistoricalFullReadGate::assertAllowed($actor, $roles);
        Uc001ReadChannelGate::assertSifTarget((string) getenv('SIF_INTERNAL_API_URL'),
            (string) (getenv('SIF_INTERNAL_API_SIGNED_PATH') ?: '/api/factures/query.php'));
        Uc001ReadChannelGate::assertSifTarget((string) getenv('SIF_INTERNAL_DOCUMENT_API_URL'),
            (string) (getenv('SIF_INTERNAL_DOCUMENT_SIGNED_PATH') ?: '/api/documents/download.php'));
        return [$actor, $roles];
    }

    public static function reader(string $actor, array $roles): Uc001HistoricalDocumentReader
    {
        $query = new SifInternalApiClient();
        $documents = new SifInternalDocumentClient();
        return new Uc001HistoricalDocumentReader(
            static fn (array $criteria, int $limit): array => $query->searchInvoices($actor, $roles, $criteria, $limit),
            static fn (string $uuid): array => $query->viewInvoice($actor, $roles, $uuid),
            static fn (int $id): array => $documents->download($actor, $roles, $id)
        );
    }

    public static function error(Throwable $error): array
    {
        $status = (int) $error->getCode();
        if (!in_array($status, [401, 403, 404, 405, 409, 413, 422, 502, 503], true)) {
            $status = 503;
        }
        $message = match ($status) {
            401 => 'Cal iniciar sessió per consultar els documents.',
            403 => 'No tens permís per consultar aquests documents.',
            404 => 'No s’ha trobat la factura o el PDF no està disponible.',
            405 => 'Mètode de consulta no admès.',
            409 => 'La factura o el document requereix revisió abans de descarregar-lo.',
            413, 422 => 'Revisa el número de factura i torna-ho a provar.',
            default => 'La consulta de documents no està disponible. Torna-ho a provar més tard.',
        };
        return [$status, ['ok' => false, 'error' => $message]];
    }
}
