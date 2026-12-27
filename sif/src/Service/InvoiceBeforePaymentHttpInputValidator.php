<?php

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/** Validate the signed UC-004 HTTP contract before loading legacy data. */
final class InvoiceBeforePaymentHttpInputValidator
{
    /**
     * PHP associative JSON decoding converts {"0":11} into [11].
     * Refuse an object masquerading as a signed selection array.
     */
    public static function assertRawJsonSelectionArray(string $rawBody): void
    {
        $wire = json_decode($rawBody, false);
        if (!$wire instanceof \stdClass
            || !property_exists($wire, 'inscription_ids')
            || !is_array($wire->inscription_ids)) {
            throw SifException::validation('Invoice before payment inscription_ids must be a JSON array');
        }
        if (property_exists($wire,'multiline') && (!$wire->multiline instanceof \stdClass
            || !is_array($wire->multiline->free_lines??null))) {
            throw SifException::validation('UC004 multiline free_lines must be a JSON array');
        }
    }

    public static function normalize(array $payload): array
    {
        $version = $payload['contract_version'] ?? null;
        if (!is_string($version) || !in_array(trim($version), ['UC004-V1', 'UC004-V2', 'UC004-V3', 'UC004-V4', 'UC004-V5', 'UC004-V6', 'UC004-V7'], true)) {
            throw SifException::validation('Unsupported invoice-before-payment contract version');
        }

        $version = trim($version);
        $rawIds = $payload['inscription_ids'] ?? null;
        if (!is_array($rawIds) || !array_is_list($rawIds)
            || $rawIds === [] || count($rawIds) > 200) {
            throw SifException::validation('Invalid invoice before payment inscription_ids');
        }
        $ids = [];
        $seen = [];
        foreach ($rawIds as $rawId) {
            $id = self::positiveId($rawId, 'inscription ID');
            if (isset($seen[$id])) {
                throw SifException::validation('Duplicate invoice before payment inscription ID');
            }
            $ids[] = $id;
            $seen[$id] = true;
        }
        sort($ids, SORT_NUMERIC);

        $entityId = self::positiveId($payload['entity_id'] ?? null, 'entity_id');

        $context = [];
        // Version the signed extension: an older SIF must reject V3 instead
        // of silently discarding the operator's electronic-invoice marker.
        if (in_array($version, ['UC004-V3','UC004-V4','UC004-V5','UC004-V6','UC004-V7'], true)) {
            if (!array_key_exists('e_fact', $payload)) {
                throw SifException::validation('UC004-V3 requires e_fact');
            }
            $context['e_fact'] = InvoiceBeforePaymentPayloadBuilder::electronicFlag($payload);
        } elseif (array_key_exists('e_fact', $payload)) {
            throw SifException::validation('UC004-V3 is required for e_fact');
        }
        if (array_key_exists('observations', $payload)) {
            if (!is_string($payload['observations'])) {
                throw SifException::validation('Invalid invoice before payment observations');
            }
            $observations = trim($payload['observations']);
            // Reject malformed Unicode before signing-dependent business
            // preparation. Count characters, not bytes, without assuming
            // that mbstring is installed on the PHP runtime.
            if (preg_match('//u', $observations) !== 1) {
                throw SifException::validation('Invalid invoice before payment observations UTF-8');
            }
            $length = function_exists('mb_strlen')
                ? mb_strlen($observations, 'UTF-8')
                : preg_match_all('/./us', $observations);
            if (!is_int($length) || $length > 500) {
                throw SifException::validation('Invoice before payment observations are too long');
            }
            if ($observations !== '') {
                $context['observations'] = $observations;
            }
        }

        // The operator may supply a missing province without mutating the
        // legacy entitats row. The signed preview and confirmation must carry
        // the same value: its normalized form becomes part of the fingerprint.
        if (array_key_exists('billing_province', $payload)) {
            $context['billing_province'] = InvoiceBeforePaymentProvinceInput::normalize(
                $payload['billing_province']
            );
        }

        $context = array_merge($context, InvoiceBeforePaymentRecipientInput::normalize($payload));
        // UC004-V1 can preview the historical province and observations,
        // but cannot reliably carry newly declared UC087 fiscal identities.
        // Reject those at the SIF boundary even if an old PHP client appears
        // to accept extra arguments without signing their fiscal context.
        if ($version === 'UC004-V1') {
            foreach (['billing_country', 'billing_id_type', 'billing_id_country', 'billing_document'] as $field) {
                if (array_key_exists($field, $context)) {
                    throw SifException::validation(
                        'UC004-V2 is required for explicit fiscal recipient identification'
                    );
                }
            }
        }

        $rawAction = $payload['action'] ?? null;
        $action = is_string($rawAction) ? strtolower(trim($rawAction)) : '';
        if (!in_array($action, ['preview', 'confirm'], true)) {
            throw SifException::validation('Unknown invoice-before-payment action');
        }

        if (($version !== 'UC004-V1' || $action === 'confirm') && !isset($context['billing_country'])) {
            throw SifException::validation('UC069 explicit fiscal country is required');
        }

        if (in_array($version, ['UC004-V4','UC004-V5','UC004-V6','UC004-V7'], true)) {
            if (($payload['mail_review'] ?? null) !== true) throw SifException::validation('UC004 mail review required');
            $context['mail_review'] = true;
            if ($action === 'confirm') {
                $choice = $payload['delivery'] ?? null;
                if (!is_array($choice) || array_keys($choice) !== ['destination','fingerprint']
                    || !in_array($choice['destination'], ['CONTACT','GESTIO','NONE'], true)
                    || !is_string($choice['fingerprint']) || !preg_match('/^[a-f0-9]{64}$/D',$choice['fingerprint']))
                    throw SifException::validation('Invalid UC004 delivery choice');
                $context['delivery'] = $choice;
            } elseif (array_key_exists('delivery',$payload)) throw SifException::validation('Unexpected UC004 delivery choice');
        } elseif (array_key_exists('mail_review',$payload) || array_key_exists('delivery',$payload)) {
            throw SifException::validation('UC004-V4 required for delivery review');
        }
        if (in_array($version, ['UC004-V5','UC004-V6','UC004-V7'], true)) {
            if (!array_key_exists('additional_detail', $payload)) throw SifException::validation('UC004-V5 requires additional_detail');
            $context['additional_detail'] = GroupedUc004Coverage::normalizeAdditionalDetail($payload['additional_detail']);
        } elseif (array_key_exists('additional_detail', $payload)) {
            throw SifException::validation('UC004-V5 required for grouped detail');
        }
        if ($version === 'UC004-V6' || ($version==='UC004-V7' && array_key_exists('responsible_contact',$payload))) {
            $context['responsible_contact'] = self::normalizeContact($payload['responsible_contact'] ?? null);
        } elseif (array_key_exists('responsible_contact', $payload)) {
            throw SifException::validation('UC004-V6 required for invoice-only responsible contact');
        }
        if ($version==='UC004-V7') {
            $context['multiline']=Uc004MultilineModel::normalize($payload['multiline']??null);
        } elseif (array_key_exists('multiline',$payload)) {
            throw SifException::validation('UC004-V7 is required for multiline declaration');
        }
        $fingerprint = null;
        if ($action === 'confirm') {
            if ($version === 'UC004-V1') {
                throw SifException::validation('UC069 fiscal confirmation requires UC004-V2; V1 is preview-only');
            }
            // UC-069: verify consent at the SIF trust boundary, not solely
            // in the browser or INTRANET proxy. The signed internal client
            // must relay the explicit operator acceptance as a JSON boolean.
            if (($payload['confirmed_fiscal_snapshot'] ?? null) !== true) {
                throw SifException::validation('Explicit fiscal snapshot acceptance is required');
            }
            // Propagate the strictly checked acceptance to the command boundary.
            // It is execution authorization, NEVER part of the fiscal snapshot hash.
            $context['confirmed_fiscal_snapshot'] = true;

            $rawFingerprint = $payload['expected_fingerprint'] ?? null;
            if (!is_string($rawFingerprint)
                || preg_match('/^[a-fA-F0-9]{64}$/D', trim($rawFingerprint)) !== 1) {
                throw SifException::validation('Invalid invoice-before-payment expected fingerprint');
            }
            $fingerprint = strtolower(trim($rawFingerprint));
        }

        return [
            'contract_version' => $version,
            'inscription_ids' => $ids,
            'entity_id' => $entityId,
            'context' => $context,
            'action' => $action,
            'expected_fingerprint' => $fingerprint,
        ];
    }

