<?php
declare(strict_types=1);
require_once __DIR__.'/SifAuthenticatedActor.php';
require_once __DIR__.'/LegacyInvoiceReadAuthorization.php';
require_once __DIR__.'/IntranetMutationCsrf.php';

final class CourseOutcomeAccess {
    public const ROUTE = '/cursos/fi-cursos/curs-superat-no-superat/';
    public const SCOPE = 'course_outcome';
    public static function actor(bool $checked, bool $write = false): Usuari {
        if (!$checked || session_status() !== PHP_SESSION_ACTIVE || !is_string($_SESSION['usuari'] ?? null)) throw new RuntimeException('SESSION',401);
        $user = SifAuthenticatedActor::fromSerializedSession($_SESSION['usuari']);
        LegacyInvoiceReadAuthorization::assertCanView($user,self::ROUTE);
        if ($write) {
            $db = new ConnexioIntranet();
            try {
                $db->connectarBD();
                $stmt=$db->prepare('SELECT ROLS_EDITAR FROM apartats WHERE BINARY URL = BINARY ? LIMIT 2');
                $route=self::ROUTE;
                $stmt->bind_param('s',$route);
                $stmt->execute(); $stmt->store_result();
                if ($stmt->num_rows !== 1) throw new RuntimeException('ACL',403);
                $stmt->bind_result($acl);
                if (!$stmt->fetch() || !is_string($acl) || trim($acl)==='' || !$user->tePermisVisualitzacio($acl)) throw new RuntimeException('ACL',403);
            } finally { $db->desconectarBD(); }
        }
        return $user;
    }
}
