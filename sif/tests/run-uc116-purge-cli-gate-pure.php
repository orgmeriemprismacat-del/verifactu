<?php
declare(strict_types=1);

/**
 * UC116 pure CLI fail-closed tests: run only paths rejected before
 * configuration/DB/storage. Never invoke an authorized --apply.
 */
$cli = dirname(__DIR__) . '/scripts/purge-discount-evidence.php';
if (!is_file($cli) || !function_exists('proc_open')) {
    fwrite(STDERR, "UC116 CLI gate tests unavailable.\n");
    exit(2);
}
$pass = 0;
function uc116CliRefused(string $script, array $args, string $env, ?string $flag, int $expected): void
{
    global $pass;
    $command = array_merge([PHP_BINARY, $script], $args);
    $values = [
        'SIF_ENV' => $env,
        'SIF_UC116_PURGE_ENABLED' => $flag ?? '',
        'SIF_UC116_PURGE_ACTOR' => '',
        'SIF_UC116_PURGE_ROLES' => '',
        'SIF_DB_DSN' => '',
    ];
    $proc = proc_open($command, [0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']], $pipes, null, $values);
    if (!is_resource($proc)) throw new RuntimeException('Could not invoke CLI gate');
    fclose($pipes[0]);
    $output = stream_get_contents($pipes[1]); fclose($pipes[1]);
    $error = stream_get_contents($pipes[2]); fclose($pipes[2]);
    $exit = proc_close($proc);
    if ($exit !== $expected || $output !== ''
        || ($expected === 2 && !str_contains($error, 'configuration or dependency unavailable'))
        || ($expected === 64 && !str_contains($error, 'Usage:'))) {
        throw new RuntimeException('UC116 blocked CLI contract changed');
    }
    ++$pass;
}
uc116CliRefused($cli,['--apply'],'development',null,2);
uc116CliRefused($cli,['--apply'],'development','0',2);
uc116CliRefused($cli,['--apply'],'test','no',2);
uc116CliRefused($cli,['--apply'],'preproduction','',2);
uc116CliRefused($cli,['--apply'],'production','1',2);
uc116CliRefused($cli,['--dry-run'],'production','1',2);
uc116CliRefused($cli,['--unknown'],'development','0',64);
uc116CliRefused($cli,['--apply','--dry-run'],'development','0',64);
echo "UC116 purge CLI disabled-environment checks: {$pass}/{$pass} PASS (no DB/IO mutations)\n";
