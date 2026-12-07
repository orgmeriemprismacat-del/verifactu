<?php
declare(strict_types=1);
namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/** Manual WEB mapping maintenance. Never modifies issued fiscal origins or money. */
final class FactRelationMaintenancePolicy
{
    public const VERSION = 'UC044-WEB-MAPPING-V2';

    public function plan(array $snapshot, int $linkId, string $operation, ?int $targetGroup): array
    {
        if (!in_array($operation, ['MARK_REVIEW','VERIFY_LINK','REPAIR_GROUP'], true)) {
            throw SifException::validation('UC044_OPERATION_INVALID');
        }
        $invoice=$snapshot['invoice']??[];
        $rawUuid=$invoice['UUID_FACTURA']??null;
        // UUIDs read from older SIF rows may contain uppercase hexadecimal;
        // normalize trusted persisted identity, while keeping strict UUID validation.
        $uuid=self::uuid(is_string($rawUuid)?strtolower($rawUuid):$rawUuid);
        $links=$snapshot['links']??[];
        $matches=array_values(array_filter($links, static fn(array $r): bool => (int)$r['ID']===$linkId));
        if (count($matches)!==1) throw SifException::notFound('UC044_LINK_NOT_FOUND');
        $before=self::link($matches[0]);
        if (strtolower($before['SIF_UUID_FACTURA'])!==$uuid) throw SifException::conflict('UC044_WRONG_DOCUMENT');
        if (!in_array($before['SYNC_STATE'], ['PENDING','VERIFIED','REVIEW_REQUIRED'], true)) {
            throw SifException::conflict('UC044_LINK_STATE_INVALID');
        }
        $after=$before;
        if ($operation==='MARK_REVIEW') {
            if ($targetGroup!==null) throw SifException::validation('UC044_UNEXPECTED_TARGET');
            $after['SYNC_STATE']='REVIEW_REQUIRED';
        } else {
            // A migrated document needs the separate historical reconciliation policy.
            if (!in_array($invoice['ESTAT_FACTURA']??'', ['ISSUED','RECTIFIED'], true)
                || ($invoice['SOURCE_CHANNEL']??'')==='MIGRACIO'
                || ($invoice['ESTAT_AEAT']??'')==='NO_VERIFACTU') {
                throw SifException::conflict('UC044_DOCUMENT_REQUIRES_CLASSIFICATION');
            }
            $fiscalType=$invoice['TIPUS_FACTURA']??'';
            if (!in_array($fiscalType,['F1','F2','R1','R3','R4'],true)) {
                throw SifException::conflict('UC044_FISCAL_TYPE_OUT_OF_SCOPE');
            }
            $type=str_starts_with($fiscalType,'R')?'RECTIFICATIVA':'INVOICE';
            if ($before['TIPUS_DOCUMENT']!==$type) throw SifException::conflict('UC044_DOCUMENT_TYPE_CONFLICT');
            if ($type==='RECTIFICATIVA') {
                // Match WebInvoiceRelationWriter: resolved enrollment origins from
                // the original invoice never replace the R document's own
                // explicit SIF rectification link.
                $hasRectificationLink=false;
                foreach ($snapshot['relations']??[] as $relation) {
                    if (is_string($relation['UUID_FACTURA']??null)
                        && strtolower($relation['UUID_FACTURA'])===$uuid
                        && ($relation['SOURCE_TYPE']??null)==='RECTIFICATIVA') {
                        $hasRectificationLink=true;
                        break;
                    }
                }
                if (!$hasRectificationLink) {
                    throw SifException::conflict('UC044_RECTIFICATION_SOURCE_LINK_MISSING');
                }
            }
            $origins=[];
            $lines=[];
            foreach ($snapshot['lines']??[] as $line) $lines[(string)$line['ID']]=$line;
            foreach ($snapshot['relations']??[] as $relation) {
                if (($relation['SOURCE_TYPE']??'')!=='INSCRIPCIO') continue;
                // Manual verification is stricter than an import hint: no invented group.
                $id=self::id($relation['SOURCE_ID']??null);
                $group=self::id($relation['FACTURA_RELACIONADA']??null);
                if (($relation['ID_FACTURA_LINIA']??null)!==null) {
                    $line=$lines[(string)$relation['ID_FACTURA_LINIA']]??null;
                    if ($line===null || $line['UUID_FACTURA']!==$relation['UUID_FACTURA']
                        || ($line['SOURCE_TYPE']!==null && $line['SOURCE_TYPE']!=='INSCRIPCIO')
                        || ($line['SOURCE_ID']!==null && self::id($line['SOURCE_ID'])!==$id)) {
                        throw SifException::conflict('UC044_ORIGIN_LINE_CONFLICT');
                    }
                }
                $origins[]=['source_type'=>'INSCRIPCIO','source_id'=>$id,'factura_relacionada'=>$group];
            }
            $rows=array_map(static fn(array $r): array => [
                'id'=>$r['ID'],'factura_relacionada'=>$r['FACTURA_RELACIONADA'],
                'academic_year'=>$r['ANY'],'entity'=>$r['ENTITAT'],
            ],$snapshot['enrollments']??[]);
            $plan=(new WebSifInvoiceBridgePlanner())->plan([
                'uuid_factura'=>$uuid,'document_type'=>$type,'confirmed_in_sif'=>true,
            ],$origins,$rows);
            if ($plan['reason_codes']!==['LIVE_SIF_AND_SCOPE_REVALIDATION_REQUIRED','GROUP_MEMBERSHIP_NOT_INDIVIDUAL_AUTHORIZATION']) {
                throw SifException::conflict('UC044_ORIGIN_SCOPE_CONFLICT');
            }
            if ($operation==='VERIFY_LINK' && $targetGroup!==null) throw SifException::validation('UC044_UNEXPECTED_TARGET');
            $target=$operation==='VERIFY_LINK'?$before['FACTURA_RELACIONADA']:$targetGroup;
            $candidateGroups=array_column($plan['candidates'],'factura_relacionada');
            if ($target===null || !in_array($target,$candidateGroups,true)) {
                throw SifException::conflict('UC044_TARGET_NOT_SUPPORTED_BY_SIF');
            }
            foreach ($links as $link) {
                if ((int)$link['ID']!==$linkId && (int)$link['FACTURA_RELACIONADA']===$target) {
                    throw SifException::conflict('UC044_DUPLICATED_GROUP_DOCUMENT');
                }
            }
            $after['FACTURA_RELACIONADA']=$target;
            $after['SYNC_STATE']='VERIFIED';
        }
        return ['policy_version'=>self::VERSION,'operation'=>$operation,'before'=>$before,'after'=>$after,
            'fingerprint'=>self::hash(['policy'=>self::VERSION,'snapshot'=>$snapshot,
                'link_id'=>$linkId,'operation'=>$operation,'target_group'=>$targetGroup,
                // Bind the approved before/after transformation as well as
                // its inputs. A future policy change must not reuse a V1 preview.
                'before'=>$before,'after'=>$after]),
            'mutation_required'=>$before!==$after,'fiscal_mutation_authorized'=>false,
            'payment_authorized'=>false,'individual_invoice_access_authorized'=>false];
    }

