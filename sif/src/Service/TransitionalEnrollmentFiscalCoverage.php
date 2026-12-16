<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

/**
 * Documentary diagnostic only. Never returns an authorization, available
 * balance, certified fiscal coverage or a proposal to issue a rectification.
 * Input rows come from the locked snapshot reader, not the browser.
 */
final class TransitionalEnrollmentFiscalCoverage
{
    private const MAX = 999999999999;

    public static function diagnose(int $enrollment,array $documents,array $relations,array $receipts):array
    {
        if ($enrollment<=0||$enrollment>2147483647||!array_is_list($documents)
            ||!array_is_list($relations)||!array_is_list($receipts)
            ||count($documents)>200||count($relations)>400||count($receipts)>200)
            throw new \DomainException('REVIEW: unsupported fiscal diagnostic scope');
        $nodes=[];$incoming=[];$outgoing=[];$edges=[];
        foreach ($documents as $doc) {
            $id=$doc['UUID_FACTURA']??null;
            if (!self::uuid($id)||isset($nodes[$id])||!is_array($doc['lines']??null)
                ||!array_is_list($doc['lines'])||count($doc['lines'])>256||!is_string($doc['TIPUS_FACTURA']??null)
                ||!is_string($doc['ESTAT_FACTURA']??null)||!is_string($doc['SOURCE_CHANNEL']??null))
                throw new \DomainException('REVIEW: invalid fiscal document identity');
            $nodes[$id]=self::document($doc,$enrollment);
            $incoming[$id]=[];$outgoing[$id]=[];
        }
        foreach ($relations as $r) {
            $parent=$r['UUID_FACTURA_RECTIFICADA']??null;
            $child=$r['UUID_FACTURA_RECTIFICATIVA']??null;
            $mode=$r['MODE_RECTIFICACIO']??null;
            if (!self::uuid($parent)||!self::uuid($child)||$parent===$child
                ||!isset($nodes[$parent],$nodes[$child])||!is_string($mode)
                ||isset($outgoing[$parent][$child]))
                throw new \DomainException('REVIEW: missing or duplicate rectification relation');
            $outgoing[$parent][$child]=$mode;
            $incoming[$child][$parent]=$mode;
            $edges[]=['original'=>$parent,'rectification'=>$child,'mode'=>$mode];
        }
        $seed=[];
        foreach ($receipts as $receipt) {
            $id=$receipt['uuid_factura']??null;
            if (!self::uuid($id)||!isset($nodes[$id])||isset($seed[$id]))
                throw new \DomainException('REVIEW: divergent invoice receipt inventory');
            $amount=$receipt['attributed_charge_cents']??null;
            if (!is_string($receipt['status']??null)
                ||(($receipt['status']==='ATTRIBUTED_CHARGE')!==($amount!==null))
                ||($amount!==null&&(!is_int($amount)||$amount<=0||$amount>self::MAX)))
                throw new \DomainException('REVIEW: invalid receipt diagnostic');
            $seed[$id]=true;
            $nodes[$id]['receipt_status']=$receipt['status']??'REVIEW_RECEIPT_ATTRIBUTION';
            $nodes[$id]['attributed_original_charge_cents']=$amount;
        }
        ksort($nodes,SORT_STRING);
        $seen=[];$families=[];
        foreach ($nodes as $id=>$unused) {
            if (isset($seen[$id])) continue;
            $queue=[$id];$seen[$id]=true;$members=[];
            for ($i=0;$i<count($queue);$i++) {
                $n=$queue[$i];$members[]=$n;
                foreach (array_keys($incoming[$n]+$outgoing[$n]) as $next) {
                    if (!isset($seen[$next])) {$seen[$next]=true;$queue[]=$next;}
                }
            }
            sort($members,SORT_STRING);
            if (array_intersect_key($seed,array_fill_keys($members,true))===[])
                throw new \DomainException('REVIEW: unrelated fiscal document in inventory');
            $roots=array_values(array_filter($members,static fn(string $n):bool=>$incoming[$n]===[]));
            $candidate=null;$reason='REVIEW_RECTIFICATION_STRUCTURE';
            if (count($roots)===1) {
                $root=$roots[0];$base=$nodes[$root];
                if (in_array($base['type'],['F1','F2'],true)
                    &&in_array($base['state'],['ISSUED','RECTIFIED'],true)
                    &&$base['historical']===false&&$base['whole_document_cents']!==null
                    &&$base['whole_document_cents']>0
                    &&($outgoing[$root]===[]?$base['state']==='ISSUED':$base['state']==='RECTIFIED')) {
                    $sum=$base['whole_document_cents'];$valid=true;
                    foreach ($members as $n) {
                        if ($n===$root) continue;
                        $d=$nodes[$n];
                        // Only direct, single-parent rectifications by difference.
                        // Substitution, chains, shared attribution and historical
                        // records need the authorized fiscal interpretation.
                        if ($incoming[$n]!==[$root=>'I']||$outgoing[$n]!==[]
                            ||!in_array($d['type'],['R1','R2','R3','R4','R5'],true)
                            ||$d['state']!=='ISSUED'||$d['historical']!==false
                            ||$d['whole_document_cents']===null) {$valid=false;break;}
                        $sum+=$d['whole_document_cents'];
                        if (abs($sum)>self::MAX) {$valid=false;break;}
                    }
                    if ($valid&&$sum>=0) {
                        $candidate=$sum;
                        $reason=$outgoing[$root]===[]?'DOCUMENT_ONLY':'DIRECT_DIFFERENCE_ARITHMETIC_ONLY';
                    }
                }
            }
            $families[]=['documents'=>$members,'root_documents'=>$roots,'status'=>$reason,
                'document_arithmetic_cents'=>$candidate,'effective_fiscal_coverage_cents'=>null];
        }
        usort($edges,static fn(array $a,array $b):int=>[$a['original'],$a['rectification']]<=>[$b['original'],$b['rectification']]);
        return ['status'=>'REVIEW_FISCAL_COVERAGE','executable'=>false,
            'effective_fiscal_coverage_cents'=>null,'documents'=>$nodes,'relations'=>$edges,'families'=>$families];
    }

