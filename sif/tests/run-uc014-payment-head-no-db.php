<?php

declare(strict_types=1);

// Offline source-boundary regression. Does not open MySQL, session or Redsys.
$root = dirname(__DIR__, 2);
$paths = [
    $root . '/sif/private/checkout-release/pagina_efectuar_pagament_automatic.php',
    $root . '/web/public/pagina_efectuar_pagament_automatic.php',
];
$checks = 0;
foreach ($paths as $path) {
    $source = @file_get_contents($path);
    if (!is_string($source) || $source === '') {
        fwrite(STDERR, "UC014 private checkout source missing\n");
        exit(1);
    }
    foreach ([
        'SifRedsysCourseIntentClient.php',
        '<title>Pagament amb targeta | PrisMa</title>',
        'noindex,nofollow,noarchive',
        'id="prisma-checkout-header"',
        'id="prisma-checkout-footer"',
        'pay-billing-confirmation-shell.js',
        'form.submit();',
        'Ds_MerchantParameters',
        'boto-blau',
    ] as $required) {
        if (!str_contains($source, $required)) {
            fwrite(STDERR, "UC014 checkout required source guard missing\n");
            exit(1);
        }
        ++$checks;
    }
    // SQL-dependent public-website metadata must never run during PAY checkout.
    if (str_contains($source, 'buscarMetaTags.php')
        || preg_match('/(?:include|require)(?:_once)?\\s*.*inc\\/buscarMetaTags/i', $source) === 1) {
        fwrite(STDERR, "UC014 checkout has legacy WEB metadata dependency\n");
        exit(1);
    }
    ++$checks;
}
$private = file_get_contents($paths[0]);
if ($private !== file_get_contents($paths[1])) {
    fwrite(STDERR, "UC014 WEB and PAY checkout pages diverged\n");
    exit(1);
}
++$checks;
foreach ($paths as $path) {
    $source = file_get_contents($path);
    foreach ([
        'UC014_SIF_COURSE_CHECKOUT_FAILED',
        'X-Prisma-Checkout-Trace:',
        'CREATE_SIF_INTENT',
        'VERIFY_AUTHORISED_BILLING',
        'REMEMBER_RETURN_CONTEXT',
    ] as $required) {
        if (!str_contains($source, $required)) {
            fwrite(STDERR, "UC014 checkout trace regression\n");
            exit(1);
        }
        ++$checks;
    }
}
$clients = [
    $root . '/sif/private/checkout-release/SifRedsysCourseIntentClient.php',
    $root . '/web/app/SifRedsysCourseIntentClient.php',
];
$firstClient = @file_get_contents($clients[0]);
$secondClient = @file_get_contents($clients[1]);
if (!is_string($firstClient) || $firstClient === '' || $firstClient !== $secondClient) {
    fwrite(STDERR, "UC014 WEB and PAY signed intent clients diverged\n");
    exit(1);
}
++$checks;
foreach ($clients as $path) {
    $source = file_get_contents($path);
    foreach ([
        'UC014_SIF_INTENT_TRANSPORT_FAILED',
        'UC014_SIF_INTENT_HTTP_REJECTED',
        'CURLOPT_SSL_VERIFYPEER => true',
        "hash_hmac('sha256'",
    ] as $required) {
        if (!str_contains($source, $required)) {
            fwrite(STDERR, "UC014 signed-intent transport trace regression\n");
            exit(1);
        }
        ++$checks;
    }
}
echo 'UC014 private checkout static boundary PASS (' . $checks . " assertions)\n";
