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
if (!str_contains($private, 'UC014_SIF_COURSE_CHECKOUT_FAILED')
    || !str_contains($private, 'X-Prisma-Checkout-Trace:')
    || !str_contains($private, 'CREATE_SIF_INTENT')
    || !str_contains($private, 'REMEMBER_RETURN_CONTEXT')) {
    fwrite(STDERR, "UC014 checkout trace regression\n");
    exit(1);
}
$checks += 4;
echo 'UC014 private checkout static boundary PASS (' . $checks . " assertions)\n";
