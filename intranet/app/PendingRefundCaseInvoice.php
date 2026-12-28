<?php
declare(strict_types=1);

/** A browser row is not a document grant. Resolve it from fresh FAC044_READ data. */
final class PendingRefundCaseInvoice
{
    public static function scope(mixed $cases,array $cmd): array
    {
        if (count($cmd)!==4||array_diff(array_keys($cmd),['action','case_id','version','invoice_index'])!==[]
            ||($cmd['action']??null)!=='case_invoice_read'
            ||!is_string($cmd['case_id']??null)||!preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/Di',$cmd['case_id'])
            ||!is_int($cmd['version']??null)||$cmd['version']<1||$cmd['version']>4294967295
            ||!is_int($cmd['invoice_index']??null)||$cmd['invoice_index']<0
            ||!is_array($cases)||!array_is_list($cases)) throw new RuntimeException('Invalid case document request',409);
        $matches=array_values(array_filter($cases,static fn($c)=>is_array($c)&&($c['case_id']??null)===$cmd['case_id']));
        if (count($matches)!==1) throw new RuntimeException('Case not visible',403);
        $c=$matches[0]; $ids=$c['enrollment_ids']??null; $dni=$c['dni']??null;
        $f=$c['invoices'][$cmd['invoice_index']]??null;
        if (($c['version']??null)!==$cmd['version']||!is_array($ids)||!array_is_list($ids)||count($ids)!==1
            ||!is_int($ids[0])||$ids[0]<1||$ids[0]>2147483647||!is_string($dni)||!preg_match('~^[a-z0-9./ -]{1,32}$~iD',$dni)
            ||!is_array($f)||!is_string($f['number']??null)||trim($f['number'])===''||strlen($f['number'])>40
            ||!is_string($f['type']??null)||!preg_match('/^[A-Z0-9]{1,8}$/D',$f['type']))
            throw new RuntimeException('Case document scope unavailable or stale',409);
        return ['id'=>$ids[0],'dni'=>$dni,'number'=>$f['number'],'type'=>$f['type']];
    }
}
