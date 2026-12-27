<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Repository\EditionCancellationManifestRepository;
use Prisma\Sif\Repository\InternalApiRequestRepository;

/** Reverse-call admission, replay journal and live lease observation.
 * This never acquires the edition lock on behalf of another connection. */
final class Cur010PayCallbackProof
{
    public static function check(PDO $db,array $identity,array $meta,bool $claim,array $internal):array
    {
        \Cur010RemoteProtocol::verify($meta,(string)($internal['key_id']??''),(string)($internal['secret']??''));
        $scope=$meta['scope'];
        if (($identity['actor_id']??null)!==$scope['actor'] || $db->inTransaction()
            || $db->query('SELECT DATABASE()')->fetchColumn()!=='sif_dev')
            throw new \DomainException('CUR010_CALLBACK_PROOF',403);
        $q=$db->prepare('SELECT IS_USED_LOCK(?)');
        $q->execute([EditionCancellationManifestRepository::editionLock($scope['edition_id'])]);
        if ((string)$q->fetchColumn()!==(string)$meta['lease']) throw new \DomainException('CUR010_CALLBACK_LEASE',409);
        self::assertRecord($db,$meta['nonce'],$meta,\Cur010RemoteProtocol::PATH.'#issued');
        $nonce=\Cur010RemoteProtocol::claimNonce($meta['nonce']);
        if ($claim) {
            (new InternalApiRequestRepository())->claim($db,$nonce,$meta['key'],$scope['actor'],
                (array)$identity['roles'],'POST',\Cur010RemoteProtocol::PATH,$meta['hash'],
                (new \DateTimeImmutable('@'.$meta['time']))->setTimezone(new \DateTimeZone('Europe/Madrid')));
        }
        // Only the exact callback issued by PAY and claimed once may recheck.
        self::assertRecord($db,$nonce,$meta,\Cur010RemoteProtocol::PATH);
        $q=$db->prepare('SELECT IS_USED_LOCK(?)');$q->execute([EditionCancellationManifestRepository::editionLock($scope['edition_id'])]);
        if ((string)$q->fetchColumn()!==(string)$meta['lease']) throw new \DomainException('CUR010_CALLBACK_LEASE',409);
        return ['ok'=>true,'held'=>true];
    }
    private static function assertRecord(PDO $db,string $nonce,array $meta,string $path):void
    {
        $q=$db->prepare('SELECT KEY_ID,ACTOR_ID,HTTP_METHOD,REQUEST_PATH,BODY_HASH FROM internal_api_request WHERE REQUEST_ID=?');
        $q->execute([$nonce]);$r=$q->fetchAll(PDO::FETCH_ASSOC);
        if (count($r)!==1 || $r[0]!==['KEY_ID'=>$meta['key'],'ACTOR_ID'=>$meta['scope']['actor'],
                'HTTP_METHOD'=>'POST','REQUEST_PATH'=>$path,'BODY_HASH'=>$meta['hash']])
            throw new \DomainException('CUR010_CALLBACK_PROOF',409);
    }
}
