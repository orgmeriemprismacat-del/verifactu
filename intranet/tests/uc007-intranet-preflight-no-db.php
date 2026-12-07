<?php

declare(strict_types=1);

// Isolated CLI fixtures with the real canonical gates. No legacy suite,
// session, database, HTTP, document bytes or real environment flags are used.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    return;
}

$uc007SourceRoot = dirname(__DIR__);
$uc007SourcePaths = [
    'preflight-uc007-invoice-query.php',
    'Uc001InvoicePageCutoverGate.php',
    'Uc001ReadChannelGate.php',
    'IntranetIdentityEnvironment.php',
];
$uc007Sources = [];
$uc007SourceBlobs = [];
foreach ($uc007SourcePaths as $uc007Path) {
    $uc007Bytes = file_get_contents($uc007SourceRoot . '/' . (preg_match('~^(?:css|js|img)/~', $uc007Path) === 1 ? 'public/' . $uc007Path : $uc007Path));
    if (!is_string($uc007Bytes) || $uc007Bytes === '') {
        throw new RuntimeException('Required preflight test source is unavailable');
    }
    $uc007Sources[$uc007Path] = $uc007Bytes;
    $uc007SourceBlobs[$uc007Path] = sha1('blob ' . strlen($uc007Bytes) . "\0" . $uc007Bytes);
}
require_once $uc007SourceRoot . '/Uc001InvoicePageCutoverGate.php';
require_once $uc007SourceRoot . '/IntranetIdentityEnvironment.php';
$uc007GateReflection = new ReflectionClass(Uc001InvoicePageCutoverGate::class);
$uc007RequiredFiles = $uc007GateReflection->getConstant('REQUIRED_FILES');
$uc007PinnedFiles = $uc007GateReflection->getConstant('PINNED_BLOBS');
$uc007SecurityFiles = $uc007GateReflection->getConstant('SECURITY_FILE_APPROVAL_ENV');
$uc007IdentityFiles = (new ReflectionClass(IntranetIdentityEnvironment::class))->getConstant('SOURCES');
foreach ($uc007PinnedFiles as $uc007Path => $uc007ExpectedBlob) {
    $uc007Bytes = file_get_contents($uc007SourceRoot . '/' . (preg_match('~^(?:css|js|img)/~', $uc007Path) === 1 ? 'public/' . $uc007Path : $uc007Path));
    if (!is_string($uc007Bytes)
        || sha1('blob ' . strlen($uc007Bytes) . "\0" . $uc007Bytes) !== $uc007ExpectedBlob
    ) {
        // A changing JS requires its real gate pin to be updated. Never fake
        // that agreement or keep a historical SHA just to make a fixture pass.
        throw new RuntimeException('Canonical pinned source is missing or differs from the current gate');
    }
    $uc007Sources[$uc007Path] = $uc007Bytes;
    $uc007SourceBlobs[$uc007Path] = $uc007ExpectedBlob;
}

function uc007PreflightAssert(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function uc007PreflightRemoveFixture(string $directory): void
{
    if (!is_dir($directory)) return;
    $entries = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST
    );
    foreach ($entries as $entry) {
        if ($entry->isDir() && !$entry->isLink()) rmdir($entry->getPathname());
        else unlink($entry->getPathname());
    }
    rmdir($directory);
}

function uc007PreflightFixtureFile(string $root, string $relative, string $bytes): void
{
    $path = $root . '/' . (preg_match('~^(?:css|js|img)/~', $relative) === 1 ? 'public/' . $relative : $relative);
    if (!is_dir(dirname($path))) mkdir(dirname($path), 0700, true);
    file_put_contents($path, $bytes);
}

