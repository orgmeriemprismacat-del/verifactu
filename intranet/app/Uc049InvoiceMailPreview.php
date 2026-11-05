<?php

declare(strict_types=1);

/** Browser boundary: only an audited summary, never a recipient or PDF bytes. */
final class Uc049InvoiceMailPreview
{
    public static function documentId(array $body): int
    {
        $id = $body['document_id'] ?? null;
        if (array_keys($body) !== ['document_id']
            || (!is_int($id) && !is_string($id))
            || preg_match('/^[1-9][0-9]{0,9}$/D', (string) $id) !== 1
            || (int) $id > 2147483647) {
            throw new RuntimeException('UC049 preview requires only a valid document id', 422);
        }
        return (int) $id;
    }

    public static function forBrowser(array $response, string $deliveryScope = 'DEV_QA_REDIRECT_ONLY'): array
    {
        if (!in_array($deliveryScope, ['DEV_QA_REDIRECT_ONLY', 'CONFIRMED_FISCAL_CONTACT'], true)) {
            throw new RuntimeException('UC049 invalid preview scope', 502);
        }
        $fiscal = $deliveryScope === 'CONFIRMED_FISCAL_CONTACT';
        $pairs = [
            'SINGLE_ENROLLMENT_UNVERIFIED' => 'VERIFIED_RECIPIENT_EVIDENCE_MISSING',
            'COMPLEX_REVIEW_REQUIRED' => 'COMPLEX_FISCAL_RECEIVER_SCOPE',
        ];
        $scope = $response['relation_scope'] ?? null;
        $qa = $response[$fiscal ? 'fiscal_preview' : 'qa_preview'] ?? null;
        if (($response['ok'] ?? null) !== true
            || ($response['status'] ?? null) !== 'REVIEW_REQUIRED'
            || ($response['kind'] ?? null) !== 'INVOICE_PDF_REVIEW'
            || ($response['document_integrity_verified'] ?? null) !== true
            || ($response['recipient_authorization'] ?? null) !== ($fiscal ? $deliveryScope : 'NOT_PROVEN')
            || ($response['send_allowed'] ?? null) !== $fiscal
            || ($response['outbox_queued'] ?? null) !== false
            || !is_string($scope) || !array_key_exists($scope, $pairs)
            || ($response['reason'] ?? null) !== $pairs[$scope]
            || !in_array($response['fiscal_contact_evidence'] ?? null,
                ['NO_OPERATOR_CONFIRMATION_RECORD', 'UC069_OPERATOR_SNAPSHOT_CONFIRMED'], true)
            || ($fiscal && ($response['fiscal_contact_evidence'] ?? null) !== 'UC069_OPERATOR_SNAPSHOT_CONFIRMED')
            || !is_array($qa)
            || ($qa['delivery_scope'] ?? null) !== $deliveryScope
            || ($qa['attachment_name'] ?? null) !== ($fiscal ? 'factura.pdf' : 'factura-dev-qa.pdf')
            || !self::safeText($qa['subject'] ?? null, 185, false)
            || (!$fiscal && !str_starts_with($qa['subject'], '[QA] '))
            || !self::safeText($qa['text'] ?? null, 1300, true)
        ) {
            throw new RuntimeException('UC049 unexpected audited QA preview', 502);
        }
        return [
            'ok' => true,
            'status' => 'REVIEW_REQUIRED',
            'subject_preview' => $qa['subject'],
            'text_preview' => $qa['text'],
            'attachment_name' => $qa['attachment_name'],
            'delivery_scope' => $deliveryScope,
            'document_integrity_verified' => true,
            'relation_scope' => $scope,
            'reason' => $response['reason'],
            'fiscal_contact_evidence' => $response['fiscal_contact_evidence'],
            'recipient_authorization' => $fiscal ? $deliveryScope : 'NOT_PROVEN',
            'send_allowed' => $fiscal,
            'outbox_queued' => false,
        ];
    }

    private static function safeText(mixed $value, int $limit, bool $multiline): bool
    {
        if (!is_string($value) || $value === '' || strlen($value) > $limit
            || preg_match('//u', $value) !== 1) {
            return false;
        }
        $pattern = $multiline
            ? '/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F\p{Cf}<>]/u'
            : '/[\p{C}<>]/u';
        return preg_match($pattern, $value) === 0;
    }
}
