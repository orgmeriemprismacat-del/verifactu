<?php
declare(strict_types=1);
namespace Prisma\Intranet\Uc130;
require_once __DIR__.'/Domain.php';

/** Immutable commercial proposal for an economic owner. This never authorizes
 * a charge. All group/member and recipient inputs must be server-resolved. */
final class CommercialPaymentSnapshot
{
    public const CONTRACT = 'UC130-PAYMENT-SNAPSHOT-V1';

    public static function build(array $group, array $selectedIds, array $bindings): array
    {
        $groupId=CommercialValue::text($group['group_id']??null,36);
        if (!preg_match('/^[a-f0-9-]{36}$/D',$groupId)) throw new Uc130Error('UC130_HANDOFF_GROUP_INVALID');
        $version=CommercialValue::integer($group['commercial_version']??null,1);
        $company=CommercialValue::text($group['company_reference']??null);
        $ids=CommercialValue::ids($selectedIds);
        $members=$group['members']??null;
        if (!is_array($members)||!array_is_list($members)||$members===[]||count($members)>200)
            throw new Uc130Error('UC130_HANDOFF_MEMBERS_INVALID');
        $byId=[];
        foreach ($members as $line) {
            if (!is_array($line)||!is_int($line['id_insc']??null)||isset($byId[$line['id_insc']])) throw new Uc130Error('UC130_HANDOFF_MEMBERS_INVALID');
            $byId[$line['id_insc']]=$line;
        }
        $recipient=null;$lines=[];$total=0;
        foreach ($ids as $id) {
            if (!isset($byId[$id])) throw new Uc130Error('UC130_HANDOFF_MEMBER_NOT_EFFECTIVE',409);
            $binding=self::binding($bindings[$id]??null);
            if ($recipient!==null&&$binding!==$recipient) throw new Uc130Error('UC130_HANDOFF_MULTIPLE_RECIPIENTS',422);
            $recipient=$binding;$line=$byId[$id];
            $cents=CommercialValue::integer($line['commercial_cents']??$line['current_cents']??null);
            $total+=$cents;
            $frozen=['id_insc'=>$id,'commercial_cents'=>$cents,
                'course_edition'=>CommercialValue::text($line['course_edition']??null,120),
                'source_reference'=>CommercialValue::text($line['source_reference']??null),
                'tariff_version'=>CommercialValue::text($line['tariff_version']??null),
                'price_basis'=>$line['price_basis']??null,
                'origin_idpag_reference'=>$line['origin_idpag_reference']??null];
            if (!in_array($frozen['price_basis'],['tariff','agreed'],true)) throw new Uc130Error('UC130_HANDOFF_PRICE_BASIS');
            if ($frozen['origin_idpag_reference']!==null) CommercialValue::text($frozen['origin_idpag_reference']);
            if ($frozen['price_basis']==='agreed') {
                $a=$line['agreement']??null;
                if (!is_array($a)) throw new Uc130Error('UC130_HANDOFF_AGREEMENT_INVALID');
                $a=CommercialValue::agreement($a,CommercialValue::text($a['actor']??null,120));
                if ($a['cents']!==$cents) throw new Uc130Error('UC130_HANDOFF_AGREEMENT_INVALID');
                $frozen['agreement']=$a;
            }
            $lines[]=$frozen;
        }
        if ($total<=0) throw new Uc130Error('UC130_HANDOFF_ZERO_AMOUNT');
        $snapshot=['contract_version'=>self::CONTRACT,'group_id'=>$groupId,'commercial_version'=>$version,
            'company_reference'=>$company,'recipient'=>$recipient,'enrollment_ids'=>$ids,
            'lines'=>$lines,'total_cents'=>$total];
        return ['snapshot'=>$snapshot,'payload_hash'=>CommercialValue::hash($snapshot),'total_cents'=>$total];
    }