$uc007Cases = [];
$uc007Add = static function (string $name, ?Closure $prepare, Closure $verify,
    array $arguments = [], bool $minimal = false) use (&$uc007Cases): void {
    $uc007Cases[] = compact('name', 'prepare', 'verify', 'arguments', 'minimal');
};
$uc007Pass = static function (array $result): void {
    uc007PreflightAssert($result['exit'] === 0, 'Expected local checks to pass');
    uc007PreflightAssert(($result['json']['ok'] ?? null) === true, 'Missing successful local result');
    uc007PreflightAssert(($result['json']['code'] ?? null) === 'LOCAL_CHECKS_PASSED_ENVIRONMENT_REQUIRED',
        'A local result must retain environment acceptance');
    uc007PreflightAssert(($result['json']['safe_to_deploy'] ?? null) === false, 'Must never authorize deployment');
    uc007PreflightAssert(($result['json']['configuration']['private_files_loaded'] ?? null) === false,
        'Must not load private files');
    uc007PreflightAssert(in_array('CROSS_HOST_HMAC_CLOCK_AND_REPLAY', $result['json']['not_checked'], true),
        'HMAC must remain unverified');
};
$uc007Gap = static function (string $check): Closure {
    return static function (array $result) use ($check): void {
        uc007PreflightAssert($result['exit'] === 1, 'Expected a local gap');
        uc007PreflightAssert(($result['json']['checks'][$check] ?? null) === false, 'Missing expected gate failure');
        uc007PreflightAssert(in_array($check, $result['json']['gaps'] ?? [], true), 'Missing fixed gap code');
        uc007PreflightAssert(($result['json']['safe_to_deploy'] ?? null) === false, 'Gap must not authorize deployment');
    };
};

$uc007Add('Help works before missing gates and private configuration', null,
    static function (array $result): void {
        uc007PreflightAssert($result['exit'] === 0 && str_starts_with($result['stdout'], 'Usage:'),
            'Expected help without inspecting dependencies');
    }, ['--help'], true);
foreach ([['--apply'], ['--help', '--help'], ['--root=/private/SECRET_MARKER'], ['SECRET_MARKER']] as $uc007Args) {
    $uc007Add('Invalid arguments are rejected before dependencies: ' . count($uc007Args), null,
        static function (array $result): void {
            uc007PreflightAssert($result['exit'] === 2 && ($result['json']['code'] ?? null) === 'INVALID_ARGUMENTS',
                'Expected a redacted usage failure');
        }, $uc007Args, true);
}
$uc007Add('Missing canonical gates are reported', null, $uc007Gap('PAGE_GATE_INSPECTED'), [], true);
$uc007Add('DEV real local gates pass without authenticating', null, $uc007Pass);
$uc007Add('The replaced legacy student asset is not required', null,
    static function (array $result) use ($uc007Pass): void {
        $uc007Pass($result);
        uc007PreflightAssert($result['legacy_asset_absent'] === true, 'Legacy monolith must stay absent in this fixture');
    });
$uc007Add('Origin absence remains an explicit diagnostic observation',
    static function (string $root, array &$env): void { unset($env['INTRANET_ALLOWED_ORIGINS']); },
    static function (array $result) use ($uc007Pass): void {
        $uc007Pass($result);
        uc007PreflightAssert($result['json']['observations']['origins_explicit'] === false,
            'Missing origin must not silently look explicit');
    });
$uc007Add('Origin credentials/path/query are diagnosed without an invented gate',
    static function (string $root, array &$env): void {
        $env['INTRANET_ALLOWED_ORIGINS'] = 'https://user:SECRET_MARKER@intranet-dev.prisma.cat/private?token=SECRET_MARKER';
    }, static function (array $result) use ($uc007Pass): void {
        $uc007Pass($result);
        uc007PreflightAssert($result['json']['observations']['origins_syntax_valid'] === false,
            'Malformed explicit origin should be visible as a diagnostic');
    });
$uc007Add('Origin in another environment is diagnostic only',
    static function (string $root, array &$env): void {
        $env['INTRANET_ALLOWED_ORIGINS'] = 'https://intranet.prisma.cat';
    }, static function (array $result) use ($uc007Pass): void {
        $uc007Pass($result);
        uc007PreflightAssert($result['json']['observations']['origins_match_declared_environment'] === false,
            'Mismatched origin must be reported');
    });
