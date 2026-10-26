<?php

declare(strict_types=1);

// Offline fixture test of the read-only UC-111 quarantine sentinel.
$script = dirname(__DIR__, 2) . '/scripts/uc111-cutover-no-go-gate.php';
$work = sys_get_temp_dir() . '/uc111-gate-' . bin2hex(random_bytes(8));
$web = $work . '/web/ajax/enviarImatgeSocRecentTitulat.php';
$intra = $work . '/intranet/ajax/alumnes/sendMsgValidatProfessorNovell.php';
@mkdir(dirname($web), 0700, true);
@mkdir(dirname($intra), 0700, true);

$valid = <<<'SRC'
<?php
// A comment mentioning move_uploaded_file is not executable.
declare(strict_types=1);
http_response_code(503);
header('Content-Type: application/json');
echo json_encode(['ok' => false]);
return;
include 'unsafe.php';
SRC;
$cases = [
    ['valid quarantine both endpoints', $valid, $valid, true],
    ['legacy upload without guard', "<?php move_uploaded_file('x', 'y');", $valid, false],
    ['conditional guard forbidden', "<?php if (getenv('ENABLE')) { http_response_code(503); return; }", $valid, false],
    ['include before guard forbidden', "<?php include 'autoload.php'; http_response_code(503); return;", $valid, false],
    ['comment spoof forbidden', "<?php /* http_response_code(503); */ return;", $valid, false],
    ['missing return forbidden', "<?php http_response_code(503); echo 'blocked';", $valid, false],
    ['status in string is not a guard', '<?php echo "http_response_code(503)"; return;', $valid, false],
    ['unknown function before guard forbidden', "<?php send_mail(); http_response_code(503); return;", $valid, false],
    ['method before guard forbidden', "<?php \$service->run(); http_response_code(503); return;", $valid, false],
    ['variable mutation before guard forbidden', "<?php \$_POST['x'] = 'y'; http_response_code(503); return;", $valid, false],
    ['shell backtick before return forbidden', '<?php http_response_code(503); echo `id`; return;', $valid, false],
    ['print before status forbidden', "<?php print 'oops'; http_response_code(503); return;", $valid, false],
    ['reject status override 200 after 503', str_replace('return;', 'http_response_code(200); return;', $valid), $valid, false],
    ['reject HTTP status header override', str_replace('return;', "header('HTTP/1.1 200 OK'); return;", $valid), $valid, false],
    ['reject Location redirect', str_replace('return;', "header('Location: https://invalid.example'); return;", $valid), $valid, false],
    ['reject Refresh redirect', str_replace('return;', "header('Refresh: 0;url=https://invalid.example'); return;", $valid), $valid, false],
    ['reject wrong content type', str_replace('Content-Type: application/json', 'Content-Type: text/html', $valid), $valid, false],
    ['reject write from unknown built-in', str_replace('return;', "touch('/tmp/uc111-should-not-exist'); return;", $valid), $valid, false],
    ['reject arbitrary method before return', str_replace('return;', 'custom_action(); return;', $valid), $valid, false],
    ['reject fake JSON success', str_replace("'ok' => false", "'ok' => true", $valid), $valid, false],
    ['reject fake JSON string false', str_replace("'ok' => false", "'ok' => 'false'", $valid), $valid, false],
    ['reject side-effect JSON argument', str_replace("'ok' => false", "'ok' => expensive_side_effect()", $valid), $valid, false],
    ['reject missing failure JSON body', str_replace("echo json_encode(['ok' => false]);", '', $valid), $valid, false],
    ['reject second status before return', str_replace('return;', 'http_response_code(503); return;', $valid), $valid, false],
    ['reject JSON nonliteral flags', str_replace("echo json_encode(['ok' => false]);", "echo json_encode(['ok' => false], JSON_PARTIAL_OUTPUT_ON_ERROR);", $valid), $valid, false],
    ['reject leading inline HTML', "unsafe\n" . $valid, $valid, false],
    ['allow literal JSON flags', str_replace("echo json_encode(['ok' => false]);", "echo json_encode(['ok' => false], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);", $valid), $valid, true],
    ['reject parse error after unreachable return', $valid . "\nif (", $valid, false],
    ['reject parse error before early return', "<?php http_response_code(503); echo json_encode(['ok'=>false]); return; function )", $valid, false],
    ['reject misleading mutation flag', str_replace("['ok' => false]", "['ok' => false, 'mutation_performed' => true]", $valid), $valid, false],
    ['reject misleading notification flag', str_replace("['ok' => false]", "['ok' => false, 'notification_queued' => true]", $valid), $valid, false],
    ['reject misleading stored evidence flag', str_replace("['ok' => false]", "['ok' => false, 'document_stored' => true]", $valid), $valid, false],
    ['reject unknown response key', str_replace("['ok' => false]", "['ok' => false, 'granted' => true]", $valid), $valid, false],
    ['reject empty error code', str_replace("['ok' => false]", "['ok' => false, 'error_code' => '']", $valid), $valid, false],
    ['allow strict failure with all safe metadata', str_replace("['ok' => false]", "['ok' => false, 'error_code' => 'UC111_NO_GO', 'mutation_performed' => false, 'notification_queued' => false, 'document_stored' => false]", $valid), $valid, true],
    ['unsafe secretary forbidden', $valid, "<?php require 'db.php'; http_response_code(503); return;", false],
];

