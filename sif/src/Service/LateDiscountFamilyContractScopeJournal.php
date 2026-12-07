<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Repository\SifAuditEventRepository;

/** A source attachment, not approval of a discount or an economic settlement. */
final class LateDiscountFamilyContractScopeJournal
{
    public function preview(\PDO $db,array $intake):array
    {
        return (new LateDiscountFamilyContractScopeReader())->inspect($db,$intake);
    }

    public function capture(\PDO $db,array $actor,array $roles,array $intake,string $expectedHash):array
    {
        LateDiscountFamilyData::transaction($db);
        LateDiscountFamilyData::hash($expectedHash);
        (new LateDiscountPostpaymentCaseAccess($roles,'UC090_AUTHORIZE_PRICE'))->allowed(
            $db,(string)($actor['actor_id']??''),(array)($actor['roles']??[]),$intake);
        $quote=$this->preview($db,$intake);
        if(!hash_equals($quote['original_quote_hash'],$expectedHash))throw new \DomainException('UC090 family contractual source changed before capture.');
        $stored=$this->row($db,$intake['request_id']);
        if($stored!==null){
            $frozen=$this->decode($stored,$intake);
            if(!hash_equals($frozen['original_quote_hash'],$expectedHash))throw new \DomainException('UC090 frozen family scope cannot be replaced.');
            return $this->response($frozen,true);
        }
        // Do not replace a price previously authorized against the old
        // single-invoice quote. A replay must retain its original authority.
        if(LateDiscountFamilyData::one($db,
            'SELECT REQUEST_ID FROM uc090_postpayment_price_authority WHERE REQUEST_ID=? LIMIT 2 FOR UPDATE',[$intake['request_id']])!==null){
            throw new \DomainException('UC090 existing price authority requires its original scope; no implicit family backfill.');
        }
        $json=LateDiscountFamilyData::json($quote);
        LateDiscountFamilyData::write($db,'INSERT INTO uc090_family_contract_scope '
            .'(REQUEST_ID,ID_INSC,INTAKE_SOURCE_HASH,ORIGINAL_QUOTE_HASH,SCOPE_JSON,SCOPE_HASH,CAPTURED_BY) VALUES (?,?,?,?,?,?,?)',[
                $intake['request_id'],$intake['id_insc'],$intake['source_fingerprint'],$quote['original_quote_hash'],$json,hash('sha256',$json),$actor['actor_id']]);
        (new SifAuditEventRepository())->append($db,[
            'request_id'=>$intake['request_id'],'correlation_id'=>$intake['request_id'],
            'action'=>'UC090_FAMILY_CONTRACT_CAPTURED','result'=>'SUCCEEDED','resource_type'=>'COMMERCIAL_REQUEST','resource_id'=>$intake['request_id'],
            'source_environment'=>'DEVELOPMENT','source_channel'=>'INTERNAL_API','actor_type'=>'INTERNAL_USER',
            'actor_id'=>$actor['actor_id'],'actor_role'=>array_values(array_intersect($actor['roles'],$roles))[0],
            'reason_code'=>'COMPLETE_CONTRACT_NOT_RECEIPT','after_hash'=>$quote['original_quote_hash'],
            'changeset'=>['id_insc'=>$intake['id_insc'],'before_net_cents'=>$quote['before_net_cents'],
                'invoice_count'=>count($quote['family_source']['invoices']),'unbilled_net_cents'=>$quote['family_source']['unbilled_net_cents']]]);
        return $this->response($quote,false);
    }

    /** Only called when family runtime is explicitly enabled. No legacy fallback. */
    public function findCurrentQuote(\PDO $db,array $intake):?array
    {
        LateDiscountFamilyData::transaction($db);
        $row=$this->row($db,$intake['request_id']);
        if($row===null)return null;
        $frozen=$this->decode($row,$intake);
        $current=$this->preview($db,$intake);
        if(!hash_equals($frozen['original_quote_hash'],$current['original_quote_hash'])){
            throw new \DomainException('UC090 family fiscal/commercial coverage changed; re-review instead of repricing from a partial invoice.');
        }
        return $frozen;
    }