    public static function normalizeContact(mixed $contact): array
    {
        if (!is_array($contact) || count($contact) !== 3
            || array_diff(array_keys($contact), ['name','surname','email']) !== []) {
            throw SifException::validation('Contacte de factura no vàlid');
        }
        $result = [];
        foreach (['name','surname','email'] as $field) {
            $value = $contact[$field] ?? null;
            if (!is_string($value) || preg_match('//u', $value) !== 1
                || preg_match('/[\x00-\x1f\x7f<>]|\p{Cf}/u', $value) === 1
                || preg_match('/\A[\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]*\z/uD', $value) !== 1) {
                throw SifException::validation('Contacte de factura no vàlid');
            }
            $value = trim($value);
            if (strlen($value) > 150 || ($field === 'email' && !filter_var($value, FILTER_VALIDATE_EMAIL))) {
                throw SifException::validation('Correu o nom del responsable no vàlid');
            }
            $result[$field] = $value;
        }
        return $result;
    }

    private static function positiveId(mixed $value, string $field): int
    {
        if (!(is_int($value)
            || (is_string($value) && preg_match('/^[1-9][0-9]*$/D', $value) === 1))) {
            throw SifException::validation('Invalid invoice before payment ' . $field);
        }
        $id = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($id === false) {
            throw SifException::validation('Invalid invoice before payment ' . $field);
        }
        return $id;
    }
}
