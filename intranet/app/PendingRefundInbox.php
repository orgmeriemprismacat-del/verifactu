<?php
declare(strict_types=1);

require_once __DIR__.'/RefundRegistrationClient.php';
require_once __DIR__.'/IntranetPaymentLinkAuthorization.php';
require_once __DIR__.'/IntranetMutationCsrf.php';

final class PendingRefundInbox
{
    private const PAGE = '/gestio/devolucions/';

    public static function writable(string $actor, array $roles): bool
    {
        if (getenv('INTRA_PENDING_REFUNDS_WRITE_DEV') !== '1') return false;
        try {
            if (getenv('INTRA_RBAC_NORMALIZED_READ_WRITE_ENABLED')) {
                require_once __DIR__.'/IntranetRbacAuthorization.php';
                IntranetRbacAuthorization::withConnection(static function ($acl) use ($actor) {
                    // Match the legacy VIEW + EDIT rule; neither permission
                    // alone may issue the signed FAC044 write assertion.
                    $acl->assertUsernameRoute($actor,self::PAGE,'READ');
                    $acl->assertUsernameRoute($actor,self::PAGE,'WRITE');
                });
                return true;
            }
            $db = new ConnexioIntranet();
            try {
                $db->connectarBD();
                $q=$db->prepare('SELECT ROLS_VISUALITZAR,ROLS_EDITAR FROM apartats WHERE BINARY URL=BINARY ? LIMIT 2');
                $route=self::PAGE;
                $q->bind_param('s',$route);
                $q->execute();
                $q->store_result();
                $q->bind_result($view,$edit);
                return $q->num_rows===1 && $q->fetch()
                    && IntranetPaymentLinkAuthorization::canWrite($roles,(string)$view,(string)$edit);
            } finally {
                $db->closeStmt();
                $db->desconectarBD();
            }
        } catch (Throwable) { return false; }
    }

    public static function receipt(string $actor,array $roles,string $id,int $version): array
    {
        return self::assemble(static fn(int $offset)=>self::dispatch($actor,array_merge($roles,['FAC044_READ','FAC044_WRITE']),
            ['action'=>'receipt_part','case_id'=>$id,'version'=>$version,'offset'=>$offset])['part']);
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
        $client=new RefundRegistrationClient();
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
            throw new RuntimeException('Pending case unavailable', ($response['_http_status']??0)===409 ? 409 : 503);
        }
        return $response;
    }
}
