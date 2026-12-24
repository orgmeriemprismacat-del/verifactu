<?php

declare(strict_types=1);

// Real loopback HTTP against the native PHP server. No DB, HMAC secret,
// hosting, AEAT, bank or mail is configured or contacted by this test.
$root=dirname(__DIR__,3);
$pass=0;
$ok=static function(bool $condition,string $label)use(&$pass):void{
    if(!$condition)throw new RuntimeException('FAIL '.$label);++$pass;
};
foreach([['development','0'],['production','1']] as [$environment,$enabled]){
    foreach(['sif','intranet'] as $system){
    $documentRoot=$root.'/'.$system.'/public';
    $socket=stream_socket_server('tcp://127.0.0.1:0',$errno,$error);
    if($socket===false)throw new RuntimeException('Loopback port allocation failed');
    $address=stream_socket_get_name($socket,false);fclose($socket);
    $log=tempnam(sys_get_temp_dir(),'uc090-http-');
    $process=proc_open([PHP_BINARY,'-d','display_errors=0','-S',$address,'-t',$documentRoot],
        [0=>['pipe','r'],1=>['file',$log,'a'],2=>['file',$log,'a']],$pipes,$root,
        array_merge(getenv(),['SIF_ENV'=>$environment,'SIF_UC090_FISCAL_DEV_ENABLED'=>$enabled]));
    if(!is_resource($process))throw new RuntimeException('PHP HTTP test server could not start');
    fclose($pipes[0]);
    try {
        $ready=false;
        for($attempt=0;$attempt<50;++$attempt){
            $probe=@stream_socket_client('tcp://'.$address,$errno,$error,0.05);
            if(is_resource($probe)){fclose($probe);$ready=true;break;}usleep(20000);
        }
        if(!$ready)throw new RuntimeException('PHP loopback test server not ready');
        // Native PHP loopback is HTTP only: INTRANET must reject it with 426.
        // Do not spoof HTTPS or bypass the public boundary.
        foreach($system==='sif' ? [
            ['/api/late-discount/fiscal.php','GET',405],
            ['/api/late-discount/fiscal.php','POST',503],
        ] : [
            ['/ajax/uc090-correccio-fiscal.php','GET',426],
            ['/ajax/uc090-correccio-fiscal.php','POST',426],
            ['/uc090-correccio-fiscal.php','GET',426],
        ] as [$path,$method,$expected]){
            $context=stream_context_create(['http'=>['method'=>$method,'ignore_errors'=>true,'timeout'=>2,
                'header'=>"Host: ".($system==='intranet'?'intranet-dev.prisma.cat':'pay-dev.prisma.cat')."\r\nContent-Type: application/json\r\n",'content'=>$method==='POST'?'{}':'']]);
            $body=file_get_contents('http://'.$address.$path,false,$context);
            $headers=$http_response_header??[];
            $ok(is_string($body) && preg_match('/\s'.$expected.'\s/',(string)($headers[0]??''))===1,
                "$environment/$enabled $method $path expected $expected");
            $ok((bool)array_filter($headers,static fn(string $h):bool=>stripos($h,'Cache-Control:')===0 && str_contains($h,'no-store')),
                'private response not cached');
            $ok(!str_contains($body,'<input') && !str_contains($body,'Stack trace') && !str_contains($body,'SQLSTATE'),
                'disabled route exposes neither form nor internals');
        }
    } finally {
        proc_terminate($process);proc_close($process);unlink($log);
    }
}
}
echo "$pass PASS / 0 FAIL\n";
