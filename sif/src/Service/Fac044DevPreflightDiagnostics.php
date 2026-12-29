<?php
declare(strict_types=1);
namespace Prisma\Sif\Service;

/** Authenticated DEV preflight helper. Returns only fixed names, octal modes,
 * booleans and allowlisted counters. Does not read secrets or receipt payloads
 * and is never consumed as an approval by the financial runtime. */
final class Fac044DevPreflightDiagnostics
{
    /** File permissions effective for the web process, NOT the FTP user. */
    public static function permissions(string $path):array
    {
        clearstatcache(true,$path);
        $mode=@fileperms($path);
        return ['exists'=>file_exists($path)||is_link($path),'mode'=>is_int($mode)?sprintf('%04o',$mode&0777):null,
            'readable'=>is_readable($path),'writable'=>is_writable($path),'symlink'=>is_link($path)];
    }

    public static function custody(string $root):array
    {
        if (getenv('SIF_ENV')!=='development') throw new \LogicException('DEV only');
        $dir=$root.'/private/config';
        $out=['owner_directory'=>self::permissions($dir),
            'projection_owner'=>self::permissions($dir.'/fac044-projection-owner.php')];
        $private=false;
        try {RefundRegistrationEvidenceSource::assertPrivateDirectory($dir);$private=true;}catch (\Throwable) {}
        $out['directory_passes_private_boundary']=$private;
        $out['proof']=self::permissions($dir.'/cur010-php-admission-proof.json');
        $out['writer_cases']=self::permissions($dir.'/cur010-php-admission-writer-cases.ndjson');
        foreach (['alumne','crons','external_sql','intranet','pay','tutor','web'] as $name)
            $out['inventories'][$name]=self::permissions($dir.'/cur010-php-admission-'.$name.'.json');
        $out['transfer_owner']=self::permissions($dir.'/fac044-withdrawal-transfer-owner.php');
        // Status journals report earlier work only; file presence alone never
        // proves custody, case coverage or current receipt ownership.
        $out['ownership_draft_cron']=self::readStatus($root.'/private','fac044-course-owner-draft-status.json');
        $out['ownership_draft_cron_fallback']=self::readStatus($root.'/private/fac044-course-owner','fac044-course-owner-draft-status.json');
        $out['ownership_accredit_cron']=self::readStatus($root.'/private','fac044-course-owner-accredit-status.json');
        return $out;
    }

    private static function readStatus(string $dir,string $name):array
    {
        try {
            RefundRegistrationEvidenceSource::assertPrivateDirectory($dir);
            $path=$dir.'/'.$name;
            if (!file_exists($path)&&!is_link($path)) return ['status'=>'NOT_FOUND'];
            $raw=RefundRegistrationEvidenceSource::readPrivateFile($path,65536);
            $doc=json_decode($raw,true,16,JSON_THROW_ON_ERROR);
            return is_array($doc)?self::safeStatus($doc):['status'=>'INVALID'];
        } catch (\Throwable) {return ['status'=>'UNAVAILABLE'];}
    }

    public static function safeStatus(array $doc):array
    {
        if (!in_array($doc['schema']??null,['FAC044_CRON_STATUS_V1','FAC044_COURSE_OWNER_DRAFT_STATUS_V1'],true)
            ||!in_array($doc['status']??null,['RUNNING','ERROR','COMPLETED','REVIEW_REQUIRED','DISABLED','EMPTY'],true))
            return ['status'=>'INVALID'];
        $out=['status'=>$doc['status']];
        // Do not echo arbitrary stage, exception, source identifiers, amounts,
        // paths, timestamps with text, or persisted identity data.
        $stages=['bootstrap','worker_boot','autoload','runtime_secrets','verify_dev_environment','scope_database_target',
            'scope_transaction','scope_flow_lock','scope_receipt_read','scope_existing_owner_read','scope_directory',
            'roster_file','roster_json','database_connection','scope_selector','draft_result_write','draft_result',
            'existing_gate','incoming_custody','source_scan','source_result','source_review','source_read',
            'source_verify_and_publish','source_apply','source_custody_ack','source_processed'];
        if (in_array($doc['stage']??null,$stages,true)) $out['stage']=$doc['stage'];
        if (is_string($doc['updated_at']??null)&&preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2}T[0-9]{2}:[0-9]{2}:[0-9]{2}(?:Z|[+-][0-9]{2}:[0-9]{2})$/D',$doc['updated_at']))
            $out['updated_at']=$doc['updated_at'];
        foreach (['drafts','review','owner_records_verified','candidates','issued','revoked','reused','prior_claims','unrecognized_json'] as $key) {
            $value=$doc['details'][$key]??null;
            if (is_int($value)&&$value>=0) $out['counts'][$key]=$value;
        }
        return $out;
    }
}