    private static function document(array $doc,int $enrollment):array
    {
        $seen=[];$direct=0;$count=0;$valid=true;
        foreach ($doc['lines'] as $line) {
            $id=$line['ID']??null;
            if ((!is_string($id)&&!is_int($id))||preg_match('/^[1-9][0-9]{0,14}$/D',(string)$id)!==1
                ||isset($seen[(string)$id]))
                throw new \DomainException('REVIEW: invalid fiscal line identity');
            $seen[(string)$id]=true;
            $amount=self::cents($line['TOTAL']??null);
            if ($amount===null) {$valid=false;continue;}
            if (($line['SOURCE_TYPE']??null)==='INSCRIPCIO'
                &&(is_int($line['SOURCE_ID']??null)||is_string($line['SOURCE_ID']??null))
                &&(string)$line['SOURCE_ID']===(string)$enrollment) {
                $count++;$direct+=$amount;
                if (abs($direct)>self::MAX) $valid=false;
            }
        }
        $total=self::cents($doc['TOTAL']??null);
        $allDirect=$valid&&$count>0&&$count===count($doc['lines']);
        $whole=$allDirect&&$total===$direct;
        $lineStatus=$whole?'WHOLE_DIRECT_DOCUMENT':($allDirect?'REVIEW_DOCUMENT_TOTAL_MISMATCH':
            ($valid&&$count>0?'PARTIAL_DIRECT_LINES':'REVIEW_DOCUMENT_LINES'));
        return ['type'=>$doc['TIPUS_FACTURA'],'state'=>$doc['ESTAT_FACTURA'],
            'historical'=>$doc['ESTAT_FACTURA']==='HISTORICAL'||($doc['SOURCE_CHANNEL']??null)==='MIGRACIO',
            'issued_before_payment'=>in_array($doc['EMESA_ABANS_COBRAMENT']??null,[1,'1'],true),
            'line_status'=>$lineStatus,
            'direct_signed_line_cents'=>$valid&&$count>0?$direct:null,
            'whole_document_cents'=>$whole?$direct:null,
            'receipt_status'=>'NOT_INSPECTED','attributed_original_charge_cents'=>null];
    }

    private static function cents(mixed $v):?int
    {
        if (!is_string($v)||preg_match('/^(-?)([0-9]{1,10})\.([0-9]{2})$/D',$v,$m)!==1) return null;
        $n=(int)$m[2]*100+(int)$m[3];
        return $m[1]==='-'?-$n:$n;
    }

    private static function uuid(mixed $v):bool
    {
        return is_string($v)&&preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/D',$v)===1;
    }
}
