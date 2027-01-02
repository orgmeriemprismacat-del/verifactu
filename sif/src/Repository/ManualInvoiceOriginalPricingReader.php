<?php
declare(strict_types=1);

namespace Prisma\Sif\Repository;

use PDO;
use DomainException;

/**
 * DEC-INTRA-FACTURA-MANUAL-2026-12-21-02.
 * Original commercial price evidence only. No fiscal or fund authority, no
 * current tariff fallback and no fictitious receipt. The request names only
 * the server-selected anchor; the entire purchase is re-read independently.
 */
final class ManualInvoiceOriginalPricingReader
{
    private const FIELDS='ID,IDPAG,DNI,TIPUS_INSC,ANY,MES,CURS,Grup,`INSC CURS` AS ESTAT,LEFT(OBSERVACIONS,2000) AS MARKERS,CAST(A_PAGAR AS CHAR) AS NET';
    private const MAX_MEMBERS=500;

    public function read(PDO $web,PDO $sif,int $anchor):array
    {return $this->observe($web,$sif,$anchor,false);}

    /** Caller owns the SIF transaction and holds the entire family's FLOW. */
    public function readLockedShared(PDO $web,PDO $sif,int $anchor):array
    {return $this->observe($web,$sif,$anchor,true);}

    private function observe(PDO $web,PDO $sif,int $anchor,bool $locked):array
    {
        if($anchor<1||$anchor>2147483647||$web===$sif||$web->inTransaction()||$sif->inTransaction()!==$locked)
            throw new DomainException('Invalid original price read scope');
        $root=self::rows($web,'SELECT '.self::FIELDS.' FROM inscripcions WHERE ID=? LIMIT 2',[$anchor]);
        if(count($root)!==1)throw new DomainException('Unknown enrollment');
        $root=$root[0];
        $idpag=self::id($root['IDPAG']??null);
        $kind=$root['TIPUS_INSC']??null;
        if($locked&&!in_array($kind,['P','G'],true))throw new DomainException('Locked price read requires shared purchase');
        $members=self::members($web,$idpag);
        $map=self::validateScope($root,$members);
        if($kind==='I'){
            // The common CURS observer takes SIF evidence locks before WEB
            // reads. Do not start a WEB transaction ahead of that guard.
            $rows=$this->course($web,$sif,$idpag,$map);
            if(self::members($web,$idpag)!==$members)throw new DomainException('WEB scope changed');
            return self::project($kind,$idpag,$map,$rows);
        }
        if($kind!=='I'){
            $family=(new EnrollmentFamilyHistoryEvidenceReader())->read($web,$sif,$anchor);
            self::assertFamily($family,$members,$map);
        }
        if($kind==='G'&&getenv('SIF_ENV')==='development'){
            // Same server-enforced RR READ ONLY snapshot as the direct UC004
            // commercial observer. A dedicated WEB reader cannot require
            // performance_schema instrumentation or locking SELECT privileges.
            // The outer shared fiscal owner still revalidates the family and
            // price and takes its canonical FLOW locks before any emission.
            $rows=Uc091FrozenGroupQuoteReader::withUc004Snapshot($web,
                function(Uc091FrozenGroupQuoteReader $owner)use($web,$idpag,$members,$map):array{
                    if(self::members($web,$idpag)!==$members)throw new DomainException('WEB scope changed');
                    return $this->group($web,$idpag,$map,$owner);
                });
        }else{
            // Retain the existing non-DEV and PACK boundaries.
            if(!$web->beginTransaction())throw new DomainException('WEB pricing transaction unavailable');
            try {
                if(self::members($web,$idpag)!==$members)throw new DomainException('WEB scope changed');
                $rows=match($kind){
                    'P'=>$this->pack($web,$idpag,$map),
                    'G'=>$this->group($web,$idpag,$map),
                    default=>throw new DomainException('Unsupported original pricing scope')
                };
            }finally{
                if($web->inTransaction())$web->rollBack();
            }
        }
        if(self::members($web,$idpag)!==$members)throw new DomainException('WEB scope changed');
        if($kind!=='I'){
            $again=(new EnrollmentFamilyHistoryEvidenceReader())->read($web,$sif,$anchor);
            if($again!==$family)throw new DomainException('Family evidence changed');
        }
        // No financial authority, only reconciled commercial rows.
        $result=self::project($kind,$idpag,$map,$rows);
        if($kind!=='I'&&$family['state']==='VERIFIED')self::assertCanonicalPrices($sif,$kind,$idpag,$map,$result['members']);
        return $result;
    }

