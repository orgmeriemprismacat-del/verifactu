<?php
declare(strict_types=1);

// Source-only regression checks: no DB, SMTP, HTTP, Redsys, invoices or secrets.
$root = dirname(__DIR__, 2);
$checkCount = 0;
$check = static function (bool $ok, string $label) use (&$checkCount): void {
    if (!$ok) throw new RuntimeException('PAY GRUP/PACK audit failed: ' . $label);
    ++$checkCount;
};
$read = static function (string $path): string {
    $source = file_get_contents($path);
    if (!is_string($source)) throw new RuntimeException('PAY GRUP/PACK source unavailable');
    return $source;
};

foreach ([
    'pagina_pagament_grup_automatic.php',
    'pagina_confirmacio_grup_automatic.php',
    'ajax/mostrar_pagina_confirmacio_pagament_grup_automatic.php',
    'js1619773569/mostrarPagamentGrupAutomatic.min.js',
    'js1619773569/mostrarConfirmacioPagamentGrupAutomatic.min.js',
] as $rel) {
    $web = $read($root . '/web/public/' . $rel);
    $private = $read($root . '/sif/private/checkout-release/' . $rel);
    $check($web === $private, 'private PAY mirror equals WEB source: ' . $rel);
}

$groupPage = $read($root . '/web/public/pagina_pagament_grup_automatic.php');
$packPage = $read($root . '/web/public/pagina_confirmacio_grup_automatic.php');
foreach ([$groupPage, $packPage] as $page) {
    $check(!str_contains($page, "PrismaWebLayout::path('inc/buscarMetaTags.php')"),
        'no token-based CMS metadata lookup in the payment head');
    $check(str_contains($page, 'noindex,nofollow,noarchive'),
        'private page never requests search engine indexing');
}
$check(str_contains($groupPage, 'mostrarPagamentGrupAutomatic.min.js?ver=pay-grup-audit-20261114'),
    'GRUP browser script cache bust');
$check(str_contains($packPage, 'mostrarConfirmacioPagamentGrupAutomatic.min.js?ver=pay-pack-audit-20261114'),
    'PACK browser script cache bust');

$packReader = $read($root . '/web/public/ajax/mostrar_pagina_confirmacio_pagament_grup_automatic.php');
$check(str_contains($packReader, 'PackConfirmationToken::decode($token, $keyEncr)'),
    'PACK bearer verified with existing MAC/expiry validator');
$check(str_contains($packReader, "WHERE ID=? AND TIPUS_INSC='P'"),
    'PACK enrollment identity is resolved before any presentation');
$check(str_contains($packReader, "`INSC CURS` IN ('0','1','M')"),
    'PACK member must remain active to resolve checkout');
$check(str_contains($packReader, '$stmt->num_rows !== 1'),
    'PACK row is unique and MySQLi property is used correctly');
$check(str_contains($packReader, 'new PagamentGrupAutomatic((int) $idPag)'),
    'PACK page loads by verified IDPAG, not token enrollment ID');
$check(!str_contains($packReader, 'new PagamentGrupAutomatic($original_idInsc)')
    && !str_contains($packReader, '->num_rows()')
    && !str_contains($packReader, "echo missatgeError("),
    'old incorrect identity/fatal/mail-on-denial logic is absent');
$check(str_contains($packReader, 'PACK_CONFIRMATION_KEY_UNAVAILABLE')
    && str_contains($packReader, 'LIMIT 2'),
    'missing/ambiguous active encryption key fails as service error');
$check(str_contains($packReader, 'http_response_code($code)')
    && str_contains($packReader, 'PAY_PACK_CONFIRMATION_FAILURE'),
    'errors return HTTP denial with fixed non-secret diagnostics');

$packJs = $read($root . '/web/public/js1619773569/mostrarConfirmacioPagamentGrupAutomatic.min.js');
$check(str_contains($packJs, 'error: function(xhr)')
    && str_contains($packJs, 'No podem carregar la confirmació del pack.'),
    'PACK AJAX has safe visible error handling');
$check(!str_contains($packJs, 'console.log("comprovar nif "')
    && !str_contains($packJs, 'console.log("comprovar lletra "'),
    'PACK JS does not log payer document details');
$groupJs = $read($root . '/web/public/js1619773569/mostrarPagamentGrupAutomatic.min.js');
$check(!str_contains($groupJs, 'var keyEncr')
    && !str_contains($groupJs, 'var vectUrlPagina'),
    'GRUP JS never reconstructs an unused bearer from the URL');
$check(str_contains($groupJs, 'eliminarError("import_erroni")'),
    'GRUP valid amount clears the amount error rather than the DNI error');

$check(str_contains($packReader, "header('X-Prisma-Pay-Pack-Trace: '")
    && str_contains($packReader, "PAY_PACK_CONFIRMATION_FAILURE trace="),
    'PACK failures emit opaque HTTP and private correlation IDs');
$check(str_contains($packReader, "'VIEW_CONSTRUCT'")
    && str_contains($packReader, "'VIEW_RENDER'")
    && str_contains($packReader, "'ENROLLMENT_SCOPE'"),
    'PACK diagnostics distinguish authenticated enrollment and view construction/rendering');
$check(str_contains($packReader, "' site=' . ")
    && str_contains($packReader, "' line=' . ")
    && str_contains($packReader, 'in_array($sourceName, $safeFiles, true)'),
    'PACK exceptions disclose only allowlisted source names and integer line');
$check(!str_contains($packReader, 'error_log($error->getMessage()')
    && !str_contains($packReader, 'error_log($token'),
    'PACK diagnostics do not record token or exception text');
$check(str_contains($packReader, 'suport.informatic@prisma.cat')
    && str_contains($packJs, 'suport.informatic@prisma.cat')
    && str_contains($packJs, 'X-Prisma-Pay-Pack-Trace'),
    'PACK browser error directs support to informatics with an opaque reference');

echo 'PAY GRUP/PACK audit: ' . $checkCount . ' PASS / 0 FAIL (source only, no DB/HTTP)' . PHP_EOL;
