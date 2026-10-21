<?php
declare(strict_types=1);

// Read-only cross-front release gate. DO NOT include the worker: it can settle
// payments and produce invoices. Only inspect source text and constructor arity.
$worker = dirname(__DIR__, 2) . '/scripts/process-redsys-callback-queue.php';
$code = file_get_contents($worker);
if (!is_string($code)) {
    fwrite(STDERR, "[FAIL] UC047_WORKER_BOOTSTRAP_NOT_FOUND\n"); exit(1);
}
$tokens = token_get_all($code);
$arguments = [];
$found = 0;
foreach ($tokens as $i => $token) {
    if (!is_array($token) || $token[0] !== T_NEW) continue;
    $j = $i + 1;
    while (isset($tokens[$j]) && is_array($tokens[$j])
        && $tokens[$j][0] === T_WHITESPACE) $j++;
    $name = $tokens[$j] ?? null;
    if (!is_array($name) || !str_ends_with($name[1], 'RedsysLegacySyncingProcessor')) continue;
    $j++;
    while (isset($tokens[$j]) && is_array($tokens[$j])
        && $tokens[$j][0] === T_WHITESPACE) $j++;
    if (($tokens[$j] ?? null) !== '(') continue;
    $found++;
    $nesting = ['(']; $current = ''; $call = [];
    for ($j++; $j < count($tokens); $j++) {
        $t = $tokens[$j];
        if (is_array($t) && in_array($t[0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)) continue;
        $value = is_array($t) ? $t[1] : $t;
        if (!is_array($t)) {
            if ($value === ')' || $value === ']' || $value === '}') {
                $expected = [')'=>'(',']'=>'[','}'=>'{'][$value];
                if (array_pop($nesting) !== $expected) {
                    fwrite(STDERR, "[FAIL] UC047_WORKER_UNBALANCED_ARGUMENTS\n"); exit(1);
                }
                if ($nesting === []) {
                    if ($current !== '') $call[] = $current;
                    break;
                }
            } elseif ($value === '(' || $value === '[' || $value === '{') {
                $nesting[] = $value;
            } elseif ($value === ',' && count($nesting) === 1) {
                $call[] = $current; $current = ''; continue;
            }
        }
        $current .= $value;
    }
    $arguments = $call;
}
$checks = [
    'one worker constructor' => $found === 1,
    'sixth dedicated writer argument' => count($arguments) === 6,
    'reader kept separate from summary writer' => ($arguments[1] ?? null) === '$legacyDb'
        && isset($arguments[5])
        && !in_array($arguments[5], ['null','$legacyDb','$db','$sifDb'], true),
    'UC047 opt-in gate in bootstrap' => str_contains($code, 'SIF_UC047_WEB_WRITE_ENABLED'),
    'UC047 dedicated writer opened in bootstrap' => str_contains($code, 'Uc047LegacyWebWriterConnection::open'),
];
$fail = 0;
foreach ($checks as $name => $ok) {
    echo ($ok ? '[PASS] ' : '[FAIL] ') . $name . "\n";
    if (!$ok) $fail++;
}
if ($fail > 0) {
    fwrite(STDERR, "UC047_WORKER_RELEASE_COMPOSITION_INCOMPLETE: {$fail} fail\n");
    exit(1);
}
echo "UC047_WORKER_RELEASE_COMPOSITION_OK\n";