    private function course(PDO $web,PDO $sif,int $idpag,array $map):array
    {
        if(count($map)!==1)throw new DomainException('Individual course scope changed');
        $id=(int)array_key_first($map);
        $context=\Prisma\Sif\Service\Uc023ManualCommercialSnapshotProducer::readOriginalPriceContext($sif,$web,$id,$idpag);
        $i=$context['inscription'];
        if(self::id($i['ID']??null)!==$id||self::id($i['IDPAG']??null)!==$idpag
            ||self::edition($i)!==self::edition($map[$id])
            ||self::cents($i['A_PAGAR']??null)!==self::cents($map[$id]['NET']))
            throw new DomainException('Course price source changed');
        $p=\Prisma\Sif\Service\Uc023ManualCommercialSnapshotProducer::price($context,$i['A_PAGAR']);
        $source=match($p['source']){
            'WEB_FROZEN_PROMOTION'=>'CURS_FROZEN_PROMOTION',
            'WEB_FROZEN_USOC_AFFILIATE'=>'CURS_FROZEN_AFFILIATE',
            'WEB_EXPLICIT_ORDINARY_NO_DISCOUNT'=>'CURS_VERIFIED_ORDINARY',
            'WEB_VERIFIED_DOCUMENTARY'=>'CURS_VERIFIED_DOCUMENTARY',
            'LEGACY_AP_TARIFF_AT_ENROLLMENT_V1','LEGACY_AP_APPROVED_NET_V1'=>'CURS_VERIFIED_AP',
            'WEB_HISTORICAL_TARIFF_NET'=>'CURS_HISTORICAL_TARIFF',
            default=>throw new DomainException('Unknown course original price source')
        };
        return [['id'=>$id,'base'=>$p['gross'],'discount'=>$p['discount'],'net'=>$i['A_PAGAR'],
            'components'=>$p['components'],'source'=>$source]];
    }

    private function pack(PDO $web,int $idpag,array $map):array
    {
        $snapshot=(new LegacyPackSnapshotRepository())->loadCommercialByIdpag($web,$idpag);
        $rows=[];$ordinals=[];$packId=self::id($snapshot['pack']['ID_PACK']??null);
        foreach($snapshot['items'] as $item){
            $i=$item['inscription'];$id=self::id($i['ID']??null);
            if(!isset($map[$id])||self::id($i['IDPAG']??null)!==$idpag||self::edition($i)!==self::edition($map[$id]))
                throw new DomainException('Pack member changed');
            // Legacy parser normalizes decimals; reject sub-cent, repeated or
            // malformed price markers BEFORE relying on its normalized result.
            $frozen=self::packMarkers($i['OBSERVACIONS']??null);
            $ordinal=$frozen['ordinal'];
            if($frozen['pack']!==$packId||isset($ordinals[$ordinal])||($item['ordinal']??null)!==$ordinal
                ||self::cents($i['IMPORT_BASE']??null)!==$frozen['base']
                ||self::cents($i['DESC_IMPORT']??null)!==$frozen['discount']
                ||self::cents($i['TOTAL']??null)!==$frozen['net'])
                throw new DomainException('Pack frozen price inconsistent');
            $ordinals[$ordinal]=true;
            $rows[$ordinal]=['id'=>$id,'base'=>self::money($frozen['base']),
                'discount'=>self::money($frozen['discount']),'net'=>self::money($frozen['net']),
                'components'=>$frozen['discount']===0?[]:[['origin'=>'PACK','amount'=>self::money($frozen['discount'])]],
                'source'=>'PACK_FROZEN_MARKERS'];
        }
        ksort($rows,SORT_NUMERIC);
        if(array_keys($rows)!==range(1,count($map)))throw new DomainException('Incomplete pack ordinals');
        return array_values($rows);
    }

