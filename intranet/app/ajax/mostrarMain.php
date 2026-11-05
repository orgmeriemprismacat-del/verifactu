<?php

declare(strict_types=1);

// UC-001 initial view only; never expose the general legacy page dispatcher.
header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');

$root = dirname((dirname(__DIR__, 2) . '/ajax'));
require_once $root . '/Uc001ReadChannelGate.php';
require_once $root . '/Uc001InvoicePageView.php';
require_once $root . '/SifInvoiceReadContext.php';
require_once $root . '/LegacyInvoiceMutationAuthorization.php';
require_once $root . '/inc/missatgesError.php';

try {
    Uc001ReadChannelGate::assertReady('SIF_UC001_INVOICE_PAGE_ENABLED');
    if (getenv('SIF_UC007_QUERY_ENABLED') !== '1') {
        throw new RuntimeException('Consulta no preparada', 503);
    }
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
        header('Allow: GET');
        throw new RuntimeException('Metode no permes', 405);
    }
    $route = $_GET['url'] ?? null;
    if (!is_string($route) || $route !== Uc001InvoicePageView::ROUTE) {
        throw new RuntimeException('Ruta de consulta no admesa', 422);
    }
    LegacyInvoiceMutationAuthorization::assertSameOrigin();
    SifInvoiceReadContext::authenticate($route);

    header('Content-Type: text/html; charset=utf-8');
    echo Uc001InvoicePageView::render();
} catch (Throwable $error) {
    $code = (int) $error->getCode();
    $status = in_array($code, [401, 403, 405, 422, 503], true) ? $code : 503;
    http_response_code($status);
    header('Content-Type: text/html; charset=utf-8');
    missatgeError($status);
}
