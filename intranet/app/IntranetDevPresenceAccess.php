<?php
declare(strict_types=1);
require_once __DIR__.'/IntranetDevPresence.php';
require_once __DIR__.'/IntranetAccessManagerPolicy.php';
require_once __DIR__.'/SifAuthenticatedActor.php';

/** Own apartats READ ACL; no EDIT/SEND operations or implicit access-manager grant. */
final class IntranetDevPresenceAccess
{
    public const ROUTE = '/developer/registre-accessos/';

    public static function canRead(string $actor, array $roles, string $acl, int $superadmin): bool
    {
        if ($superadmin < 1 || $acl === '') return false;
        $allowed = explode('|', $acl);
        foreach ($allowed as $token) {
            if (preg_match('/^[1-9][0-9]{0,9}$/D', $token) !== 1) return false;
        }
        foreach ($roles as $role) {
            if (!is_string($role) && !is_int($role)) continue;
            $role = (string)$role;
            if (!in_array($role,$allowed,true)) continue;
            // Keep the existing technical-owner guard for the reserved role.
            if ($role !== (string)$superadmin || IntranetAccessManagerPolicy::isOwner($actor)) return true;
        }
        return false;
    }

    /** Current role catalog, exact unique route and current DB principal. */
    public static function assertRead(ConnexioIntranet $reader, object $user): void
    {
        if (!IntranetDevPresence::enabled()) throw new RuntimeException('Monitor no habilitat',404);
        [$actor,$roles] = SifAuthenticatedActor::fromUser($user);
        $q = $reader->prepare('SELECT ID FROM rols WHERE UPPER(ROL)=? LIMIT 2');
        $name = 'SUPERADMIN';
        try {
            $q->bind_param('s',$name); $q->execute(); $q->store_result();
            if ($q->num_rows !== 1) throw new RuntimeException('Catàleg no disponible',503);
            $q->bind_result($id);
            if (!$q->fetch()) throw new RuntimeException('Catàleg no disponible',503);
            $superadmin = (int)$id;
        } finally { $reader->closeStmt(); }
        $q = $reader->prepare('SELECT ROLS_VISUALITZAR FROM apartats WHERE BINARY URL=BINARY ? LIMIT 2');
        $route = self::ROUTE;
        try {
            $q->bind_param('s',$route); $q->execute(); $q->store_result();
            if ($q->num_rows !== 1) throw new RuntimeException('Apartat no autoritzat',403);
            $q->bind_result($acl);
            if (!$q->fetch() || !is_string($acl) || !self::canRead($actor,$roles,$acl,$superadmin)) {
                throw new RuntimeException('Apartat no autoritzat',403);
            }
        } finally { $reader->closeStmt(); }
    }

    /** Calendar-day bounds in Barcelona, end exclusive in UTC. */
    public static function filters(array $input): array
    {
        $zone = new DateTimeZone('Europe/Madrid'); $utc = new DateTimeZone('UTC');
        $today = new DateTimeImmutable('today',$zone);
        $parse = static function(mixed $value) use ($zone): DateTimeImmutable {
            if (!is_string($value) || preg_match('/^\d{4}-\d{2}-\d{2}$/D',$value) !== 1) {
                throw new RuntimeException('Data incorrecta',400);
            }
            $date = DateTimeImmutable::createFromFormat('!Y-m-d',$value,$zone);
            if (!$date || $date->format('Y-m-d') !== $value) throw new RuntimeException('Data incorrecta',400);
            return $date;
        };
        $from = $parse($input['from'] ?? $today->modify('-29 days')->format('Y-m-d'));
        $to = $parse($input['to'] ?? $today->format('Y-m-d'));
        if ($from > $to || $to > $today || $from < $today->modify('-29 days')) {
            throw new RuntimeException('Tria un interval dins dels últims 30 dies',400);
        }
        $user = $input['user'] ?? '0';
        if (!is_string($user) || preg_match('/^(0|[1-9][0-9]{0,9})$/D',$user) !== 1 || (float)$user > 4294967295) {
            throw new RuntimeException('Usuari incorrecte',400);
        }
        return ['user'=>(int)$user,'from'=>$from->format('Y-m-d'),'to'=>$to->format('Y-m-d'),
            'fromUtc'=>$from->setTimezone($utc)->format('Y-m-d H:i:s'),
            'untilUtc'=>$to->modify('+1 day')->setTimezone($utc)->format('Y-m-d H:i:s')];
    }
}