    private function group(PDO $web,int $idpag,array $map,?Uc091FrozenGroupQuoteReader $owner=null):array
    {
        $quote=$owner===null?(new Uc091FrozenGroupQuoteReader())->readCommercial($web,$idpag)
            :$owner->readUc004Snapshot($web,$idpag);
        $rows=[];
        foreach($quote['items'] as $item){
            $i=$item['inscription'];$id=self::id($i['ID']??null);
            if(!isset($map[$id])||self::edition($i)!==self::edition($map[$id]))
                throw new DomainException('Group quote member changed');
            $discount=self::cents($i['DESC_IMPORT']??null);
            $rows[]=['id'=>$id,'base'=>$i['IMPORT_BASE']??null,'discount'=>self::money($discount),
                'net'=>$i['TOTAL']??null,'components'=>$discount===0?[]:[['origin'=>'GRUP','amount'=>self::money($discount)]],
                'source'=>'GRUP_ACCEPTED_QUOTE'];
        }
        return $rows;
    }

    /** Pure strict scope, used again by the no-DB regression. */
    public static function validateScope(array $root,array $members):array
    {
        $id=self::id($root['ID']??null);$idpag=self::id($root['IDPAG']??null);$kind=$root['TIPUS_INSC']??null;
        // A cancelled sibling is not a competing ordinary CURS anchor.
        // The callers still read and re-read the complete physical roster.
        // Shared PACK/GRUP membership and unknown states remain strict.
        if(count($members)>self::MAX_MEMBERS)throw new DomainException('Incomplete commercial purchase');
        if($kind==='I')$members=array_values(array_filter($members,static fn(array $m):bool=>!in_array($m['ESTAT']??null,['C','X'],true)));
        if(!in_array($kind,['I','P','G'],true)||!$members||count($members)>self::MAX_MEMBERS
            ||($kind==='I'&&count($members)!==1)||($kind==='P'&&count($members)<2))
            throw new DomainException('Incomplete commercial purchase');
        $map=[];
        foreach($members as $m){
            $member=self::id($m['ID']??null);
            if(isset($map[$member])||self::id($m['IDPAG']??null)!==$idpag||($m['TIPUS_INSC']??null)!==$kind
                ||!in_array((string)($m['ESTAT']??''),['0','1','M'],true)
                ||($kind==='P'&&(!is_string($m['DNI']??null)||$m['DNI']===''||$m['DNI']!==($root['DNI']??null)))
                ||($kind==='G'&&self::edition($m)!==self::edition($root)))
                throw new DomainException('Mixed or changed commercial purchase');
            self::cents($m['NET']??null);$map[$member]=$m;
        }
        if(($map[$id]??null)!==$root)throw new DomainException('Anchor changed');
        return $map;
    }

    public static function assertFamily(array $family,array $members,array $map):void
    {
        if(!in_array($family['state']??null,['NO_CANONICAL','VERIFIED'],true)
            ||!is_string($family['fingerprint']??null)
            ||!hash_equals(EnrollmentFamilyHistoryEvidenceReader::fingerprint($members),$family['fingerprint']))
            throw new DomainException('Family evidence unavailable');
        if($family['state']==='VERIFIED'){
            $seen=[];
            foreach($family['origins']??[] as $edge){
                $id=self::id($edge['id']??null);
                if(!isset($map[$id])||isset($seen[$id])||($edge['origin']??null)!==$id)
                    throw new DomainException('Changed family requires review');
                $seen[$id]=true;
            }
            if(count($seen)!==count($map))throw new DomainException('Incomplete canonical family');
        }
    }

    /** Exact writer markers, not inferred from the current pack catalogue. */
    public static function packMarkers(mixed $raw):array
    {
        if(!is_string($raw))throw new DomainException('Pack markers missing');
        $wanted=['PACK'=>'pack','PACK_ORDINAL'=>'ordinal','PACK_BASE'=>'base','PACK_DISCOUNT'=>'discount','PACK_TOTAL'=>'net'];
        $out=[];
        foreach(preg_split('/\s+/',trim($raw))?:[] as $token){
            [$k,$v]=array_pad(explode('|',$token,2),2,null);
            $k=strtoupper($k);
            if(!isset($wanted[$k]))continue;
            $field=$wanted[$k];
            if(isset($out[$field]))throw new DomainException('Repeated pack price marker');
            $out[$field]=in_array($field,['ordinal','pack'],true)?self::id($v):self::cents($v);
        }
        if(count($out)!==5||$out['base']-$out['discount']!==$out['net'])
            throw new DomainException('Invalid original pack prices');
        return $out;
    }

