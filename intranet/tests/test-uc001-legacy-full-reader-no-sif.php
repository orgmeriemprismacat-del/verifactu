<?php

declare(strict_types=1);

// No database, SIF/PAY installation, session, network or fiscal writes.
// Execute the actual UC-001 lookup class with inert connection stubs in a
// separate INTRANET-only directory to catch hidden ../sif/src dependencies.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit(1); }

$root = dirname(__DIR__);
$temp = sys_get_temp_dir() . '/uc001-standalone-reader-' . bin2hex(random_bytes(8));
$isolated = $temp . '/intranet';
$priorFull = getenv('SIF_INVOICE_FULL_READ_ROLES');
$priorMinimal = getenv('SIF_INVOICE_MINIMAL_READ_ROLES');
$passed = 0;
$errors = [];

$check = static function (string $label, callable $callback, ?int $expectedCode = null) use (&$passed, &$errors): void {
    try {
        $callback();
        if ($expectedCode === null) { ++$passed; }
        else { $errors[] = "$label: expected $expectedCode"; }
    } catch (Throwable $e) {
        if ($expectedCode !== null && $e instanceof RuntimeException && $e->getCode() === $expectedCode) {
            ++$passed;
        } else {
            $errors[] = "$label: " . $e::class . ' ' . $e->getCode() . ' ' . $e->getMessage();
        }
    }
};
$ensure = static function (bool $ok, string $message): void {
    if (!$ok) throw new RuntimeException($message);
};
$restore = static function (string $key, string|false $before): void {
    putenv($before === false ? $key : $key . '=' . $before);
};

