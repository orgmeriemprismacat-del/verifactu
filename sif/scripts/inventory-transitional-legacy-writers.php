<?php
declare(strict_types=1);
// Repository source audit, not a deployment or database audit. No SQL executed.
if(PHP_SAPI!=='cli'){http_response_code(404);exit(1);}
$root=dirname(__DIR__,2);
$dirs=['web/app','web/public','intranet/app','intranet/public','intranet/legacy-idpag',
    'intranet-tutor','intranet-alumne','sif/src','sif/public','sif/scripts','sif/private/checkout-release'];
$findings=[];$scanned=0;$missing=[];
foreach($dirs as $dir){
    if(!is_dir($root.'/'.$dir)){$missing[]=$dir;continue;}
    $it=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root.'/'.$dir,FilesystemIterator::SKIP_DOTS));
    foreach($it as $file){
        if(!$file->isFile()||$file->isLink()||$file->getExtension()!=='php')continue;
        $path=substr($file->getPathname(),strlen($root)+1);
        if(preg_match('~(?:^|/)(?:vendor|node_modules|original)(?:/|$)|(?:password|secret|parametres-connexio)~i',$path))continue;
        $code=file_get_contents($file->getPathname());if($code===false){$missing[]=$path;continue;}
        ++$scanned;
        foreach([
            'economic_dml'=>'/\b(?:UPDATE\s+|INSERT\s+(?:IGNORE\s+)?INTO\s+|DELETE\s+FROM\s+|REPLACE\s+INTO\s+)(?:`?\w+`?\.)?`?(?:inscripcions|factures|factura|fact_rels|factura_linia|factura_documents|regal|regals|payment_transaction|payment_allocation|enrollment_fund_movement|idpag_sequence|pagaments|tpv|devolucions|fiscal_queue|respGrups|promocions|usoc_enrollment_contract_quote|course_enrollment_pricing_snapshot|pending_refund_case|pending_refund_lot|pending_refund_event|edition_lifecycle_event)\b/i',
            'raw_or_dynamic_sql'=>'/\b(?:mysqli_query|mysqli_multi_query|mysqli_prepare|new\s+mysqli|new\s+PDO)\s*\(|->\s*(?:query|exec|multi_query|prepare)\s*\(\s*\$/i'
        ] as $kind=>$regex){
            preg_match_all($regex,$code,$matches,PREG_OFFSET_CAPTURE);
            foreach($matches[0]??[] as $match)$findings[]=['path'=>$path,'line'=>1+substr_count(substr($code,0,$match[1]),"\n"),'kind'=>$kind];
        }
    }
}
usort($findings,static fn($a,$b)=>[$a['path'],$a['line'],$a['kind']]<=>[$b['path'],$b['line'],$b['kind']]);
echo json_encode(['scanned_php'=>$scanned,'unavailable'=>$missing,'candidates'=>$findings,
    'scope'=>'Static candidates only: includes false positives; cannot prove dynamic SQL, grants, triggers or deployed files'],JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR)."\n";
exit($missing===[]?0:1);