    /** Strict exact reconciliation and minimal response; no student data,
     * internal discount codes, raw snapshots or invoice/receipt commands. */
    public static function project(string $kind,int $idpag,array $map,array $rows):array
    {
        $sources=['I'=>['CURS_FROZEN_PROMOTION','CURS_FROZEN_AFFILIATE','CURS_VERIFIED_ORDINARY','CURS_VERIFIED_DOCUMENTARY','CURS_VERIFIED_AP','CURS_HISTORICAL_TARIFF'],'P'=>['PACK_FROZEN_MARKERS'],'G'=>['GRUP_ACCEPTED_QUOTE']];
        $origins=['I'=>['PROMOCIO_TEMPORAL','CODI_PROMO','TROBADES','AFILIACIO_USOC','DESCOMPTE','ALUMNE_PRISMA'],'P'=>['PACK'],'G'=>['GRUP']];
        if(!isset($sources[$kind])||count($rows)!==count($map)||!$rows)
            throw new DomainException('Incomplete original price lines');
        $seen=[];$result=[];
        foreach($rows as $row){
            $id=self::id($row['id']??null);
            $source=$row['source']??null;
            if(!isset($map[$id])||isset($seen[$id])||!in_array($source,$sources[$kind],true))
                throw new DomainException('Unexpected original price line');
            $gross=self::cents($row['base']??null);$discount=self::cents($row['discount']??null);$net=self::cents($row['net']??null);
            if($gross-$discount!==$net||$net!==self::cents($map[$id]['NET']??null))
                throw new DomainException('Original price does not reconcile with WEB');
            $parts=[];$sum=0;$seenOrigins=[];
            if(!is_array($row['components']??null)||!array_is_list($row['components'])||count($row['components'])>2)
                throw new DomainException('Invalid original discount components');
            foreach($row['components'] as $c){
                $origin=$c['origin']??null;$amount=self::cents($c['amount']??null);
                if(!in_array($origin,$origins[$kind],true)||isset($seenOrigins[$origin])||$amount===0
                    ||($source==='CURS_FROZEN_AFFILIATE'&&$origin!=='AFILIACIO_USOC')
                    ||($source==='CURS_FROZEN_PROMOTION'&&!in_array($origin,['PROMOCIO_TEMPORAL','CODI_PROMO','TROBADES'],true))
                    ||(in_array($source,['CURS_VERIFIED_DOCUMENTARY','CURS_HISTORICAL_TARIFF'],true)&&$origin!=='DESCOMPTE')
                    ||($source==='CURS_VERIFIED_AP'&&$origin!=='ALUMNE_PRISMA')
                    ||$source==='CURS_VERIFIED_ORDINARY')
                    throw new DomainException('Invalid original discount provenance');
                $seenOrigins[$origin]=true;$sum+=$amount;$parts[]=['origin'=>$origin,'amount'=>self::money($amount)];
            }
            if($sum!==$discount||(in_array($source,['CURS_VERIFIED_DOCUMENTARY','CURS_VERIFIED_AP','CURS_HISTORICAL_TARIFF'],true)&&$discount===0))
                throw new DomainException('Discount components differ from total');
            $seen[$id]=true;
            $result[]=['enrollment_id'=>$id,'original_price'=>self::money($gross),'discount'=>self::money($discount),
                'net'=>self::money($net),'components'=>$parts,'source'=>$source];
        }
        return ['state'=>'VERIFIED_ORIGINAL_PRICE','idpag'=>$idpag,'kind'=>['I'=>'CURS','P'=>'PACK','G'=>'GRUP'][$kind],
            'members'=>$result,'can_issue_invoice'=>false,'can_register_payment'=>false];
    }

