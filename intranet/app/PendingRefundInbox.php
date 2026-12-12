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

    public static function dispatch(string $actor, array $roles, array $command): array
    {
        $response=(new RefundRegistrationClient())->pendingCases($actor,$roles,$command);
        if (($response['_http_status']??0)!==200 || ($response['ok']??null)!==true) {
            throw new RuntimeException('Pending case unavailable', ($response['_http_status']??0)===409 ? 409 : 503);
        }
        return $response;
    }
}
