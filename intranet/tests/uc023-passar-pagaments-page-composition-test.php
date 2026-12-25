<?php
declare(strict_types=1);
// No session, network, HTTP or database: synthetic process flags only.
if(PHP_SAPI!=='cli')exit(2);
$root=dirname(__DIR__);
require_once $root.'/app/Uc002PaymentAccess.php';
function checkEntry(bool $ok,string $label):void {if(!$ok)throw new RuntimeException($label);}
putenv('SIF_ENV=development');putenv('SIF_AEAT_ENABLED=0');putenv('SIF_FISCAL_QR_ENABLED=0');
putenv('SIF_UC023_PASSAR_PAGAMENTS_UI_ENABLED');
checkEntry(!Uc002PaymentAccess::devEntryEnabled(),'absent flag denies');
putenv('SIF_UC023_PASSAR_PAGAMENTS_UI_ENABLED=0');
checkEntry(!Uc002PaymentAccess::devEntryEnabled(),'OFF denies');
putenv('SIF_UC023_PASSAR_PAGAMENTS_UI_ENABLED=1');
checkEntry(Uc002PaymentAccess::devEntryEnabled(),'DEV entry');
foreach(['SIF_AEAT_ENABLED','SIF_FISCAL_QR_ENABLED'] as $flag){
    putenv($flag.'=1');checkEntry(!Uc002PaymentAccess::devEntryEnabled(),'fiscal flag denies');
    putenv($flag);checkEntry(!Uc002PaymentAccess::devEntryEnabled(),'implicit pause denies');
    putenv($flag.'=0');
}
foreach(['test','preproduction','production'] as $env){
    putenv('SIF_ENV='.$env);checkEntry(!Uc002PaymentAccess::devEntryEnabled(),'non DEV denied');
}
$page=(string)file_get_contents($root.'/app/pages/alumnes-pagaments.php');
checkEntry(strpos($page,'Uc002PaymentAccess::devEntryEnabled()')<strpos($page,'Uc002PaymentAccess::open(true)'),'gate before ACL');
checkEntry(strpos($page,'Uc002PaymentAccess::open(true)')<strpos($page,'Location: /facturacio/factures/crear-factura-manual/'),'ACL before redirect');
checkEntry(!preg_match('/registerPayment|issueInvoice|efectuarPagament|applyCredit/',$page),'no writer in entry');
echo "UC023 DEV entry and canonical workspace redirect: PASS (no HTTP/DB)\n";
