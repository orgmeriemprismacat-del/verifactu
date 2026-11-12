<?php
declare(strict_types=1);
namespace Prisma\Sif\Service;
use Prisma\Sif\Exception\SifException;

/** Explicit provenance for an existing unpaid WEB enrollment, never a fabricated enrollment receipt. */
final class SensitiveDiscountLegacyPendingOrigin
{
    public const SCHEMA='UC020B_LEGACY_PENDING_V1';
    public static function digest(array $row,string $type,string $gross,string $net):string
    {
        $data=[];
        foreach(['ID','IDPAG','ANY','MES','CURS','DNI'] as $key){
            if(!isset($row[$key])||(!is_string($row[$key])&&!is_int($row[$key]))||trim((string)$row[$key])==='')
                throw SifException::conflict('UC020b historical enrollment identity unavailable.');
            $data[$key]=(string)$row[$key];
        }
        $data['original_discount_type']=$type;$data['gross']=$gross;$data['net']=$net;
        return hash('sha256',json_encode($data,JSON_THROW_ON_ERROR));
    }
    public static function assertMatches(array $source,array $row,string $type,string $gross,string $net):void
    {
        if(($source['schema']??null)!==self::SCHEMA
            ||($source['source_id']??null)!==(int)$row['ID']||($source['idpag']??null)!==(int)$row['IDPAG']
            ||($source['discount_type']??null)!==$type||($source['gross']??null)!==$gross||($source['net']??null)!==$net
            ||($source['payment_enabled']??null)!==false||($source['fiscal_authorized']??null)!==false
            ||!preg_match('/^[a-f0-9]{64}$/D',(string)($source['legacy_binding_sha256']??''))
            ||!hash_equals($source['legacy_binding_sha256'],self::digest($row,$type,$gross,$net))){
            throw SifException::conflict('UC020b historical enrollment binding changed.');
        }
    }
}