$passes = 0;
try {
    foreach ($cases as [$label, $webSource, $intraSource, $expected]) {
        file_put_contents($web, $webSource);
        file_put_contents($intra, $intraSource);
        $command = [PHP_BINARY, $script, '--root=' . $work];
        $proc = proc_open($command, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        if (!is_resource($proc)) {
            throw new RuntimeException('Cannot launch offline sentinel.');
        }
        $out = stream_get_contents($pipes[1]);
        $err = stream_get_contents($pipes[2]);
        fclose($pipes[1]); fclose($pipes[2]);
        $exit = proc_close($proc);
        $data = json_decode($out, true, 512, JSON_THROW_ON_ERROR);
        $ok = ($data['ok'] === $expected) && ($exit === ($expected ? 0 : 2)) && $err === '';
        if (!$ok) {
            throw new RuntimeException($label . ' failed: ' . $out . ' stderr=' . $err . ' exit=' . $exit);
        }
        $passes++;
        echo 'PASS ' . $label . PHP_EOL;
    }
    unlink($intra);
    $proc = proc_open([PHP_BINARY, $script, '--root=' . $work], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    $out = stream_get_contents($pipes[1]);
    fclose($pipes[1]); fclose($pipes[2]);
    $exit = proc_close($proc);
    $result = json_decode($out, true, 512, JSON_THROW_ON_ERROR);
    if ($exit !== 2 || $result['checks']['intranet_secretary_decision']['status'] !== 'MISSING') {
        throw new RuntimeException('Missing secretary handler must fail closed.');
    }
    $passes++;
    echo 'PASS missing handler' . PHP_EOL;
    // Filesystem boundaries are checked independently of token parsing.
    file_put_contents($intra, $valid);
    $external = $work . '/outside.php';
    file_put_contents($external, $valid);
    unlink($web);
    if (function_exists('symlink') && @symlink($external, $web)) {
        $proc = proc_open([PHP_BINARY, $script, '--root=' . $work], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        $out = stream_get_contents($pipes[1]);
        fclose($pipes[1]); fclose($pipes[2]);
        $exit = proc_close($proc);
        $result = json_decode($out, true, 512, JSON_THROW_ON_ERROR);
        if ($exit !== 2 || $result['checks']['web_legacy_evidence_upload']['status'] !== 'MISSING') {
            throw new RuntimeException('Symlinked legacy handler must fail closed.');
        }
        $passes++;
        echo 'PASS symlinked file fails closed' . PHP_EOL;
        unlink($web);
    } else {
        echo 'SKIP symlink creation unsupported' . PHP_EOL;
    }
    unlink($external);
    file_put_contents($web, str_repeat(' ', 2_097_153));
    $proc = proc_open([PHP_BINARY, $script, '--root=' . $work], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    $out = stream_get_contents($pipes[1]);
    fclose($pipes[1]); fclose($pipes[2]);
    $exit = proc_close($proc);
    $result = json_decode($out, true, 512, JSON_THROW_ON_ERROR);
    if ($exit !== 2 || $result['checks']['web_legacy_evidence_upload']['status'] !== 'MISSING') {
        throw new RuntimeException('Oversized legacy handler must fail closed.');
    }
    $passes++;
    echo 'PASS oversized file fails closed' . PHP_EOL;
    echo $passes . ' PASS / 0 FAIL' . PHP_EOL;
} finally {
    @unlink($web); @unlink($intra);
    @rmdir(dirname($web)); @rmdir(dirname($intra));
    @rmdir(dirname(dirname($web))); @rmdir(dirname(dirname($intra)));
    @rmdir($work);
}