foreach (['0', 'true', ' 1'] as $uc007Flag) {
    $uc007Add('Query flag exactness: ' . $uc007Flag,
        static function (string $root, array &$env) use ($uc007Flag): void {
            $env['SIF_UC007_QUERY_ENABLED'] = $uc007Flag;
        }, $uc007Gap('QUERY_READ_CHANNEL_GATE_PASSES'));
}
$uc007Add('Page OFF remains separate from the query channel',
    static function (string $root, array &$env): void { $env['SIF_UC001_INVOICE_PAGE_ENABLED'] = '0'; },
    $uc007Gap('PAGE_LOCAL_PREREQUISITES_PASS'));
$uc007Add('Unsupported environment alias follows the real gate',
    static function (string $root, array &$env): void { $env['SIF_ENV'] = 'DEV'; },
    $uc007Gap('QUERY_READ_CHANNEL_GATE_PASSES'));
$uc007Add('Missing session approval fails closed',
    static function (string $root, array &$env): void { unset($env['SIF_UC001_APPROVED_SESSION_BOOTSTRAP_BLOB']); },
    $uc007Gap('QUERY_READ_CHANNEL_GATE_PASSES'));
$uc007Add('Mismatched session bytes fail closed',
    static function (string $root, array &$env): void {
        file_put_contents($root . '/inc/comprovarSessio.php', "\n", FILE_APPEND);
    }, $uc007Gap('QUERY_READ_CHANNEL_GATE_PASSES'));
$uc007Add('Legacy read-context approval belongs to the page gate',
    static function (string $root, array &$env): void { unset($env['SIF_UC001_APPROVED_READ_CONTEXT_BLOB']); },
    $uc007Gap('PAGE_SECURITY_APPROVALS_DECLARED'));
$uc007Add('Missing transitive dependency is found by the current page gate',
    static function (string $root, array &$env): void { unlink($root . '/IntranetProva.php'); },
    $uc007Gap('PAGE_DEPENDENCIES_PRESENT'));
$uc007Add('Changed pinned JS is found without accepting its observed hash',
    static function (string $root, array &$env): void {
        file_put_contents($root . '/public/js/alumnes-factura.js', "\n", FILE_APPEND);
    }, $uc007Gap('PAGE_ASSET_PINS_MATCH'));
$uc007Add('Missing new student entry is reported',
    static function (string $root, array &$env): void { unlink($root . '/public/js/uc007-invoice-entry.js'); },
    $uc007Gap('STUDENT_INVOICE_ENTRY_FILES_PRESENT'));
foreach (['SifRectificationAccess.php', 'Uc049InvoiceMailPageConfig.php'] as $uc007CompositionImport) {
    $uc007Add('Invoice-page composition import is required even with UC005 OFF: ' . $uc007CompositionImport,
        static function (string $root, array &$env) use ($uc007CompositionImport): void {
            unlink($root . '/' . $uc007CompositionImport);
        }, $uc007Gap('INVOICE_PAGE_COMPOSITION_IMPORTS_PRESENT'));
}
$uc007Add('UC005 remains optional for reading',
    static function (string $root, array &$env): void { $env['SIF_UC005_RECTIFICATION_UI_ENABLED'] = '0'; },
    $uc007Pass);
$uc007Add('Malformed UC005 flag retains the existing page rejection',
    static function (string $root, array &$env): void { $env['SIF_UC005_RECTIFICATION_UI_ENABLED'] = 'yes'; },
    $uc007Gap('PAGE_LOCAL_PREREQUISITES_PASS'));
$uc007Add('Default query signed path matches the current proxy',
    static function (string $root, array &$env): void { unset($env['SIF_INTERNAL_API_SIGNED_PATH']); },
    static function (array $result) use ($uc007Pass): void {
        $uc007Pass($result);
        uc007PreflightAssert($result['json']['observations']['query_signed_path_explicit'] === false,
            'A default must not be reported as an explicit value');
    });
