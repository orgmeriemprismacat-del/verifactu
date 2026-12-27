<?php
declare(strict_types=1);

namespace Prisma\Sif\Repository;

use PDO;
use Prisma\Sif\Service\CourseReceiptOwnershipJournal as Identity;
use Prisma\Sif\Service\RefundRegistrationSql as Sql;
use Prisma\Sif\Service\TransitionalCourseChangeEventBinding as Digest;

/** FAC044: academic right association only. The original CONSUME event,
 * payment, invoice and compensation allocation are never rewritten. */
final class GiftRightTransferJournal
{
    public const RESOURCE = 'GIFT_RIGHT_TRANSFER';
    public const ACTION = 'TRANSFER_GIFT_RIGHT';

    public static function read(PDO $db, int $gift, int $original, string $entitlement, bool $lock=false): array
    {
        $rows=Sql::rows($db,"SELECT UUID_EVENT,REQUEST_ID,CORRELATION_ID,CAUSATION_ID,ACTION,RESULT,
            RESOURCE_ID,SOURCE_ENVIRONMENT,SOURCE_CHANNEL,ACTOR_ID,AFTER_HASH,CHANGESET_JSON
            FROM sif_audit_event WHERE RESOURCE_TYPE=? AND RESOURCE_ID=? ORDER BY ID LIMIT 101"
            .($lock?' FOR UPDATE':''),[self::RESOURCE,(string)$gift]);
        return self::decode($rows,$gift,$original,$entitlement);
    }

    /** At most one unfinished operation; all earlier operations have their
     * exact ACK. An uncertain cross-schema commit is never a new right. */
    public static function decode(array $rows,int $gift,int $original,string $entitlement):array
    {
        self::need($gift>0&&$original>0&&Identity::uuid($entitlement)&&count($rows)<=100);
        $current=$original;$last=null;$pending=null;$requests=[];$seen=[$original=>true];$anchor=null;
        foreach($rows as $r){
            $scope=json_decode((string)($r['CHANGESET_JSON']??''),true,12,JSON_THROW_ON_ERROR);
            $request=$r['REQUEST_ID']??null;$event=$r['UUID_EVENT']??null;
            self::need(is_array($scope)&&count($scope)===15&&array_key_exists('previous_ack',$scope)&&($scope['schema']??null)==='GIFT_RIGHT_TRANSFER_V1'
                &&Identity::uuid($request)&&Identity::uuid($event)
                &&($r['CORRELATION_ID']??null)===$request&&($scope['request']??null)===$request
                &&($scope['gift']??null)===$gift&&($scope['entitlement']??null)===$entitlement
                &&($scope['original']??null)===$original
                &&($r['RESOURCE_ID']??null)===(string)$gift&&($r['ACTION']??null)===self::ACTION
                &&($r['SOURCE_ENVIRONMENT']??null)==='DEV'&&($r['SOURCE_CHANNEL']??null)==='INTRANET'
                &&Identity::actor($r['ACTOR_ID']??null)&&($scope['actor']??null)===$r['ACTOR_ID']
                &&Identity::uuid($scope['redemption']??null)&&Identity::uuid($scope['movement']??null)
                &&Identity::sha($scope['code_hash']??null)&&Identity::sha($scope['identity_hash']??null)
                &&Identity::sha($scope['approval_hash']??null)&&Identity::sha($scope['scope_hash']??null)
                &&is_int($scope['origin']??null)&&is_int($scope['target']??null)
                &&$scope['origin']>0&&$scope['origin']<=2147483647&&$scope['target']>0&&$scope['target']<=2147483647&&$scope['origin']!==$scope['target']
                &&($r['AFTER_HASH']??null)===Digest::digest($scope));
            $immutable=[$scope['redemption'],$scope['movement'],$scope['code_hash'],$scope['identity_hash']];
            if($anchor===null)$anchor=$immutable;
            self::need($anchor===$immutable);
            if(($r['RESULT']??null)==='PREPARED'){
                self::need($pending===null&&!isset($requests[$request])&&$scope['origin']===$current
                    &&!isset($seen[$scope['target']])&&($r['CAUSATION_ID']??null)===$last
                    &&($scope['previous_ack']??null)===$last);
                $pending=['id'=>$event,'scope'=>$scope];
                $requests[$request]=['prepare'=>$pending,'ack'=>null];
            }else{
                self::need(($r['RESULT']??null)==='ACKNOWLEDGED'&&$pending!==null
                    &&($r['CAUSATION_ID']??null)===$pending['id']
                    &&Digest::digest($pending['scope'])===Digest::digest($scope));
                $current=$scope['target'];$seen[$current]=true;$last=$event;
                $requests[$request]['ack']=$event;$pending=null;
            }
        }
        return ['current'=>$current,'last_ack'=>$last,'pending'=>$pending,'requests'=>$requests];
    }

    public static function append(PDO $db,array $scope,string $phase,?string $cause):string
    {
        self::need($db->inTransaction()&&in_array($phase,['PREPARED','ACKNOWLEDGED'],true));
        return (new SifAuditEventRepository())->append($db,[
            'request_id'=>$scope['request'],'correlation_id'=>$scope['request'],'causation_id'=>$cause,
            'action'=>self::ACTION,'result'=>$phase,'resource_type'=>self::RESOURCE,'resource_id'=>(string)$scope['gift'],
            'source_environment'=>'DEV','source_channel'=>'intranet','actor_type'=>'USER',
            'actor_id'=>$scope['actor'],'actor_role'=>'FAC044_WRITE','reason_code'=>'GIFT_ACADEMIC_RIGHT_ONLY',
            'after_hash'=>Digest::digest($scope),'changeset'=>$scope,
        ]);
    }

    private static function need(bool $ok):void
    {
        if(!$ok)throw new \DomainException('REVIEW: invalid gift right transfer journal');
    }
}