    /**
     * Revalidate a previously frozen recipient against CURRENT persisted SIF
     * identity evidence before exposing it for a new economic-owner handoff.
     * No address, NIF or payer details may come from the browser.
     *
     * This check does not make an export a payment authorization; the economic
     * owner must still verify the full commercial snapshot, version and amount.
     *
     * @param array<int,array<string,mixed>> $freshBindings authoritative per-ID bindings
     */
    public static function assertFreshRecipient(array $frozen, array $freshBindings): void
    {
        $ids=CommercialValue::ids($frozen['enrollment_ids']??null);
        $recipient=self::binding($frozen['recipient']??null);
        if (count($freshBindings)!==count($ids)) {
            throw new Uc130Error('UC130_HANDOFF_RECEIVER_UNCONFIRMED',503);
        }
        foreach ($ids as $id) {
            if (!array_key_exists($id,$freshBindings)) {
                throw new Uc130Error('UC130_HANDOFF_RECEIVER_UNCONFIRMED',503);
            }
            $current=self::binding($freshBindings[$id]);
            if ($current!==$recipient) {
                throw new Uc130Error('UC130_HANDOFF_RECEIVER_CHANGED',409);
            }
        }
    }

    /** Derive receiver evidence only from persisted owner fiscal confirmations.
     * A company CIF is deliberately not a substitute for confirmed PAY billing.
     * This is read-only scope evidence, not current payment authorization. */
    public static function resolveBindings(\PDO $sif, array $selectedIds): array
    {
        $ids=CommercialValue::ids($selectedIds);$bindings=[];
        $sql="SELECT UUID_INTENT, SNAPSHOT_JSON, CREATED_AT FROM redsys_payment_intent
            WHERE STATUS IN ('PENDING','CONFIRMED') AND SOURCE_TYPE IN ('CURS','CURS_PAYMENT','USOC_ALUMNE','GRUP','PACK')
            AND (SOURCE_ID = ? OR SOURCE_ID LIKE CONCAT('ID_INSC:', ?, '|IDPAG:%')
              OR JSON_CONTAINS(JSON_EXTRACT(SNAPSHOT_JSON, '$.items[*].inscription.ID'), CAST(? AS JSON)) = 1
              OR JSON_CONTAINS(JSON_EXTRACT(SNAPSHOT_JSON, '$.items[*].inscription.ID'), CAST(? AS JSON)) = 1)
            ORDER BY CREATED_AT DESC, UUID_INTENT DESC LIMIT 201";
        foreach ($ids as $id) {
            $q=$sif->prepare($sql);$q->execute([(string)$id,(string)$id,(string)$id,json_encode((string)$id,JSON_THROW_ON_ERROR)]);
            $rows=$q->fetchAll(\PDO::FETCH_ASSOC);
            if (count($rows)>200) throw new Uc130Error('UC130_HANDOFF_RECEIVER_AMBIGUOUS',409);
            foreach ($rows as $row) {
                try {
                    $snapshot=self::decodeOwner($row['SNAPSHOT_JSON']??null);
                    if (!isset(self::ownerLines($snapshot)[$id])) continue;
                    $binding=self::ownerBinding($snapshot);
                } catch (Uc130Error) { continue; }
                // Different valid recipients cannot be guessed from recency.
                if (isset($bindings[$id])&&$bindings[$id]['identity_hash']!==$binding['identity_hash'])
                    throw new Uc130Error('UC130_HANDOFF_RECEIVER_AMBIGUOUS',409);
                $bindings[$id]??=$binding;
            }
            if (!isset($bindings[$id])) throw new Uc130Error('UC130_HANDOFF_RECEIVER_UNCONFIRMED',503);
        }
        return $bindings;
    }

