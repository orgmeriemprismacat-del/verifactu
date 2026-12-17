<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

/**
 * Read-only candidate contract for #1986 invoice-scoped transfers.
 * A manifest is a proposal, NOT fiscal approval, ownership or a reservation.
 * No runtime consumer may use it to bypass the existing REVIEW guard.
 */
final class TransitionalEnrollmentInvoiceScopePlan
{
    public static function prepare(
        int $origin, int $destination, string $sourceInvoice, string $destinationInvoice,
        string $operationKey, int $expectedCents, array $parts, array $attributions
    ): array {
        if ($origin <= 0 || $destination <= 0 || $origin === $destination
            || !self::uuid($sourceInvoice) || !self::uuid($destinationInvoice)
            || $sourceInvoice === $destinationInvoice
            || $operationKey === '' || trim($operationKey) !== $operationKey
            || strlen($operationKey) > 160 || preg_match('/[\x00-\x1f\x7f]/', $operationKey)
            || $expectedCents <= 0 || $expectedCents > 999999999999
            || $parts === [] || count($parts) > 256) {
            throw new \DomainException('REVIEW: invalid invoice scope proposal');
        }
        ksort($parts, SORT_STRING);
        $lots = [];
        $rootIdentities = [];
        $total = 0;
        foreach ($parts as $lot => $cents) {
            $a = $attributions[$lot] ?? null;
            if (!self::uuid($lot) || !is_int($cents) || $cents <= 0
                || $cents > $expectedCents - $total || !is_array($a)
                || ($a['current_invoice_uuid'] ?? null) !== $sourceInvoice
                || !is_int($a['remaining_cents'] ?? null)
                || $a['remaining_cents'] < $cents || $a['remaining_cents'] > 999999999999
                || !self::uuid($a['root_movement_uuid'] ?? null)
                || !self::uuid($a['uuid_payment'] ?? null)
                || !self::uuid($a['uuid_factura'] ?? null)
                || !is_int($a['line_id'] ?? null) || $a['line_id'] <= 0
                || !is_int($a['root_enrollment_id'] ?? null) || $a['root_enrollment_id'] <= 0) {
                throw new \DomainException('REVIEW: missing or divergent invoice-scoped lot');
            }
            $identity = [
                'uuid_payment' => $a['uuid_payment'],
                'original_invoice_uuid' => $a['uuid_factura'],
                'original_line_id' => $a['line_id'],
                'root_enrollment_id' => $a['root_enrollment_id'],
            ];
            $root = $a['root_movement_uuid'];
            if (isset($rootIdentities[$root]) && $rootIdentities[$root] !== $identity) {
                throw new \DomainException('REVIEW: inconsistent physical receipt identity');
            }
            $rootIdentities[$root] = $identity;
            $lots[$lot] = [
                'root_movement_uuid' => $root,
                'current_invoice_uuid' => $sourceInvoice,
                'remaining_cents' => $a['remaining_cents'],
                'transfer_cents' => $cents,
            ] + $identity;
            $total += $cents;
        }
        if ($total !== $expectedCents || count($rootIdentities) > 100) {
            throw new \DomainException('REVIEW: incomplete invoice scope proposal');
        }
        $manifest = [
            'version' => 1,
            'source_enrollment_id' => $origin,
            'target_enrollment_id' => $destination,
            'source_invoice' => $sourceInvoice,
            'destination_invoice' => $destinationInvoice,
            'operation_key' => $operationKey,
            'amount_cents' => $total,
            'lots' => $lots,
        ];
        return [
            'status' => 'REVIEW',
            'manifest' => $manifest,
            'manifest_sha256' => hash('sha256', json_encode($manifest, JSON_THROW_ON_ERROR)),
        ];
    }

