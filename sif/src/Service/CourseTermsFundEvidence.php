<?php
declare(strict_types=1);
namespace Prisma\Sif\Service;

use PDO;

/** #2179 consumes the read-only #2182 snapshot. No transfer or debit authority. */
final class CourseTermsFundEvidence
{
    public static function supported(array $providers): bool
    {
        return class_exists(TransitionalEnrollmentFundSnapshot::class)
            && class_exists(TransitionalEnrollmentCommercialEvidence::class)
            && ($providers['protection']??null) instanceof \Closure
            && ($providers['ownership']??null) instanceof \Closure;
    }

    public static function read(PDO $sif,PDO $web,array $row,array $providers,array $proof): array
    {
        if (!self::supported($providers)||$web===$sif||!$web->inTransaction()||!$sif->inTransaction()
            || ($row['TIPUS_INSC']??null)!=='I'||(int)$row['IDPAG']<=0) throw new \DomainException('REVIEW');
        $evidence=new TransitionalEnrollmentCommercialEvidence($web,$providers['protection'],$providers['ownership']);
        $view=(new TransitionalEnrollmentFundSnapshot())->read($sif,(int)$row['ID'],$evidence);
        if (!$web->inTransaction()||!$sif->inTransaction()) throw new \LogicException('Lost transaction');
        return self::bind($proof,$view,TransitionalCourseTerms::cents((string)$row['PAGAMENT']),
            TransitionalCourseTerms::cents((string)$row['A_PAGAR']));
    }

    public static function bind(array $proof,array $view,int $paid,int $price): array
    {
        if ($paid<0||$price<0||($view['ledger_cents']??null)!==$paid||($view['web_cents']??null)!==$paid
            || ($view['protected_cents']??null)!==$price || ($view['receipts_verified']??null)!==true
            || ($view['owner_verified']??null)!==true) throw new \DomainException('REVIEW');
        foreach (['confirmed_cents'=>$paid,'protected_cents'=>$price,'receipts_verified'=>true,'owner_verified'=>true] as $k=>$v) {
            if (array_key_exists($k,$proof)&&$proof[$k]!==$v) throw new \DomainException('REVIEW');
            $proof[$k]=$v;
        }
        return $proof;
    }

    /** Explicit opt-in for the existing terms authority, preserving its authorization checks. */
    public static function decorate(array $providers): \Closure
    {
        if (!self::supported($providers)) throw new \LogicException('Missing shared funds evidence');
        return static function(PDO $sif,PDO $web,string $actor,array $context,array $row,array $command) use ($providers): array {
            $proof=($providers['funds'])($sif,$web,$actor,$context,$row,$command);
            return self::read($sif,$web,$row,$providers,$proof);
        };
    }
}