    /** If there is a canonical staged family, its original prices must agree
     * with the independently read original WEB quote; reject any drift. */
    private static function assertCanonicalPrices(PDO $sif,string $kind,int $idpag,array $map,array $prices):void
    {
        $prefix='IDPAG:'.$idpag;
        $ops=self::rows($sif,"SELECT UUID_OPERATION,SOURCE_TYPE,SOURCE_ID,GROSS_AMOUNT,DISCOUNT_AMOUNT,NET_AMOUNT
            FROM commercial_operation WHERE (SOURCE_TYPE='GRUP_INVOICE' AND SOURCE_ID=?)
            OR (SOURCE_TYPE='PACK_PAYMENT' AND SOURCE_ID LIKE CONCAT(?, '|PACK:%')) LIMIT 2",[$prefix,$prefix]);
        if(count($ops)!==1)throw new DomainException('Canonical commercial operation changed');
        $op=$ops[0];$pack=null;
        if($kind==='P'){
            $source=(string)$op['SOURCE_ID'];
            if($op['SOURCE_TYPE']!=='PACK_PAYMENT'||!preg_match('/^'.preg_quote($prefix,'/').'\|PACK:([1-9][0-9]*)$/D',$source,$m))
                throw new DomainException('Canonical pack scope changed');
            $pack=self::id($m[1]);
        }elseif($op['SOURCE_TYPE']!=='GRUP_INVOICE'||$op['SOURCE_ID']!==$prefix)throw new DomainException('Canonical group scope changed');
        $lines=self::rows($sif,'SELECT UUID_LINE,LINE_TYPE,PRODUCT_TYPE,PRODUCT_CODE,PRODUCT_EDITION,SNAPSHOT_JSON,
            GROSS_AMOUNT,DISCOUNT_AMOUNT,NET_AMOUNT FROM commercial_operation_line WHERE UUID_OPERATION=? ORDER BY ORDRE LIMIT 501',[$op['UUID_OPERATION']]);
        $ids=EnrollmentFamilyHistoryEvidenceReader::lineIds($lines,$map,$idpag,$pack);
        if(count($ids)!==count($map))throw new DomainException('Canonical commercial member drift');
        $byUuid=array_column($lines,null,'UUID_LINE');$gross=$discount=$net=0;
        foreach($prices as $p){
            $line=$byUuid[$ids[$p['enrollment_id']]??'']??null;
            $g=self::cents($p['original_price']);$d=self::cents($p['discount']);$n=self::cents($p['net']);
            if(!is_array($line)||self::cents($line['GROSS_AMOUNT']??null)!==$g
                ||self::cents($line['DISCOUNT_AMOUNT']??null)!==$d||self::cents($line['NET_AMOUNT']??null)!==$n)
                throw new DomainException('Canonical original price drift');
            $gross+=$g;$discount+=$d;$net+=$n;
        }
        if(self::cents($op['GROSS_AMOUNT']??null)!==$gross||self::cents($op['DISCOUNT_AMOUNT']??null)!==$discount
            ||self::cents($op['NET_AMOUNT']??null)!==$net)throw new DomainException('Canonical commercial totals drift');
    }

    private static function members(PDO $web,int $idpag):array
    {
        return self::rows($web,'SELECT '.self::FIELDS.' FROM inscripcions WHERE IDPAG=? ORDER BY ID LIMIT 501',[$idpag]);
    }
    private static function rows(PDO $db,string $sql,array $parameters):array
    {
        $s=$db->prepare($sql);
        if(!$s||!$s->execute($parameters))throw new DomainException('Original price read unavailable');
        try{$rows=$s->fetchAll(PDO::FETCH_ASSOC);if($s->errorCode()!=='00000')throw new DomainException('Incomplete original price read');return $rows;}
        finally{$s->closeCursor();}
    }
    private static function edition(array $row):array{return [(string)($row['ANY']??''),(string)($row['MES']??''),(string)($row['CURS']??'')];}
    private static function id(mixed $v):int
    {
        if((!is_string($v)&&!is_int($v))||!preg_match('/^[1-9][0-9]{0,9}$/D',(string)$v)||(int)$v>2147483647)
            throw new DomainException('Invalid original pricing identifier');
        return (int)$v;
    }
    private static function cents(mixed $v):int
    {
        if((!is_string($v)&&!is_int($v))||!preg_match('/^(0|[1-9][0-9]{0,8})(?:\.([0-9]{1,2}))?$/D',(string)$v,$m))
            throw new DomainException('Invalid exact original price');
        return (int)$m[1]*100+(int)str_pad($m[2]??'',2,'0');
    }
    private static function money(int $v):string{return intdiv($v,100).'.'.str_pad((string)($v%100),2,'0',STR_PAD_LEFT);}
}
