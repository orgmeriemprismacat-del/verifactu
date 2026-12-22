<?php
declare(strict_types=1);
namespace Prisma\Sif\Service;

use PDO;

/** Optional private adapter for the independent approval authority. No signing
 * key or automatic issuer. The signer is responsible for current operator
 * grants, selection, and fiscal disposition for this exact enrollment pair. */
final class SignedReservedTransferApproval
{
    private const PURPOSE='FAC044_RESERVED_TRANSFER_DEV_V1';

    public static function verify(string $envelope,string $publicKey,string $now):array
    {
        if (strlen($envelope)>65536||!CourseReceiptOwnershipJournal::date($now)
            ||!str_starts_with($publicKey,'-----BEGIN PUBLIC KEY-----')) throw new \DomainException();
        $outer=json_decode($envelope,true,5,JSON_THROW_ON_ERROR);
        if (!is_array($outer)||count($outer)!==2||!is_string($outer['payload']??null)
            ||!is_string($outer['signature']??null)) throw new \DomainException();
        $sig=base64_decode($outer['signature'],true);
        $key=openssl_pkey_get_public($publicKey);
        $details=$key===false?false:openssl_pkey_get_details($key);
        if (!$details||$details['type']!==OPENSSL_KEYTYPE_RSA||$details['bits']<2048||$sig===false
            ||openssl_verify(self::PURPOSE."\n".$outer['payload'],$sig,$key,OPENSSL_ALGO_SHA256)!==1)
            throw new \DomainException('Invalid transfer approval signature');
        $r=json_decode($outer['payload'],true,8,JSON_THROW_ON_ERROR);
        if (!is_array($r)||($r['purpose']??null)!==self::PURPOSE||($r['approved']??null)!==true
            ||($r['fiscal_resolved']??null)!==true||($r['requires_invoice_scope']??null)!==false
            ||!CourseReceiptOwnershipJournal::uuid($r['case_id']??null)
            ||!CourseReceiptOwnershipJournal::actor($r['actor_id']??null)
            ||!CourseReceiptOwnershipJournal::sha($r['scope_sha256']??null)
            ||!CourseReceiptOwnershipJournal::date($r['valid_from']??null)
            ||!CourseReceiptOwnershipJournal::date($r['valid_until']??null)
            ||$now<$r['valid_from']||$now>=$r['valid_until']
            ||!is_string($r['approval_ref']??null)||trim($r['approval_ref'])===''||strlen($r['approval_ref'])>160
            ||!is_array($r['parts']??null)) throw new \DomainException('Invalid or expired transfer approval');
        foreach (['origin','destination','version'] as $field)
            if (!is_int($r[$field]??null)||$r[$field]<1) throw new \DomainException();
        $r['parts']=TransitionalReservedTransferDecision::map($r['parts']);
        return $r;
    }

    /** Read again at authorization and at the final fence. A missing file,
     * revocation marker or replacement with another scope invalidates the plan. */
    private static function read(PDO $sif,PDO $web,array $scope,int $destination):array
    {
        CourseReceiptOwnershipJournal::assertEvidenceConnections($sif,$web);
        if (!CourseReceiptOwnershipJournal::uuid($scope['case_id']??null)
            ||!is_int($scope['version']??null)||$scope['version']<1) throw new \DomainException();
        $base=dirname(__DIR__,2).'/private';
        $dir=$base.'/transfer-approvals';
        $path=$dir.'/'.$scope['case_id'].'-'.$scope['version'].'.json';
        $pem=$base.'/transfer-authority.pem';
        clearstatcache();
        if (is_link($dir)||is_link($path)||is_link($pem)||!is_file($path)||!is_file($pem)
            ||file_exists($path.'.revoked')||is_link($path.'.revoked')) throw new \DomainException();
        $raw=file_get_contents($path,false,null,0,65537);
        $key=file_get_contents($pem,false,null,0,16385);
        if (!is_string($raw)||!is_string($key)||strlen($key)>16384) throw new \DomainException();
        $r=self::verify($raw,$key,CourseReceiptOwnershipJournal::clock($sif));
        foreach (['actor_id','case_id','version','origin'] as $field)
            if ($r[$field]!==$scope[$field]) throw new \DomainException('Transfer approval context changed');
        if ($r['destination']!==$destination) throw new \DomainException('Transfer destination changed');
        return $r;
    }

    public static function bind(array $r,array $approval):array
    {
        if ($r['parts']!==$approval['parts']||$r['approval_ref']!==$approval['approval_ref']
            ||!hash_equals($r['scope_sha256'],hash('sha256',json_encode($approval,JSON_THROW_ON_ERROR))))
            throw new \DomainException('Approval no longer matches exact lots or WEB baseline');
        return array_intersect_key($r,array_flip(['approved','approval_ref','scope_sha256','fiscal_resolved','requires_invoice_scope']));
    }

    public static function providers(array $private):array
    {
        if (isset($private['selection'])||isset($private['authorization'])
            ||!($private['all_channel_fence']??null) instanceof \Closure
            ||!($private['assert_fence_held']??null) instanceof \Closure) throw new \LogicException('Conflicting transfer authority');
        $private['selection']=static function(PDO $sif,PDO $web,array $scope,int $dest):array {
            $r=self::read($sif,$web,$scope,$dest);
            return ['parts'=>$r['parts'],'approval_ref'=>$r['approval_ref']];
        };
        $authorize=static function(PDO $sif,PDO $web,array $approval):array {
            $payload=$approval['payload'];
            $r=self::read($sif,$web,$approval+['origin'=>$payload['id_insc_origin']],$payload['id_insc_destination']);
            return self::bind($r,$approval);
        };
        $private['authorization']=$authorize;
        // Acquire and check are different operations. Both revalidate
        // live signed authority, but only the acquisition may take locks.
        foreach (['all_channel_fence','assert_fence_held'] as $phase) {
            $check=$private[$phase];
            $private[$phase]=static function(PDO $sif,PDO $web,array $approval) use ($check,$authorize):bool {
                $authorize($sif,$web,$approval);
                if ($check($sif,$web,$approval)!==true) return false;
                $authorize($sif,$web,$approval);
                return true;
            };
        }
        return $private;
    }
}
