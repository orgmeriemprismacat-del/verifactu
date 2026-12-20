<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;
use DomainException;

/** Live read-only bridge to the existing Apartats i Rols authorization.
 * A signed cancellation plan attests evidence, not current user permissions.
 * This reader is specific to the private #2008 execution entry. It does not
 * create grants, infer departments or replace the FAC044 case permissions.
 */
final class EnrollmentCancellationRouteAuthority
{
    private const CANCEL='/alumnes/mostrar-alumne/';
    private const REFUNDS='/gestio/devolucions/';

    public function __construct(private PDO $intra)
    {
        if (getenv('SIF_ENV')!=='development' || getenv('INTRA_RBAC_NORMALIZED_READ_WRITE_ENABLED')
            || $intra->getAttribute(PDO::ATTR_DRIVER_NAME)!=='mysql'
            || $intra->getAttribute(PDO::ATTR_ERRMODE)!==PDO::ERRMODE_EXCEPTION
            || $intra->inTransaction() || $intra->query('SELECT DATABASE()')->fetchColumn()!=='intra_dev') {
            throw new DomainException('Cancellation INTRA permission source unavailable');
        }
    }

    private function one(string $sql,string $key): array
    {
        $q=$this->intra->prepare($sql);
        $q->execute([$key]);
        $rows=$q->fetchAll(PDO::FETCH_ASSOC);
        if (count($rows)!==1) throw new DomainException('Cancellation permission source absent or ambiguous');
        return $rows[0];
    }

    /** Same pipe-separated role catalog and READ + WRITE policy as the
     * existing INTRA payment-link and FAC044 route readers. */
    public static function allows(string $roles,string $view,string $edit,array $catalog): bool
    {
        $ids=static function(string $value): array {
            return array_values(array_filter(array_map('trim',explode('|',$value)),
                static fn(string $id): bool => preg_match('/^[1-9][0-9]{0,9}$/D',$id)===1));
        };
        $current=array_intersect($ids($roles),array_map('strval',$catalog));
        return array_intersect($current,$ids($view))!==[] && array_intersect($current,$ids($edit))!==[];
    }

    private function assertRoute(string $actor,string $route,array $catalog): void
    {
        if ($actor==='' || strlen($actor)>120 || preg_match('/[\\x00-\\x1f\\x7f]/',$actor))
            throw new DomainException('Invalid cancellation permission identity');
        $user=$this->one('SELECT ROLS FROM usuaris WHERE BINARY USUARI=BINARY ? LIMIT 2',$actor);
        $acl=$this->one('SELECT ROLS_VISUALITZAR,ROLS_EDITAR FROM apartats WHERE BINARY URL=BINARY ? LIMIT 2',$route);
        if (!self::allows((string)$user['ROLS'],(string)$acl['ROLS_VISUALITZAR'],(string)$acl['ROLS_EDITAR'],$catalog))
            throw new DomainException('Cancellation route permission denied');
    }

    public function __invoke(array $plan): bool
    {
        // The normalized reader is currently confined to the authorized test
        // lab. Never fall back to legacy if that mode is selected.
        if (getenv('SIF_ENV')!=='development' || getenv('INTRA_RBAC_NORMALIZED_READ_WRITE_ENABLED')
            || $this->intra->inTransaction()) return false;
        $catalog=$this->intra->query('SELECT ID FROM rols')->fetchAll(PDO::FETCH_COLUMN);
        $actor=$plan['actor_id']??null;
        $grants=$plan['grants']??null;
        if (!is_string($actor) || !is_array($grants) || !array_is_list($grants) || count($grants)>200) return false;
        $this->assertRoute($actor,self::CANCEL,$catalog);
        $seen=[];
        foreach ($grants as $grant) {
            $id=$grant['actor_id']??null;
            if (!is_string($id) || isset($seen[$id]) || !is_bool($grant['manage']??null)
                || !is_bool($grant['decide']??null) || (!$grant['manage'] && !$grant['decide'])) return false;
            $this->assertRoute($id,self::REFUNDS,$catalog);
            $seen[$id]=true;
        }
        return true;
    }
}
