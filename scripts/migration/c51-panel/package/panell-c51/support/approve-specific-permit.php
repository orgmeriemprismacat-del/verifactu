<?php
declare(strict_types=1);
if (PHP_SAPI!=='cli' || count($argv)!==5) exit(2);
try {
    [$self,$code,$reviewFile,$proposalFile,$out]=$argv;
    $approvedReview=getenv('C51_STRUCTURE_REVIEW_APPROVAL_SHA256');$operator=getenv('C51_OPERATOR');
    if (!is_string($approvedReview) || !preg_match('/^[a-f0-9]{64}$/D',$approvedReview)
        || !is_string($operator) || trim($operator)==='' || strlen($operator)>200
        || !hash_equals($approvedReview,hash_file('sha256',$reviewFile))) {
        throw new RuntimeException('REVIEW_THIS_TARGET_PLAN_BEFORE_APPROVING');
    }
    require $code.'/sif/src/autoload.php';
    $read=static function(string $path) use($code):array {
        $raw=Prisma\Sif\Service\HistoricalInvoicePrivateInputGuard::readBytes($path,$code,$code.'/sif/public',16777216);
        return json_decode($raw,true,64,JSON_THROW_ON_ERROR);
    };
    $review=$read($reviewFile);$permit=$read($proposalFile);$authority=$permit['authority']??[];
    if (($permit['status']??null)!=='PENDING_EXPLICIT_APPROVAL' || ($authority['schema']??null)!=='sif_dev'
        || ($authority['server_uuid']??null)!==getenv('C51_SIF_SERVER_UUID') || ($authority['limit']??null)!==90) {
        throw new RuntimeException('EXACT_PENDING_PREFIX90_PERMIT_REQUIRED');
    }
    $permit['status']='APPROVED';
    $permit['approval']=['approved_by'=>$operator,'approved_at'=>gmdate('c'),
        'source_reference'=>'DEC-MIGRACIO-SIF-DEV-SUBSTITUCIONS-ACOTADES-2026-11-06-01@1525a17e6c74f9d0d25be0b10bd12be7bb22335d; operator reviewed target plan SHA256 '.$approvedReview,
        'scope_statement'=>'ALLOW_ONLY_LISTED_TRIGGER_AND_CHECK_REPLACEMENTS_WITHOUT_DATA_DELETION_OR_HISTORICAL_INVOICE_OR_FISCAL_EFFECTS'];
    Prisma\Sif\Database\StructureDevTransitionAuthority::approved($permit,$review,'sif_dev',
        $authority['server_uuid'],90,$authority['reviewed_plan_sha256']);
    if (is_link($out) || file_exists($out) || realpath(dirname($out))!==dirname($out)
        || (fileperms(dirname($out))&0077)!==0 || str_starts_with($out,$code.'/')) {
        throw new RuntimeException('FRESH_PRIVATE_PERMIT_OUTPUT_REQUIRED');
    }
    $raw=json_encode($permit,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR)."\n";
    $f=fopen($out,'xb');if (!$f) throw new RuntimeException('PERMIT_OUTPUT_FAILED');
    try { if (!chmod($out,0600) || fwrite($f,$raw)!==strlen($raw) || !fflush($f)) throw new RuntimeException('PERMIT_OUTPUT_FAILED'); }
    finally { fclose($f); }
    echo json_encode(['status'=>'OPERATOR_REVIEWED_TARGET_PERMIT_PREPARED','permit_sha256'=>hash('sha256',$raw),
        'database_connections'=>0,'SQL_executed'=>false],JSON_THROW_ON_ERROR),"\n";
} catch (Throwable $e) {
    echo json_encode(['status'=>'PERMIT_NOT_APPROVED','reason'=>preg_match('/^[A-Z0-9_]+$/D',$e->getMessage())?$e->getMessage():get_class($e)],JSON_THROW_ON_ERROR),"\n";
    exit(2);
}
