<?php
declare(strict_types=1);
require dirname(__DIR__).'/cli/al012-uc080-dev.php';
require dirname(__DIR__).'/app/Uc001ReadChannelGate.php';

$root = sys_get_temp_dir().'/al012-'.bin2hex(random_bytes(12));
mkdir($root.'/private/config',0700,true);
mkdir($root.'/app/inc',0700,true);
$ini = $root.'/private/config/runtime-secrets.ini';
$out = $ini.'.al012-candidate.ini';
$keys = array_keys(AL012_PINS);
foreach (['SIF_ENV','SIF_UC080_DOCUMENT_ENABLED','INTRA_RUNTIME_SECRETS_FILE',...$keys] as $key) putenv($key);
$old = str_repeat('a',40);
$sample = static fn($a,$b) => "; private\r\nSIF_ENV=development\r\nSIF_UC080_DOCUMENT_ENABLED=\"1\"\r\n"
    ."SIF_UC007_QUERY_ENABLED=0\r\n$keys[0] = \"$a\" ; session\r\n$keys[1]=$b\r\n";
$source = $sample($old,$old);
$expected = $sample(AL012_PINS[$keys[0]][1],AL012_PINS[$keys[1]][1]);
$check = static function(bool $ok): void {
    if (!$ok) throw new LogicException('AL012 mirror check failed');
};
$reject = static function(string $why) use ($root,$check): void {
    try { al012CheckMirror($root,true); }
    catch (RuntimeException $e) { $check($e->getMessage()===$why); return; }
    throw new LogicException('Unexpected acceptance '.$why);
};
try {
    foreach (AL012_PINS as [$file]) copy(dirname(__DIR__).'/'.$file,$root.'/'.$file);
    foreach (['production','preproduction','test'] as $mode) {
        file_put_contents($ini,str_replace('development',$mode,$source));
        $reject('DEV_CHANNEL_REQUIRED');
    }
    file_put_contents($ini,str_replace('"1"','"0"',$source));
    $reject('DEV_CHANNEL_REQUIRED');
    file_put_contents($ini,$source."SIF_ENV=development\r\n");
    $reject('INTRA_RUNTIME_KEYS_DUPLICATED');
    file_put_contents($ini,$source."$keys[0]=$old\r\n");
    $reject('INVALID_'.$keys[0]);
    file_put_contents($ini,$source);
    foreach (AL012_PINS as $key=>[$file]) {
        putenv($key.'='.$old);
        $reject('PROCESS_'.$key);
        putenv($key);
        file_put_contents($root.'/'.$file,"\r\n",FILE_APPEND);
        $reject('BYTES_'.$key);
        copy(dirname(__DIR__).'/'.$file,$root.'/'.$file);
    }
    $check(al012CheckMirror($root,false)==='PINS_PENDING' && !file_exists($out));
    foreach ($keys as $key) putenv($key);
    $check(al012CheckMirror($root,true)==='PRIVATE_CANDIDATE_CREATED');
    $check(file_get_contents($ini)===$source && file_get_contents($out)===$expected);
    if (DIRECTORY_SEPARATOR==='/') $check((fileperms($out)&0077)===0);
    $reject('CANNOT_CREATE_CANDIDATE');
    file_put_contents($ini,file_get_contents($out));
    foreach (parse_ini_file($ini,false,INI_SCANNER_RAW) as $key=>$value) putenv($key.'='.$value);
    $check(al012CheckMirror($root,true)==='PINS_OK');
    Uc001ReadChannelGate::assertReady('SIF_UC080_DOCUMENT_ENABLED');
    echo "PASS AL012 DEV private mirror, pin preservation, overrides and UC080 release gate\n";
} finally {
    foreach (AL012_PINS as [$file]) @unlink($root.'/'.$file);
    @unlink($ini);
    @unlink($out);
    foreach (['/app/inc','/app','/private/config','/private',''] as $dir) rmdir($root.$dir);
}
