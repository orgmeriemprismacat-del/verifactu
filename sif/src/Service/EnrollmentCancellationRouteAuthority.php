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
    private const COURSE='/cursos/previ-inici-cursos/estat-cursos/';
    private const REFUNDS='/gestio/devolucions/';

    public function __construct(private PDO $intra,private bool $courseScoped=false)
    {
        if (!TransitionalBusinessRuntime::individualCancellation() || getenv('INTRA_RBAC_NORMALIZED_READ_WRITE_ENABLED')
            || $intra->getAttribute(PDO::ATTR_DRIVER_NAME)!=='mysql'
            || $intra->getAttribute(PDO::ATTR_ERRMODE)!==PDO::ERRMODE_EXCEPTION
            || $intra->inTransaction() || $intra->query('SELECT DATABASE()')->fetchColumn()!==TransitionalBusinessRuntime::schema('intranet')) {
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

    /** DEC-INTRA-ACCESSIBILITAT-2026-12-25-01: both FAC044 public
     * addresses represent one real ACL row (not a union of permissions).
     * Keep other routes exact. LIMIT 2 detects even identical duplicates.
     */
    private function routeAcl(string $route): array
    {
        $routes=$route===self::REFUNDS
            ?[self::REFUNDS,'/gestio/devolucions','/facturacio/gestio-devolucions/','/facturacio/gestio-devolucions']
            :[$route];
        $where=implode(' OR ',array_fill(0,count($routes),'BINARY URL=BINARY ?'));
        $q=$this->intra->prepare('SELECT ROLS_VISUALITZAR,ROLS_EDITAR FROM apartats WHERE ('.$where.') LIMIT 2');
        $q->execute($routes);
        $rows=$q->fetchAll(PDO::FETCH_ASSOC);
        if (count($rows)!==1) throw new DomainException('Cancellation route ACL absent or ambiguous');
        return $rows[0];
    }

    /** Same pipe-separated role catalog and READ + WRITE policy as the
     * existing INTRA payment-link and FAC044 route readers. */
    public static function allows(string $roles,string $view,string $edit,array $catalog): bool
    {
        $ids=static function(string $value): array {
            return array_values(array_filter(array_map('trim',explode('|',$value)),
                static fn(string $id): bool => preg_match('/^[1-9][0-9]{0,9}$/D',$id)===1 && (float)$id<=2147483647));
        };
        $current=array_intersect($ids($roles),array_map('strval',$catalog));
        return array_intersect($current,$ids($view))!==[] && array_intersect($current,$ids($edit))!==[];
    }

    public static function validActor(mixed $actor): bool
    {
        return is_string($actor) && $actor!=='' && trim($actor)===$actor && strlen($actor)<=120
            && !preg_match('/[\\x00-\\x1f\\x7f]/',$actor);
    }

    private function assertRoute(string $actor,string $route,array $catalog): void
    {
        if (!self::validActor($actor))
            throw new DomainException('Invalid cancellation permission identity');
        $user=$this->one('SELECT ROLS FROM usuaris WHERE BINARY USUARI=BINARY ? LIMIT 2',$actor);
        $acl=$this->routeAcl($route);
        if (!self::allows((string)$user['ROLS'],(string)$acl['ROLS_VISUALITZAR'],(string)$acl['ROLS_EDITAR'],$catalog))
            throw new DomainException('Cancellation route permission denied');
    }

    private function catalog(): array
    {
        // The normalized reader is currently confined to the authorized test
        // lab. Never fall back to legacy if that mode is selected.
        if (!TransitionalBusinessRuntime::individualCancellation() || getenv('INTRA_RBAC_NORMALIZED_READ_WRITE_ENABLED')
            || $this->intra->inTransaction()) {
            throw new DomainException('Cancellation INTRA permission source unavailable');
        }
        return $this->intra->query('SELECT ID FROM rols')->fetchAll(PDO::FETCH_COLUMN);
    }

    /** Display identity from the same authoritative INTRA user, not CLI input. */
    public function actorName(string $actor): string
    {
        $this->assertRoute($actor,$this->courseScoped?self::COURSE:self::CANCEL,$this->catalog());
        $row=$this->one('SELECT NOM,COGNOMS FROM usuaris WHERE BINARY USUARI=BINARY ? LIMIT 2',$actor);
        $name=trim((string)$row['NOM'].' '.(string)$row['COGNOMS']);
        // Course-state uses the real authenticated actor as private audit
        // identity when an optional legacy display name is not populated.
        if ($this->courseScoped&&$name==='') $name=$actor;
        if ($name==='' || strlen($name)>160 || preg_match('/[\\x00-\\x1f\\x7f]/',$name))
            throw new DomainException('Cancellation operator name unavailable');
        return $name;
    }

    /** Existing route ACL is the authorization for an operator-origin case.
     * Grant exactly current route editors, not service accounts or invented roles. */
    public function refundGrants(string $actor,bool $requireActor=true):array
    {
        $catalog=$this->catalog();
        $acl=$this->routeAcl(self::REFUNDS);
        $rows=$this->intra->query('SELECT USUARI,ROLS FROM usuaris')->fetchAll(PDO::FETCH_ASSOC);
        $grants=[];
        foreach($rows as $user){
            $id=$user['USUARI']??null;
            if(!self::validActor($id)||$id==='svc-fac044-intake')continue;
            if(!self::allows((string)$user['ROLS'],(string)$acl['ROLS_VISUALITZAR'],(string)$acl['ROLS_EDITAR'],$catalog))continue;
            if(isset($grants[$id]))throw new DomainException('Ambiguous refund editor');
            $grants[$id]=['actor_id'=>$id,'manage'=>true,'decide'=>true];
        }
        if(($requireActor&&!isset($grants[$actor]))||$grants===[]||count($grants)>200)
            throw new DomainException('Refund route permission unavailable');
        ksort($grants,SORT_STRING);
        return array_values($grants);
    }

    /** Only the ordinary WEB journal may request the individual status or preview. */
    public static function matchesPreparation(array $payload,array $row,string $actor):bool
    {
        $action=$payload['action']??null;
        $request=$payload['request_id']??null;
        $id=$payload['id_insc']??null;
        if (!self::validActor($actor) || !is_string($request) || !preg_match('/^CANCEL-[a-f0-9]{32}$/D',$request)
            || !is_int($id) || $id<1 || (string)$id!==(string)($row['enrollment_id']??'')
            || ($row['actor']??null)!==$actor || ($row['request_id']??null)!==$request
            || ($row['TIPUS_INSC']??null)!=='I' || !is_string($row['input_hash']??null)
            || !is_string($row['decision_json']??null)) return false;
        $draft=json_decode($row['decision_json'],true,16);
        if (!is_array($draft) || array_key_exists('course_cancellation',$draft) || array_key_exists('final_ticket',$draft)) return false;
        if (array_key_exists('notices',$draft) || array_key_exists('mail',$draft)) {
            if (!EnrollmentCancellationWebApproval::matchesIntentDigest($draft,$row['input_hash'])) return false;
        } else {
            // Paid review without the paid execution gate has no mail snapshot.
            // Compare only for status/preview. Never authorize execution from it.
            $keys=['reason','notes','skip','choice','paid','refund','keep','hold'];
            if (count($draft)!==count($keys) || array_diff($keys,array_keys($draft))
                || !is_int($draft['paid']) || $draft['paid']<=0) return false;
            $ordered=[];
            foreach ($keys as $key) $ordered[$key]=$draft[$key];
            if (!hash_equals($row['input_hash'],hash('sha256',json_encode($ordered,JSON_THROW_ON_ERROR)))) return false;
        }
        if ($action==='status') return count($payload)===3;
        return $action==='preview' && count($payload)===4 && ($payload['reason_code']??null)==='ADMIN_CANCELLATION'
            && in_array($row['phase']??null,['PREPARING','READY','REVIEW','APPLYING'],true)
            && in_array($row['state']??null,['0','1','M'],true);
    }

    public function assertIndividualPreparation(PDO $web,array $payload,string $actor):void
    {
        if ($this->courseScoped || !$this->canPrepare($actor) || $web->inTransaction()
            || $web->query('SELECT DATABASE()')->fetchColumn()!==TransitionalBusinessRuntime::schema('web')
            || !is_int($payload['id_insc']??null)) throw new DomainException('Invalid cancellation scope');
        $q=$web->prepare('SELECT j.enrollment_id,j.request_id,j.actor,j.phase,j.input_hash,j.decision_json,
            i.TIPUS_INSC,i.`INSC CURS` AS state FROM intra_course_cancellation_2008 j
            JOIN inscripcions i ON i.ID=j.enrollment_id WHERE j.enrollment_id=? LIMIT 2');
        $q->execute([$payload['id_insc']]);
        $rows=$q->fetchAll(PDO::FETCH_ASSOC);
        if (count($rows)!==1 || !self::matchesPreparation($payload,$rows[0],$actor))
            throw new DomainException('Individual cancellation journal mismatch');
    }

    /** Read-only specialist preview precedes its own native journal. It is
     * deliberately not authorized by the ordinary journal contract. The
     * signed caller already scoped the selected ID/DNI in WEB; PAY re-reads
     * that exact ID and full family under its own lease. */
    public static function matchesSpecialistPreview(array $payload):bool
    {
        return count($payload)===2 && ($payload['action']??null)==='specialist_preview'
            && is_int($payload['id_insc']??null)&&$payload['id_insc']>0&&$payload['id_insc']<=2147483647;
    }

    public function assertIndividualSpecialistPreview(array $payload,string $actor):void
    {
        if ($this->courseScoped||!self::matchesSpecialistPreview($payload)||!$this->canPrepare($actor))
            throw new DomainException('Invalid individual specialist preview scope');
    }

    /** Only the signed individual owner may ask for the original CURS link.
     * The browser cannot supply a reason, actor, alternative source or batch. */
    public static function allowsIndividualLink(array $payload,array $roles):bool
    {
        return count($payload)===3
            && in_array($payload['action']??null,['individual_link_preview','individual_link_block'],true)
            && is_int($payload['id_insc']??null) && $payload['id_insc']>0
            && is_int($payload['idpag']??null) && $payload['idpag']>0
            && in_array('INTRANET_PAYMENT_LINK_REVOCATION_GRANTED',$roles,true)
            && !in_array('PAYMENT_CHANNEL',$roles,true);
    }

    public static function matchesIndividualBlock(array $payload,array $row,string $actor):bool
    {
        return ($payload['action']??null)==='individual_link_block'
            && ($row['phase']??null)==='BLOCKING_PAY' && ($row['state']??null)==='X'
            && (string)($row['IDPAG']??'')===(string)($payload['idpag']??null)
            && preg_match('/^[1-9][0-9]{3}-[0-9]{2}-[0-9]{2}(?: |$)/D',(string)($row['DATA_BAIXA']??''))===1
            && self::matchesPreparation(['action'=>'status','id_insc'=>$payload['id_insc']??null,
                'request_id'=>$row['request_id']??null],$row,$actor)
            && isset(json_decode($row['decision_json'],true)['mail']);
    }

    public function assertIndividualLink(PDO $web,array $payload,string $actor):void
    {
        if ($this->courseScoped || !$this->canPrepare($actor) || $web->inTransaction()
            || $web->query('SELECT DATABASE()')->fetchColumn()!==TransitionalBusinessRuntime::schema('web'))
            throw new DomainException('Invalid individual payment link scope');
        (new PaymentLinkIntranetAcl())->assertAllowed($this->intra,$actor);
        // The history is available before a journal exists. Recheck the
        // ordinary WEB source here even for a signed request from INTRA.
        $preview=$payload['action']==='individual_link_preview';
        $select=$preview?'SELECT i.ID FROM inscripcions i':'
            SELECT j.enrollment_id,j.request_id,j.actor,j.phase,j.input_hash,j.decision_json,
                i.TIPUS_INSC,i.`INSC CURS` AS state,i.IDPAG,i.DATA_BAIXA
            FROM intra_course_cancellation_2008 j JOIN inscripcions i ON i.ID=j.enrollment_id';
        $q=$web->prepare($select." WHERE i.ID=? AND i.IDPAG=? AND i.TIPUS_INSC='I' AND i.TIPUS_DESC<>4
            AND TRIM(COALESCE(i.USOC_PAYMENT_MODEL,''))=''
            AND NOT EXISTS (SELECT 1 FROM regal g WHERE g.USAT=i.ID)
            AND NOT EXISTS (SELECT 1 FROM inscripcions m WHERE m.IDPAG=i.IDPAG AND m.ID<>i.ID) LIMIT 2");
        $q->execute([$payload['id_insc'],$payload['idpag']]);
        $rows=$q->fetchAll(PDO::FETCH_ASSOC);
        if (count($rows)!==1 || (!$preview && !self::matchesIndividualBlock($payload,$rows[0],$actor)))
            throw \Prisma\Sif\Exception\SifException::conflict('Unverified withdrawal payment binding');
    }

    /** Preview/context is not an approval and must not invent an accreditor. */
    public function canPrepare(string $actor): bool
    {
        $this->assertRoute($actor,$this->courseScoped?self::COURSE:self::CANCEL,$this->catalog());
        return true;
    }

    /**
     * DEC-INTRA-FAC044-ACREDITACIO-INDISTINTA-2026-12-21-01:
     * exactly one actual accreditor with the same route permission as any
     * other editor; no department name, fixed role ID or second signature.
     * The case actor and any FAC044 grantees remain independently authorized.
     * Pure route calculation, not an authorization or grant.
     */
    public static function requiredRoutes(array $plan,bool $courseScoped=false): ?array
    {
        $actor=$plan['actor_id']??null;
        $accreditor=$plan['accredited_by']??null;
        $grants=$plan['grants']??null;
        if (!self::validActor($actor) || !self::validActor($accreditor)
            || !is_array($grants) || !array_is_list($grants) || count($grants)>200) return null;
        $route=$courseScoped?self::COURSE:self::CANCEL;
        $routes=[[$actor,$route]];
        if ($actor!==$accreditor) $routes[]=[$accreditor,$route];
        $seen=[];
        foreach ($grants as $grant) {
            if (!is_array($grant)) return null;
            $id=$grant['actor_id']??null;
            if (!self::validActor($id) || isset($seen[$id]) || !is_bool($grant['manage']??null)
                || !is_bool($grant['decide']??null) || (!$grant['manage'] && !$grant['decide'])) return null;
            $routes[]=[$id,self::REFUNDS];
            $seen[$id]=true;
        }
        return $routes;
    }

    public function __invoke(array $plan): bool
    {
        $routes=self::requiredRoutes($plan,$this->courseScoped);
        if ($routes===null) return false;
        $catalog=$this->catalog();
        foreach ($routes as [$actor,$route]) $this->assertRoute($actor,$route,$catalog);
        return true;
    }
}
