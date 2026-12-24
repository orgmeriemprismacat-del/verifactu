<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/Uc001InvoicePageCutoverGate.php';

$passed = 0;
$failed = [];
$check = static function (string $name, bool $ok) use (&$passed, &$failed): void {
    if ($ok) {
        ++$passed;
    } else {
        $failed[] = $name;
    }
};

$repo = dirname(__DIR__, 2);
$root = sys_get_temp_dir() . '/uc001-invoice-page-' . bin2hex(random_bytes(8));
if (!mkdir($root, 0700)) {
    throw new RuntimeException('Cannot create test directory');
}

// Fixtures use an approved hash of a harmless placeholder ONLY inside this
// temporary test. Never reuse it as a production release approval.
$fixtureSecuritySource = "fixture-placeholder\n";
$fixtureSecurityBlob = sha1('blob ' . strlen($fixtureSecuritySource) . "\0" . $fixtureSecuritySource);

$flags = [
    'SIF_UC001_APPROVED_SESSION_BOOTSTRAP_BLOB' => $fixtureSecurityBlob,
    'SIF_UC001_APPROVED_READ_CONTEXT_BLOB' => $fixtureSecurityBlob,
    'SIF_UC001_APPROVED_SIF_READ_CONTEXT_BLOB' => $fixtureSecurityBlob,
    'SIF_UC001_INVOICE_PAGE_ENABLED' => '1',
    'SIF_UC007_QUERY_ENABLED' => '1',
    'SIF_UC005_RECTIFICATION_UI_ENABLED' => '1',
    'SIF_UC001_APPROVED_JS_BLOB' => Uc001InvoicePageCutoverGate::INVOICE_JS_BLOB,
];
$inspect = static fn (array $settings): array =>
    Uc001InvoicePageCutoverGate::inspect($root, $settings);

$write = static function (string $relative, string $body) use ($root): void {
    $path = $root . '/' . (preg_match('~^(?:css|js|img)/~', $relative) === 1 ? 'public/' . $relative : $relative);
    if (!is_dir(dirname($path)) && !mkdir(dirname($path), 0700, true)
        && !is_dir(dirname($path))) {
        throw new RuntimeException('Cannot prepare fixture directory');
    }
    if (file_put_contents($path, $body) === false) {
        throw new RuntimeException('Cannot write fixture ' . $relative);
    }
    clearstatcache(true, $path);
};

$fixturePinned = [
    'js/alumnes-factura.js' => 'intranet/public/js/alumnes-factura.js',
    'js/uc001-read-ui.js' => 'intranet/public/js/uc001-read-ui.js',
    'app/ajax/alumnes/guardarDadesFactura_Factures.php'
        => 'intranet/app/ajax/alumnes/guardarDadesFactura_Factures.php',
    'app/ajax/alumnes/anularFactura_Factures.php'
        => 'intranet/app/ajax/alumnes/anularFactura_Factures.php',
];

$cleanup = static function (string $directory): void {
    if (!is_dir($directory)) {
        return;
    }
    $entries = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST
    );
    foreach ($entries as $entry) {
        $entry->isDir() ? rmdir($entry->getPathname()) : unlink($entry->getPathname());
    }
    rmdir($directory);
};

