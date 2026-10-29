<?php
declare(strict_types=1);

/** Synthetic loopback fixture; never a production endpoint. */
require dirname(__DIR__, 2) . '/src/autoload.php';
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\InvoiceService;

header('Content-Type: text/plain; charset=utf-8');
header('Cache-Control: private, no-store, max-age=0');
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
    http_response_code(405);
    echo 'METHOD_DENIED';
    return;
}
// TEST HTTP must NOT be allowed to issue when the UC-069 gate is absent.
// No constructor, PDO, session, queue, fiscal number or real business data.
putenv('SIF_ENV=test');
try {
    $issuer = (new ReflectionClass(InvoiceService::class))->newInstanceWithoutConstructor();
    $issuer->issueInvoice(['uc004_invoice_before_payment' => 1], null);
    http_response_code(500);
    echo 'UC069_UNCONFIRMED_ISSUANCE_BYPASS';
} catch (SifException $error) {
    http_response_code($error->getCode());
    echo $error->getCode() === 403 ? 'UC069_HTTP_403_NO_GATE' : 'UC069_WRONG_GUARD_CODE';
} catch (Throwable $error) {
    http_response_code(500);
    echo 'UC069_UNEXPECTED_DEPENDENCY';
}
