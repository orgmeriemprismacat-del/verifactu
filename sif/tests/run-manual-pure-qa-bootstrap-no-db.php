<?php
declare(strict_types=1);

/** Offline bootstrap regression; temporary private INI and no autoload/DB/SMTP. */
if (PHP_SAPI !== 'cli' || !function_exists('proc_open')) exit(2);
$source=dirname(__DIR__);
$root=realpath(sys_get_temp_dir()).'/manual-qa-bootstrap-'.bin2hex(random_bytes(8));
$entry=$root.'/scripts/cron/proves/factures-manuals-qa-pura.php';
$report=$root.'/private/logs/factures-manuals-qa-pura-last.json';
$ini=$root.'/private/config/runtime-secrets.ini';
$loader=$root.'/config/load-runtime-secrets.php';
$check=static function(bool $ok,string $label):void {
    if (!$ok) throw new RuntimeException('FAIL '.$label);
    echo 'PASS '.$label.PHP_EOL;
};
$run=static function(array $options=[],array $args=[]) use($entry,$report):array {
    if (is_file($report)) unlink($report);
    $process=proc_open(
        array_merge([PHP_BINARY],$options,[$entry],$args),
        [0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],
        $pipes,null,['PATH'=>getenv('PATH')?:'']
    );
    if (!is_resource($process)) throw new RuntimeException('Cannot start PHP fixture');
    fclose($pipes[0]);
    stream_get_contents($pipes[1]); fclose($pipes[1]);
    stream_get_contents($pipes[2]); fclose($pipes[2]);
    $exit=proc_close($process);
    $payload=is_file($report)?json_decode((string)file_get_contents($report),true,512,JSON_THROW_ON_ERROR):null;
    return [$exit,$payload];
};
try {
    foreach (['scripts/cron/proves','src/Service','config','private/config','private/logs'] as $directory) {
        if (!mkdir($root.'/'.$directory,0700,true) && !is_dir($root.'/'.$directory)) {
            throw new RuntimeException('Fixture directory unavailable');
        }
    }
    foreach ([
        'scripts/cron/proves/factures-manuals-qa-pura.php',
        'config/load-runtime-secrets.php',
        'src/Service/PostPaymentCronResultRecorder.php',
        'src/Service/CronLogFileNamer.php',
    ] as $path) {
        if (!copy($source.'/'.$path,$root.'/'.$path)) throw new RuntimeException('Fixture copy failed');
    }
    // Intentional absent autoload acts as a sentinel AFTER the DEV gate.
    file_put_contents($ini,"SIF_ENV=development\n");
    [$exit,$payload]=$run();
    $check($exit===1 && ($payload['error_code']??null)==='PURE_QA_AUTOLOAD_MISSING',
        'private DEV config loaded without inherited SIF_ENV and correct nested report');
    [$exit,$payload]=$run(['-d','register_argc_argv=0']);
    $check($exit===1 && ($payload['error_code']??null)==='PURE_QA_AUTOLOAD_MISSING',
        'parameterless CLI without argv reaches initialization');
    foreach (['preproduction','production'] as $env) {
        file_put_contents($ini,'SIF_ENV='.$env.PHP_EOL);
        [$exit,$payload]=$run();
        $check($exit===1 && ($payload['error_code']??null)==='PURE_QA_DEV_ONLY',
            'non-DEV rejected: '.$env);
    }
    unlink($ini);
    [$exit,$payload]=$run();
    $check($exit===1 && ($payload['error_code']??null)==='PURE_QA_DEV_ONLY',
        'absent environment never implies DEV');
    file_put_contents($ini,"SIF_ENV=development\n");
    [$exit,$payload]=$run([],['unexpected']);
    $check($exit===1 && $payload===null,'extra CLI argument refused before runtime');
    unlink($loader);
    [$exit,$payload]=$run();
    $check($exit===1 && ($payload['error_code']??null)==='PURE_QA_RUNTIME_CONFIG_UNAVAILABLE',
        'missing runtime loader produces sanitized report');
    $check(!is_file($root.'/private/logs/manual-invoice-pure-qa-last.json'),
        'nested alias uses canonical report name');
} finally {
    if (is_dir($root)) {
        $iterator=new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($root,FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($iterator as $file) {
            if ($file->isDir() && !$file->isLink()) rmdir($file->getPathname());
            else unlink($file->getPathname());
        }
        rmdir($root);
    }
}
echo "OK manual-pure-qa-bootstrap-no-db\n";
