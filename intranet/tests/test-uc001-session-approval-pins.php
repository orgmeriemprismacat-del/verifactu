<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/Uc001InvoicePageCutoverGate.php';

// This test deliberately never needs or promotes the UC-007 draft bootstrap:
// only harmless temporary PHP strings are used for the security gate.
$root = sys_get_temp_dir() . '/uc001-session-pins-' . bin2hex(random_bytes(8));
if (!mkdir($root, 0700)) {
    throw new RuntimeException('Cannot make test directory');
}

$security = [
    'inc/comprovarSessio.php' => 'SIF_UC001_APPROVED_SESSION_BOOTSTRAP_BLOB',
    'LegacyInvoiceReadContext.php' => 'SIF_UC001_APPROVED_READ_CONTEXT_BLOB',
    'SifInvoiceReadContext.php' => 'SIF_UC001_APPROVED_SIF_READ_CONTEXT_BLOB',
];
$fixture = "<?php // UC-001 test fixture, NEVER deploy\n";
$blob = static fn (string $source): string =>
    sha1('blob ' . strlen($source) . "\0" . $source);
$baseFlags = [
    'SIF_UC001_INVOICE_PAGE_ENABLED' => '1',
    'SIF_UC007_QUERY_ENABLED' => '1',
    'SIF_UC005_RECTIFICATION_UI_ENABLED' => '0',
    'SIF_UC001_APPROVED_JS_BLOB' => Uc001InvoicePageCutoverGate::INVOICE_JS_BLOB,
];
foreach ($security as $path => $variable) {
    $baseFlags[$variable] = $blob($fixture);
}

$checks = 0;
$errors = [];
$check = static function (string $label, bool $ok) use (&$checks, &$errors): void {
    ++$checks;
    if (!$ok) {
        $errors[] = $label;
    }
};
$inspect = static fn (array $flags): array =>
    Uc001InvoicePageCutoverGate::inspect($root, $flags);

$write = static function (string $relative, string $source) use ($root): void {
    $file = $root . '/' . $relative;
    if (!is_dir(dirname($file)) && !mkdir(dirname($file), 0700, true)
        && !is_dir(dirname($file))) {
        throw new RuntimeException('Cannot create fixture directory');
    }
    if (file_put_contents($file, $source) === false) {
        throw new RuntimeException('Cannot write fixture');
    }
    clearstatcache(true, $file);
};

try {
    $absent = $inspect($baseFlags);
    $check('no omitted required file is silently supplied', !$absent['ready_for_authenticated_runtime']);
    $check('always NO GO for deployment', $absent['safe_to_deploy'] === false);
    $check('bootstrap absent is listed', in_array('inc/comprovarSessio.php', $absent['missing_files'], true));
    $check('read context absent is listed', in_array('LegacyInvoiceReadContext.php', $absent['missing_files'], true));

    foreach ($security as $path => $variable) {
        $write($path, $fixture);
        $present = $inspect($baseFlags);
        $check('valid approved SHA observed ' . $path,
            ($present['observed_blobs'][$path] ?? null) === $blob($fixture));
        $check('valid approval is not listed as missing ' . $path,
            !in_array($path, $present['unapproved_security_files'], true));

        $noApproval = $baseFlags;
        unset($noApproval[$variable]);
        $blocked = $inspect($noApproval);
        $check('no authorization without explicit approval ' . $path,
            in_array($path, $blocked['unapproved_security_files'], true)
            && $blocked['ready_for_authenticated_runtime'] === false);

        foreach (['', 'wrong', str_repeat('0', 40), strtoupper($blob($fixture)),
            $blob($fixture) . ' ', substr($blob($fixture), 0, 39)] as $bad) {
            $changed = $baseFlags;
            $changed[$variable] = $bad;
            $result = $inspect($changed);
            $check('invalid approval is rejected ' . $path . ':' . strlen($bad),
                $result['ready_for_authenticated_runtime'] === false
                && ($bad === str_repeat('0', 40)
                    ? in_array($path, $result['mismatched_blobs'], true)
                    : in_array($path, $result['unapproved_security_files'], true)));
        }

        $write($path, $fixture . "// modified after approval\n");
        $tampered = $inspect($baseFlags);
        $check('modified bootstrap/context blocked ' . $path,
            !$tampered['ready_for_authenticated_runtime']
            && in_array($path, $tampered['mismatched_blobs'], true));
        $write($path, $fixture);
    }

    $restored = $inspect($baseFlags);
    $check('all required pins are present', $restored['unapproved_security_files'] === []);
    $check('both files correctly verified',
        ($restored['observed_blobs']['inc/comprovarSessio.php'] ?? null) === $blob($fixture)
        && ($restored['observed_blobs']['LegacyInvoiceReadContext.php'] ?? null) === $blob($fixture));
    $check('static auth pin match cannot grant GO', $restored['safe_to_deploy'] === false);
    $check('full application still incomplete in minimal fixture',
        $restored['ready_for_authenticated_runtime'] === false);
} finally {
    foreach (glob($root . '/inc/*') ?: [] as $file) {
        unlink($file);
    }
    if (is_dir($root . '/inc')) {
        rmdir($root . '/inc');
    }
    if (is_file($root . '/LegacyInvoiceReadContext.php')) {
        unlink($root . '/LegacyInvoiceReadContext.php');
    }
    if (is_file($root . '/SifInvoiceReadContext.php')) unlink($root . '/SifInvoiceReadContext.php');
    rmdir($root);
}

foreach ($errors as $error) {
    fwrite(STDERR, 'FAIL: ' . $error . "\n");
}
echo sprintf("UC-001 session/read SHA approval: %d passed, %d failed\n",
    $checks - count($errors), count($errors));
exit($errors === [] ? 0 : 1);
