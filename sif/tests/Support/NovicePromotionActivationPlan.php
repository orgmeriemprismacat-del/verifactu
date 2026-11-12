<?php
declare(strict_types=1);

/** Shared synthetic IO for the real grant -> activation boundary. No token leaves these tests. */
function uc111ActivationRight(Uc111FaultPdo $db, array $operation): array
{
    $grant=$db->captured['grant'];$entitlement=$db->captured['entitlement'];
    return ['UUID_ENTITLEMENT'=>$grant[0],'CODE_HASH'=>null,'STATUS'=>'ISSUED','EXPIRES_AT'=>$entitlement[10],
        'ORIGIN_UUID_OPERATION'=>$grant[2],'FACE_VALUE'=>$entitlement[6],'CURRENCY'=>$entitlement[7],
        'AVAILABLE_AMOUNT'=>$grant[6],'ORIGINAL_CASH_AMOUNT'=>$grant[5],
        'GRANT_ORIGIN_UUID_OPERATION'=>$grant[2],'GRANT_UUID_FACTURA'=>$grant[4],
        'VALIDATION_STATUS'=>'VALIDATED','DELIVERY_STATUS'=>null,'ORIGIN_STATUS'=>$operation['STATUS'],
        'ORIGIN_UUID_FACTURA'=>$operation['UUID_FACTURA'],'ORIGIN_INVOICE_PAYMENT_STATUS'=>'PAID'];
}

function uc111ActivationPlans(array $operation, array $contractPlans, array $invoices,
    array $cashByInvoice, ?callable $alterRight=null): array
{
    $plans=[['sql'=>'FROM commercial_entitlement e','rows'=>static function(Uc111FaultPdo $db) use($operation,$alterRight):array{
        $right=uc111ActivationRight($db,$operation);
        if($alterRight!==null)$right=$alterRight($right);
        return [$right];
    }],['sql'=>'FROM commercial_operation WHERE','rows'=>[$operation]],...$contractPlans,
        ['sql'=>'FROM factura f','rows'=>$invoices]];
    foreach($invoices as $invoice)$plans[]=['sql'=>'FROM payment_allocation',
        'rows'=>[['NET_CASH'=>$cashByInvoice[$invoice['UUID_FACTURA']]??'0.00']]];
    array_push($plans,['sql'=>'UPDATE commercial_entitlement','capture'=>'activate'],
        ['sql'=>'INSERT INTO novice_promotion_code_outbox','capture'=>'code_outbox'],
        ['sql'=>'INSERT INTO commercial_entitlement_event','capture'=>'activation_event']);
    return $plans;
}

function uc111ActivationReplayPlan(Uc111FaultPdo $prepared, array $operation, string $delivery='PREPARED'): array
{
    $right=uc111ActivationRight($prepared,$operation);
    $right['CODE_HASH']=$prepared->captured['activate'][0];$right['STATUS']='ACTIVE';$right['DELIVERY_STATUS']=$delivery;
    return ['sql'=>'FROM commercial_entitlement e','rows'=>[$right]];
}

/** Verify the real AES-GCM result; never print the token, cipher or synthetic key. */
function uc111AssertPrepared(Uc111FaultPdo $db, array $result, string $keyHex, string $expected): void
{
    check(($result['entitlement_status']??null)==='ACTIVE'&&($result['delivery_status']??null)==='PREPARED'
        &&($result['idempotency_reused']??null)===false,'actual preparation activates the granted promotion');
    check($db->captured['grant'][5]===$expected&&$db->captured['entitlement'][6]===$expected,
        'activation preserves the exact eligible student grant');
    $outbox=$db->captured['code_outbox'];
    $token=openssl_decrypt($outbox[3],'aes-256-gcm',hex2bin($keyHex),OPENSSL_RAW_DATA,$outbox[1],$outbox[2],
        'UC111|'.$result['uuid_entitlement']);
    check(is_string($token)&&preg_match('/^NOV-[A-F0-9]{40}$/D',$token)===1
        &&hash_equals(hash('sha256',$token),$db->captured['activate'][0]),
        'encrypted outbox contains exactly the token whose digest was activated');
    check($outbox[0]===$result['uuid_entitlement']&&$outbox[4]==='offline_v1'&&$outbox[5]==='PREPARED',
        'encrypted delivery is bound to the same entitlement and wrapping key version');
    check(!str_contains(serialize($result),$token)&&!str_contains(serialize($db->captured),$token),
        'redeemable token is absent from public results and plaintext SQL values');
    check($db->plans===[]&&!$db->inTransaction(),'actual activation consumes its verified sources and commits');
    unset($token);
}
