<?php
declare(strict_types=1);
namespace Prisma\Sif\Service;

use Prisma\Sif\Contract\FactRelationMaintenanceStore;
use Prisma\Sif\Exception\SifException;

final class FactRelationMaintenanceService
{
    public function __construct(private FactRelationMaintenanceStore $store, private array $readRoles, private array $writeRoles) {}

    public function handle(array $actor, array $payload): array
    {
        $action=$payload['action']??null;
        if (!in_array($action,['view','preview','confirm','history'],true)) throw SifException::validation('UC044_ACTION_INVALID');
        $role=$this->authorize($actor,$action==='confirm');
        $uuid=FactRelationMaintenancePolicy::uuid($payload['uuid_factura']??null);
        if ($action==='history') {
            $cursor=isset($payload['before_item'])?FactRelationMaintenancePolicy::uuid($payload['before_item']):null;
            $history=$this->store->history($uuid,$cursor);
            return ['ok'=>true,'history'=>$history['items'],'next_cursor'=>$history['next_cursor']];
        }
        if ($action==='view') return ['ok'=>true,'snapshot'=>$this->store->snapshot($uuid),
            'fiscal_mutation_authorized'=>false,'payment_authorized'=>false,'individual_invoice_access_authorized'=>false];
        $link=FactRelationMaintenancePolicy::id($payload['link_id']??null);
        $operation=$payload['operation']??null;
        if (!is_string($operation) || !in_array($operation,['MARK_REVIEW','VERIFY_LINK','REPAIR_GROUP'],true)) {
            throw SifException::validation('UC044_OPERATION_INVALID');
        }
        $target=isset($payload['target_group'])?FactRelationMaintenancePolicy::id($payload['target_group']):null;
        $policy=new FactRelationMaintenancePolicy();
        if ($action==='preview') return ['ok'=>true,'preview'=>$policy->plan($this->store->snapshot($uuid),$link,$operation,$target)];
        if (($payload['confirmed']??null)!==true) throw SifException::validation('UC044_CONFIRMATION_REQUIRED');
        $reason=$payload['reason']??null;
        $key=$payload['idempotency_key']??null;
        $correlation=$payload['correlation_id']??null;
        $fingerprint=$payload['expected_fingerprint']??null;
        if (!is_string($reason) || preg_match('/^[A-Z][A-Z0-9_]{2,79}$/D',$reason)!==1
            || !is_string($key) || preg_match('/^[A-Za-z0-9_.:-]{8,120}$/D',$key)!==1
            || !is_string($correlation) || preg_match('/^[A-Za-z0-9_.:-]{8,120}$/D',$correlation)!==1
            || !is_string($fingerprint) || preg_match('/^[a-f0-9]{64}$/D',$fingerprint)!==1) {
            throw SifException::validation('UC044_INTENT_INVALID');
        }
        // Actor identity is signed server context; never accept actor/role from the payload.
        $intent=['version'=>FactRelationMaintenancePolicy::VERSION,'actor_id'=>$actor['actor_id'],'actor_role'=>$role,
            'request_id'=>$actor['request_id'],'uuid_factura'=>$uuid,'link_id'=>$link,'operation'=>$operation,
            'target_group'=>$target,'expected_fingerprint'=>$fingerprint,'reason'=>$reason,
            'idempotency_key'=>$key,'correlation_id'=>$correlation];
        $material=$intent;
        unset($material['request_id'],$material['actor_role']); // new signed request on HTTP replay
        $intent['input_hash']=FactRelationMaintenancePolicy::hash($material);
        $command=$this->store->prepare($intent);
        return $this->store->execute($command,static function(array $snapshot) use($policy,$link,$operation,$target,$fingerprint): array {
            $plan=$policy->plan($snapshot,$link,$operation,$target);
            if (!hash_equals($fingerprint,$plan['fingerprint'])) throw SifException::conflict('UC044_PREVIEW_STALE');
            return $plan;
        });
    }

    private function authorize(array $actor, bool $write): string
    {
        foreach (['actor_id','request_id'] as $field) {
            if (!isset($actor[$field]) || !is_string($actor[$field]) || trim($actor[$field])==='' || strlen($actor[$field])>120) {
                throw SifException::forbidden('UC044_AUTHENTICATED_ACTOR_REQUIRED');
            }
        }
        $allowed=$write?$this->writeRoles:array_merge($this->readRoles,$this->writeRoles);
        foreach (is_array($actor['roles']??null)?$actor['roles']:[] as $role) {
            if (is_string($role) && strlen($role)<=80 && in_array(strtoupper($role),$allowed,true)) return strtoupper($role);
        }
        throw SifException::forbidden('UC044_ROLE_DENIED');
    }
}
