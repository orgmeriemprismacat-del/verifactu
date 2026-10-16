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
        if (!defined($capability) || constant($capability) !== 1) {
            throw new RuntimeException('UC004 signed fiscal context client unavailable', 503);
        }
        $context = [];
        foreach (['billing_country', 'billing_id_type', 'billing_id_country'] as $field) {
            if (array_key_exists($field, $validated)) $context[$field] = $validated[$field];
        }
        if (array_key_exists('billing_province', $validated)) {
            $context['billing_province'] = $validated['billing_province'];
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