    public function readFrozen(\PDO $db,array $intake):array
    {
        LateDiscountFamilyData::transaction($db);
        $row=$this->row($db,$intake['request_id']);
        if($row===null)throw new \DomainException('UC090 no frozen family contract source exists.');
        return $this->decode($row,$intake);
    }

    private function row(\PDO $db,string $request):?array
    {
        return LateDiscountFamilyData::one($db,'SELECT REQUEST_ID,ID_INSC,INTAKE_SOURCE_HASH,ORIGINAL_QUOTE_HASH,SCOPE_JSON,SCOPE_HASH,CAPTURED_BY '
            .'FROM uc090_family_contract_scope WHERE REQUEST_ID=? LIMIT 2 FOR UPDATE',[$request]);
    }

    private function decode(array $row,array $intake):array
    {
        if(($row['REQUEST_ID']??null)!==$intake['request_id']||(string)($row['ID_INSC']??'')!==(string)$intake['id_insc']
            ||($row['INTAKE_SOURCE_HASH']??null)!==$intake['source_fingerprint']||!is_string($row['SCOPE_JSON']??null)
            ||!hash_equals(LateDiscountFamilyData::hash($row['SCOPE_HASH']??null),hash('sha256',$row['SCOPE_JSON'])))throw new \DomainException('UC090 family scope binding or custody hash invalid.');
        $quote=LateDiscountFamilyData::decode($row['SCOPE_JSON']);
        $source=$quote['family_source']??null;
        if(!is_array($source)||($source['version']??null)!=='UC090_FAMILY_CONTRACT_V1'
            ||($source['intake_request_id']??null)!==$intake['request_id']||($source['id_insc']??null)!==$intake['id_insc']
            ||($source['intake_source_hash']??null)!==$intake['source_fingerprint']
            ||($source['anchor_uuid_payment']??null)!==$intake['uuid_payment']
            ||($source['idpag']??null)!==$intake['idpag']
            ||($quote['id_insc']??null)!==$intake['id_insc']
            ||($quote['intake_source_hash']??null)!==$intake['source_fingerprint']
            ||($quote['line_ref']??null)!=='UC090.FAMILY.'.substr(hash('sha256',$intake['request_id'].'|'.$intake['id_insc']),0,48)
            ||($quote['invoice_uuid']??null)!==null||($quote['invoice_line_id']??null)!==null
            ||($quote['status']??null)!=='ORIGINAL_PRICE_FROZEN_ONLY'||($quote['after_net_cents']??null)!==null
            ||($quote['financial_effect_authorized']??null)!==false||($quote['fiscal_effect_authorized']??null)!==false
            ||!is_int($quote['before_net_cents']??null)||$quote['before_net_cents']<1
            ||$quote['before_net_cents']!==($source['contract_net_cents']??null)
            ||($quote['original_quote_hash']??null)!==$row['ORIGINAL_QUOTE_HASH']
            ||!hash_equals($row['ORIGINAL_QUOTE_HASH'],LateDiscountFamilyData::digest($source)))throw new \DomainException('UC090 frozen family contract is inconsistent.');
        return $quote;
    }

    public function response(array $quote,bool $reused):array
    {
        return ['status'=>'FAMILY_CONTRACT_CAPTURED','reused'=>$reused,'id_insc'=>$quote['id_insc'],
            'request_id'=>$quote['family_source']['intake_request_id'],'before_net_cents'=>$quote['before_net_cents'],
            'original_quote_hash'=>$quote['original_quote_hash'],'invoice_count'=>count($quote['family_source']['invoices']),
            'covered_net_cents'=>$quote['family_source']['covered_net_cents'],
            'unbilled_net_cents'=>$quote['family_source']['unbilled_net_cents'],
            'commercial_approval_granted'=>false,'fiscal_effect_authorized'=>false,'financial_effect_authorized'=>false];
    }
}
