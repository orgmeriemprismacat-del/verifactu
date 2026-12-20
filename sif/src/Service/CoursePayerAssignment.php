<?php
declare(strict_types=1);
namespace Prisma\Sif\Service;

use PDO;

/** Scope and receipt for administrative responsibility; never a receipt of money. */
final class CoursePayerAssignment
{
    public static function scope(array $command,string $actor,string $authorization): array
    {
        $p=$command['profile'];
        if (($p['debt']??null)!==true || trim($actor)==='' || trim($authorization)===''
            || !is_string($command['request']??null) || !preg_match('/^[a-f0-9]{32}$/D',$command['request'])
            || !is_int($command['id_insc']??null) || $command['id_insc']<=0
            || !is_int($command['order']??null) || $command['order']<=0
            || !is_string($p['entity']??null) || ($p['entity']!==''&&!preg_match('/^[1-9][0-9]{0,9}$/D',$p['entity']))
            || !is_int($command['pending']??null) || $command['pending']<=0
            || !is_int($command['paid']??null) || $command['paid']<0
            || !is_string($p['company']??null) || trim($p['company'])===''
            || !is_string($p['nif']??null) || trim($p['nif'])==='') throw new \DomainException('Incomplete debt scope');
        return ['request_key'=>$command['request'],'actor'=>$actor,'authorization_uuid'=>$authorization,
            'enrollment_id'=>$command['id_insc'],'idpag'=>$command['order'],'currency'=>'EUR',
            'pending_cents'=>$command['pending'],'already_paid_cents'=>$command['paid'],
            'entity_digest'=>hash('sha256',json_encode([$p['entity'],$p['company'],$p['nif']],JSON_THROW_ON_ERROR))];
    }

    public static function apply(PDO $db,\Closure $writer,array $command,string $actor,string $uuid): string
    {
        if (!$db->inTransaction()) throw new \LogicException('Missing SIF transaction');
        $scope=self::scope($command,$actor,$uuid);
        $receipt=$writer($db,$scope,$command['profile']);
        if (!$db->inTransaction() || !is_array($receipt) || ($receipt['assigned']??null)!==true
            || ($receipt['pending_only']??null)!==true || ($receipt['fiscal_unchanged']??null)!==true) {
            throw new \DomainException('Assignment not acknowledged');
        }
        foreach ($scope as $field=>$value) {
            if (($receipt[$field]??null)!==$value) throw new \DomainException('Assignment scope mismatch');
        }
        $refs=[];
        foreach (['assignment_ref','evidence_ref'] as $field) {
            $ref=$receipt[$field]??null;
            if (!is_string($ref)||trim($ref)===''||strlen($ref)>160) throw new \DomainException('Missing assignment evidence');
            $refs[]=$ref;
        }
        return hash('sha256',json_encode([$scope,$refs],JSON_THROW_ON_ERROR));
    }
}
