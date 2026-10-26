<?php
declare(strict_types=1);
namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\PackRecipientLockedHistoryRepository;

/** Internal signed-PAY consumer. It never starts/commits its caller's transaction. */
final class PackRecipientCheckoutBinding
{
    /** MySQL JSON reorders object keys; preserve values, types and list order. */
    public static function canonical(mixed $value): mixed
    {
        if (!is_array($value)) return $value;
        if (!array_is_list($value)) ksort($value, SORT_STRING);
        foreach ($value as $key => $item) $value[$key] = self::canonical($item);
        return $value;
    }

    public static function normalize(array $snapshot, array $confirmation, int $idpag, int $packId, string $amount): array
    {
        $base = $confirmation; unset($base['recipient_payment_scope']);
        $normal = PackBillingConfirmationPolicy::normalize($base, $snapshot, $idpag, $packId, $amount);
        if (($normal['billing']['id_type'] ?? 'NIF') !== 'NIF') {
            throw SifException::conflict('UC088 receipt requires a supported fiscal identification');
        }
        $ids = $confirmation['recipient_payment_scope']['inscription_ids'] ?? null;
        if (!is_array($ids) || !array_is_list($ids) || $ids === [] || count($ids)>500) {
            throw SifException::validation('UC088 receipt requires selected enrollments');
        }
        $unique=[];
        foreach($ids as $id) {
            if (!is_int($id) || $id<=0 || isset($unique[$id]) || !in_array($id,$normal['pack_scope']['inscription_ids'],true)) {
                throw SifException::validation('UC088 selected enrollment is foreign or duplicated');
            }
            $unique[$id]=true;
        }
        $sorted=array_keys($unique); sort($sorted,SORT_NUMERIC);
        if (($snapshot['uc088_selection'] ?? null) !== $sorted) throw SifException::conflict('UC088 selection differs from nonce-bound PACK snapshot');
        $key='NIF:'.$normal['billing']['nif'];
        $expected=['idpag'=>$idpag,'pack_id'=>$packId,'recipient_key'=>$key,'receipt_amount'=>$amount,
            'inscription_ids'=>$sorted,'snapshot_sha256'=>$normal['pack_scope']['snapshot_sha256']];
        if($confirmation['recipient_payment_scope']!==$expected) throw SifException::conflict('UC088 checkout selection changed after confirmation');
        return $normal+['recipient_payment_scope'=>$expected];
    }

    public function bindLocked(PDO $db,string $operation,int $idpag,array $confirmation): void
    {
        $history=(new PackRecipientLockedHistoryRepository())->lockHistory($db,$operation,$idpag);
        PackRecipientCommercialPartyReferenceGuard::assertComplete($operation,$history['lines'],$history['parties']);
        $billing=$confirmation['billing']; $key='NIF:'.$billing['nif'];
        $selected=$confirmation['recipient_payment_scope']['inscription_ids'];
        $partyKey='fiscal-inscription-nif:'.substr(hash('sha256',$key),0,32);
        $parties=[];$existing=null;
        foreach($history['parties'] as $party) {
            $parties[$party['PARTY_KEY']]=$party;
            if($party['PARTY_KEY']===$partyKey) $existing=$party;
        }
        if($existing!==null && ($existing['PARTY_ROLE']!=='BILLING_RECIPIENT'
            || $existing['NIF_CIF']!==$billing['nif'] || $existing['NOM_RAO']!==$billing['name']
            || $existing['EMAIL']!==$billing['email'])) throw SifException::conflict('UC088 frozen recipient identity differs');
        $invoiceKeys=[];
        foreach($history['invoices'] as $invoice) $invoiceKeys[$invoice['UUID_FACTURA']]='NIF:'.strtoupper((string)preg_replace('/[\s.\-]/u','',$invoice['BILLING_NIF_CIF']));
        $toBind=[];$found=[];
        foreach($history['lines'] as $line) {
            $source=json_decode($line['SNAPSHOT_JSON'],true,32,JSON_THROW_ON_ERROR);$id=$source['source_id'];
            if(!in_array($id,$selected,true))continue;
            $found[]=$id; $party=$parties[$line['PARTICIPANT_PARTY_KEY']];
            if($party['PARTY_ROLE']==='BILLING_RECIPIENT' && $party['NIF_CIF']!==$billing['nif']) {
                throw SifException::conflict('UC088 cannot replace an enrollment fiscal recipient');
            }
            foreach($history['invoice_lines'] as $fiscal) {
                if($fiscal['SOURCE_TYPE']==='INSCRIPCIO' && (string)$fiscal['SOURCE_ID']===(string)$id
                    && ($invoiceKeys[$fiscal['UUID_FACTURA']]??null)!==$key) {
                    throw SifException::conflict('UC088 existing invoice belongs to another recipient');
                }
                if($fiscal['SOURCE_TYPE']==='INSCRIPCIO' && (string)$fiscal['SOURCE_ID']===(string)$id){
                    $q=$db->prepare('SELECT BILLING_NOM_RAO AS NOM_RAO, BILLING_NIF_CIF AS NIF_CIF FROM factura WHERE UUID_FACTURA=? FOR UPDATE');
                    $q->execute([$fiscal['UUID_FACTURA']]);$frozen=$q->fetch(PDO::FETCH_ASSOC);
                    if(!is_array($frozen))throw SifException::conflict('UC088 existing invoice recipient is missing');
                    (new SharedCheckoutFiscalRecipientPreflightGuard())->assertCompatible($frozen,$billing,$key);
                }
            }
            if($line['PARTICIPANT_PARTY_KEY']!==$partyKey)$toBind[]=$line;
        }
        sort($found,SORT_NUMERIC);
        if($found!==$selected)throw SifException::conflict('UC088 selection differs from locked family');
        if($existing===null) $this->execute($db,'INSERT INTO commercial_operation_party
            (UUID_OPERATION,PARTY_KEY,PARTY_ROLE,NIF_CIF,NOM_RAO,EMAIL,SNAPSHOT_JSON) VALUES (?,?,?,?,?,?,?)',
            [$operation,$partyKey,'BILLING_RECIPIENT',$billing['nif'],$billing['name'],$billing['email'],
             json_encode(['source'=>'PAY_CHECKOUT_CONFIRMED','confirmation'=>$confirmation],JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR)]);
        foreach($toBind as $line) {
            if($this->execute($db,'UPDATE commercial_operation_line SET PARTICIPANT_PARTY_KEY=?
                WHERE UUID_OPERATION=? AND UUID_LINE=? AND PARTICIPANT_PARTY_KEY=?',
                [$partyKey,$operation,$line['UUID_LINE'],$line['PARTICIPANT_PARTY_KEY']])!==1) {
                throw SifException::conflict('UC088 locked recipient binding changed');
            }
        }
    }
    private function execute(PDO $db,string $sql,array $params):int
    {
        $q=$db->prepare($sql);if($q===false||!$q->execute($params))throw SifException::unavailable('UC088 binding persistence unavailable');
        return $q->rowCount();
    }
}