foreach ([
    'wrong host' => 'https://pay.prisma.cat/api/factures/query.php',
    'wrong path' => 'https://pay-dev.prisma.cat/private/query.php',
    'insecure DEV HTTP' => 'http://pay-dev.prisma.cat/api/factures/query.php',
    'credentials and query' => 'https://user:SECRET_MARKER@pay-dev.prisma.cat/api/factures/query.php?token=SECRET_MARKER',
] as $uc007Label => $uc007Url) {
    $uc007Add('Target rejects ' . $uc007Label,
        static function (string $root, array &$env) use ($uc007Url): void { $env['SIF_INTERNAL_API_URL'] = $uc007Url; },
        $uc007Gap('QUERY_TARGET_GATE_PASSES'));
}
$uc007Add('A custom signed path is judged by the real Intranet gate',
    static function (string $root, array &$env): void {
        $env['SIF_INTERNAL_API_URL'] = 'https://pay-dev.prisma.cat/mount/api/factures/query.php';
        $env['SIF_INTERNAL_API_SIGNED_PATH'] = '/mount/api/factures/query.php';
    }, $uc007Gap('QUERY_TARGET_GATE_PASSES'));
$uc007Add('Short HMAC secret is redacted and rejected',
    static function (string $root, array &$env): void { $env['SIF_INTERNAL_API_SECRET'] = 'SECRET_MARKER'; },
    $uc007Gap('QUERY_TARGET_GATE_PASSES'));
$uc007Add('Current Intranet key-id restriction is not weakened',
    static function (string $root, array &$env): void { $env['SIF_INTERNAL_API_KEY_ID'] = 'intranet:dev'; },
    $uc007Gap('QUERY_TARGET_GATE_PASSES'));
$uc007Add('TEST loopback opt-in is checked without opening a socket',
    static function (string $root, array &$env): void {
        $env['SIF_ENV'] = 'test';
        $env['SIF_INTERNAL_API_ALLOW_HTTP'] = '1';
        $env['SIF_INTERNAL_API_URL'] = 'http://127.0.0.1:54321/api/factures/query.php';
        $env['INTRANET_ALLOWED_ORIGINS'] = 'http://127.0.0.1:54322';
    }, $uc007Pass);
$uc007Add('TEST HTTP without opt-in fails the current target gate',
    static function (string $root, array &$env): void {
        $env['SIF_ENV'] = 'test';
        $env['SIF_INTERNAL_API_ALLOW_HTTP'] = '0';
        $env['SIF_INTERNAL_API_URL'] = 'http://127.0.0.1:54321/api/factures/query.php';
    }, $uc007Gap('QUERY_TARGET_GATE_PASSES'));
foreach (['preproduction' => 'pay-pre.prisma.cat', 'production' => 'pay.prisma.cat'] as $uc007Env => $uc007Host) {
    $uc007Add('Prepared identity is required in ' . $uc007Env,
        static function (string $root, array &$env) use ($uc007Env, $uc007Host): void {
            $env['SIF_ENV'] = $uc007Env;
            $env['SIF_INTERNAL_API_URL'] = 'https://' . $uc007Host . '/api/factures/query.php';
        }, $uc007Gap('QUERY_READ_CHANNEL_GATE_PASSES'));
    $uc007Add('Prepared ' . $uc007Env . ' is inspected without database connections',
        static function (string $root, array &$env) use ($uc007Env, $uc007Host, $uc007IdentityFiles): void {
            $env['SIF_ENV'] = $uc007Env;
            $env['SIF_INTERNAL_API_URL'] = 'https://' . $uc007Host . '/api/factures/query.php';
            $env['SIF_INTRANET_PREPARED_IDENTITY_ENABLED'] = '1';
            $context = hash_init('sha256');
            foreach ($uc007IdentityFiles as $path) {
                hash_update($context, $path . "\0" . hash_file('sha256', $root . '/' . $path) . "\n");
            }
            $env['SIF_INTRANET_APPROVED_IDENTITY_CONNECTIONS_SHA256'] = hash_final($context);
            $web = $uc007Env === 'production' ? 'gestio' : 'web_pre';
            $intranet = $uc007Env === 'production' ? 'intranet_prisma' : 'intra_pre';
            $env['SIF_LEGACY_DB_DSN'] = 'mysql:host=synthetic.invalid;dbname=' . $web . ';charset=utf8mb4';
            $env['SIF_LEGACY_DB_USER'] = 'synthetic-web';
            $env['SIF_LEGACY_DB_PASSWORD'] = 'SECRET_MARKER_WEB';
            $env['SIF_LEGACY_INTRANET_DB_DSN'] = 'mysql:host=synthetic.invalid;dbname=' . $intranet . ';charset=utf8mb4';
            $env['SIF_LEGACY_INTRANET_DB_USER'] = 'synthetic-intranet';
            $env['SIF_LEGACY_INTRANET_DB_PASSWORD'] = 'SECRET_MARKER_INTRANET';
        }, $uc007Pass);
}
$uc007Add('A private INI cannot replace missing process environment',
    static function (string $root, array &$env): void {
        file_put_contents(dirname($root) . '/private-runtime.ini',
            "SIF_ENV=\"development\"\nSIF_UC007_QUERY_ENABLED=\"1\"\nSIF_UC001_INVOICE_PAGE_ENABLED=\"1\"\n");
        unset($env['SIF_ENV'], $env['SIF_UC007_QUERY_ENABLED'], $env['SIF_UC001_INVOICE_PAGE_ENABLED']);
    }, $uc007Gap('QUERY_READ_CHANNEL_GATE_PASSES'));