    /** Verify an ACTUAL PDO-fetched owner intent row, never a browser receipt. */
    public static function verifyOwnerIntent(array $snapshot, array $intent): array
    {
        if (($snapshot['contract_version']??null)!==self::CONTRACT) throw new Uc130Error('UC130_HANDOFF_CONTRACT_INVALID');
        $uuid=CommercialValue::text($intent['UUID_INTENT']??null,36);
        if (!in_array($intent['SOURCE_TYPE']??null,['CURS','CURS_PAYMENT','USOC_ALUMNE','GRUP','PACK'],true)
            || !in_array($intent['STATUS']??null,['PENDING','CONFIRMED'],true)
            || ($intent['CURRENCY']??null)!=='EUR') throw new Uc130Error('UC130_HANDOFF_OWNER_INTENT_INVALID',409);
        $owner=self::decodeOwner($intent['SNAPSHOT_JSON']??null);
        if (in_array($intent['SOURCE_TYPE'],['CURS','CURS_PAYMENT','USOC_ALUMNE'],true)
            && (!is_array($owner['inscription']??null)||array_key_exists('items',$owner)))
            throw new Uc130Error('UC130_HANDOFF_OWNER_SCOPE_MISMATCH',409);
        if (self::ownerBinding($owner)!==self::binding($snapshot['recipient']??null))
            throw new Uc130Error('UC130_HANDOFF_RECIPIENT_CHANGED',409);
        $ownerLines=self::ownerLines($owner);$actual=array_keys($ownerLines);sort($actual,SORT_NUMERIC);
        $ids=CommercialValue::ids($snapshot['enrollment_ids']??null);
        if ($actual!==$ids) throw new Uc130Error('UC130_HANDOFF_OWNER_SCOPE_MISMATCH',409);
        if (in_array($intent['SOURCE_TYPE'],['CURS','USOC_ALUMNE'],true)
            && (count($ids)!==1||(string)($intent['SOURCE_ID']??'')!==(string)$ids[0]))
            throw new Uc130Error('UC130_HANDOFF_OWNER_SCOPE_MISMATCH',409);
        if ($intent['SOURCE_TYPE']==='CURS_PAYMENT'
            && (count($ids)!==1||!preg_match('/^ID_INSC:'.preg_quote((string)$ids[0],'/').'\|IDPAG:[1-9][0-9]*(?:\|PAID_BEFORE:[0-9]+)?$/D',(string)($intent['SOURCE_ID']??''))))
            throw new Uc130Error('UC130_HANDOFF_OWNER_SCOPE_MISMATCH',409);
        if (in_array($intent['SOURCE_TYPE'],['GRUP','PACK'],true)) {
            $scope=$owner[$intent['SOURCE_TYPE']==='GRUP'?'confirmed_group_scope':'confirmed_pack_scope']??null;
            if (!is_array($scope)||($scope['inscription_ids']??null)!==$ids
                || !is_int($scope['idpag']??null)||$scope['idpag']<1
                || (string)$scope['idpag']!==(string)($intent['IDPAG']??'')
                || self::decimal($scope['amount']??null)!==self::decimal($intent['EXPECTED_AMOUNT']??null))
                throw new Uc130Error('UC130_HANDOFF_OWNER_SCOPE_MISMATCH',409);
        }
        foreach ($snapshot['lines']??[] as $line) {
            if (!is_array($line)||!isset($ownerLines[$line['id_insc']??0])
                || $ownerLines[$line['id_insc']]!==($line['commercial_cents']??null))
                throw new Uc130Error('UC130_HANDOFF_OWNER_PRICE_MISMATCH',409);
        }
        if (count($snapshot['lines']??[])!==count($ids)) throw new Uc130Error('UC130_HANDOFF_OWNER_SCOPE_MISMATCH',409);
        self::verifyOwnerLineage($snapshot,$owner,$intent);
        $editionProof=self::verifyOwnerEdition($snapshot,$owner);
        $total=array_sum($ownerLines);
        if ($total!==($snapshot['total_cents']??null)) throw new Uc130Error('UC130_HANDOFF_OWNER_PRICE_MISMATCH',409);
        $amount=self::decimal($intent['EXPECTED_AMOUNT']??null);
        $payment=$owner['payment']??null;
        if (!is_array($payment)||self::decimal($payment['amount']??null)!==$amount||$amount<=0||$amount>$total)
            throw new Uc130Error('UC130_HANDOFF_OWNER_AMOUNT_INVALID',409);
        foreach (['IMPORT','import','import_pagament','current_amount'] as $key) {
            if (array_key_exists($key,$payment)&&self::decimal($payment[$key])!==$amount)
                throw new Uc130Error('UC130_HANDOFF_OWNER_AMOUNT_INVALID',409);
        }
        foreach (['total','TOTAL','contract_total'] as $key) {
            if (array_key_exists($key,$payment)&&self::decimal($payment[$key])!==$total)
                throw new Uc130Error('UC130_HANDOFF_OWNER_AMOUNT_INVALID',409);
        }
        $order=CommercialValue::text($intent['DS_ORDER']??null,40);
        return ['owner_intent_uuid'=>$uuid,'owner_snapshot_hash'=>CommercialValue::hash($owner),
            'owner_contract_cents'=>$total,'owner_requested_cents'=>$amount,'owner_status'=>$intent['STATUS'],
            'owner_order_hash'=>hash('sha256',$order),'payload_hash'=>CommercialValue::hash($snapshot),
            'edition_proof'=>$editionProof,'commercial_snapshot_consumed'=>$editionProof==='UC130_FROZEN_METADATA',
            'owner_snapshot_verified'=>true,'payment_authorized'=>false];
    }

