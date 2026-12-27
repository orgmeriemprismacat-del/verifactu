<?php
declare(strict_types=1);
// No database/session necessary: unavailable browser page fails closed.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit(2); }
putenv('SIF_UC001_INVOICE_PAGE_ENABLED=0');
putenv('SIF_UC007_QUERY_ENABLED=0');
$_SERVER['REQUEST_METHOD']='GET';
ob_start();
require dirname(__DIR__).'/app/pages/alumnes-factura.php';
$html=ob_get_clean();
if (http_response_code()!==503 || !str_contains($html,'<!doctype html>')
    || !str_contains($html,'Consulta factures') || !str_contains($html,'/alumnes/mostrar-alumne/')
    || str_contains($html,'sifUc005RectificationConfig') || json_decode($html,true)!==null)
    throw new RuntimeException('Browser error must remain HTML, closed, and without fiscal controls');
$_SERVER['REQUEST_METHOD']='POST';
ob_start();
require dirname(__DIR__).'/app/pages/alumnes-factura.php';
$json=json_decode(ob_get_clean(),true,512,JSON_THROW_ON_ERROR);
if (http_response_code()!==503 || ($json['mutation_performed']??null)!==false
    || ($json['error_code']??null)!=='UC001_INVOICE_PAGE_CUTOVER_NOT_READY')
    throw new RuntimeException('Non-browser gate contract changed');
echo "Disabled invoice browser page HTML 503; non-GET denial JSON unchanged PASS\n";
