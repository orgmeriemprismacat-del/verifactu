<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

/** Read-only UC071 evidence from the existing authorized FULL fiscal view.
 * The SIF course-only rule proves a negative unlinked discount belongs to a
 * single linked tuition line. No payment, fiscal command or PDF permission
 * is authorized here. Ambiguous/mixed documents remain unassigned.
 */
final class CourseChangeInvoiceReadEvidence
{
    private static function lineId(mixed $v): ?string
    {
        return (is_int($v)||is_string($v))&&preg_match('/^[1-9][0-9]{0,14}$/D',(string)$v)
            ?(string)$v:null;
    }

    public static function project(array $data,int $id): array
    {
        $scope=['schema'=>'UC071_COURSE_ONLY_DISCOUNT_LINES_V1','id_insc'=>$id,'invoices'=>[]];
        if ($id<1||($data['ok']??null)!==true||($data['read_only']??null)!==true
            ||($data['projection']??null)!=='FULL'||($data['person']['anchor_enrollment_id']??null)!==$id
            ||!is_array($data['invoices']??null)||!array_is_list($data['invoices'])
            ||!is_array($data['fact_rels']??null)||!array_is_list($data['fact_rels'])) return $scope;
        $relations=[];
        foreach ($data['fact_rels'] as $r) {
            if (!is_array($r)||!is_string($r['UUID_FACTURA']??null)||$r['UUID_FACTURA']==='') return $scope;
            $relations[$r['UUID_FACTURA']][]=$r;
        }
        $seen=[];$verified=[];
        foreach ($data['invoices'] as $view) {
            if (!is_array($view)) return $scope;
            $invoice=$view['invoice']??[];
            $uuid=$invoice['uuid_factura']??null;
            if (!is_string($uuid)||$uuid===''||isset($seen[$uuid])) return $scope;
            $seen[$uuid]=true;
            $lines=$view['lines']??null;
            if (($invoice['tipus_factura']??null)!=='F1'||!is_array($lines)||!array_is_list($lines)
                ||count($lines)<2||count($lines)>21) continue;
            $ids=[];
            foreach ($lines as $l) {
                if (!is_array($l)||($l['UUID_FACTURA']??null)!==$uuid
                    ||($line=self::lineId($l['ID']??null))===null||isset($ids[$line])) continue 2;
                $ids[$line]=true;
            }
            foreach ($relations[$uuid]??[] as $r) {
                if (!in_array($r['SOURCE_TYPE']??null,['INSCRIPCIO','ENROLLMENT'],true)
                    ||(string)($r['SOURCE_ID']??'')!==(string)$id) continue 2;
                if (($r['ID_FACTURA_LINIA']??null)!==null
                    &&(($line=self::lineId($r['ID_FACTURA_LINIA']))===null||!isset($ids[$line]))) continue 2;
            }
            try {
                $total=ManualLinkedSettlementPolicy::cents($invoice['totals']['total']??null);
                $anchor=TransitionalCourseChangeFiscalResolution::assertCourseOnlyLine($lines,$id,$total);
            } catch (\DomainException) { continue; }
            unset($ids[(string)$anchor]);
            $verified[]=['uuid_factura'=>$uuid,'line_ids'=>array_map('strval',array_keys($ids))];
        }
        $scope['invoices']=$verified;
        return $scope;
    }
}