try {
    if (!mkdir($isolated, 0700, true)) throw new RuntimeException('Cannot prepare isolated INTRANET');
    foreach (['Uc001LegacyInvoiceLookup.php', 'Uc001HistoricalFullReadGate.php'] as $file) {
        if (!copy($root . '/' . $file, $isolated . '/' . $file)) {
            throw new RuntimeException('Cannot copy exact source: ' . $file);
        }
    }
    if (file_put_contents($isolated . '/ConnexioWeb.php', "<?php\nclass ConnexioWeb {}\n") === false
        || file_put_contents($isolated . '/ConnexioGestio.php', "<?php\nclass ConnexioGestio {}\n") === false) {
        throw new RuntimeException('Cannot prepare inert connection stubs');
    }
    $check('no sibling PAY/SIF tree', static function () use ($temp, $ensure): void {
        $ensure(!file_exists($temp . '/sif'), 'Fixture unexpectedly includes PAY');
    });
    $check('exact classes copied', static function () use ($root, $isolated, $ensure): void {
        foreach (['Uc001LegacyInvoiceLookup.php', 'Uc001HistoricalFullReadGate.php'] as $file) {
            $ensure(hash_file('sha256', $root . '/' . $file) === hash_file('sha256', $isolated . '/' . $file),
                'Fixture differs from repository source: ' . $file);
        }
    });
    require $isolated . '/Uc001LegacyInvoiceLookup.php';

    putenv('SIF_INVOICE_FULL_READ_ROLES=FULL, FACTURACIO,full');
    putenv('SIF_INVOICE_MINIMAL_READ_ROLES=MINIMAL,ALUMNE');
    $check('FULL works without PAY classes', static fn () => Uc001LegacyInvoiceLookup::assertFullReader('actor', ['FULL']));
    $check('FULL normalizes case/whitespace', static fn () => Uc001LegacyInvoiceLookup::assertFullReader(' actor ', [' facturacio ']));
    $check('FULL priority over unrelated MINIMAL role', static fn () => Uc001LegacyInvoiceLookup::assertFullReader('actor', ['ALUMNE', 'FULL']));
    $check('MINIMAL-only cannot read names/DNI', static fn () => Uc001LegacyInvoiceLookup::assertFullReader('actor', ['MINIMAL']), 403);
    $check('unknown role rejected', static fn () => Uc001LegacyInvoiceLookup::assertFullReader('actor', ['OTHER']), 403);
    $check('blank actor rejected', static fn () => Uc001LegacyInvoiceLookup::assertFullReader(' ', ['FULL']), 401);
    $check('nonstrings rejected', static fn () => Uc001LegacyInvoiceLookup::assertFullReader('actor', [new stdClass()]), 503);
    putenv('SIF_INVOICE_FULL_READ_ROLES');
    $check('missing FULL policy fails closed', static fn () => Uc001LegacyInvoiceLookup::assertFullReader('actor', ['FULL']), 503);
    putenv('SIF_INVOICE_FULL_READ_ROLES=');
    $check('empty FULL policy fails closed', static fn () => Uc001LegacyInvoiceLookup::assertFullReader('actor', ['FULL']), 503);
    putenv('SIF_INVOICE_FULL_READ_ROLES=FULL,MINIMAL');
    $check('overlapping FULL/MINIMAL policy fails closed', static fn () => Uc001LegacyInvoiceLookup::assertFullReader('actor', ['FULL']), 503);
    putenv('SIF_INVOICE_FULL_READ_ROLES=FULL');
    putenv('SIF_INVOICE_MINIMAL_READ_ROLES');
    $check('unset optional MINIMAL policy is allowed', static fn () => Uc001LegacyInvoiceLookup::assertFullReader('actor', ['FULL']));
    putenv('SIF_INVOICE_FULL_READ_ROLES=' . str_repeat('X', 81));
    $check('overlong configured role rejected', static fn () => Uc001LegacyInvoiceLookup::assertFullReader('actor', ['FULL']), 503);

    $lookup = file_get_contents($root . '/Uc001LegacyInvoiceLookup.php');
    $check('lookup has no local PAY code dependency', static function () use ($lookup, $ensure): void {
        $ensure(is_string($lookup) && !str_contains($lookup, '/sif/src/')
            && !str_contains($lookup, 'InternalInvoiceScopeResolver'), 'PAY core dependency remains');
    });
    $endpoint = file_get_contents($root . '/Uc001LegacyLookupEndpoint.php');
    $check('POST endpoint refreshes roles and checks FULL', static function () use ($endpoint, $ensure): void {
        $ensure(is_string($endpoint)
            && str_contains($endpoint, 'SifInvoiceReadContext::authenticate()')
            && str_contains($endpoint, 'LegacyInvoiceMutationAuthorization::assertSameOrigin()')
            && str_contains($endpoint, 'Uc001LegacyInvoiceLookup::assertFullReader($actor, $roles)'),
            'Reader endpoint lost a required authorization boundary');
    });
    foreach (['consultaUsuarisFacturaRelacionada.php' => 'search',
              'mostrarTaulaUsuaris2.php' => 'candidates',
              'mostrarTotesFacturesUsuari_Factures.php' => 'invoices'] as $file => $action) {
        $check('legacy route ' . $action . ' uses common gate', static function () use ($root, $file, $action, $ensure): void {
            $source = file_get_contents($root . '/app/ajax/alumnes/' . $file);
            $ensure(is_string($source) && str_contains($source, "Uc001LegacyLookupEndpoint::serve('" . $action . "')"),
                'Route bypasses common authorization');
        });
    }
} finally {
    $restore('SIF_INVOICE_FULL_READ_ROLES', $priorFull);
    $restore('SIF_INVOICE_MINIMAL_READ_ROLES', $priorMinimal);
    foreach (['Uc001LegacyInvoiceLookup.php', 'Uc001HistoricalFullReadGate.php',
              'ConnexioWeb.php', 'ConnexioGestio.php'] as $file) @unlink($isolated . '/' . $file);
    @rmdir($isolated);
    @rmdir($temp);
}

foreach ($errors as $error) fwrite(STDERR, "FAIL $error\n");
echo 'UC-001 standalone FULL legacy lookup: ' . $passed . ' PASS / ' . count($errors) . " FAIL\n";
exit($errors === [] ? 0 : 1);
