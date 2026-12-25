<?php
declare(strict_types=1);
namespace Prisma\Sif\Service;
use Prisma\Sif\Exception\SifException;
final class InvoicePaymentLinkToken
{
    public static function sign(string $id,int $version,string $key):string
    {
        if (!preg_match('/^[a-f0-9]{32}$/D',$id)||$version<1||$version>2147483647||strlen($key)!==32)
            throw SifException::conflict('Invalid invoice link identity');
        $body='ip1.'.$id.'.'.$version;
        return $body.'.'.hash_hmac('sha256','PRISMA|UC004|DEV|'.$body,$key);
    }
    public static function verify(string $token,string $key):array
    {
        if (!preg_match('/^ip1\.([a-f0-9]{32})\.([1-9][0-9]{0,9})\.([a-f0-9]{64})$/D',$token,$m)
            || (int)$m[2]>2147483647 || !hash_equals(self::sign($m[1],(int)$m[2],$key),$token))
            throw SifException::notFound('Invoice link unavailable');
        return ['public_id'=>$m[1],'version'=>(int)$m[2]];
    }
}
