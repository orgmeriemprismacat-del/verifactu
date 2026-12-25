<?php

require_once __DIR__ . '/PendingRefundRoute.php';

final class LegacyInvoiceReadAuthorization
{
    public static function assertCanView($user, string $page = '/alumnes/factura/'): void
    {
        if (getenv('INTRA_RBAC_NORMALIZED_READ_WRITE_ENABLED')) {
            require_once __DIR__ . '/IntranetRbacAuthorization.php';
            if (!is_object($user)) throw new RuntimeException('RBAC_PRINCIPAL_REQUIRED', 401);
            IntranetRbacAuthorization::withConnection(static function (IntranetRbacAuthorization $reader) use ($user, $page): void {
                $route = PendingRefundRoute::matches($page) ? $reader->pendingRefundRoute() : $page;
                $reader->assertUsernameRoute(IntranetRbacAuthorization::username($user), $route, 'READ');
            });
            return;
        }
        if (!is_object($user) || !method_exists($user, 'tePermisVisualitzacio')) {
            throw new RuntimeException('No es pot validar el permís de consulta', 403);
        }

        $connection = new ConnexioIntranet();

        try {
            $connection->connectarBD();
            if (PendingRefundRoute::matches($page)) {
                $policy = PendingRefundRoute::databasePolicy($connection->connexio);
                $view = trim($policy['view']);
                if ($view === '' || !$user->tePermisVisualitzacio($view)) {
                    throw new RuntimeException('FAC044_ACL_DENIED', 403);
                }
                return;
            }
            $stmt = $connection->prepare(
                'SELECT ROLS_VISUALITZAR FROM apartats WHERE URL = ? LIMIT 2'
            );
            $stmt->bind_param('s', $page);
            $stmt->execute();
            $stmt->store_result();

            if ($stmt->num_rows !== 1) {
                $connection->closeStmt();
                throw new RuntimeException('Política de visualització absent o ambigua', 403);
            }

            $stmt->bind_result($rolesVisualitzar);
            $stmt->fetch();
            $connection->closeStmt();

            $rolesVisualitzar = trim((string) $rolesVisualitzar);
            if ($rolesVisualitzar === '' || !$user->tePermisVisualitzacio($rolesVisualitzar)) {
                throw new RuntimeException('No tens permisos per consultar factures', 403);
            }
        } finally {
            if (isset($connection->connexio) && $connection->connexio instanceof mysqli) {
                $connection->desconectarBD();
            }
        }
    }
}
