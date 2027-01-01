<?php
declare(strict_types=1);
final class EconomicFinalFiles
{
    static function need(bool $ok,string $why):void{EconomicFinalBatch::need($ok,$why);}
    static function dir(string $path,bool $make=false):void{
        if($make&&!is_dir($path)){self::need(!is_link($path)&&mkdir($path,0700),'FINAL_PRIVATE_MKDIR');}
        self::need(is_dir($path)&&!is_link($path)&&realpath($path)===$path&&(fileperms($path)&0077)===0,'FINAL_PRIVATE_DIR');
    }
    static function bytes(string $path,int $limit,?string $sha=null):string{
        self::need(is_file($path)&&!is_link($path)&&realpath($path)===$path&&(fileperms($path)&0077)===0&&filesize($path)>0&&filesize($path)<=$limit,'FINAL_PRIVATE_FILE');
        $b=file_get_contents($path);self::need(is_string($b)&&($sha===null||(MigrationEconomic::hex($sha)&&hash_equals($sha,hash('sha256',$b)))),'FINAL_FILE_HASH');return $b;
    }
    static function json(string $path,int $limit=33554432,?string $sha=null):array{
        $a=json_decode(self::bytes($path,$limit,$sha),true,128,JSON_THROW_ON_ERROR);
        self::need(is_array($a),'FINAL_JSON');return $a;
    }
    static function save(string $dir,array $a):string{
        self::dir($dir);$b=json_encode($a,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
        $h=hash('sha256',$b);$path=$dir.'/'.$h;
        if(is_file($path)){self::bytes($path,67108864,$h);return $h;}
        $tmp=tempnam($dir,'final-');self::need(is_string($tmp)&&chmod($tmp,0600)&&file_put_contents($tmp,$b,LOCK_EX)===strlen($b)&&rename($tmp,$path),'FINAL_FILE_WRITE');
        return $h;
    }
    static function report(string $dir,array $a):string{
        $h=self::save($dir,$a);
        $b=json_encode($a+['report_sha256'=>$h],JSON_THROW_ON_ERROR|JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
        $tmp=tempnam($dir,'report-');self::need(is_string($tmp)&&chmod($tmp,0600)&&file_put_contents($tmp,$b,LOCK_EX)===strlen($b)&&rename($tmp,$dir.'/report.json'),'FINAL_REPORT_WRITE');return $h;
    }
}
