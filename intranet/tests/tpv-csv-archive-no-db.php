<?php
declare(strict_types=1);
// No database, network, real upload contents or production storage.
$root=sys_get_temp_dir().'/tpv-archive-'.bin2hex(random_bytes(6));
mkdir($root.'/app',0700,true);
mkdir($root.'/public',0700,true);
mkdir($root.'/private',0700,true);
copy(__DIR__.'/../app/IntranetTpvCsvArchive.php',$root.'/app/IntranetTpvCsvArchive.php');
require $root.'/app/IntranetTpvCsvArchive.php';
function check(bool $ok,string $label):void {if (!$ok) throw new RuntimeException($label);}
function denied(callable $fn,string $code):void {
    try { $fn(); } catch (RuntimeException $error) { check($error->getMessage()===$code,$code);return; }
    throw new RuntimeException('Unexpected archive success: '.$code);
}
$folder=$root.'/private/analitzador-tpv';
$source=$root.'/upload.csv';
$raw="\xEF\xBB\xBFone;two\r\n1;2\r\n";
file_put_contents($source,$raw);
$hash=hash('sha256',$raw);
$date=new DateTimeImmutable('2026-12-28T12:00:00+00:00');
try {
    $_SERVER['DOCUMENT_ROOT']=$root.'/public';
    $a=IntranetTpvCsvArchive::save($source,'../Operacions prova.csv',$hash,$date);
    $b=IntranetTpvCsvArchive::save($source,'../Operacions prova.csv',$hash,$date);
    check(preg_match('/^20261228-130000_Operacions_prova_[a-f0-9]{24}\.csv$/D',$a)===1,'safe name/time');
    check($a!==$b&&file_get_contents($folder.'/'.$a)===$raw&&file_get_contents($folder.'/'.$b)===$raw,'exact bytes; separate imports');
    check((fileperms($folder.'/'.$a)&0077)===0,'private file mode');
    check(glob($root.'/public/*')===[],'no public file');
    denied(fn()=>IntranetTpvCsvArchive::save($source,'bad.csv',str_repeat('a',64),$date),'TPV_ARCHIVE_HASH');
    check(count(glob($folder.'/*.csv'))===2&&glob($folder.'/.*.tmp')===[],'failed archive cleans temporary file');
    $_SERVER['DOCUMENT_ROOT']=$root;
    denied(fn()=>IntranetTpvCsvArchive::save($source,'blocked.csv',$hash,$date),'TPV_ARCHIVE_PRIVATE_ROOT');
    $_SERVER['DOCUMENT_ROOT']=$root.'/public';
    rename($folder,$folder.'-old');
    symlink($root.'/public',$folder);
    denied(fn()=>IntranetTpvCsvArchive::save($source,'unsafe.csv',$hash,$date),'TPV_ARCHIVE_DIRECTORY');
    check(glob($root.'/public/*')===[],'symlink cannot publish file');
    echo "PASS CSV original bytes, unique name, private mode, invalid hash cleanup and public path rejection\n";
} finally {
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST) as $entry) {
        if ($entry->isFile()||$entry->isLink()) unlink($entry->getPathname());
        else rmdir($entry->getPathname());
    }
    rmdir($root);
}
