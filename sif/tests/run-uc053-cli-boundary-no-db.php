<?php

declare(strict_types=1);

// Negative subprocess cases stop before configuration or PDO construction.
// They never supply an executable business request or contact a service.
$script = dirname(__DIR__) . '/scripts/review-legacy-divergence.php';
$cases = [
    ['no authenticated actor', [], '{}'],
    ['invalid actor token', ['--actor=invalid actor'], '{}'],
    ['unrecognized option', ['--actor=test', '--force'], '{}'],
    ['extra positional input', ['--actor=test', '--apply', 'extra'], '{}'],
    ['malformed JSON', ['--actor=test'], '{'],
    ['list payload', ['--actor=test'], '[]'],
    ['scalar payload', ['--actor=test'], '"payload"'],
    ['unknown action', ['--actor=test'], '{"action":"fiscal-write"}'],
    ['referral needs apply', ['--actor=test'], '{"action":"refer"}'],
    ['resolution needs apply', ['--actor=test'], '{"action":"resolve"}'],
    ['bounded input', ['--actor=test'], str_repeat(' ', 65537)],
];
$pass = $fail = 0;
foreach ($cases as [$label, $args, $input]) {
    $process = proc_open([PHP_BINARY, '-n', $script, ...$args],
        [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    if (!is_resource($process)) throw new RuntimeException('Could not start isolated CLI check');
    fwrite($pipes[0], $input); fclose($pipes[0]);
    $out = stream_get_contents($pipes[1]); fclose($pipes[1]);
    $err = stream_get_contents($pipes[2]); fclose($pipes[2]);
    $exit = proc_close($process);
    $body = json_decode($err, true);
    $ok = $exit === 1 && $out === '' && is_array($body) && $body['ok'] === false
        && in_array($body['error_code'], ['InvalidArgumentException', 'JsonException'], true)
        && !str_contains($err, 'DSN') && !str_contains($err, 'password');
    $ok ? $pass++ : $fail++;
    echo ($ok ? 'PASS ' : 'FAIL ') . $label . PHP_EOL;
}
echo json_encode(['pass' => $pass, 'fail' => $fail, 'php' => PHP_VERSION,
    'scope' => 'native CLI rejection before config/connection; no DB/network/business commands']) . PHP_EOL;
exit($fail === 0 ? 0 : 1);