    /** Read-only handoff to the canonical batch writer. Validate the original
     * proposal against the exact normalized payload; do not infer scopes
     * from an original invoice or a later residual. No authorization.
     * $payload is the existing builder's canonical output, not raw HTTP.
     */
    public static function writerContract(array $proposal, array $payload): array
    {
        $m = $proposal['manifest'] ?? null;
        if (($proposal['status'] ?? null) !== 'REVIEW' || !is_array($m)
            || ($m['version'] ?? null) !== 1 || !is_array($m['lots'] ?? null)
            || !is_string($proposal['manifest_sha256'] ?? null)
            || !hash_equals(hash('sha256', json_encode($m, JSON_THROW_ON_ERROR)), $proposal['manifest_sha256'])) {
            throw new \DomainException('REVIEW: invalid original scope proposal');
        }
        $parts = []; $roots = []; $proof = [];
        foreach ($m['lots'] as $lot => $a) {
            if (!is_array($a)) throw new \DomainException('REVIEW: invalid scope lot');
            $parts[$lot] = $a['transfer_cents'] ?? null;
            $roots[$lot] = $a['root_movement_uuid'] ?? null;
            $proof[$lot] = ['uuid_factura'=>$a['original_invoice_uuid']??null,
                'line_id'=>$a['original_line_id']??null] + $a;
        }
        if (!is_int($m['source_enrollment_id']??null) || !is_int($m['target_enrollment_id']??null)
            || !is_string($m['source_invoice']??null) || !is_string($m['destination_invoice']??null)
            || !is_string($m['operation_key']??null) || !is_int($m['amount_cents']??null)
            || self::prepare($m['source_enrollment_id'],$m['target_enrollment_id'],
                $m['source_invoice'],$m['destination_invoice'],$m['operation_key'],
                $m['amount_cents'],$parts,$proof) !== $proposal) {
            throw new \DomainException('REVIEW: noncanonical scope proposal');
        }
        $amount = intdiv($m['amount_cents'],100).'.'.str_pad((string)($m['amount_cents']%100),2,'0',STR_PAD_LEFT);
        if (($payload['idempotency_key']??null)!==$m['operation_key']
            ||($payload['id_insc_origin']??null)!==$m['source_enrollment_id']
            ||($payload['id_insc_destination']??null)!==$m['target_enrollment_id']
            ||($payload['amount']??null)!==$amount ||($payload['currency']??null)!=='EUR'
            ||!is_int($payload['order']??null)||$payload['order']<1
            ||!self::uuid($payload['uuid_operation']??null)
            ||!is_string($payload['correlation_id']??null)||$payload['correlation_id']===''
            ||strlen($payload['correlation_id'])>120
            ||!array_key_exists('notes',$payload)||($payload['notes']!==null&&!is_string($payload['notes']))) {
            throw new \DomainException('REVIEW: writer payload differs from scope proposal');
        }
        // Never allow an extra or contradictory invoice parameter to be dropped.
        $expectedKeys=['idempotency_key','order','id_insc_origin','id_insc_destination','amount',
            'currency','uuid_operation','correlation_id','notes'];
        if (array_diff(array_keys($payload),$expectedKeys)!==[] || count($payload)!==count($expectedKeys))
            throw new \DomainException('REVIEW: unexpected writer payload fields');
        $canonical=[];
        foreach ($expectedKeys as $key) $canonical[$key]=$payload[$key];
        $canonical+=['source_invoice'=>$m['source_invoice'],'destination_invoice'=>$m['destination_invoice'],
            'scope_manifest_sha256'=>$proposal['manifest_sha256']];
        // Reuse the existing anchor, child namespace and per-root grouping.
        // The shared batch digest binds the full payload including both scopes.
        $children=TransitionalEnrollmentFundTransferGuard::batchChildren($canonical,$parts,$roots);
        foreach ($children as &$child) {
            $child['input']['source_invoice']=$m['source_invoice'];
            $child['input']['destination_invoice']=$m['destination_invoice'];
        }
        unset($child);
        return ['status'=>'REVIEW','executable'=>false,'scope_manifest_sha256'=>$proposal['manifest_sha256'],
            'children'=>$children];
    }

