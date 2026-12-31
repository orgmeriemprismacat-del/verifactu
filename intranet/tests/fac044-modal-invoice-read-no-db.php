<?php
declare(strict_types=1);
// Real source and fail-closed checks only. No session/DB/network or runtime approval.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit(1); }
$root=dirname(__DIR__);
require_once $root.'/app/Uc001InvoicePageCutoverGate.php';
require_once $root.'/app/Uc007InvoiceEntryPageTag.php';
$bytes=file_get_contents($root.'/public/js/alumnes-factura.js');
if (!is_string($bytes)||sha1('blob '.strlen($bytes)."\0".$bytes)!==Uc001InvoicePageCutoverGate::INVOICE_JS_BLOB)
    throw new RuntimeException('Canonical UC001 JS inventory pin drift');
$check=static function (bool $ok,string $label):void {
    if (!$ok) throw new RuntimeException($label);
    echo "PASS $label\n";
};
$check(!Uc001InvoicePageCutoverGate::inspect($root,[])['ready_for_authenticated_runtime'],
    'Actual repository presence does not authorize full invoice page');
foreach (['SIF_UC007_QUERY_ENABLED','SIF_UC001_INVOICE_PAGE_ENABLED','SIF_UC080_DOCUMENT_ENABLED'] as $name) putenv($name.'=0');
$check(!Uc007InvoiceEntryPageTag::pageReady()&&!Uc007InvoiceEntryPageTag::queryReady()&&!Uc007InvoiceEntryPageTag::documentReady(),
    'Disabled gates remain closed');
putenv('SIF_UC007_QUERY_ENABLED=1');
putenv('SIF_ENV=development');
putenv('SIF_UC001_APPROVED_SESSION_BOOTSTRAP_BLOB');
putenv('SIF_UC001_APPROVED_SIF_READ_CONTEXT_BLOB');
$check(!Uc007InvoiceEntryPageTag::queryReady()&&!Uc007InvoiceEntryPageTag::pageReady(),
    'Query is independent of page but requires explicit security pins');
$page=file_get_contents($root.'/app/pages/gestio-devolucions.php');
$check(str_contains($page,'Uc007InvoiceEntryPageTag::pageReady()')&&str_contains($page,'Uc007InvoiceEntryPageTag::queryReadiness()')
    &&str_contains($page,'Uc007InvoiceEntryPageTag::documentReadiness()')&&!str_contains($page,'Uc007InvoiceEntryPageTag::render()'),
    'FAC044 full page/query/PDF capabilities are checked independently');
echo "PASS canonical JavaScript SHA: ".Uc001InvoicePageCutoverGate::INVOICE_JS_BLOB."\n";
