<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Repository\NotificationOutboxRepository;

/**
 * Read-only reconciliation of an exact, previously accepted direct UC004
 * command. Never reconstruct from mutable WEB/INTRANET, reserve a new number,
 * enqueue mail, publish a payment link or invoke the fiscal issuer.
 */
final class InvoiceBeforePaymentConfirmedRecovery
{
    public function find(\PDO $db, array $validated, string $actorId): ?array
    {
        if (($validated['action'] ?? null) !== 'confirm'
            || ($validated['context']['confirmed_fiscal_snapshot'] ?? null) !== true) {
            throw SifException::validation('UC004 recovery requires explicit signed confirmation');
        }
        $ids = $validated['inscription_ids'];
        $entityId = $validated['entity_id'];
        $hash = $validated['expected_fingerprint'];
        $environment = strtoupper(trim((string) (getenv('SIF_ENV') ?: 'LOCAL')));
        $key = InvoiceBeforePaymentServerPayloadAssembler::selectionKey($entityId, $ids);
        $rows = self::rows($db, 'SELECT UUID_FACTURA, NUM_VISIBLE, IDEMPOTENCY_PAYLOAD_HASH, TIPUS_FACTURA,
            TIPUS_SERIE, EMESA_ABANS_COBRAMENT, E_FACT, ESTAT_FACTURA, ESTAT_COBRAMENT, CREATED_BY
            FROM factura WHERE IDEMPOTENCY_KEY = ? LIMIT 2', [$key]);
        if ($rows === []) return null;
        $f = $rows[0];
        $uuid = $f['UUID_FACTURA'];
        if (count($rows) !== 1 || !hash_equals((string) $f['IDEMPOTENCY_PAYLOAD_HASH'], $hash)
            || $f['CREATED_BY'] !== $actorId || $f['TIPUS_FACTURA'] !== 'F1' || $f['TIPUS_SERIE'] !== 'A'
            || (int) $f['EMESA_ABANS_COBRAMENT'] !== 1
            || !is_string($uuid) || !preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/D', $uuid)
            || !is_string($f['NUM_VISIBLE']) || trim($f['NUM_VISIBLE']) === '') {
            throw SifException::conflict('UC004 existing invoice does not match the accepted command');
        }
        $profiles = self::rows($db, "SELECT VERSION_NO, SNAPSHOT_HASH, BILLING_SNAPSHOT_JSON, ACTOR_ID
            FROM billing_profile_history WHERE SUBJECT_TYPE='FACTURA' AND SUBJECT_ID=? LIMIT 2", [$uuid]);
        $profile = $profiles[0] ?? [];
        $p = json_decode((string) ($profile['BILLING_SNAPSHOT_JSON'] ?? ''), true);
        if (count($profiles) !== 1 || (int) ($profile['VERSION_NO'] ?? 0) !== 1
            || ($profile['ACTOR_ID'] ?? null) !== $actorId
            || !hash_equals((string) ($profile['SNAPSHOT_HASH'] ?? ''), $hash)
            || !is_array($p) || !hash_equals((new PayloadIdempotencyValidator())->calculateHash($p), $hash)
            || ($p['idempotency_key'] ?? null) !== $key) {
            throw SifException::conflict('UC004 original fiscal acceptance is missing or different');
        }
        $ctx = $p['uc004_context'] ?? [];
        $billing = $p['billing'] ?? [];
        $context = $validated['context'];
        if (($ctx['inscription_ids'] ?? null) !== $ids || ($ctx['billing_entity_id'] ?? null) !== $entityId
            || ($p['created_by'] ?? null) !== $actorId || ($p['uc004_invoice_before_payment'] ?? null) !== 1
            || (int) $f['E_FACT'] !== InvoiceBeforePaymentPayloadBuilder::electronicFlag($context)
            || InvoiceBeforePaymentPayloadBuilder::electronicFlag($p) !== (int) $f['E_FACT']
            || ($ctx['observations'] ?? null) !== ($context['observations'] ?? null)
            || ($ctx['additional_detail'] ?? null) !== ($context['additional_detail'] ?? null)
            || ($ctx['multiline'] ?? null) !== ($context['multiline'] ?? null)
            || ($ctx['responsible_contact'] ?? null) !== ($context['responsible_contact'] ?? null)) {
            throw SifException::conflict('UC004 signed selection or invoice details differ from original confirmation');
        }
        foreach (['billing_country'=>'country','billing_id_type'=>'id_type','billing_id_country'=>'id_country',
                  'billing_document'=>'nif','billing_province'=>'province'] as $input => $field) {
            $declared = ($ctx[$input.'_source'] ?? null) === 'OPERATOR_DECLARED';
            if ($declared !== array_key_exists($input, $context)
                || ($declared && ($billing[$field] ?? null) !== $context[$input])) {
                throw SifException::conflict('UC004 signed fiscal data differ from original confirmation');
            }
        }
        $audit = self::rows($db, "SELECT ACTOR_ID, AFTER_HASH FROM sif_audit_event
            WHERE RESOURCE_TYPE='FACTURA' AND RESOURCE_ID=? AND ACTION='CONFIRM_FISCAL_SNAPSHOT'
            AND RESULT='SUCCEEDED' AND SOURCE_CHANNEL='INTRANET' AND SOURCE_ENVIRONMENT=? LIMIT 2", [$uuid,$environment]);
        $alta = self::rows($db, "SELECT UUID_FACTURA FROM factura_registres WHERE UUID_FACTURA=?
            AND TIPUS_REGISTRE='ALTA' LIMIT 2", [$uuid]);
        if (count($audit) !== 1 || $audit[0]['ACTOR_ID'] !== $actorId
            || !hash_equals((string) $audit[0]['AFTER_HASH'], $hash) || count($alta) !== 1) {
            throw SifException::conflict('UC004 original fiscal acceptance or registration is not proven');
        }
        $relations = self::rows($db, "SELECT SOURCE_ID FROM fact_rels WHERE UUID_FACTURA=?
            AND SOURCE_TYPE='INSCRIPCIO' AND RELATION_TYPE='ORIGIN' ORDER BY SOURCE_ID LIMIT 201", [$uuid]);
        $actualIds = array_map(static fn(array $r): int => (int) $r['SOURCE_ID'], $relations);
        sort($actualIds, SORT_NUMERIC);
        if ($actualIds !== $ids) throw SifException::conflict('UC004 original coverage differs from signed selection');
        if (isset($ctx['line_schema'])) GroupedUc004Coverage::validate($p);

        $result = ['ok'=>true,'idempotency_reused'=>true,'uuid_factura'=>$uuid,
            'num_visible'=>$f['NUM_VISIBLE'],'invoice_status'=>$f['ESTAT_FACTURA'],'payment_status'=>$f['ESTAT_COBRAMENT'],
            'action'=>'confirm','fingerprint'=>$hash,'fingerprint_verified'=>true,
            'fiscal_confirmation_hash'=>$hash,'fiscal_confirmation_version'=>1,
            'payment_registered'=>false,'emesa_abans_cobrament'=>1,'e_fact'=>(int)$f['E_FACT'],
            'selection'=>['ids'=>$ids,'count'=>count($ids)],
            'billing'=>['entity_id'=>$entityId,'responsible'=>$ctx['responsible_contact']??null]+$billing];
        if(($ctx['line_schema']??null)===Uc004MultilineModel::SCHEMA)$result['projection_required']=true;
        $decisions = self::rows($db, "SELECT ACTOR_ID, CHANGESET_JSON FROM sif_audit_event
            WHERE RESOURCE_TYPE='FACTURA' AND RESOURCE_ID=? AND ACTION='UC004_DIRECT_MAIL_DECISION'
            AND RESULT='SUCCEEDED' AND SOURCE_CHANNEL='INTRANET' AND SOURCE_ENVIRONMENT=? LIMIT 2", [$uuid,$environment]);
        if (($context['mail_review'] ?? null) !== true) {
            if ($decisions !== []) throw SifException::conflict('UC004 original delivery choice required');
            return $result;
        }
        $decision = $decisions[0] ?? [];
        $evidence = json_decode((string) ($decision['CHANGESET_JSON'] ?? ''), true);
        $choice = $context['delivery'];
        if (count($decisions)!==1 || ($decision['ACTOR_ID']??null)!==$actorId
            || !is_array($evidence) || ($evidence['mode']??null)!=='UC004_DIRECT'
            || ($evidence['destination']??null)!==$choice['destination']
            || ($evidence['choice']['destination']??null)!==$choice['destination']
            || !hash_equals((string)($evidence['choice']['fingerprint']??''),$choice['fingerprint'])) {
            throw SifException::conflict('UC004 original delivery choice differs or is missing');
        }
        if ($choice['destination']==='NONE') {
            $result['mail_delivery']=['status'=>'NOT_REQUESTED','destination'=>'NONE'];
        } else {
            // The invoice is proven independently of the notification outbox.
            // Missing or unavailable delivery evidence is not a new issuance.
            $result['mail_delivery']=['status'=>'REVIEW_REQUIRED','destination'=>$choice['destination']];
            try {
                $repo=new NotificationOutboxRepository(new UuidGenerator());
                $a=$repo->findByIdempotencyKey($db,'MANUAL_LINKED_MAIL|'.$uuid.'|PRIMARY');
                $b=$repo->findByIdempotencyKey($db,'MANUAL_LINKED_MAIL|'.$uuid.'|COPY');
                if ($a && $b && ($a['UUID_NOTIFICATION']??null)===($evidence['primary']??null)
                    && ($b['UUID_NOTIFICATION']??null)===($evidence['copy']??null)
                    && ($a['TEMPLATE_CODE']??null)===ManualWorkspaceInvoiceMail::DIRECT_PRIMARY
                    && ($b['TEMPLATE_CODE']??null)===ManualWorkspaceInvoiceMail::DIRECT_COPY) {
                    $result['mail_delivery']=['status'=>'QUEUED','destination'=>$choice['destination'],
                        'primary_status'=>$a['STATUS'],'copy_status'=>$b['STATUS']];
                }
            } catch (\Throwable) {
                error_log('SIF_UC004_RECOVERY_DELIVERY_REVIEW');
            }
        }
        return $result;
    }

    private static function rows(\PDO $db, string $sql, array $params): array
    {
        $stmt=$db->prepare($sql);
        if (!$stmt || !$stmt->execute($params)) throw SifException::unavailable('UC004 recovery lookup unavailable');
        $rows=$stmt->fetchAll(\PDO::FETCH_ASSOC);
        if (!is_array($rows) || !in_array($stmt->errorCode(), ['00000','02000'], true)) throw SifException::unavailable('UC004 recovery lookup unavailable');
        return $rows;
    }
}
