<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Domain\DecimalAmount;
use Prisma\Sif\Exception\SifException;

/**
 * SIF-only final USOC price for a pre-existing novice JASOM review.
 * A WEB amount or a secretary decision alone cannot reprice a grant. Read
 * the immutable canonical intent behind each confirmed, allocated receipt;
 * the caller still requires all invoices and net cash to reconcile in full.
 * No writes, grant, invoice, payment or reconstructed WEB offer.
 */
final class NovicePromotionUsocResolvedContract
{
    public static function read(\PDO $db, array $novice): ?array
    {
        $id = self::id($novice['SOURCE_ID'] ?? null);
        if (!$db->inTransaction() || ($novice['SOURCE_TYPE'] ?? null) !== 'CURS'
            || ($novice['PRODUCT_CODE'] ?? null) !== 'JASOM'
            || self::cents($novice['NET_AMOUNT'] ?? null) <= 0) {
            throw SifException::conflict('Novice USOC contract needs its locked JASOM origin.');
        }
        $decisions = self::rows($db,
            'SELECT * FROM usoc_validation_decision WHERE ID_INSC=? ORDER BY ID DESC LIMIT 2 FOR UPDATE', [$id]);
        if ($decisions === []) return null;
        if (count($decisions) !== 1) throw SifException::conflict('Novice USOC decision requires reconciliation.');
        $decision = $decisions[0];
        $state = (string)($decision['DESIRED_VALID_DESC'] ?? '');
        if (($decision['STATE'] ?? null) !== 'COMMITTED' || !in_array($state, ['1', '2'], true)
            || (string)($decision['LEGACY_AFTER_VALID_DESC'] ?? '') !== $state
            || self::id($decision['ID_INSC'] ?? null) !== $id
            || !self::uuid($decision['REQUEST_ID'] ?? null)
            || trim((string)($decision['ACTOR_ID'] ?? '')) === ''
            || !self::sha($decision['LEGACY_STATE_HASH'] ?? null)) {
            throw SifException::conflict('Novice USOC decision is not durably final.');
        }
        $people = self::rows($db,
            "SELECT p.PARTY_KEY,p.NIF_CIF,v.SUBJECT_PARTY_KEY,v.STATUS
             FROM commercial_operation_party p JOIN discount_validation v
               ON v.UUID_OPERATION=p.UUID_OPERATION AND v.DISCOUNT_TYPE='NOVICE_TEACHER'
             WHERE p.UUID_OPERATION=? AND p.PARTY_ROLE='PARTICIPANT' LIMIT 2 FOR UPDATE",
            [$novice['UUID_OPERATION'] ?? null]);
        if (count($people) !== 1 || ($people[0]['PARTY_KEY'] ?? null) !== ($people[0]['SUBJECT_PARTY_KEY'] ?? null)
            || trim((string)($people[0]['PARTY_KEY'] ?? '')) === ''
            || !in_array($people[0]['STATUS'] ?? null, ['VALIDATED', 'REJECTED'], true)
            || self::identity((string)($people[0]['NIF_CIF'] ?? '')) === '') {
            throw SifException::conflict('Novice USOC participant is not uniquely reviewed.');
        }
        $identity = self::identity((string)$people[0]['NIF_CIF']);
        // An unmatched manual charge is not evidence of a revised canonical
        // contract. LEFT JOIN deliberately preserves it so it fails closed.
        $receipts = self::rows($db,
            "SELECT pt.UUID_PAYMENT,pt.IMPORT,pt.DS_ORDER,pt.IDPAG AS PAYMENT_IDPAG,
                    pa.UUID_FACTURA,pa.IMPORT_ASSIGNAT,i.UUID_INTENT,i.IDPAG,i.SOURCE_TYPE,i.SOURCE_ID,
                    i.CURRENCY,i.EXPECTED_AMOUNT,i.SNAPSHOT_JSON
             FROM payment_transaction pt JOIN payment_allocation pa ON pa.UUID_PAYMENT=pt.UUID_PAYMENT
             LEFT JOIN redsys_payment_intent i ON BINARY i.DS_ORDER=BINARY pt.DS_ORDER
             WHERE pt.ESTAT='CONFIRMED' AND pt.TIPUS_MOVIMENT='CHARGE' AND EXISTS
                 (SELECT 1 FROM fact_rels rel JOIN factura f ON f.UUID_FACTURA=rel.UUID_FACTURA
                  WHERE rel.UUID_FACTURA=pa.UUID_FACTURA AND rel.SOURCE_TYPE='INSCRIPCIO'
                    AND rel.SOURCE_ID=? AND f.TIPUS_FACTURA IN ('F1','F2'))
               AND NOT EXISTS (SELECT 1 FROM fact_rels entity_rel
                   WHERE entity_rel.UUID_FACTURA=pa.UUID_FACTURA AND entity_rel.SOURCE_TYPE='INSCRIPCIO'
                     AND entity_rel.SOURCE_ID=? AND entity_rel.RELATION_TYPE='USOC_ENTITY')
             ORDER BY pt.UUID_PAYMENT,pa.UUID_FACTURA FOR UPDATE", [$id, $id]);
        if ($receipts === []) throw SifException::conflict('Novice USOC contract has no canonical confirmed receipt.');
        $seen = []; $contract = null; $payer = null; $allocated = [];
        foreach ($receipts as $receipt) {
            $snapshot = self::json($receipt['SNAPSHOT_JSON'] ?? null);
            $inscription = $snapshot['inscription'] ?? null; $payment = $snapshot['payment'] ?? null;
            $key = (string)($receipt['UUID_PAYMENT'] ?? '') . '|' . (string)($receipt['UUID_FACTURA'] ?? '');
            $currentPayer = self::id($receipt['IDPAG'] ?? null);
            if (isset($seen[$key]) || !self::uuid($receipt['UUID_PAYMENT'] ?? null)
                || !self::uuid($receipt['UUID_FACTURA'] ?? null) || !self::uuid($receipt['UUID_INTENT'] ?? null)
                || !is_array($inscription) || !is_array($payment)
                || !in_array($receipt['SOURCE_TYPE'] ?? null, ['CURS', 'USOC_ALUMNE'], true)
                || self::id($receipt['SOURCE_ID'] ?? null) !== $id
                || ($receipt['CURRENCY'] ?? null) !== 'EUR'
                || self::id($receipt['PAYMENT_IDPAG'] ?? null) !== $currentPayer
                || self::id($inscription['ID'] ?? null) !== $id
                || self::id($inscription['IDPAG'] ?? null) !== $currentPayer
                || self::id($payment['idpag'] ?? null) !== $currentPayer
                || ($payer !== null && $payer !== $currentPayer)
                || ($inscription['CURS'] ?? null) !== 'JASOM'
                || self::identity((string)($inscription['DNI'] ?? '')) !== $identity
                || ($novice['PRODUCT_EDITION'] ?? null) !== (string)($inscription['ANY'] ?? '') . '/' . (string)($inscription['MES'] ?? '')
                || self::cents($receipt['IMPORT'] ?? null) <= 0
                || self::cents($receipt['IMPORT'] ?? null) !== self::cents($receipt['EXPECTED_AMOUNT'] ?? null)
                || self::cents($payment['amount'] ?? null) !== self::cents($receipt['EXPECTED_AMOUNT'] ?? null)
                || self::cents($receipt['IMPORT_ASSIGNAT'] ?? null) <= 0) {
                throw SifException::conflict('Novice USOC receipt does not match its participant and bank intent.');
            }
            $seen[$key] = true; $payer = $currentPayer;
            $allocated[$receipt['UUID_PAYMENT']] = ($allocated[$receipt['UUID_PAYMENT']] ?? 0)
                + self::cents($receipt['IMPORT_ASSIGNAT']);
            if ($allocated[$receipt['UUID_PAYMENT']] > self::cents($receipt['IMPORT'])) {
                throw SifException::conflict('Novice USOC receipt is allocated more than once.');
            }
            $resolved = $state === '1'
                ? self::approved($snapshot, $receipt)
                : self::denied($db, $snapshot, $receipt, $decision, $novice, $identity);
            $expectedHash = hash('sha256', json_encode([
                'ID'=>$id, 'TIPUS_DESC'=>$resolved['discount_type'], 'VALID_DESC'=>(int)$state,
            ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES));
            if (!hash_equals($decision['LEGACY_STATE_HASH'], $expectedHash)
                || self::cents($inscription['A_PAGAR'] ?? null) !== $resolved['amount_cents']
                || ($receipt['SOURCE_TYPE'] === 'CURS'
                    && self::cents($payment['contract_total'] ?? null) !== $resolved['amount_cents'])
                || ($contract !== null && $contract !== $resolved)) {
                throw SifException::conflict('Novice USOC final contract changed across its receipts.');
            }
            $contract = $resolved;
        }
        if ($contract['payment_model'] === 'ENTITY_FINANCING') {
            $contract['financing'] = self::financing($db, $id, $payer, $contract, $receipts);
        }
        return $contract + ['provenance'=>'UC019_PAID_CANONICAL_CONTRACT',
            'request_id'=>$decision['REQUEST_ID'], 'idpag'=>$payer,
            'original_amount_cents'=>self::cents($novice['NET_AMOUNT'])];
    }

    private static function approved(array $snapshot, array $receipt): array
    {
        $inscription = $snapshot['inscription'];
        if ((string)($inscription['TIPUS_DESC'] ?? '') !== '4'
            || (string)($inscription['VALID_DESC'] ?? '') !== '1') {
            throw SifException::conflict('Novice approved USOC intent lacks its exact decision.');
        }
        if ($receipt['SOURCE_TYPE'] === 'USOC_ALUMNE') {
            (new UsocIntentSnapshotValidator())->validate($snapshot, self::id($receipt['IDPAG']),
                (string)$receipt['SOURCE_ID'], (string)$receipt['EXPECTED_AMOUNT']);
            $terms = $snapshot['usoc_approved_terms'] ?? null; $usoc = $snapshot['usoc'];
            if (!is_array($terms) || ($terms['source'] ?? null) !== 'WEB_USOC_CONTRACT') {
                throw SifException::conflict('Novice financed USOC intent lacks its frozen approved quote.');
            }
            foreach (['contract_ref','approval_ref','price_id','base_amount','discount_amount',
                'contract_amount','student_amount','entity_amount'] as $field) {
                if (($terms[$field] ?? null) !== ($usoc[$field] ?? null)) {
                    throw SifException::conflict('Novice financed USOC quote differs from its student obligation.');
                }
            }
            return ['amount_cents'=>self::cents($usoc['student_amount']), 'discount_type'=>4,
                'payment_model'=>'ENTITY_FINANCING', 'price_ref'=>$usoc['approval_ref'], 'price_id'=>$usoc['price_id'],
                'total_amount_cents'=>self::cents($usoc['contract_amount']),
                'entity_amount_cents'=>self::cents($usoc['entity_amount'])];
        }
        $discount = $snapshot['discount'] ?? null;
        if (($inscription['USOC_PAYMENT_MODEL'] ?? null) !== 'AFFILIATE_DISCOUNT'
            || !is_array($discount) || ($discount['origin'] ?? null) !== 'AFILIACIO_USOC'
            || ($discount['mode'] ?? null) !== 'AMOUNT' || isset($snapshot['usoc'])) {
            throw SifException::conflict('Novice affiliate receipt cannot be treated as entity financing.');
        }
        $base = self::cents($inscription['IMPORT_BASE'] ?? null);
        $reduction = self::cents($inscription['DESC_IMPORT'] ?? null);
        $net = self::cents($inscription['A_PAGAR'] ?? null);
        if ($base <= $net || $net <= 0 || $base - $net !== $reduction
            || self::cents($discount['base'] ?? null) !== $base
            || self::cents($discount['amount'] ?? null) !== $reduction) {
            throw SifException::conflict('Novice affiliate contract amounts do not reconcile.');
        }
        return ['amount_cents'=>$net, 'discount_type'=>4, 'payment_model'=>'AFFILIATE_DISCOUNT',
            'price_ref'=>DecimalAmount::format($base) . ':' . DecimalAmount::format($reduction),
            'price_id'=>self::id($snapshot['course']['ID_PREU'] ?? null)];
    }

    private static function denied(\PDO $db, array $snapshot, array $receipt, array $decision, array $novice, string $identity): array
    {
        if ($receipt['SOURCE_TYPE'] !== 'CURS' || isset($snapshot['usoc'])) {
            throw SifException::conflict('Novice denied USOC cannot create an entity-funded contract.');
        }
        $inscription = $snapshot['inscription'];
        if (isset($snapshot['uc019_denied_ordinary_price'])) {
            $proof = $snapshot['uc019_denied_ordinary_price'];
            if (!is_array($proof) || ($proof['origin'] ?? null) !== 'DENIED_USOC_ORDINARY'
                || ($proof['price_rule_version'] ?? null) !== 'UC019_DENIED_ORDINARY_FROZEN_V1'
                || ($proof['request_id'] ?? null) !== $decision['REQUEST_ID']
                || self::id($proof['id_insc'] ?? null) !== self::id($inscription['ID'])
                || self::id($proof['idpag'] ?? null) !== self::id($inscription['IDPAG'])
                || self::id($proof['price_id'] ?? null) !== self::id($snapshot['course']['ID_PREU'] ?? null)
                || (string)($inscription['TIPUS_DESC'] ?? '') !== '0'
                || (string)($inscription['VALID_DESC'] ?? '') !== '2'
                || self::cents($proof['base_amount'] ?? null) <= 0
                || self::cents($proof['base_amount'] ?? null) !== self::cents($proof['net_amount'] ?? null)
                || self::cents($proof['discount_amount'] ?? null) !== 0
                || self::cents($proof['entity_amount'] ?? null) !== 0) {
                throw SifException::conflict('Novice USOC ordinary replacement offer is not frozen and bound.');
            }
            return ['amount_cents'=>self::cents($proof['net_amount']), 'discount_type'=>0,
                'payment_model'=>'DENIED_USOC_ORDINARY', 'price_ref'=>$proof['request_id'], 'price_id'=>$proof['price_id']];
        }
        // Historical AP intents omit TIPUS_DESC/VALID_DESC and denial proof.
        // Their exact operation + validation snapshots preserve the authority.
        $discount = $snapshot['discount'] ?? null; $operation = $snapshot['operation'] ?? null;
        if (!is_array($discount) || !is_array($operation) || ($discount['origin'] ?? null) !== 'ALUMNE_PRISMA'
            || ($discount['mode'] ?? null) !== 'FIXED_PRICE'
            || ($discount['rule_version'] ?? null) !== 'UC019_DENIED_AP_FROZEN_V1'
            || !self::uuid($operation['uuid'] ?? null) || !self::uuid($operation['line_uuid'] ?? null)
            || !self::uuid($discount['validation_uuid'] ?? null)
            || (array_key_exists('TIPUS_DESC',$inscription) && (string)$inscription['TIPUS_DESC'] !== '1')
            || (array_key_exists('VALID_DESC',$inscription) && (string)$inscription['VALID_DESC'] !== '2')) {
            throw SifException::conflict('Novice denied USOC AP intent has no approved pricing lineage.');
        }
        $ops = self::rows($db, 'SELECT * FROM commercial_operation WHERE UUID_OPERATION=? FOR UPDATE', [$operation['uuid']]);
        $validations = self::rows($db, 'SELECT * FROM discount_validation WHERE UUID_VALIDATION=? FOR UPDATE', [$discount['validation_uuid']]);
        $lines = self::rows($db, 'SELECT * FROM commercial_operation_line WHERE UUID_LINE=? FOR UPDATE', [$operation['line_uuid']]);
        $people = self::rows($db, "SELECT PARTY_KEY,NIF_CIF FROM commercial_operation_party
            WHERE UUID_OPERATION=? AND PARTY_ROLE='PARTICIPANT' LIMIT 2 FOR UPDATE", [$operation['uuid']]);
        if (count($ops)!==1 || count($validations)!==1 || count($lines)!==1 || count($people)!==1) {
            throw SifException::conflict('Novice denied USOC AP authority is missing or ambiguous.');
        }
        $op=$ops[0]; $validation=$validations[0]; $line=$lines[0];
        $price=self::json($op['PRICE_SNAPSHOT_JSON'] ?? null); $rule=self::json($validation['RULE_SNAPSHOT_JSON'] ?? null);
        $id=self::id($inscription['ID']); $net=self::cents($price['net_amount'] ?? null);
        $base=self::cents($price['gross_amount'] ?? null); $reduction=self::cents($price['discount_amount'] ?? null);
        if ($op['UUID_OPERATION']!==$operation['uuid'] || $op['UUID_OPERATION']===($novice['UUID_OPERATION'] ?? null)
            || ($op['SOURCE_TYPE'] ?? null)!=='CURS' || self::id($op['SOURCE_ID'] ?? null)!==$id
            || ($op['PRODUCT_CODE'] ?? null)!=='JASOM' || ($op['PRODUCT_EDITION'] ?? null)!==$novice['PRODUCT_EDITION']
            || ($op['CURRENCY'] ?? null)!=='EUR' || ($op['IDEMPOTENCY_KEY'] ?? null)!=='UC020|ALUMNE_PRISMA|INSCRIPCIO:'.$id
            || ($price['price_rule_version'] ?? null)!=='UC019_DENIED_AP_FROZEN_V1'
            || ($price['price_source']['request_id'] ?? null)!==$decision['REQUEST_ID']
            || $net<=0 || $base<=$net || $base-$net!==$reduction
            || self::cents($op['NET_AMOUNT'] ?? null)!==$net || self::cents($op['GROSS_AMOUNT'] ?? null)!==$base
            || self::cents($op['DISCOUNT_AMOUNT'] ?? null)!==$reduction
            || self::cents($discount['base'] ?? null)!==$base || self::cents($discount['amount'] ?? null)!==$reduction
            || ($validation['UUID_OPERATION'] ?? null)!==$op['UUID_OPERATION']
            || ($validation['UUID_VALIDATION'] ?? null)!==$discount['validation_uuid']
            || ($validation['DISCOUNT_TYPE'] ?? null)!=='ALUMNE_PRISMA' || ($validation['STATUS'] ?? null)!=='VALIDATED'
            || ($validation['RULE_VERSION'] ?? null)!=='UC019_DENIED_AP_FROZEN_V1'
            || self::cents($validation['RESULT_DISCOUNT_AMOUNT'] ?? null)!==$reduction
            || ($rule['decision'] ?? null)!=='ELIGIBLE' || ($rule['reason'] ?? null)!=='USOC_DENIAL_OFFER_AT_DECISION_TIME'
            || ($rule['rule_version'] ?? null)!=='UC019_DENIED_AP_FROZEN_V1'
            || ($rule['evidence']['source_type'] ?? null)!=='USOC_DENIAL_OFFER'
            || self::id($rule['evidence']['source_id'] ?? null)!==$id
            || ($rule['evidence']['request_id'] ?? null)!==$decision['REQUEST_ID']
            || ($validation['SUBJECT_PARTY_KEY'] ?? null)!==($people[0]['PARTY_KEY'] ?? null)
            || trim((string)($people[0]['PARTY_KEY'] ?? ''))==='' || self::identity((string)($people[0]['NIF_CIF'] ?? ''))!==$identity
            || ($line['UUID_LINE'] ?? null)!==$operation['line_uuid'] || ($line['UUID_OPERATION'] ?? null)!==$op['UUID_OPERATION']
            || ($line['PARTICIPANT_PARTY_KEY'] ?? null)!==$people[0]['PARTY_KEY']
            || ($line['PRODUCT_CODE'] ?? null)!=='JASOM' || ($line['PRODUCT_EDITION'] ?? null)!==$novice['PRODUCT_EDITION']
            || ($line['PRICE_RULE_VERSION'] ?? null)!=='UC019_DENIED_AP_FROZEN_V1'
            || self::cents($line['NET_AMOUNT'] ?? null)!==$net) {
            throw SifException::conflict('Novice denied USOC AP contract no longer matches its frozen authority.');
        }
        return ['amount_cents'=>$net, 'discount_type'=>1, 'payment_model'=>'DENIED_USOC_PRISMA',
            'price_ref'=>$decision['REQUEST_ID'], 'price_id'=>self::id($price['price_source']['id_preu'] ?? null)];
    }

    /** Both payers must be reconciled; only the student's invoice is eligible promotional value. */
    private static function financing(\PDO $db, int $id, int $idpag, array $contract, array $receipts): array
    {
        $cases = self::rows($db, 'SELECT * FROM usoc_financing_case WHERE ID_INSC=? AND IDPAG=? LIMIT 2 FOR UPDATE', [$id,$idpag]);
        if (count($cases)!==1) throw SifException::conflict('Novice financed USOC case is missing or ambiguous.');
        $case=$cases[0]; $student=$case['UUID_STUDENT_INVOICE'] ?? null;
        $entity=in_array($case['UUID_ENTITY_INVOICE'] ?? null,[null,''],true)?null:$case['UUID_ENTITY_INVOICE'];
        if (!self::uuid($case['UUID_CASE'] ?? null) || self::id($case['ID_INSC'] ?? null)!==$id
            || self::id($case['IDPAG'] ?? null)!==$idpag || !self::uuid($student)
            || ($entity!==null && (!self::uuid($entity) || $entity===$student))
            || self::cents($case['STUDENT_AMOUNT'] ?? null)!==$contract['amount_cents']
            || self::cents($case['ENTITY_AMOUNT'] ?? null)!==$contract['entity_amount_cents']
            || !in_array($case['STATUS'] ?? null,['PENDING_ENTITY_INVOICE','ENTITY_INVOICED','ENTITY_PARTIAL','FINANCING_RECONCILED'],true)
            || ($case['STUDENT_PAYMENT_STATUS'] ?? null)!=='PAID'
            || !in_array($case['ENTITY_PAYMENT_STATUS'] ?? null,['PENDING','PARTIAL','PAID'],true)) {
            throw SifException::conflict('Novice financed USOC case differs from its frozen obligations.');
        }
        foreach ($receipts as $receipt) {
            if (($receipt['UUID_FACTURA'] ?? null)!==$student) {
                throw SifException::conflict('Novice financed USOC student receipts include another invoice.');
            }
        }
        $ready=$case['STATUS']==='FINANCING_RECONCILED';
        if ($ready && ($entity===null || $case['ENTITY_PAYMENT_STATUS']!=='PAID')) {
            throw SifException::conflict('Novice financed USOC reconciliation is incomplete.');
        }
        return ['uuid_case'=>$case['UUID_CASE'], 'student_invoice_uuid'=>$student,
            'entity_invoice_uuid'=>$entity, 'student_amount_cents'=>$contract['amount_cents'],
            'entity_amount_cents'=>$contract['entity_amount_cents'], 'ready'=>$ready];
    }

    private static function rows(\PDO $db, string $sql, array $parameters): array
    {
        $q=$db->prepare($sql);
        if ($q===false || $q->execute($parameters)!==true) throw SifException::unavailable('Novice USOC contract read failed.');
        $rows=$q->fetchAll(\PDO::FETCH_ASSOC);
        if (!is_array($rows) || !in_array($q->errorCode(),['00000','02000'],true)) {
            throw SifException::unavailable('Novice USOC contract result incomplete.');
        }
        return $rows;
    }
    private static function json(mixed $raw): array
    {
        try { $value=is_string($raw)?json_decode($raw,true,64,JSON_THROW_ON_ERROR):null; }
        catch (\JsonException) { $value=null; }
        if (!is_array($value)) throw SifException::conflict('Novice USOC frozen snapshot invalid.');
        return $value;
    }
    private static function cents(mixed $value): int
    {
        try { return DecimalAmount::cents($value); }
        catch (\InvalidArgumentException) { throw SifException::conflict('Novice USOC amount is not exact.'); }
    }
    private static function id(mixed $value): int
    {
        if ((!is_int($value) && !is_string($value)) || !preg_match('/^[1-9][0-9]{0,9}$/D',(string)$value)
            || (int)$value>2147483647) throw SifException::conflict('Novice USOC source identifier invalid.');
        return (int)$value;
    }
    private static function uuid(mixed $value): bool
    { return is_string($value) && preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/D',$value)===1; }
    private static function sha(mixed $value): bool
    { return is_string($value) && preg_match('/^[a-f0-9]{64}$/D',$value)===1; }
    private static function identity(string $value): string
    { return strtoupper((string)preg_replace('/[\s.\-]+/u','',trim($value))); }
}
