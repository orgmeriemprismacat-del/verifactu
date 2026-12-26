<?php
declare(strict_types=1);
namespace Prisma\Sif\Service;

use PDO;

/** Independent execution approval over the exact locked server scope.
 * The application cannot issue approvals, nor accept them from HTTP.
 * Removal or expiry revokes the approval before commit. */
final class ReservedWithdrawalApproval
{
    public static function bind(array $record,array $scope,string $now):array
    {
        $digest=TransitionalCourseChangeEventBinding::digest($scope);
        $mass=($record['schema']??null)==='FAC044_COURSE_CANCELLATION_SCOPED_APPROVAL_V1';
        $scoped=$mass||($record['schema']??null)==='FAC044_WITHDRAWAL_SCOPED_APPROVAL_V1';
        if (count($record)!==($scoped?10:9) || (!$scoped && ($record['schema']??null)!=='FAC044_WITHDRAWAL_APPROVAL_V1')
            || ($record['case_id']??null)!==($scope['case_id']??null)
            || ($record['actor_id']??null)!==($scope['actor_id']??null)
            || ($record['scope_sha256']??null)!==$digest
            || ($mass?(!self::validScopedOrigin($scope)||($scope['edition']??null)===null):
                (($scope['edition']??null)!==null||($scope['cancellation_event']??null)!==null))
            || ($record['fiscal_resolved']??null)!==true || ($record['requires_invoice_scope']??null)!==$scoped
            || !is_string($record['approval_ref']??null) || trim($record['approval_ref'])==='' || strlen($record['approval_ref'])>160
            || !CourseReceiptOwnershipJournal::date($record['valid_from']??null)
            || !CourseReceiptOwnershipJournal::date($record['valid_until']??null)
            || !CourseReceiptOwnershipJournal::date($now)
            || $record['valid_from']>$now || $record['valid_until']<=$now
            || $record['valid_from']>=$record['valid_until'])
            throw new \DomainException('FAC044 independent approval missing or stale');
        $result=['schema'=>$mass?'FAC044_COURSE_CANCELLATION_SCOPED_EXECUTION_V1':($scoped?'FAC044_RESERVED_TRANSFER_EXECUTION_V2':'FAC044_RESERVED_TRANSFER_EXECUTION_V1'),
            'approved'=>true,'fiscal_resolved'=>true,'requires_invoice_scope'=>$scoped,
            'scope'=>$scope,'approval_ref'=>$record['approval_ref'],'executable'=>true];
        if ($scoped) {
            $destinations=self::destinations($scope,$record['destinations']??null);
            $result+=['destinations'=>$destinations,'decision_sha256'=>TransitionalCourseChangeEventBinding::digest($record)];
        }
        return $result;
    }

    /** The mass cancellation scope is independently signed, not a direct
     * withdrawal approval relabeled by the caller. */
    public static function validScopedOrigin(array $scope):bool
    {
        $edition=$scope['edition']??null;$event=$scope['cancellation_event']??null;
        if ($edition===null&&$event===null) return true;
        return is_string($edition)&&preg_match('/^[0-9]{4}:(0[1-9]|1[0-2]):[A-Za-z0-9_-]{1,50}$/D',$edition)===1
            && CourseReceiptOwnershipJournal::uuid($event)
            && CourseReceiptOwnershipJournal::uuid($scope['case_id']??null)
            && is_string($scope['operation_key']??null)&&$scope['operation_key']!=='';
    }

    public static function destinations(array $scope,mixed $destinations):array
    {
        $parts=$scope['parts']??null;
        if (!is_array($parts)||$parts===[]||!is_array($destinations)
            ||array_diff_key($parts,$destinations)!==[]||array_diff_key($destinations,$parts)!==[])
            throw new \DomainException('FAC044 incomplete destination invoice assignment');
        foreach ($destinations as $lot=>$invoice)
            if (!CourseReceiptOwnershipJournal::uuid($lot)||!CourseReceiptOwnershipJournal::uuid($invoice))
                throw new \DomainException('FAC044 invalid destination invoice assignment');
        ksort($destinations,SORT_STRING);
        return $destinations;
    }

    /** The browser confirms this exact verified decision, never supplies invoice UUIDs. */
    public static function token(array $scope,array $approval):string
    {
        return ($approval['requires_invoice_scope']??null)===true
            ? TransitionalCourseChangeEventBinding::digest($approval)
            : TransitionalCourseChangeEventBinding::digest($scope);
    }

    public static function read(PDO $sif,PDO $web,array $scope,string $directory,string $publicKey):array
    {
        CourseReceiptOwnershipJournal::assertEvidenceConnections($sif,$web);
        $dir=RefundRegistrationEvidenceSource::assertPrivateDirectory($directory);
        if (is_writable($dir)) throw new \LogicException('Independent FAC044 approval custody required');
        $path=$dir.'/'.TransitionalCourseChangeEventBinding::digest($scope).'.json';
        if (is_writable($path)) throw new \LogicException('Independent FAC044 approval custody required');
        $raw=RefundRegistrationEvidenceSource::readPrivateFile($path,65536);
        $envelope=json_decode($raw,true,8,JSON_THROW_ON_ERROR);
        if (!is_array($envelope)||count($envelope)!==2 || !is_string($envelope['payload']??null)
            || !is_string($envelope['signature']??null)) throw new \DomainException('Invalid FAC044 approval');
        $payload=base64_decode($envelope['payload'],true);$signature=base64_decode($envelope['signature'],true);
        if ($payload===false||$signature===false||$signature===''||!function_exists('openssl_verify')
            || openssl_verify($payload,$signature,$publicKey,OPENSSL_ALGO_SHA256)!==1)
            throw new \DomainException('Invalid FAC044 approval signature');
        $record=json_decode($payload,true,8,JSON_THROW_ON_ERROR);
        if (!is_array($record)) throw new \DomainException('Invalid FAC044 approval payload');
        return self::bind($record,$scope,CourseReceiptOwnershipJournal::clock($sif));
    }
}
