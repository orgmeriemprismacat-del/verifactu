<?php
declare(strict_types=1);
namespace Prisma\Sif\Service;
use Prisma\Sif\Exception\SifException;

/** One verified REVIEW contract for evidence decisions and explicit no-document denials. */
final class DiscountEvidenceReviewRecord
{
    public const WITHOUT_EVIDENCE='ADMINISTRATIVE_DENIAL_WITHOUT_EVIDENCE_V1';
    public const REASONS=['NOT_PROVIDED','UNAVAILABLE','LEGACY_UNVERIFIED'];

    public static function decode(array $case,array $work):array
    {
        try{$p=json_decode((string)($work['PAYLOAD_JSON']??''),true,32,JSON_THROW_ON_ERROR);}
        catch(\JsonException){$p=null;}
        if(!is_array($p)||($p['validation']??null)!==($case['UUID_VALIDATION']??null)
            ||($p['operation']??null)!==($case['UUID_OPERATION']??null)
            ||($p['subject']??null)!==($case['SUBJECT_PARTY_KEY']??null)
            ||($p['actor']??null)!==($case['VALIDATED_BY']??null)
            ||($p['decision']??null)!==($case['STATUS']??null)
            ||!in_array($p['decision']??null,['APPROVED','REJECTED'],true)){
            throw SifException::conflict('UC116 review identity differs from its case.');
        }
        $canonical=self::canonical($p);
        if(!preg_match('/^[a-f0-9]{64}$/D',(string)($work['PAYLOAD_HASH']??''))
            ||!hash_equals($work['PAYLOAD_HASH'],hash('sha256',$canonical))){
            throw SifException::conflict('UC116 review digest changed.');
        }
        if(self::withoutEvidence($p)){
            if(!array_key_exists('UUID_EVIDENCE',$work)||$work['UUID_EVIDENCE']!==null
                ||(array_key_exists('REJECTION_REASON',$case)&&$case['REJECTION_REASON']!==$p['reason'])){
                throw SifException::conflict('UC116 administrative denial cannot represent reviewed evidence.');
            }
        }elseif(!preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/D',(string)($work['UUID_EVIDENCE']??''))){
            throw SifException::conflict('UC116 evidence review has no evidence binding.');
        }
        return $p;
    }

    public static function withoutEvidence(array $p):bool{return ($p['mode']??null)===self::WITHOUT_EVIDENCE;}

    public static function canonical(array $p):string
    {
        $keys=['actor','validation','operation','subject','decision','content_hash'];
        if(self::withoutEvidence($p)){
            $keys=array_merge($keys,['mode','reason','evidence_state_sha256']);
            if(($p['decision']??null)!=='REJECTED'||!array_key_exists('content_hash',$p)||$p['content_hash']!==null
                ||!in_array($p['reason']??null,self::REASONS,true)
                ||!preg_match('/^[a-f0-9]{64}$/D',(string)($p['evidence_state_sha256']??''))){
                throw SifException::conflict('UC116 administrative denial contract invalid.');
            }
        }elseif(!preg_match('/^[a-f0-9]{64}$/D',(string)($p['content_hash']??''))){
            throw SifException::conflict('UC116 reviewed document hash absent.');
        }
        $actual=array_keys($p);$expected=$keys;sort($actual);sort($expected);
        if($actual!==$expected)throw SifException::conflict('UC116 review contract fields changed.');
        $ordered=[];foreach($keys as $key)$ordered[$key]=$p[$key];
        return json_encode($ordered,JSON_THROW_ON_ERROR);
    }

    /** Snapshot only storage metadata. No file bytes, path or category leaves this service. */
    public static function stateDigest(array $rows):string
    {
        $items=[];
        foreach($rows as $row){
            $entry=[];
            foreach(['UUID_EVIDENCE','UUID_VALIDATION','STORAGE_STATUS','CONTENT_HASH','SIZE_BYTES','MIME_TYPE','DELETED_AT'] as $k)
                $entry[$k]=isset($row[$k])?(string)$row[$k]:null;
            $items[]=$entry;
        }
        usort($items,static fn($a,$b)=>strcmp((string)$a['UUID_EVIDENCE'],(string)$b['UUID_EVIDENCE']));
        return hash('sha256',json_encode($items,JSON_THROW_ON_ERROR));
    }

    public static function assertCustody(\PDO $db,array $case,array $work,array $p,bool $locked=true):void
    {
        $sql='SELECT * FROM discount_evidence WHERE UUID_VALIDATION=? LIMIT 2'.($locked?' FOR UPDATE':'');
        $s=$db->prepare($sql);
        if($s===false||$s->execute([$case['UUID_VALIDATION']])!==true)
            throw SifException::unavailable('UC116 review custody lookup unavailable.');
        $rows=$s->fetchAll(\PDO::FETCH_ASSOC);
        if(!is_array($rows)||!in_array($s->errorCode(),['00000','02000',null,''],true))
            throw SifException::unavailable('UC116 review custody lookup unavailable.');
        if(self::withoutEvidence($p)){
            if(count($rows)<=1&&hash_equals($p['evidence_state_sha256'],self::stateDigest($rows)))return;
            // A subsequent, independently proved mandatory erasure may remove
            // an unavailable READY file. It does not turn the denial into a
            // document approval and must reproduce the original metadata hash.
            if(count($rows)===1&&($rows[0]['STORAGE_STATUS']??null)==='DELETED'){
                $before=$rows[0];$before['STORAGE_STATUS']='READY';$before['DELETED_AT']=null;
                if(hash_equals($p['evidence_state_sha256'],self::stateDigest([$before]))){
                    DiscountEvidenceReviewedCustody::assertReviewed($db,$case,$rows[0],(string)($rows[0]['CONTENT_HASH']??''),$locked);
                    return;
                }
            }
            throw SifException::conflict('UC116 evidence changed after administrative denial.');
        }
        if(count($rows)!==1||($rows[0]['UUID_EVIDENCE']??null)!==($work['UUID_EVIDENCE']??null))
            throw SifException::conflict('UC116 reviewed evidence missing or ambiguous.');
        DiscountEvidenceReviewedCustody::assertReviewed($db,$case,$rows[0],$p['content_hash'],$locked);
    }
}
