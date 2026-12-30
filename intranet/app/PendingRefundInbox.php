<?php
declare(strict_types=1);

require_once __DIR__.'/RefundRegistrationClient.php';
require_once __DIR__.'/IntranetPaymentLinkAuthorization.php';
require_once __DIR__.'/IntranetMutationCsrf.php';
require_once __DIR__.'/PendingRefundRoute.php';

final class PendingRefundInbox
{
    public static function writable(string $actor, array $roles): bool
    {
        if (getenv('INTRA_PENDING_REFUNDS_WRITE_DEV') !== '1') return false;
        try {
            if (getenv('INTRA_RBAC_NORMALIZED_READ_WRITE_ENABLED')) {
                require_once __DIR__.'/IntranetRbacAuthorization.php';
                IntranetRbacAuthorization::withConnection(static function ($acl) use ($actor) {
                    // Match the legacy VIEW + EDIT rule; neither permission
                    // alone may issue the signed FAC044 write assertion.
                    $route = $acl->pendingRefundRoute();
                    $acl->assertUsernameRoute($actor,$route,'READ');
                    $acl->assertUsernameRoute($actor,$route,'WRITE');
                });
                return true;
            }
            $db = new ConnexioIntranet();
            try {
                $db->connectarBD();
                $policy=PendingRefundRoute::databasePolicy($db->connexio, true);
                return IntranetPaymentLinkAuthorization::canWrite($roles,$policy['view'],$policy['edit']);
            } finally {
                $db->closeStmt();
                $db->desconectarBD();
            }
        } catch (Throwable) { return false; }
    }

    /** Server-only CUR010 handoff after its owner persisted the original
     * manifest and UC006 ACK. No amounts, lots, evidence or grants from HTTP.
     * The application owner must also enforce its own CUR010 permissions. */
    public static function reconcileCourseCancellationChild(string $actor,array $roles,string $name,
        string $event,string $edition,int $enrollment):array
    {
        if (!self::writable($actor,$roles) || trim($name)==='' || $enrollment<1
            || !preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/D',$event)
            || !preg_match('/^20[0-9]{2}:(0[1-9]|1[0-2]):[A-Za-z0-9_-]{1,50}$/D',$edition))
            throw new RuntimeException('CUR010 FAC044 handoff unavailable',403);
        return self::dispatch($actor,array_merge($roles,['FAC044_READ','FAC044_WRITE']),
            ['action'=>'reconcile_course_cancellation_child','event_id'=>$event,'edition'=>$edition,
                'enrollment_id'=>$enrollment,'name'=>$name]);
    }

    /** Read the last durable private automatic-intake receipt. This is a
     * diagnostic only, never a case source, permission or approval. Caller
     * must already have the authenticated FAC044 READ+WRITE route. */
    public static function automaticIntakeStatus():?array
    {
        if (getenv('SIF_ENV')!=='development') return null;
        $dir=dirname(__DIR__).'/private';
        if (is_link($dir)||realpath($dir)!==$dir||!is_dir($dir)
            ||(fileperms($dir)&0022)!==0) return null;
        $path=$dir.'/fac044-intake-incorporation-status.json';
        clearstatcache(true,$path);
        $stat=@lstat($path);
        if (!is_array($stat)||($stat['mode']&0170000)!==0100000
            ||($stat['mode']&0077)!==0||$stat['nlink']!==1
            ||$stat['size']<1||$stat['size']>16384) return null;
        $f=@fopen($path,'rb');
        if ($f===false) return null;
        try {
            $opened=fstat($f);
            if (!is_array($opened)||$opened['dev']!==$stat['dev']||$opened['ino']!==$stat['ino']
                ||$opened['mode']!==$stat['mode']||$opened['nlink']!==1) return null;
            $bytes=stream_get_contents($f,16385);
            if (!is_string($bytes)||strlen($bytes)!==$stat['size']) return null;
            return self::projectAutomaticIntakeStatus(json_decode($bytes,true,8,JSON_THROW_ON_ERROR));
        } catch (Throwable) {return null;}
        finally {fclose($f);}
    }

    /** Only bounded aggregate fields may leave private cron custody. */
    public static function projectAutomaticIntakeStatus(mixed $raw):?array
    {
        if (!is_array($raw)||($raw['schema']??null)!=='FAC044_INTRA_INTAKE_STATUS_V1'
            ||!in_array($raw['status']??null,['RUNNING','DISABLED','EMPTY','COMPLETED','REVIEW_REQUIRED','ERROR'],true)
            ||!is_string($raw['updated_at']??null)
            ||preg_match('/^20[0-9]{2}-[0-9]{2}-[0-9]{2}T[0-9]{2}:[0-9]{2}:[0-9]{2}\+00:00$/D',$raw['updated_at'])!==1)
            return null;
        $status=$raw['status'];
        $out=['status'=>$status,'updated_at'=>$raw['updated_at']];
        if (in_array($status,['EMPTY','COMPLETED','REVIEW_REQUIRED'],true)) {
            $counts=$raw['details']??null;
            if (($raw['stage']??null)!=='incorporation_result'
                ||($raw['details_stage']??null)!=='incorporation_result'
                ||!is_array($counts)||($counts['apply']??null)!==true) return null;
            foreach (['eligible','incorporated','existing','review'] as $key) {
                if (!is_int($counts[$key]??null)||$counts[$key]<0||$counts[$key]>2000) return null;
                $out[$key]=$counts[$key];
            }
            if ($out['incorporated']>$out['eligible']||$out['review']>$out['eligible']
                ||$out['incorporated']+$out['review']>$out['eligible']
                ||($status==='EMPTY'&&($out['eligible']!==0||$out['existing']!==0))
                ||($status==='REVIEW_REQUIRED')!==($out['review']>0)) return null;
        }
        // Never expose arbitrary stages, exception text, IDs or credentials.
        return $out;
    }