$uc007PhpCommand = [PHP_BINARY];
$uc007Ini = php_ini_loaded_file();
if (is_string($uc007Ini) && $uc007Ini !== '') array_push($uc007PhpCommand, '-c', $uc007Ini);
$uc007Temporary = sys_get_temp_dir() . '/uc007-intranet-preflight-' . bin2hex(random_bytes(8));
mkdir($uc007Temporary, 0700);
$uc007Results = [];
try {
    foreach ($uc007Cases as $uc007Index => $uc007Case) {
        $uc007Root = $uc007Temporary . '/case-' . $uc007Index . '/intranet';
        mkdir($uc007Root, 0700, true);
        $uc007ExecutedMarker = dirname($uc007Root) . '/session-or-connection-executed';
        $uc007Sentinel = '<?php file_put_contents(' . var_export($uc007ExecutedMarker, true)
            . ', "executed"); throw new RuntimeException("SECRET_MARKER");';
        $uc007FixturePaths = array_unique(array_merge($uc007RequiredFiles, $uc007IdentityFiles,
            ['alumnes-mostrar-alumne.php', 'Uc007InvoiceEntryPageTag.php', 'js/uc007-invoice-entry.js',
                'SifRectificationAccess.php', 'Uc049InvoiceMailPageConfig.php']));
        if (!$uc007Case['minimal']) {
            foreach ($uc007FixturePaths as $uc007Path) {
                uc007PreflightFixtureFile($uc007Root, $uc007Path, str_ends_with($uc007Path, '.php')
                    ? $uc007Sentinel : 'synthetic fixture');
            }
            foreach ($uc007Sources as $uc007Path => $uc007Bytes) {
                uc007PreflightFixtureFile($uc007Root, $uc007Path, $uc007Bytes);
            }
        } else {
            uc007PreflightFixtureFile($uc007Root, 'preflight-uc007-invoice-query.php',
                $uc007Sources['preflight-uc007-invoice-query.php']);
        }
        $uc007Environment = [];
        foreach (['PATH', 'LD_LIBRARY_PATH', 'PHPRC', 'PHP_INI_SCAN_DIR'] as $uc007Variable) {
            $uc007Value = getenv($uc007Variable);
            if (is_string($uc007Value)) $uc007Environment[$uc007Variable] = $uc007Value;
        }
        $uc007Environment += [
            'SIF_ENV' => 'development',
            'SIF_UC001_INVOICE_PAGE_ENABLED' => '1',
            'SIF_UC007_QUERY_ENABLED' => '1',
            'SIF_UC005_RECTIFICATION_UI_ENABLED' => '0',
            'SIF_UC001_APPROVED_JS_BLOB' => Uc001InvoicePageCutoverGate::INVOICE_JS_BLOB,
            'SIF_INTERNAL_API_URL' => 'https://pay-dev.prisma.cat/api/factures/query.php',
            'SIF_INTERNAL_API_SIGNED_PATH' => '/api/factures/query.php',
            'SIF_INTERNAL_API_KEY_ID' => 'synthetic-key',
            'SIF_INTERNAL_API_SECRET' => 'SECRET_MARKER_' . str_repeat('x', 40),
            'INTRANET_ALLOWED_ORIGINS' => 'https://intranet-dev.prisma.cat',
            'SIF_RUNTIME_SECRETS_FILE' => dirname($uc007Root) . '/private-runtime.ini',
        ];
        if (!$uc007Case['minimal']) {
            foreach ($uc007SecurityFiles as $uc007Path => $uc007Variable) {
                $uc007Bytes = file_get_contents($uc007Root . '/' . $uc007Path);
                $uc007Environment[$uc007Variable] = sha1('blob ' . strlen($uc007Bytes) . "\0" . $uc007Bytes);
            }
        }
        if ($uc007Case['prepare'] !== null) {
            ($uc007Case['prepare'])($uc007Root, $uc007Environment);
        }
        $uc007Command = [...$uc007PhpCommand, $uc007Root . '/preflight-uc007-invoice-query.php',
            ...$uc007Case['arguments']];
        $uc007Pipes = [];
        $uc007Process = proc_open($uc007Command, [
            0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w'],
        ], $uc007Pipes, $uc007Root, $uc007Environment);
        if (!is_resource($uc007Process)) throw new RuntimeException('Could not start isolated PHP fixture');
        fclose($uc007Pipes[0]);
        $uc007Stdout = stream_get_contents($uc007Pipes[1]); fclose($uc007Pipes[1]);
        $uc007Stderr = stream_get_contents($uc007Pipes[2]); fclose($uc007Pipes[2]);
        $uc007Exit = proc_close($uc007Process);
        $uc007Result = [
            'exit' => $uc007Exit, 'stdout' => $uc007Stdout,
            'json' => json_decode($uc007Stdout, true),
            'legacy_asset_absent' => !file_exists($uc007Root . '/public/js/alumnes-mostrar-alumne.js'),
        ];
        try {
            uc007PreflightAssert($uc007Stderr === '', 'Unexpected diagnostic stderr');
            uc007PreflightAssert(!str_contains($uc007Stdout, 'SECRET_MARKER')
                && !str_contains($uc007Stdout, $uc007Temporary)
                && !str_contains($uc007Stdout, 'synthetic.invalid')
                && !str_contains($uc007Stdout, 'https://pay-dev.prisma.cat'),
                'Diagnostic exposed a value, endpoint or private path');
            uc007PreflightAssert(!file_exists($uc007ExecutedMarker), 'Session/connection source was executed');
            ($uc007Case['verify'])($uc007Result);
            $uc007Results[] = ['name' => $uc007Case['name'], 'status' => 'PASS'];
        } catch (Throwable $uc007Error) {
            $uc007Results[] = ['name' => $uc007Case['name'], 'status' => 'FAIL',
                'reason' => $uc007Error->getMessage()];
        }
    }
} finally {
    uc007PreflightRemoveFixture($uc007Temporary);
}
$uc007Failed = count(array_filter($uc007Results, static fn (array $row): bool => $row['status'] === 'FAIL'));
echo json_encode([
    'php_version' => PHP_VERSION,
    'passed' => count($uc007Results) - $uc007Failed,
    'failed' => $uc007Failed,
    'source_blobs' => $uc007SourceBlobs,
    'cases' => $uc007Results,
    'limits' => 'Real local gates in synthetic filesystem/process environments; no session, DB, HTTP/HMAC, browser, document access or hosting; no existing deferred suite run.',
], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), PHP_EOL;
exit($uc007Failed === 0 ? 0 : 1);