    /** Pure postcondition for each future scoped writer child. The caller
     * must read the row and its CONSUMES under the owning transaction and
     * separately prove no reversal, no extra child, and the complete manifest.
     */
    public static function assertPersistedChild(array $child,array $row,array $consumed):void
    {
        $p=$child['input']??null;
        if (!is_array($p)||!is_array($child['parts']??null)
            ||($row['MOVEMENT_TYPE']??null)!=='INTERNAL_TRANSFER'
            ||!self::uuid($row['UUID_MOVEMENT']??null)
            ||($row['IDEMPOTENCY_KEY']??null)!==($p['idempotency_key']??null)
            ||($row['CORRELATION_ID']??null)!==($p['correlation_id']??null)
            ||(string)($row['ORDRE']??'')!==(string)($p['order']??'')
            ||(string)($row['ID_INSC_ORIGEN']??'')!==(string)($p['source_enrollment_id']??'')
            ||(string)($row['ID_INSC_DESTI']??'')!==(string)($p['target_enrollment_id']??'')
            ||($row['IMPORT']??null)!==($p['amount']??null)
            ||($row['CURRENCY']??null)!=='EUR'
            ||!self::uuid($p['source_invoice']??null)||!self::uuid($p['destination_invoice']??null)
            ||($row['SOURCE_UUID_FACTURA']??null)!==$p['source_invoice']
            ||($row['DESTINATION_UUID_FACTURA']??null)!==$p['destination_invoice']
            ||!self::uuid($p['uuid_operation']??null)
            ||($row['UUID_OPERATION']??null)!==$p['uuid_operation']) {
            throw new \DomainException('REVIEW: persisted scoped child differs from manifest');
        }
        foreach (['UUID_PAYMENT','UUID_CREDIT','UUID_FACTURA','ID_FACTURA_LINIA'] as $key)
            if (!array_key_exists($key,$row)||$row[$key]!==null)
                throw new \DomainException('REVIEW: scoped transfer is not a new receipt or invoice');
        TransitionalEnrollmentFundTransferGuard::assertSamePlan($child['parts'],$consumed);
    }

    /** Read-only replay/postcondition over the complete persisted batch.
     * Records must come from an exhaustive locked read of the anchor and
     * reserved child namespace, including reversal checks and raw provenance.
     * Never reconstruct the proposal from current residuals. No DB writes.
     */
    public static function verifyPersistedBatch(array $proposal,array $payload,array $records):array
    {
        $contract=self::writerContract($proposal,$payload);
        $children=$contract['children'];
        if (!array_is_list($records)||count($records)!==count($children))
            throw new \DomainException('REVIEW: incomplete or extra scoped batch children');
        $seenKeys=[];$seenMovements=[];$verified=[];
        foreach ($records as $record) {
            if (!is_array($record)||!is_array($record['movement']??null)
                ||($record['reversed']??null)!==false
                ||!is_array($record['consumes']??null)||!array_is_list($record['consumes'])
                ||count($record['consumes'])>256)
                throw new \DomainException('REVIEW: missing scoped child or reversal proof');
            $row=$record['movement'];
            $key=$row['IDEMPOTENCY_KEY']??null;
            $uuid=$row['UUID_MOVEMENT']??null;
            if (!is_string($key)||!isset($children[$key])||isset($seenKeys[$key])
                ||!self::uuid($uuid)||isset($seenMovements[$uuid]))
                throw new \DomainException('REVIEW: duplicate or unexpected scoped child');
            $consumed=[];
            foreach ($record['consumes'] as $edge) {
                if (!is_array($edge)) throw new \DomainException('REVIEW: invalid provenance row');
                $lot=$edge['UUID_SOURCE_MOVEMENT']??null;
                $amount=$edge['IMPORT']??null;
                if (($edge['UUID_MOVEMENT']??null)!==$uuid||($edge['RELATION_TYPE']??null)!=='CONSUMES'
                    ||!self::uuid($lot)||isset($consumed[$lot])||!is_string($amount)
                    ||preg_match('/^([0-9]{1,10})\.([0-9]{2})$/D',$amount,$m)!==1)
                    throw new \DomainException('REVIEW: invalid or duplicate scoped provenance');
                $cents=(int)$m[1]*100+(int)$m[2];
                if ($cents<=0) throw new \DomainException('REVIEW: invalid scoped provenance amount');
                $consumed[$lot]=$cents;
            }
            self::assertPersistedChild($children[$key],$row,$consumed);
            $seenKeys[$key]=true;$seenMovements[$uuid]=true;
            $verified[$key]=$uuid;
        }
        if (array_diff_key($children,$seenKeys)!==[])
            throw new \DomainException('REVIEW: missing scoped child');
        $ordered=[];
        foreach ($children as $key=>$child) $ordered[]=$verified[$key];
        return ['status'=>'REVIEW','executable'=>false,
            'scope_manifest_sha256'=>$contract['scope_manifest_sha256'],'movement_uuids'=>$ordered];
    }

    private static function uuid(mixed $id): bool
    {
        return is_string($id)
            && preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/D', $id) === 1;
    }
}