    public static function uuid(mixed $value): string
    {
        if (!is_string($value) || preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/D',$value)!==1) {
            throw SifException::validation('UC044_UUID_INVALID');
        }
        return $value;
    }

    public static function id(mixed $value): int
    {
        if ((!is_int($value) && !is_string($value))
            || preg_match('/^[1-9][0-9]{0,9}$/D',(string)$value)!==1
            || strlen((string)$value)===10 && strcmp((string)$value,'2147483647')>0) {
            throw SifException::conflict('UC044_ID_OR_GROUP_UNDETERMINED');
        }
        return (int)$value;
    }

    public static function link(array $row): array
    {
        foreach (['SIF_UUID_FACTURA','TIPUS_DOCUMENT','SYNC_STATE','IDEMPOTENCY_KEY'] as $key) {
            if (!isset($row[$key]) || !is_string($row[$key])) throw SifException::conflict('UC044_INCOMPLETE_LINK');
        }
        return ['ID'=>self::id($row['ID']??null),'FACTURA_RELACIONADA'=>self::id($row['FACTURA_RELACIONADA']??null),
            'SIF_UUID_FACTURA'=>strtolower($row['SIF_UUID_FACTURA']),'TIPUS_DOCUMENT'=>$row['TIPUS_DOCUMENT'],
            'SYNC_STATE'=>$row['SYNC_STATE'],'IDEMPOTENCY_KEY'=>$row['IDEMPOTENCY_KEY']];
    }

    public static function hash(array $value): string
    {
        return hash('sha256',self::json($value));
    }

    public static function json(array $value): string
    {
        return json_encode($value,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR);
    }
}
