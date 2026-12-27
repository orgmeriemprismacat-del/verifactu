<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use Closure;
use PDO;

/** Existing INTRA owners remain remote, under the exact PAY request lease.
 * Fixed HTTPS origin, no redirects, no retry after a lost response. */
final class Cur010PayRemotePort
{
    public function __construct(private PDO $sif,private PDO $journal,private array $scope,private array $roles,private array $internal,private Closure $held) {}
    public function call(string $action,array $args=[]):array
    {
        if (($this->held)()!==true) throw new \DomainException('CUR010_CALLBACK_LEASE',409);
        $lease=(int)$this->sif->query('SELECT CONNECTION_ID()')->fetchColumn();
        [$body,$m]=\Cur010RemoteProtocol::seal($this->scope,$lease,$action,$args,
            (string)($this->internal['key_id']??''),(string)($this->internal['secret']??''));
        // An issued callback must be durably registered by the real PAY owner
        // before it is sent. Separate autocommit session: never enlist the
        // replay journal in an economic or academic transaction.
        (new \Prisma\Sif\Repository\InternalApiRequestRepository())->claim($this->journal,$m['nonce'],$m['key'],
            $this->scope['actor'],$this->roles,'POST',\Cur010RemoteProtocol::PATH.'#issued',$m['hash'],
            (new \DateTimeImmutable('@'.$m['time']))->setTimezone(new \DateTimeZone('Europe/Madrid')));
        if (($this->held)()!==true) throw new \DomainException('CUR010_CALLBACK_LEASE_LOST',409);
        $curl=curl_init('https://intranet-dev.prisma.cat'.\Cur010RemoteProtocol::PATH);
        if ($curl===false) throw new \RuntimeException('CUR010_CALLBACK_TRANSPORT',503);
        try {
            curl_setopt_array($curl,[CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>$body,CURLOPT_RETURNTRANSFER=>true,
                CURLOPT_FOLLOWLOCATION=>false,CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2,
                CURLOPT_CONNECTTIMEOUT=>5,CURLOPT_TIMEOUT=>80,CURLOPT_HTTPHEADER=>[
                    'Content-Type: application/json','Accept: application/json','X-CUR010-Key: '.$m['key'],
                    'X-CUR010-Time: '.$m['time'],'X-CUR010-Nonce: '.$m['nonce'],'X-CUR010-Signature: '.$m['sig'] ]]);
            $raw=curl_exec($curl);$status=(int)curl_getinfo($curl,CURLINFO_RESPONSE_CODE);
        } finally {curl_close($curl);}
        if (($this->held)()!==true) throw new \DomainException('CUR010_CALLBACK_LEASE_LOST',409);
        if (!is_string($raw)||strlen($raw)>\Cur010RemoteProtocol::MAX_BODY||$status!==200)
            throw new \RuntimeException('CUR010_CALLBACK_UNAVAILABLE',$status===409?409:503);
        $r=json_decode($raw,true,24,JSON_THROW_ON_ERROR);
        if (!is_array($r)||($r['ok']??null)!==true||!is_array($r['result']??null))
            throw new \RuntimeException('CUR010_CALLBACK_UNAVAILABLE',503);
        return $r['result'];
    }
    public function transport(array $envelope):string
    {
        $r=$this->call('mail',['envelope'=>$envelope]);
        if (!in_array($r['status']??null,['qa','not_sent','review'],true)) throw new \DomainException('CUR010_CALLBACK_MAIL_RESULT');
        return $r['status'];
    }
    // Narrow context expected by the existing notice planners; this object
    // has no credentials, session or arbitrary INTRA method invocation.
    public function getAuthSMTP_Secretaria():array
    {
        $r=$this->call('profile');
        return [$r['email']??null,null,$r['name']??null];
    }
    public function getDataObertura(string $date):string
    {
        $r=$this->call('opening_date',['date'=>$date]);
        if (!is_string($r['date']??null)) throw new \DomainException('CUR010_CALLBACK_DATE');
        return $r['date'];
    }
}
