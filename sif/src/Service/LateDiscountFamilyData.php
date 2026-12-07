<?php

declare(strict_types=1);
namespace Prisma\Sif\Service;

/** Bounded exact-value helpers shared by the UC090 family commands. */
final class LateDiscountFamilyData
{
    public static function rows(\PDO $db,string $sql,array $args,int $max=300):array
    {
        $stmt=$db->prepare($sql);
        if(!$stmt instanceof \PDOStatement || $stmt->execute($args)!==true) throw new \RuntimeException('UC090 family source query unavailable.');
        $rows=$stmt->fetchAll(\PDO::FETCH_ASSOC);
        if(!is_array($rows)||count($rows)>$max) throw new \DomainException('UC090 family source is ambiguous or exceeds its review limit.');
        foreach($rows as $row) if(!is_array($row)) throw new \DomainException('UC090 malformed family source row.');
        return $rows;
    }
    public static function one(\PDO $db,string $sql,array $args):?array
    {
        $rows=self::rows($db,$sql,$args,1);return $rows[0]??null;
    }
    public static function write(\PDO $db,string $sql,array $args):void
    {
        self::transaction($db);$stmt=$db->prepare($sql);
        if(!$stmt instanceof \PDOStatement || $stmt->execute($args)!==true || $stmt->rowCount()!==1) throw new \RuntimeException('UC090 family write was not confirmed.');
    }
    public static function transaction(\PDO $db):void
    {
        if(!$db->inTransaction())throw new \LogicException('UC090 family sources require an active caller transaction.');
    }
    public static function uuid(mixed $id):string
    {
        if(!is_string($id)||preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/Di',$id)!==1)throw new \DomainException('UC090 family UUID invalid.');
        return strtolower($id);
    }
    public static function id(mixed $id):int
    {
        if((!is_int($id)&&!is_string($id))||preg_match('/^[1-9][0-9]{0,9}$/D',(string)$id)!==1||(int)$id>2147483647)throw new \DomainException('UC090 family enrollment identity invalid.');
        return (int)$id;
    }
    public static function cents(mixed $amount,bool $negative=false):int
    {
        if(!is_string($amount)||preg_match($negative?'/^(-?)(0|[1-9][0-9]{0,9})(?:\.([0-9]{1,2}))?$/D':'/^()(0|[1-9][0-9]{0,9})(?:\.([0-9]{1,2}))?$/D',$amount,$m)!==1)throw new \DomainException('UC090 family money must use exact decimal text.');
        $c=(int)$m[2]*100+(int)str_pad($m[3]??'',2,'0',STR_PAD_RIGHT);
        return $m[1]==='-'?-$c:$c;
    }
    public static function money(int $cents):string
    {
        if(abs($cents)>999999999999)throw new \DomainException('UC090 family amount too large.');
        $n=abs($cents);return ($cents<0?'-':'').intdiv($n,100).'.'.str_pad((string)($n%100),2,'0',STR_PAD_LEFT);
    }
    public static function integer(mixed $cents,int $maximum=999999999999):int
    {
        if(!is_int($cents)||$cents<0||$cents>$maximum)throw new \DomainException('UC090 family allocation must use nonnegative integer cents.');
        return $cents;
    }
    public static function hash(mixed $hash):string
    {
        if(!is_string($hash)||preg_match('/^[a-f0-9]{64}$/D',$hash)!==1)throw new \DomainException('UC090 family fingerprint invalid.');
        return $hash;
    }
    public static function json(array $value):string
    {
        $j=json_encode($value,JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE|JSON_PRESERVE_ZERO_FRACTION);
        if(strlen($j)>1048576)throw new \DomainException('UC090 family source snapshot too large.');return $j;
    }
    public static function decode(mixed $json,int $max=1048576):array
    {
        if(!is_string($json)||strlen($json)>$max)throw new \DomainException('UC090 family source JSON unavailable.');
        $v=json_decode($json,true,64,JSON_THROW_ON_ERROR);
        if(!is_array($v))throw new \DomainException('UC090 family source JSON invalid.');return $v;
    }
    public static function digest(array $v):string{return hash('sha256',self::json(self::canonical($v)));}
    public static function canonical(mixed $v):mixed
    {
        if(is_array($v)){if(!array_is_list($v))ksort($v,SORT_STRING);foreach($v as $k=>$item)$v[$k]=self::canonical($item);return $v;}
        if(is_int($v))return (string)$v;
        if(is_string($v)||is_bool($v)||$v===null)return $v;
        throw new \DomainException('UC090 family source contains an inexact value.');
    }
}
