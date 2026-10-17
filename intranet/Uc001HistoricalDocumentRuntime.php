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
            'SifInternalDocumentClient.php', 'Uc001HistoricalDocumentReader.php'] as $file) {
            if (!is_file(__DIR__ . '/' . $file)) {
                throw new RuntimeException('Historical reader dependency unavailable', 503);
            }
            require_once __DIR__ . '/' . $file;
        }
        Uc001ReadChannelGate::assertReady('SIF_UC007_QUERY_ENABLED');
        Uc001ReadChannelGate::assertReady('SIF_UC080_DOCUMENT_ENABLED');
        if ($ajax) {
            LegacyInvoiceMutationAuthorization::assertSameOrigin();
        }
        [$actor, $roles] = SifInvoiceReadContext::authenticate();
        $autoload = dirname(__DIR__) . '/sif/src/autoload.php';
        if (!is_file($autoload)) {
            throw new RuntimeException('Invoice read policy unavailable', 503);
        }
        require_once $autoload;
        $scope = (new Prisma\Sif\Service\InternalInvoiceScopeResolver(
            explode(',', (string) getenv('SIF_INVOICE_FULL_READ_ROLES')),
            explode(',', (string) getenv('SIF_INVOICE_MINIMAL_READ_ROLES'))
        ))->resolve(['actor_id' => $actor, 'roles' => $roles]);
        if (($scope['invoice_scope']['projection'] ?? null) !== 'FULL') {
            throw new RuntimeException('Full invoice read permission required', 403);
        }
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
