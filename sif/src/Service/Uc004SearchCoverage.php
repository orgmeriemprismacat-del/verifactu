<?php
declare(strict_types=1);
namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\InvoiceBeforePaymentCoverageRepository;

/** Signed, read-only search evidence. No customer data or invoice identifiers
 * leave PAY and a missing/erroring coverage read is not an empty result. */
final class Uc004SearchCoverage
{
    public static function ids(string $raw,array $payload):array
    {
        $json=json_decode($raw);
        $ids=$payload['inscription_ids']??null;
        if (count($payload)!==2 || ($payload['action']??null)!=='search_coverage'
            || !is_object($json) || !is_array($json->inscription_ids??null)
            || !is_array($ids) || !array_is_list($ids) || count($ids)<1 || count($ids)>500)
            throw SifException::validation('Invalid UC004 search coverage request');
        $seen=[];
        foreach ($ids as $id) {
            if (!is_int($id) || $id<1 || $id>2147483647 || isset($seen[$id]))
                throw SifException::validation('Invalid UC004 search coverage ID');
            $seen[$id]=true;
        }
        return $ids;
    }

    public static function read(PDO $db,string $raw,array $payload):array
    {
        $ids=self::ids($raw,$payload);
        $relations=array_map(static fn(int $id):array=>['source_type'=>'INSCRIPCIO','source_id'=>$id,'relation_type'=>'ORIGIN'],$ids);
        $claims=(new InvoiceBeforePaymentCoverageRepository())->findClaims($db,$relations);
        $covered=[];
        foreach ($claims as $claim) {
            $id=$claim['SOURCE_ID']??null;
            if ((!is_string($id)&&!is_int($id)) || !preg_match('/^[1-9][0-9]{0,9}$/D',(string)$id)
                || !in_array((int)$id,$ids,true) || isset($covered[(int)$id]))
                throw SifException::unavailable('UC004 coverage lookup returned invalid source');
            $covered[(int)$id]=true;
        }
        // If a claim was removed, a surviving direct fiscal origin is still
        // evidence that the candidate must not be offered for another F1.
        // This is a conservative search exclusion, not an automatic repair
        // of a missing claim or a new fiscal eligibility decision.
        $unclaimed=array_values(array_filter($ids,static fn(int $id):bool=>!isset($covered[$id])));
        if($unclaimed!==[]){
            $marks=implode(',',array_fill(0,count($unclaimed),'?'));
            $rows=InvoicePaymentLinkService::rows($db,"SELECT DISTINCT r.SOURCE_ID,f.IDEMPOTENCY_KEY
                FROM fact_rels r JOIN factura f ON BINARY f.UUID_FACTURA=BINARY r.UUID_FACTURA
                WHERE r.SOURCE_TYPE='INSCRIPCIO' AND r.RELATION_TYPE='ORIGIN'
                AND f.TIPUS_FACTURA='F1' AND f.TIPUS_SERIE='A' AND f.EMESA_ABANS_COBRAMENT=1
                AND r.SOURCE_ID IN ($marks)",array_map('strval',$unclaimed));
            foreach($rows as $row){
                $id=$row['SOURCE_ID']??null;
                if((!is_string($id)&&!is_int($id))||!preg_match('/^[1-9][0-9]{0,9}$/D',(string)$id)
                    ||!in_array((int)$id,$unclaimed,true))
                    throw SifException::unavailable('UC004 coverage lookup returned invalid fiscal origin');
                if(GroupedUc004Coverage::isCandidateKey($row['IDEMPOTENCY_KEY']??null))$covered[(int)$id]=true;
            }
        }
        return ['ok'=>true,'inscription_ids'=>$ids,'covered_ids'=>array_values(array_filter($ids,static fn(int $id):bool=>isset($covered[$id])))];
    }
}
