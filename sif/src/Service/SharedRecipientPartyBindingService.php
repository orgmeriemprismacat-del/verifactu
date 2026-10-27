<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Aeat\FiscalSnapshotFactory;
use Prisma\Sif\Domain\DecimalAmount;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\CommercialOperationPartyRepository;
use Prisma\Sif\Repository\SharedRecipientScopeRepository;

/**
 * Persists the fiscal recipient confirmed in an authenticated checkout for
 * exactly the selected commercial lines. Does not change the academic
 * participant, declared payer, price, invoice, bank intent or payment.
 *
 * The owning checkout service validates its signed source scope and consent
 * before calling this SIF-only transactional boundary. A later confirmation
 * cannot move an enrollment to another fiscal recipient; issued snapshots and
 * the first binding remain immutable. Each new intent freezes its own complete
 * confirmed billing data, including subsequent postal/contact corrections.
 */
final class SharedRecipientPartyBindingService
{
    public function __construct(private ?SharedRecipientScopeRepository $scopes = null)
    {
        $this->scopes ??= new SharedRecipientScopeRepository();
    }

    public function bindLocked(
        PDO $db,
        string $uuidOperation,
        int $idpag,
        array $selectedIds,
        array $billing,
        string $consentSha256
    ): array {
        if (!$db->inTransaction() || preg_match('/^[a-f0-9]{64}$/D', $consentSha256) !== 1
            || !array_is_list($selectedIds) || $selectedIds === [] || count($selectedIds) > 500) {
            throw SifException::validation('Recipient binding needs exact checkout consent and selected enrollments');
        }
        FiscalSnapshotFactory::assertCompleteRecipientBeforeRegistration(['type'=>'F1','billing'=>$billing]);
        $identifier = FiscalRecipientIdentificationBoundary::toAeatIdentifier($billing);
        if (!isset($identifier['NIF'])) {
            throw SifException::conflict('Recipient-scoped checkout requires a classified national fiscal recipient');
        }
        $recipientKey = 'NIF:' . $identifier['NIF'];
        $partyKey = 'fiscal-inscription-nif:' . substr(hash('sha256', $recipientKey), 0, 32);
        $set=[];
        foreach($selectedIds as $id) {
            if(!is_int($id)||$id<=0||isset($set[$id]))throw SifException::validation('Invalid or duplicate recipient binding enrollment');
            $set[$id]=true;
        }
        $scope=$this->scopes->lockScope($db,$uuidOperation,$idpag);
        $selected=[];$sum=0;
        foreach($scope['lines'] as $line)if(isset($set[$line['id_insc']])) {
            if($line['recipient_key']!==null&&$line['recipient_key']!==$recipientKey) {
                throw SifException::conflict('Confirmed enrollment already belongs to another fiscal recipient');
            }
            if($line['pending_amount']==='0.00')throw SifException::conflict('Selected enrollment is already fully paid');
            $selected[$line['uuid_line']]=$line;
            $sum+=DecimalAmount::cents($line['net_amount']);
        }
        if(count($selected)!==count($set))throw SifException::conflict('Recipient binding contains an enrollment outside its signed family');
        $existing=null;
        foreach($scope['parties'] as $party)if($party['PARTY_KEY']===$partyKey&&$party['PARTY_ROLE']==='BILLING_RECIPIENT') {
            if($existing!==null)throw SifException::conflict('Recipient binding has duplicate fiscal parties');
            $existing=$party;
        }
        if($existing!==null) {
            if(($existing['NIF_CIF']??null)!==$identifier['NIF'])throw SifException::conflict('Recipient party key has conflicting fiscal identity');
        } else {
            (new CommercialOperationPartyRepository())->insert($db,[
                'uuid_operation'=>$uuidOperation,'party_key'=>$partyKey,'party_role'=>'BILLING_RECIPIENT',
                'legacy_person_id'=>null,'nif_cif'=>$identifier['NIF'],'nom_rao'=>$billing['name'],
                'email'=>isset($billing['email'])&&$billing['email']!==''?$billing['email']:null,
                'product_code'=>$scope['operation']['PRODUCT_CODE']??null,'product_edition'=>null,
                'line_amount'=>DecimalAmount::format($sum),
                'snapshot_json'=>json_encode(['source'=>'UC088_AUTHENTICATED_CHECKOUT','billing'=>$billing,
                    'confirmed_scope_hash'=>$consentSha256,'recipient_key'=>$recipientKey],
                    JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR),
            ]);
        }
        $bindings=[];
        foreach($scope['bindings'] as $binding)$bindings[$binding['UUID_LINE']]=$binding;
        $insert=$db->prepare("INSERT INTO commercial_operation_line_recipient
            (UUID_LINE,UUID_OPERATION,PARTY_KEY,PARTY_ROLE,CONSENT_SHA256)
            VALUES (?,?,?,'BILLING_RECIPIENT',?)");
        foreach($selected as $uuid=>$line) {
            if(isset($bindings[$uuid])) {
                $binding=$bindings[$uuid];
                if($binding['UUID_OPERATION']!==$uuidOperation||$binding['PARTY_KEY']!==$partyKey
                    ||$binding['PARTY_ROLE']!=='BILLING_RECIPIENT') {
                    throw SifException::conflict('Concurrent recipient binding differs from confirmed enrollment');
                }
                continue;
            }
            // The locked operation serializes bindings and bank requests. The
            // primary key on UUID_LINE is the final cross-caller CAS boundary;
            // a conflicting INSERT is never treated as a successful replay.
            $insert->execute([$uuid,$uuidOperation,$partyKey,$consentSha256]);
        }
        $result=$this->scopes->lockScope($db,$uuidOperation,$idpag);
        $result['bound_recipient_key']=$recipientKey;
        $result['bound_selected_ids']=array_keys($set);
        sort($result['bound_selected_ids'],SORT_NUMERIC);
        return $result;
    }
}