try {
    $empty = $inspect($flags);
    $check('missing files fail closed', !$empty['ready_for_authenticated_runtime']);
    $check('missing files state NO_GO', $empty['state'] === 'NO_GO_INCOMPLETE_PAGE');
    $check('SIF proxy required', in_array('app/ajax/alumnes/sifFactures.php', $empty['missing_files'], true));
    $check('FULL reader helper required', in_array('Uc001HistoricalFullReadGate.php', $empty['missing_files'], true));
    $check('UC005 proxy required', in_array('app/ajax/alumnes/sifRectificarFactura.php', $empty['missing_files'], true));
    $check('session bootstrap required', in_array('inc/comprovarSessio.php', $empty['missing_files'], true));
    $check('staged JS required', in_array('js/alumnes-factura.js', $empty['missing_files'], true));
    foreach ([
        'app/ajax/mostrarMain.php',
        'js/uc001-read-ui.js',
        'css/general.min.css',
        'css/forms.min.css',
        'css/table.css',
        'css/alerts.min.css',
        'css/modals.min.css',
        'css/alumnes-factura.css',
    ] as $browserAsset) {
        $check('browser asset required: ' . $browserAsset,
            in_array($browserAsset, $empty['missing_files'], true));
    }

    $check('cannot certify deploy with missing files', $empty['safe_to_deploy'] === false);

    foreach ($empty['missing_files'] as $relative) {
        if (isset($fixturePinned[$relative])) {
            $source = file_get_contents($repo . '/' . $fixturePinned[$relative]);
            if (!is_string($source) || $source === '') {
                throw new RuntimeException('Pinned fixture unavailable: ' . $relative);
            }
            $write($relative, $source);
        } else {
            $write($relative, "fixture-placeholder\n");
        }
    }

    $complete = $inspect($flags);
    $check('all static prerequisites satisfied', $complete['ready_for_authenticated_runtime'] === true);
    $check('static ready still E2E required', $complete['state'] === 'AUTHORIZATION_AND_E2E_REQUIRED');
    $check('never grants production approval', $complete['safe_to_deploy'] === false);
    $check('no missing files in populated fixture', $complete['missing_files'] === []);
    // A valid 44/46-file page must not pass when the transitive FULL helper
    // for the three WEB/GESTIO invoice search adapters is missing.
    $fullHelper = $root . '/Uc001HistoricalFullReadGate.php';
    $helperContents = file_get_contents($fullHelper);
    if (!is_string($helperContents) || !unlink($fullHelper)) {
        throw new RuntimeException('Cannot remove FULL helper fixture');
    }
    $withoutFullHelper = $inspect($flags);
    $check('missing FULL lookup helper blocks page before session',
        !$withoutFullHelper['ready_for_authenticated_runtime']
        && in_array('Uc001HistoricalFullReadGate.php', $withoutFullHelper['missing_files'], true));
    $write('Uc001HistoricalFullReadGate.php', $helperContents);
    $check('no mismatched blobs in populated fixture', $complete['mismatched_blobs'] === []);
    $check('all seven blobs checked, including both read contexts',
        count($complete['observed_blobs']) === 7);
    $check('staged SHA pinned', ($complete['observed_blobs']['js/alumnes-factura.js'] ?? '')
        === Uc001InvoicePageCutoverGate::INVOICE_JS_BLOB);


    // The session bootstrap and invoice read context must be explicitly
    // reviewed and SHA-pinned. A nonempty placeholder alone is never enough.
    foreach ([
        'inc/comprovarSessio.php' => 'SIF_UC001_APPROVED_SESSION_BOOTSTRAP_BLOB',
        'LegacyInvoiceReadContext.php' => 'SIF_UC001_APPROVED_READ_CONTEXT_BLOB',
        'SifInvoiceReadContext.php' => 'SIF_UC001_APPROVED_SIF_READ_CONTEXT_BLOB',
    ] as $criticalPath => $variable) {
        $testFlags = $flags;
        unset($testFlags[$variable]);
        $missingPin = $inspect($testFlags);
        $check('missing session approval fails closed ' . $criticalPath,
            !$missingPin['ready_for_authenticated_runtime']
            && in_array($criticalPath, $missingPin['unapproved_security_files'], true));

        foreach (['', 'wrong', str_repeat('0', 40), strtoupper($fixtureSecurityBlob), $fixtureSecurityBlob . ' '] as $invalidPin) {
            $testFlags = $flags;
            $testFlags[$variable] = $invalidPin;
            $result = $inspect($testFlags);
            $check('invalid session approval fails closed ' . $criticalPath . ':' . strlen($invalidPin),
                !$result['ready_for_authenticated_runtime']);
        }

        $original = file_get_contents($root . '/' . $criticalPath);
        if (!is_string($original)) {
            throw new RuntimeException('Missing security fixture ' . $criticalPath);
        }
        $write($criticalPath, $original . '// unreviewed-change');
        $tampered = $inspect($flags);
        $check('modified session code rejected ' . $criticalPath,
            !$tampered['ready_for_authenticated_runtime']
            && in_array($criticalPath, $tampered['mismatched_blobs'], true));
        $write($criticalPath, $original);
    }
    $check('security approvals recovered after restore',
        $inspect($flags)['ready_for_authenticated_runtime'] === true);

    foreach (['SIF_UC001_INVOICE_PAGE_ENABLED',
        'SIF_UC007_QUERY_ENABLED'] as $name) {
        foreach (['0', '', 'true', 'TRUE', 'yes'] as $badValue) {
            $badFlags = $flags;
            $badFlags[$name] = $badValue;
            $check('flag fail closed ' . $name . ':' . $badValue,
                $inspect($badFlags)['ready_for_authenticated_runtime'] === false);
        }
        $badFlags = $flags;
        unset($badFlags[$name]);
        $check('missing flag fails closed ' . $name,
            $inspect($badFlags)['ready_for_authenticated_runtime'] === false);
    }

    // UC-005 must not be a prerequisite for UC-007 invoice consultation.
    $viewOnly = $flags;
    $viewOnly['SIF_UC005_RECTIFICATION_UI_ENABLED'] = '0';
    $report = $inspect($viewOnly);
    $check('UC007 works with UC005 disabled', $report['ready_for_authenticated_runtime'] === true);
    $check('UC005 disabled reports false', $report['rectification_enabled'] === false);
    $check('UC005 disabled requires 46 files', $report['required_file_count'] === 46);
    $check('UC005 enabled requires 48 files', $complete['required_file_count'] === 48);

    $viewOnly['SIF_UC005_RECTIFICATION_UI_ENABLED'] = '';
    $check('empty UC005 flag is disabled', $inspect($viewOnly)['ready_for_authenticated_runtime'] === true);
    unset($viewOnly['SIF_UC005_RECTIFICATION_UI_ENABLED']);
    $check('absent UC005 flag is disabled', $inspect($viewOnly)['ready_for_authenticated_runtime'] === true);

    foreach (['true', 'TRUE', 'yes', '1 ', 'ON', '2'] as $unsafe) {
        $invalidFlag = $flags;
        $invalidFlag['SIF_UC005_RECTIFICATION_UI_ENABLED'] = $unsafe;
        $result = $inspect($invalidFlag);
        $check('ambiguous UC005 flag rejected ' . $unsafe,
            $result['ready_for_authenticated_runtime'] === false
            && $result['rectification_flag_valid'] === false);
    }

    // With UC-005 OFF, the read-only page must not need the edit service or
    // write endpoint at all, even if they have never been promoted.
    foreach (['SifRectificationAccess.php', 'app/ajax/alumnes/sifRectificarFactura.php'] as $optionalFile) {
        $actual = $root . '/' . $optionalFile;
        $saved = file_get_contents($actual);
        if (!is_string($saved) || !unlink($actual)) {
            throw new RuntimeException('Cannot remove optional fixture ' . $optionalFile);
        }
        clearstatcache(true, $actual);
        $disabledFlag = $flags;
        $disabledFlag['SIF_UC005_RECTIFICATION_UI_ENABLED'] = '0';
        $result = $inspect($disabledFlag);
        $check('no UC005 dependency in reader mode ' . $optionalFile,
            $result['ready_for_authenticated_runtime'] === true);
        $resultOn = $inspect($flags);
        $check('missing UC005 dependency blocks editor mode ' . $optionalFile,
            !$resultOn['ready_for_authenticated_runtime']
            && in_array($optionalFile, $resultOn['missing_files'], true));
        $write($optionalFile, $saved);
    }

    foreach (['', 'wrong', '0', strtoupper(Uc001InvoicePageCutoverGate::INVOICE_JS_BLOB)] as $bad) {
        $badFlags = $flags;
        $badFlags['SIF_UC001_APPROVED_JS_BLOB'] = $bad;
        $check('release pin rejects ' . ($bad === '' ? '<empty>' : $bad),
            $inspect($badFlags)['ready_for_authenticated_runtime'] === false);
    }

    $noPin = $flags;
    unset($noPin['SIF_UC001_APPROVED_JS_BLOB']);
    $check('missing release SHA fails closed', !$inspect($noPin)['ready_for_authenticated_runtime']);

    foreach (array_keys($fixturePinned) as $path) {
        $valid = file_get_contents($root . '/' . (str_starts_with($path, 'js/') ? 'public/' . $path : $path));
        if (!is_string($valid)) {
            throw new RuntimeException('Cannot read temporary fixture');
        }
        $write($path, $valid . "\n// altered");
        $result = $inspect($flags);
        $check('tampered pinned asset rejected ' . $path,
            !$result['ready_for_authenticated_runtime']
            && in_array($path, $result['mismatched_blobs'], true));
        $write($path, $valid);
    }

    $requiredPath = 'app/ajax/alumnes/sifFactures.php';
    $write($requiredPath, '');
    $check('zero-byte API dependency rejected',
        in_array($requiredPath, $inspect($flags)['missing_files'], true));
    $write($requiredPath, "fixture-placeholder\n");

    $check('restored fixture ready', $inspect($flags)['ready_for_authenticated_runtime'] === true);
} finally {
    $cleanup($root);
}

foreach ($failed as $name) {
    fwrite(STDERR, 'FAIL: ' . $name . "\n");
}
echo sprintf("UC-001 invoice page preflight: %d passed, %d failed\n", $passed, count($failed));
exit($failed === [] ? 0 : 1);
