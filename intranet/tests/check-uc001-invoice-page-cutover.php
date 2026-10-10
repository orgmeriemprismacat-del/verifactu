<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/Uc001InvoicePageCutoverGate.php';

$gate = Uc001InvoicePageCutoverGate::inspect(
    dirname(__DIR__),
    Uc001InvoicePageCutoverGate::environment()
);

echo json_encode([
    'uc' => 'UC-001',
    'evaluated_root' => 'local intranet checkout',
    'gate' => $gate,
    'release_status' => 'NO_GO_UNTIL_AUTH_BROWSER_SIF_MYSQL_PREPROD',
], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n";

// 2 = static prerequisites absent; 3 = static prerequisites found,
// release still requires real authentication, SIF, MySQL, browser and PREPROD.
exit($gate['ready_for_authenticated_runtime'] ? 3 : 2);
