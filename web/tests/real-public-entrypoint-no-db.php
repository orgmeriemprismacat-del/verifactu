<?php
declare(strict_types=1);

/** Synthetic checks for REAL compiled WEB PHP, with no MySQL/HTTP/network/SMTP. */
if (PHP_SAPI !== 'cli') exit(2);
$web = dirname(__DIR__);
$compiler = $web . '/tools/compile-web-public-entry.php';
$bootstrap = $web . '/app/WebPublicBootstrap.php';
$folder = sys_get_temp_dir() . '/prisma-real-php-' . bin2hex(random_bytes(6));
function testMkdir(string $path): void {
    if (!is_dir($path) && !mkdir($path, 0700, true) && !is_dir($path)) {
        throw new RuntimeException('mkdir failed');
    }
}
function testClean(string $path): void {
    if (!is_dir($path)) return;
    foreach (new DirectoryIterator($path) as $item) {
        if ($item->isDot()) continue;
        if ($item->isDir()) testClean($item->getPathname());
        else unlink($item->getPathname());
    }
    rmdir($path);
}
function testSubprocess(array $args, string $input = ''): array {
    $pipes = [];
    $process = proc_open($args, [0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']], $pipes);
    if (!is_resource($process)) throw new RuntimeException('proc_open unavailable');
    fwrite($pipes[0], $input); fclose($pipes[0]);
    $stdout = (string) stream_get_contents($pipes[1]);
    $stderr = (string) stream_get_contents($pipes[2]);
    fclose($pipes[1]); fclose($pipes[2]);
    return [proc_close($process), $stdout, $stderr];
}
function testAssert(bool $condition, string $message): void {
    if (!$condition) throw new RuntimeException($message);
}
try {
    $htdocs = $folder . '/htdocs';
    foreach (['app/ajax','app/inc','public/ajax'] as $sub) testMkdir($htdocs.'/'.$sub);
    copy($bootstrap, $htdocs . '/app/WebPublicBootstrap.php');
    file_put_contents($htdocs.'/app/inc/Foo.php', '<?php echo "A";');
    file_put_contents($htdocs.'/app/inc/Bar.php', '<?php echo "B";');
    $sources = [
        'index.php' => '<?php declare(strict_types=1); require_once __DIR__ . "/inc/Foo.php"; include "./inc/Bar.php"; echo basename(__DIR__); ?>',
        'pagina_curs.php' => '<?php require_once __DIR__ . "/inc/Foo.php"; echo basename(__FILE__); ?>',
        'ajax/enviarInscripcio.php' => '<?php require_once dirname(__DIR__) . "/inc/Foo.php"; include "../inc/Bar.php"; ?>',
        'ajax/mostrar_footer_2.php' => '<section>HTML</section><?php require_once dirname(__DIR__) . "/inc/Foo.php"; ?>',
    ];
    foreach ($sources as $relative=>$source) {
        $private=$htdocs.'/app/'.$relative;
        $public=$htdocs.'/public/'.$relative;
        testMkdir(dirname($private)); testMkdir(dirname($public));
        file_put_contents($private,$source);
        [$status,$result,$error]=testSubprocess([PHP_BINARY,$compiler,$relative],$source);
        testAssert($status===0 && $error==='' && $result!=='','Compilation failed: '.$relative.': '.$error);
        testAssert(str_contains($result,'prismaWebPublicBootstrap'),'Bootstrap missing: '.$relative);
        testAssert(str_contains($result,'WEB_PRIVATE_SOURCE_DIR'),'Private path binding missing: '.$relative);
        testAssert(str_contains($result,'echo') || str_contains($result,'require_once'),
            'Public entrypoint is not real PHP: '.$relative);
        file_put_contents($public,$result);
        [$lint,$out,$err]=testSubprocess([PHP_BINARY,'-l',$public]);
        testAssert($lint===0,'Lint failed: '.$relative.' '.$err);
    }
    foreach ([
        'index.php' => 'ABapp',
        'pagina_curs.php' => 'Apagina_curs.php',
        'ajax/enviarInscripcio.php' => 'AB',
        'ajax/mostrar_footer_2.php' => '<section>HTML</section>A',
    ] as $relative=>$wanted) {
        $script=$htdocs.'/public/'.$relative;
        $command='$_SERVER["DOCUMENT_ROOT"]='.var_export($htdocs.'/public',true).';'.
            '$_SERVER["SCRIPT_FILENAME"]='.var_export($script,true).'; require '.var_export($script,true).';';
        [$status,$output,$error]=testSubprocess([PHP_BINARY,'-r',$command]);
        testAssert($status===0 && $output===$wanted && $error==='',
            'Bad runtime result: '.$relative);
    }
    $ajax=$htdocs.'/public/ajax/enviarInscripcio.php';
    $command='$_SERVER["DOCUMENT_ROOT"]='.var_export($htdocs.'/app',true).';'.
        '$_SERVER["SCRIPT_FILENAME"]='.var_export($ajax,true).'; require '.var_export($ajax,true).';';
    [$status,$output]=testSubprocess([PHP_BINARY,'-r',$command]);
    testAssert($status===0 && $output==='Not found','Wrong DocumentRoot accepted');
    [$status,$output,$error]=testSubprocess([PHP_BINARY,$compiler,'../evil.php'],'<?php echo 1;');
    testAssert($status===2 && str_contains($error,'INVALID_PATH'),'Traversal accepted');
    [$status,$output,$error]=testSubprocess([PHP_BINARY,$compiler,'foo.php'],'<?php namespace Test; echo 1;');
    testAssert($status===2 && str_contains($error,'NAMESPACE_UNSUPPORTED'),'Unsupported namespace accepted');
    echo "WEB REAL public PHP: 4 compile/lint, 4 runtime and 3 negative checks PASS (synthetic)\n";
} finally {
    testClean($folder);
}
