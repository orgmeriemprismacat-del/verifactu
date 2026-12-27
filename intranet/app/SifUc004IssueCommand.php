<?php

declare(strict_types=1);

/** UC-004 proxy dispatch; session/CSRF authorization stays at the HTTP entry. */
final class SifUc004IssueCommand
{
    public static function dispatch(
        SifInternalApiClient $client,
        array $actor,
        array $input
    ): array {
        $validated = SifUc004IssueRequestValidator::normalize($input);
        // PHP may silently ignore extra arguments to an old userland method.
        // Do not pretend an old client signed the context it has discarded.
        $capability = SifInternalApiClient::class . '::UC004_RECIPIENT_CONTEXT_VERSION';
        $clientVersion = defined($capability) ? constant($capability) : 0;
        // The province-only V1 preview remains read-only, but ANY UC087
        // recipient identity or a fiscal confirmation needs the real V2 signer.
        // Otherwise an old userland method may discard an extra context arg.
        $requiresV2 = $validated['action'] === 'confirm';
        foreach (['billing_country', 'billing_id_type', 'billing_id_country', 'billing_document'] as $field) {
            if (array_key_exists($field, $validated)) {
                $requiresV2 = true;
                break;
            }
        }
        if (!is_int($clientVersion) || $clientVersion < 1
            || ($requiresV2 && $clientVersion < 2)) {
            throw new RuntimeException('UC004 signed fiscal context client unavailable', 503);
        }
        $context = [];
        if (array_key_exists('e_fact', $validated)) {
            $electronicCapability = SifInternalApiClient::class . '::UC004_E_FACT_CONTEXT_VERSION';
            if (!defined($electronicCapability) || constant($electronicCapability) !== 3) {
                throw new RuntimeException('UC004 signed E_FACT context client unavailable', 503);
            }
            $context['e_fact'] = $validated['e_fact'];
        }
        foreach (['billing_country', 'billing_id_type', 'billing_id_country', 'billing_document'] as $field) {
            if (array_key_exists($field, $validated)) $context[$field] = $validated[$field];
        }
        if (array_key_exists('billing_province', $validated)) {
            $context['billing_province'] = $validated['billing_province'];
        }
        if (($validated['mail_review'] ?? null) === true) {
            $mailCapability = SifInternalApiClient::class . '::UC004_MAIL_CONTEXT_VERSION';
            if (!defined($mailCapability) || constant($mailCapability) !== 4) {
                throw new RuntimeException('UC004 signed mail context unavailable',503);
            }
            $context['mail_review'] = true;
            if ($validated['action'] === 'confirm') $context['delivery'] = $validated['delivery'];
        }
        if (array_key_exists('additional_detail', $validated)) {
            $capability = SifInternalApiClient::class . '::UC004_GROUPED_CONTEXT_VERSION';
            if (!defined($capability) || constant($capability) !== 5) throw new RuntimeException('UC004 grouped signer unavailable',503);
            $context['additional_detail'] = $validated['additional_detail'];
        }
        if (array_key_exists('responsible_contact', $validated)) {
            $capability = SifInternalApiClient::class . '::UC004_CONTACT_CONTEXT_VERSION';
            if (!defined($capability) || constant($capability) !== 6) throw new RuntimeException('UC004 contact signer unavailable',503);
            $context['responsible_contact'] = $validated['responsible_contact'];
        }
        if (array_key_exists('multiline', $validated)) {
            $capability = SifInternalApiClient::class . '::UC004_MULTILINE_CONTEXT_VERSION';
            if (!defined($capability) || constant($capability) !== 7) throw new RuntimeException('UC004 multiline signer unavailable',503);
            $context['multiline'] = $validated['multiline'];
        }
        if ($validated['action'] === 'preview') {
            return $client->previewInvoiceBeforePayment(
                $actor['actor_id'], $actor['roles'],
                $validated['inscription_ids'], $validated['entity_id'],
                $validated['observations'], $context
            );
        }
        $context['confirmed_fiscal_snapshot'] = $validated['confirmed_fiscal_snapshot'];
        return $client->confirmInvoiceBeforePayment(
            $actor['actor_id'], $actor['roles'],
            $validated['inscription_ids'], $validated['entity_id'],
            $validated['expected_fingerprint'], $validated['observations'], $context
        );
    }
}