    public static function receipt(string $actor,array $roles,string $id,int $version,bool $specialist=false): array
    {
        return self::assemble(static fn(int $offset)=>self::dispatch($actor,array_merge($roles,['FAC044_READ','FAC044_WRITE']),
            ['action'=>$specialist?'specialist_receipt_part':'receipt_part','case_id'=>$id,'version'=>$version,'offset'=>$offset])['part']);
    }

    /** Validate the entire file before sending any bytes to the browser. */
    public static function assemble(callable $fetch): array
    {
        $bytes='';
        do {
            $offset=strlen($bytes);
            $part=$fetch($offset);
            $size??=$part['size'];
            $digest??=$part['digest'];
            $chunk=base64_decode($part['data'],true);
            if (!is_int($size) || $size<1 || $size>4194304 || $part['size']!==$size
                || $part['digest']!==$digest || $part['offset']!==$offset || $chunk===false
                || strlen($chunk)!==min(393216,$size-$offset)) throw new RuntimeException('Invalid receipt part',409);
            $bytes.=$chunk;
        } while (strlen($bytes)<$size);
        if (!hash_equals($digest,hash('sha256',$bytes))) throw new RuntimeException('Receipt changed',409);
        $mime=(new finfo(FILEINFO_MIME_TYPE))->buffer($bytes);
        $extension=match ($mime) {
            'application/pdf'=>'pdf','image/jpeg'=>'jpg','image/png'=>'png',
            default=>throw new RuntimeException('Invalid document',409),
        };
        return [$bytes,$mime,$extension];
    }

    public static function dispatch(string $actor, array $roles, array $command): array
    {
        if (($command['action']??null)==='list') {
            $command['view']??='summary';
            if (!in_array($command['view'],['summary','detail'],true)) throw new RuntimeException('Invalid view',409);
        }
        $client=new RefundRegistrationClient(studentWalletOnly:($command['action']??null)==='wallet_summary');
        $response=self::request($client,$actor,$roles,$command);
        if (($command['action']??null)==='list') {
            $page=$response;
            $after='';
            while (isset($page['next_cursor'])) {
                $cursor=$page['next_cursor'];
                if (!is_string($cursor) || strcmp($cursor,$after)<=0 || strlen($cursor)!==36
                    || !$page['cases'] || end($page['cases'])['case_id']!==$cursor) {
                    throw new RuntimeException('Invalid refund cursor',503);
                }
                $after=$cursor;
                $page=self::request($client,$actor,$roles,['action'=>'list','after'=>$after,'view'=>$command['view']]);
                array_push($response['cases'],...$page['cases']);
            }
            unset($response['next_cursor']);
        }
        return $response;
    }

    private static function request(RefundRegistrationClient $client,string $actor,array $roles,array $command): array
    {
        $response=$client->pendingCases($actor,$roles,$command);
        if (($response['_http_status']??0)!==200 || ($response['ok']??null)!==true) {
            $status=$response['_http_status']??0;
            if (($command['action']??null)==='wallet_summary') {
                $reference=$response['_wallet_read_reference']??'';
                error_log('INTRA_STUDENT_WALLET_PAY_FAIL http='.(int)$status
                    .' pay_ref='.(is_string($reference)&&preg_match('/^[a-f0-9]{16}$/D',$reference)?$reference:'-'));
            }
            if($status===409&&in_array($command['action']??null,['preview_operator_request','create_operator_request'],true)
                &&in_array($response['error_code']??null,['FAC044_OPERATOR_RECEIPT_NOT_FOUND','FAC044_OPERATOR_RECEIPT_SCOPE',
                    'FAC044_OPERATOR_BALANCE_REVIEW','FAC044_OPERATOR_AMOUNT_UNAVAILABLE','FAC044_OPERATOR_PREVIEW_CHANGED',
                    'FAC044_OPERATOR_FENCE_UNAVAILABLE','FAC044_OPERATOR_REVIEW'],true))return $response;
            if ($status===409 && ($response['error_code']??null)==='FAC044_WITHDRAWAL_ACADEMIC_PENDING')
                throw new RuntimeException('FAC044_WITHDRAWAL_ACADEMIC_PENDING',409);
            $code=is_int($status) && $status>=200 && $status<=599 ? 'FAC044_SIF_HTTP_'.$status : 'FAC044_SIF_RESPONSE';
            // This read-only operation can report the actual access denial.
            // Keep the conservative historical error contract for mutations.
            $http=($command['action']??null)==='wallet_summary' && $status===403?403:($status===409?409:503);
            throw new RuntimeException($code,$http);
        }
        return $response;
    }
}
