<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/Uc001InvoicePageCutoverGate.php';

$root = dirname(__DIR__, 2);
$page = file_get_contents($root . '/intranet/app/pages/alumnes-factura.php');
$script = file_get_contents($root . '/intranet/public/js/alumnes-factura.js');
$stylesheet = file_get_contents($root . '/intranet/public/css/general.min.css');
if (!is_string($page) || !is_string($script)) {
    fwrite(STDERR, "NO_GO: page or JS staged missing\n");
    exit(1);
}

$assets = [
    'ajax/mostrarMain.php' => ['js', 'path + "mostrarMain.php"'],
    'js/uc001-read-ui.js' => ['page', 'src="/intranet-dev/js/uc001-read-ui.js?'],
    'css/general.min.css' => ['page', 'href="/intranet-dev/css/general.min.css?'],
    'css/forms.min.css' => ['page', 'href="/intranet-dev/css/forms.min.css?'],
    'css/table.css' => ['page', 'href="/intranet-dev/css/table.css?'],
    'css/alerts.min.css' => ['page', 'href="/intranet-dev/css/alerts.min.css?'],
    'css/modals.min.css' => ['page', 'href="/intranet-dev/css/modals.min.css?'],
    'css/alumnes-factura.css' => ['page', 'href="/intranet-dev/css/alumnes-factura.css?'],
    'css/variables.css' => ['css', 'url(variables.css)'],
    'img/sidebar.jpg' => ['css', 'url(/intranet-dev/img/sidebar.jpg)'],
];

$passed = 0;
$failed = [];
$check = static function (string $name, bool $condition) use (&$passed, &$failed): void {
    if ($condition) ++$passed;
    else $failed[] = $name;
};

$tmp = sys_get_temp_dir() . '/uc001-browser-assets-' . bin2hex(random_bytes(8));
if (!mkdir($tmp, 0700)) {
    throw new RuntimeException('Cannot create fixture root');
}

$flagSet = [
    'SIF_UC001_INVOICE_PAGE_ENABLED' => '1',
    'SIF_UC007_QUERY_ENABLED' => '1',
    'SIF_UC005_RECTIFICATION_UI_ENABLED' => '0',
    'SIF_UC001_APPROVED_JS_BLOB' => Uc001InvoicePageCutoverGate::INVOICE_JS_BLOB,
];
$inspect = static fn (): array => Uc001InvoicePageCutoverGate::inspect($tmp, $flagSet);
$clear = static function () use ($tmp): void {
    $files = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($tmp, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST
    );
    foreach ($files as $f) {
        $f->isDir() ? rmdir($f->getPathname()) : unlink($f->getPathname());
    }
    rmdir($tmp);
};

try {
    $initial = $inspect();
    $check('read-only preflight requires 46 files',
        ($initial['required_file_count'] ?? null) === 46);
    $check('does not certify deployment', $initial['safe_to_deploy'] === false);
    $check('read-only configuration keeps UC005 disabled', $initial['rectification_enabled'] === false);

    foreach ($assets as $relative => [$location, $literal]) {
        $source = $location === 'css' ? $stylesheet : ($location === 'js' ? $script : $page);
        $check('source references ' . $relative, str_contains($source, $literal));
        $check('gate requires ' . $relative, in_array($relative, $initial['missing_files'], true));

        $filename = $tmp . '/' . (preg_match('~^(?:css|js|img)/~', $relative) === 1 ? 'public/' . $relative : $relative);
        if (!is_dir(dirname($filename)) && !mkdir(dirname($filename), 0700, true)
            && !is_dir(dirname($filename))) {
            throw new RuntimeException('Cannot prepare asset fixture');
        }
        if (file_put_contents($filename, "fixture\n") === false) {
            throw new RuntimeException('Cannot write asset fixture');
        }
        clearstatcache(true, $filename);
        $present = $inspect();
        $check('nonempty asset not missing ' . $relative,
            !in_array($relative, $present['missing_files'], true));

        file_put_contents($filename, '');
        clearstatcache(true, $filename);
        $empty = $inspect();
        $check('empty asset fails closed ' . $relative,
            in_array($relative, $empty['missing_files'], true));
        unlink($filename);
        clearstatcache(true, $filename);
    }
} finally {
    $clear();
}

foreach ($failed as $name) {
    fwrite(STDERR, "FAIL: $name\n");
}
echo sprintf("UC-001 browser asset gate: %d passed, %d failed\n", $passed, count($failed));
exit($failed === [] ? 0 : 1);
