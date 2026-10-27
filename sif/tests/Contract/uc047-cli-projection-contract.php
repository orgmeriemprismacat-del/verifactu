<?php

declare(strict_types=1);

// Static caller/callee contract. Never includes the CLI (it can issue invoices).
require dirname(__DIR__, 2) . '/src/Repository/LegacySyncRepository.php';
require dirname(__DIR__, 2) . '/src/Service/LegacySyncService.php';

/** @return array{arguments:list<string>,position:int} */
function uc047Call(string $source, string $method, ?int $arity = null): array
{
    $tokens = token_get_all($source);
    $calls = [];
    for ($i = 0, $count = count($tokens); $i < $count; $i++) {
        if (!is_array($tokens[$i]) || $tokens[$i][0] !== T_OBJECT_OPERATOR) continue;
        $name = $i + 1;
        while (isset($tokens[$name]) && is_array($tokens[$name]) && $tokens[$name][0] === T_WHITESPACE) $name++;
        if (!isset($tokens[$name]) || !is_array($tokens[$name]) || $tokens[$name][1] !== $method) continue;
        $open = $name + 1;
        while (isset($tokens[$open]) && is_array($tokens[$open]) && $tokens[$open][0] === T_WHITESPACE) $open++;
        if (($tokens[$open] ?? null) !== '(') continue;
        $depth = 1;
        $arguments = [];
        $current = '';
        for ($j = $open + 1; $j < $count; $j++) {
            $token = $tokens[$j];
            $text = is_array($token) ? $token[1] : $token;
            if (is_array($token) && in_array($token[0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)) continue;
            if (!is_array($token)) {
                if (in_array($text, ['(', '[', '{'], true)) $depth++;
                if (in_array($text, [')', ']', '}'], true)) $depth--;
                if ($depth === 0) {
                    if ($current !== '') $arguments[] = $current;
                    break;
                }
                if ($text === ',' && $depth === 1) {
                    $arguments[] = $current;
                    $current = '';
                    continue;
                }
            }
            $current .= $text;
        }
        $calls[] = ['arguments' => $arguments, 'position' => $i];
    }
    if ($arity !== null) $calls = array_values(array_filter($calls, static fn(array $call): bool => count($call['arguments']) === $arity));
    if (count($calls) !== 1) throw new RuntimeException("Expected exactly one {$method} call");
    return $calls[0];
}

$failed = $passed = 0;
function uc047Check(bool $ok, string $label): void
{
    global $failed, $passed;
    if ($ok) { $passed++; echo "[PASS] {$label}\n"; }
    else { $failed++; fwrite(STDERR, "[FAIL] {$label}\n"); }
}

foreach ([
    'pack' => 'syncPackFullPayment',
    'group' => 'syncGroupPaymentProjection',
] as $kind => $method) {
    $source = file_get_contents(dirname(__DIR__, 2) . "/scripts/process-redsys-{$kind}.php");
    if (!is_string($source)) throw new RuntimeException("Missing {$kind} CLI");
    $call = uc047Call($source, $method);
    $summary = uc047Call($source, 'syncAfterSifSuccess');
    $signature = new ReflectionMethod(Prisma\Sif\Service\LegacySyncService::class, $method);
    $args = $call['arguments'];
    uc047Check(count($args) === $signature->getNumberOfRequiredParameters(), "{$kind}: current service arity");
    uc047Check(($args[0] ?? '') === '$sifDb' && ($args[1] ?? '') === '$legacyDb', "{$kind}: SIF/WEB PDO order");
    $parameters = $signature->getParameters();
    $invoiceIndex = array_search('uuidInvoice', array_map(static fn (ReflectionParameter $p): string => $p->getName(), $parameters), true);
    uc047Check($invoiceIndex !== false && ($args[$invoiceIndex] ?? '') === "(string)\$result['uuid_factura']", "{$kind}: committed invoice identity");
    if ($kind === 'pack') {
        uc047Check(($args[5] ?? '') === "(string)(\$result['uuid_payment']??'')", 'pack: committed payment identity');
    }
    uc047Check($call['position'] < $summary['position'], "{$kind}: monetary projection before summary");
}
foreach ([
    'scripts/process-manual-course.php', 'scripts/process-manual-pack.php',
    'scripts/process-manual-group.php', 'scripts/process-manual-gift.php',
    'scripts/process-redsys-gift.php', 'scripts/process-redsys-course.php',
    'scripts/process-redsys-pack.php', 'scripts/process-redsys-group.php',
    'src/Service/RedsysLegacySyncingProcessor.php',
] as $path) {
    $source = file_get_contents(dirname(__DIR__, 2) . '/' . $path);
    if (!is_string($source)) throw new RuntimeException('Missing summary caller: ' . $path);
    $call = uc047Call($source, 'syncAfterSifSuccess', 7);
    uc047Check(count($call['arguments']) === 7 && $call['arguments'][5] === '$sifDb',
        $path . ': durable SIF journal session is wired');
    if (str_starts_with($path, 'scripts/')) {
        uc047Check(($call['arguments'][0] ?? '') === 'Uc047LegacyWebWriterConnection::open($config,$legacyDb)',
            $path . ': dedicated opt-in WEB writer, not SIF_LEGACY_DB reader');
    } else {
        uc047Check(($call['arguments'][0] ?? '') === '$this->summaryWriterDb',
            $path . ': worker summary requires injected writer, not legacy reader');
        uc047Check(str_contains($source, '$this->summaryWriterDb === null')
            && str_contains($source, '$this->summaryWriterDb === $this->legacyDb'),
            $path . ': no missing or aliased writer can be used for summary');
    }
    uc047Check(str_contains($source, "$" . "result['legacy_summary_projection']"),
        $path . ': durable result is propagated');
}
foreach (['scripts/process-manual-gift.php', 'scripts/process-redsys-gift.php'] as $giftPath) {
    $code = file_get_contents(dirname(__DIR__, 2) . '/' . $giftPath);
    uc047Check(is_string($code) && str_contains($code, "in_array('--sync-legacy'"),
        $giftPath . ': WEB projection remains opt-in');
    uc047Check(is_string($code) && str_contains($code, "['legacy_sync_executed'] = true")
        && str_contains($code, "UC-047 REGAL summary has no verified durable checkpoint")
        && str_contains($code, "['legacy_summary_projection']['status'] ?? null) !== 'VERIFIED'"),
        $giftPath . ': VERIFIED journal checkpoint required before success');
    uc047Check(is_string($code) && str_contains($code, "'UC-047 REGAL requires committed SIF invoice and source relations'"),
        $giftPath . ': no WEB write without committed SIF result');
}
foreach (['scripts/recover-legacy-summary.php', 'scripts/refresh-legacy-summaries.php'] as $toolPath) {
    $source = file_get_contents(dirname(__DIR__, 2) . '/' . $toolPath);
    uc047Check(is_string($source)
        && str_contains($source, 'Uc047LegacyWebWriterConnection::open($config, $reader)')
        && str_contains($source, 'ConnectionFactory::makeLegacy($config)'),
        $toolPath . ': read-only selection separate from explicit apply writer');
}
echo "UC-047 CLI static contract: {$passed} PASS / {$failed} FAIL\n";
exit($failed === 0 ? 0 : 1);