    private static function binding(mixed $binding): array
    {
        if (!is_array($binding)) throw new Uc130Error('UC130_HANDOFF_RECEIVER_UNCONFIRMED',503);
        $reference=CommercialValue::text($binding['recipient_reference']??null);
        $version=CommercialValue::text($binding['recipient_version']??null);
        $identity=CommercialValue::text($binding['identity_hash']??null);
        if (!preg_match('/^[a-f0-9]{64}$/D',$version)||!preg_match('/^[a-f0-9]{64}$/D',$identity))
            throw new Uc130Error('UC130_HANDOFF_RECEIVER_UNCONFIRMED',503);
        return ['recipient_reference'=>$reference,'recipient_version'=>$version,'identity_hash'=>$identity];
    }
    private static function ownerBinding(array $owner): array
    {
        $billing=$owner['confirmed_billing']??null;$payer=$owner['declared_payer']??null;
        if (!is_array($billing)||!is_array($payer)||!is_string($owner['billing_confirmed_at']??null)
            || !preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$/D',$owner['billing_confirmed_at']))
            throw new Uc130Error('UC130_HANDOFF_RECEIVER_UNCONFIRMED',503);
        foreach (['name','nif','address','cp','city','country','email'] as $key)
            CommercialValue::text($billing[$key]??null,500);
        if (($payer['source']??null)!=='PAY_CHECKOUT_DECLARED') throw new Uc130Error('UC130_HANDOFF_RECEIVER_UNCONFIRMED',503);
        CommercialValue::text($payer['name']??null,120);CommercialValue::text($payer['document']??null,80);
        $nif=strtoupper((string)preg_replace('/[\s.\-]+/u','',$billing['nif']));
        if ($nif==='') throw new Uc130Error('UC130_HANDOFF_RECEIVER_UNCONFIRMED',503);
        $identity=hash('sha256',$nif);
        return ['recipient_reference'=>'SIF:NIF-SHA256:'.$identity,
            'recipient_version'=>CommercialValue::hash($billing),'identity_hash'=>$identity];
    }
    private static function decodeOwner(mixed $json): array
    {
        if (!is_string($json)||strlen($json)>2097152) throw new Uc130Error('UC130_HANDOFF_OWNER_SNAPSHOT_INVALID',409);
        try {$value=json_decode($json,true,64,JSON_THROW_ON_ERROR);}catch(\Throwable){throw new Uc130Error('UC130_HANDOFF_OWNER_SNAPSHOT_INVALID',409);}
        if (!is_array($value)||array_is_list($value)) throw new Uc130Error('UC130_HANDOFF_OWNER_SNAPSHOT_INVALID',409);
        return $value;
    }
    private static function ownerLines(array $owner): array
    {
        $items=$owner['items']??(isset($owner['inscription'])?[['inscription'=>$owner['inscription']]]:null);
        if (!is_array($items)||!array_is_list($items)||$items===[]||count($items)>200)
            throw new Uc130Error('UC130_HANDOFF_OWNER_SCOPE_MISMATCH',409);
        $lines=[];
        foreach ($items as $item) {
            $row=is_array($item)?($item['inscription']??null):null;
            if (!is_array($row)) throw new Uc130Error('UC130_HANDOFF_OWNER_SCOPE_MISMATCH',409);
            $raw=$row['ID']??null;
            if ((!is_int($raw)&&!is_string($raw))||!preg_match('/^[1-9][0-9]*$/D',(string)$raw)
                || (string)(int)$raw!==(string)$raw||isset($lines[(int)$raw])) throw new Uc130Error('UC130_HANDOFF_OWNER_SCOPE_MISMATCH',409);
            if (array_key_exists('id',$row)&&self::positiveIdentity($row['id'])!==(string)$raw)
                throw new Uc130Error('UC130_HANDOFF_OWNER_SCOPE_MISMATCH',409);
            $amount=null;
            foreach (['TOTAL','total','A_PAGAR','a_pagar'] as $key) if (array_key_exists($key,$row)) {
                $cents=self::decimal($row[$key]);
                if ($amount!==null&&$amount!==$cents) throw new Uc130Error('UC130_HANDOFF_OWNER_PRICE_MISMATCH',409);
                $amount=$cents;
            }
            if ($amount===null) throw new Uc130Error('UC130_HANDOFF_OWNER_PRICE_MISMATCH',409);
            $lines[(int)$raw]=$amount;
        }
        return $lines;
    }
    /** Commercial membership never changes the payment identity of a WEB row.
     * Group/pack owners with mixed historical IDs need the exact frozen UC130
     * contract and must preserve each inscription's own original lineage. */
    private static function verifyOwnerLineage(array $snapshot,array $owner,array $intent): void
    {
        $paymentId=self::positiveIdentity($intent['IDPAG']??null);
        $payment=$owner['payment']??null;
        if (!is_array($payment)||self::identityAliases($payment,['idpag','IDPAG'])!==$paymentId)
            throw new Uc130Error('UC130_HANDOFF_OWNER_LINEAGE_MISMATCH',409);
        $items=$owner['items']??[['inscription'=>$owner['inscription']??null]];
        $byId=[];
        foreach ($items as $item) {
            $row=$item['inscription'];
            $byId[(int)$row['ID']]=$row;
        }
        $groupOwner=in_array($intent['SOURCE_TYPE'],['GRUP','PACK'],true);
        $mixed=false;
        foreach ($snapshot['lines'] as $line) {
            $original=self::positiveIdentity($line['origin_idpag_reference']??null);
            if (self::identityAliases($byId[$line['id_insc']],['IDPAG','idpag'])!==$original)
                throw new Uc130Error('UC130_HANDOFF_OWNER_LINEAGE_MISMATCH',409);
            if ($original!==$paymentId) $mixed=true;
            if (!$groupOwner&&$original!==$paymentId)
                throw new Uc130Error('UC130_HANDOFF_OWNER_LINEAGE_MISMATCH',409);
        }
        if ($groupOwner&&$mixed) {
            $frozen=$owner['uc130_commercial_snapshot']??null;
            if (!is_array($frozen)||!hash_equals(CommercialValue::hash($snapshot),CommercialValue::hash($frozen)))
                throw new Uc130Error('UC130_HANDOFF_OWNER_LINEAGE_MISMATCH',409);
        }
        if ($intent['SOURCE_TYPE']==='CURS_PAYMENT'
            && !preg_match('/^ID_INSC:[1-9][0-9]*\|IDPAG:'.preg_quote($paymentId,'/').'(?:\|PAID_BEFORE:[0-9]+)?$/D',(string)$intent['SOURCE_ID']))
            throw new Uc130Error('UC130_HANDOFF_OWNER_LINEAGE_MISMATCH',409);
    }
    private static function identityAliases(array $row,array $keys): string
    {
        $identity=null;
        foreach ($keys as $key) if (array_key_exists($key,$row)) {
            $value=self::positiveIdentity($row[$key]);
            if ($identity!==null&&$identity!==$value) throw new Uc130Error('UC130_HANDOFF_OWNER_LINEAGE_MISMATCH',409);
            $identity=$value;
        }
        if ($identity===null) throw new Uc130Error('UC130_HANDOFF_OWNER_LINEAGE_MISMATCH',409);
        return $identity;
    }
    private static function positiveIdentity(mixed $value): string
    {
        if ((!is_int($value)&&!is_string($value))||!preg_match('/^[1-9][0-9]*$/D',(string)$value)
            || (string)(int)$value!==(string)$value) throw new Uc130Error('UC130_HANDOFF_OWNER_LINEAGE_MISMATCH',409);
        return (string)$value;
    }
    /** Existing legacy snapshots often omit ID_CURS. Price/ID equality alone
     * cannot prove the commercial edition, so those snapshots stay unacknowledged. */
    private static function verifyOwnerEdition(array $snapshot,array $owner): string
    {
        $metadata=false;
        if (array_key_exists('uc130_commercial_snapshot',$owner)) {
            $frozen=$owner['uc130_commercial_snapshot'];
            if (!is_array($frozen)||!hash_equals(CommercialValue::hash($snapshot),CommercialValue::hash($frozen)))
                throw new Uc130Error('UC130_HANDOFF_OWNER_EDITION_UNVERIFIED',409);
            $metadata=true;
        }
        $items=$owner['items']??(isset($owner['inscription'])?[['inscription'=>$owner['inscription'],'course'=>$owner['course']??null]]:[]);
        $byId=[];foreach($items as$item)if(is_array($item)&&is_array($item['inscription']??null))$byId[(int)($item['inscription']['ID']??0)]=$item;
        foreach($snapshot['lines'] as$line) {
            $id=$line['id_insc'];$reference=$line['source_reference']??null;
            if (!is_string($reference)||!preg_match('/^WEB:inscripcions:'.preg_quote((string)$id,'/').'\|curs:(.+)$/D',$reference,$match))
                throw new Uc130Error('UC130_HANDOFF_OWNER_EDITION_UNVERIFIED',409);
            $item=$byId[$id]??[];
            $found=false;
            foreach (['course','inscription'] as $section) foreach (['ID_CURS','id_curs'] as $key) {
                if (!is_array($item[$section]??null)||!array_key_exists($key,$item[$section])) continue;
                $actual=$item[$section][$key];$found=true;
                if ((!is_string($actual)&&!is_int($actual))||!hash_equals($match[1],(string)$actual))
                    throw new Uc130Error('UC130_HANDOFF_OWNER_EDITION_UNVERIFIED',409);
            }
            if (!$found&&!$metadata) throw new Uc130Error('UC130_HANDOFF_OWNER_EDITION_UNVERIFIED',409);
        }
        return $metadata?'UC130_FROZEN_METADATA':'EXPLICIT_OWNER_COURSE_IDS';
    }
    private static function decimal(mixed $amount): int
    {
        if ((!is_string($amount)&&!is_int($amount))||!preg_match('/^(\d{1,10})(?:\.(\d{1,2}))?$/D',(string)$amount,$m))
            throw new Uc130Error('UC130_HANDOFF_OWNER_PRICE_MISMATCH',409);
        $cents=(int)$m[1]*100+(int)str_pad($m[2]??'',2,'0');
        if ($cents>100000000000) throw new Uc130Error('UC130_HANDOFF_OWNER_PRICE_MISMATCH',409);
        return $cents;
    }
}
