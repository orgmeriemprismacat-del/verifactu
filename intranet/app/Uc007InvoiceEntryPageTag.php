<?php

declare(strict_types=1);

/** Query-only entry from Consulta alumne; the invoice page rechecks its own ACL. */
final class Uc007InvoiceEntryPageTag
{
    public static function enabled(?array $settings = null): bool
    {
        $settings ??= [
            'SIF_UC007_QUERY_ENABLED' => getenv('SIF_UC007_QUERY_ENABLED'),
            'SIF_UC001_INVOICE_PAGE_ENABLED' => getenv('SIF_UC001_INVOICE_PAGE_ENABLED'),
        ];
        return ($settings['SIF_UC007_QUERY_ENABLED'] ?? null) === '1'
            && ($settings['SIF_UC001_INVOICE_PAGE_ENABLED'] ?? null) === '1';
    }

    /** Runtime page entry must match the destination's complete preflight.
     * The separate contextual reader can remain available without this page.
     */
    public static function pageReady(): bool
    {
        if (!self::enabled()) return false;
        try {
            require_once __DIR__ . '/Uc001InvoicePageCutoverGate.php';
            return Uc001InvoicePageCutoverGate::inspect(dirname(__DIR__),
                Uc001InvoicePageCutoverGate::environment())['ready_for_authenticated_runtime'] === true;
        } catch (Throwable $error) {
            error_log('INTRA_UC007_PAGE_PREFLIGHT_UNAVAILABLE class='.get_class($error));
            return false;
        }
    }

    /** The authorized contextual UC007 query is independent of the full
     * invoice page cutover and of the optional write capabilities. */
    public static function queryReady(): bool
    {
        return self::queryReadiness() === 'READY';
    }

    public static function queryReadiness(): string
    {
        if (getenv('SIF_UC007_QUERY_ENABLED') !== '1') return 'DISABLED';
        if (!is_file(__DIR__.'/ajax/alumnes/sifFactures.php')
            || !is_file(dirname(__DIR__).'/public/ajax/alumnes/sifFactures.php')) return 'FILES_MISSING';
        try {
            require_once __DIR__ . '/Uc001ReadChannelGate.php';
            Uc001ReadChannelGate::assertReady('SIF_UC007_QUERY_ENABLED');
        } catch (Uc001ReadGateFailure $failure) {return $failure->reason;}
        catch (Throwable) {return 'READ_GATE';}
        try {
            $path=(string)(getenv('SIF_INTERNAL_API_SIGNED_PATH') ?: '/api/factures/query.php');
            if ($path!=='/api/factures/query.php') return 'TARGET_CONFIG';
            Uc001ReadChannelGate::assertSifTarget((string) getenv('SIF_INTERNAL_API_URL'),$path);
            return 'READY';
        } catch (Throwable) {
            return 'TARGET_CONFIG';
        }
    }

    /** Independent PDF capability (does not authorize the invoice page). */
    public static function documentReady(): bool
    {
        return self::documentReadiness() === 'READY';
    }

    /** Fixed diagnostic codes only; never expose paths, credentials or exception text. */
    public static function documentReadiness(): string
    {
        if (getenv('SIF_UC080_DOCUMENT_ENABLED') !== '1') return 'DISABLED';
        if (!is_file(__DIR__.'/ajax/alumnes/sifDocument.php')
            || !is_file(dirname(__DIR__).'/public/ajax/alumnes/sifDocument.php')) return 'FILES_MISSING';
        try {
            require_once __DIR__ . '/Uc001ReadChannelGate.php';
            Uc001ReadChannelGate::assertReady('SIF_UC080_DOCUMENT_ENABLED');
        } catch (Uc001ReadGateFailure $failure) {
            return $failure->reason;
        } catch (Throwable) {
            return 'READ_GATE';
        }
        try {
            $path=(string)(getenv('SIF_INTERNAL_DOCUMENT_SIGNED_PATH') ?: '/api/documents/download.php');
            if ($path!=='/api/documents/download.php') return 'TARGET_CONFIG';
            Uc001ReadChannelGate::assertSifTarget((string)getenv('SIF_INTERNAL_DOCUMENT_API_URL'),$path);
            return 'READY';
        } catch (Throwable) {
            return 'TARGET_CONFIG';
        }
    }

    public static function render(?array $settings = null): string
    {
        if (!self::enabled($settings)) return '';

        // No actor, role, fiscal data, CSRF or release approval is minted here.
        // The numeric ID stays in a browser fragment until the canonical POST.
        $maximum = (string) PHP_INT_MAX;
        return <<<HTML
<section id="uc007-invoice-entry" class="mx-auto my-3 p-3 border rounded" style="max-width:56rem" aria-labelledby="uc007-invoice-entry-title" data-uc007-max-id="{$maximum}">
    <h2 id="uc007-invoice-entry-title" class="h5">Factures d'una matrícula</h2>
    <form id="uc007-invoice-entry-form" action="/alumnes/factura/" method="get" autocomplete="off" class="d-flex flex-wrap align-items-end gap-2">
        <label for="uc007-invoice-entry-id">ID de matrícula WEB
            <input id="uc007-invoice-entry-id" class="form-control" type="text" inputmode="numeric" pattern="[0-9]+" maxlength="40" required>
        </label>
        <button type="submit" class="btn btn-outline-primary">Consultar factures</button>
    </form>
    <output id="uc007-invoice-entry-status" role="status" aria-live="polite"></output>
    <p class="small mt-2">La consulta obre les factures autoritzades de la matrícula. Si n'hi ha més d'una, podràs triar-la abans de veure'n el detall.</p>
    <a href="/alumnes/factura/" rel="nofollow">Cerca general de factures</a>
</section>
<script defer src="/js/uc007-invoice-entry.js?v=20261028-1"></script>
HTML;
    }
}
