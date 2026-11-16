<?php
declare(strict_types=1);
require_once (is_file(__DIR__ . '/../app/PrismaWebLayout.php')
    ? __DIR__ . '/../app/PrismaWebLayout.php' : __DIR__ . '/PrismaWebLayout.php');

// Compatibility for PACK orders already sent to Redsys.
// This view is bound to PRISMA_PAY_PACK_RETURN, not a recipient checkout session.
if (getenv('SIF_REDSYS_PACK_RETURN_READ_ENABLED') !== '1') {
    header('Content-Type: text/html; charset=utf-8');
    header('Cache-Control: private, no-store, max-age=0');
    header('Referrer-Policy: no-referrer');
    header('X-Robots-Tag: noindex, nofollow, noarchive');
    http_response_code(503);
    exit('La consulta d’aquest rebut no està disponible. Contacta amb secretaria; no tornis a pagar.');
}
// This mode can only be set by this trusted PHP wrapper, never by a browser query.
define('PRISMA_PAY_LEGACY_PACK_RETURN', true);
require PrismaWebLayout::path('respostaPagamentReceptor.php');
