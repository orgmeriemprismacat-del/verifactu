<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/**
 * PACK/GRUP negative emails. CURS keeps its approved legacy composer.
 * Re-reads the exact immutable bank identity both before and after SMTP claim.
 */
final class RedsysDeniedPaymentNoticeComposer
{
    /** @return array{ready:bool,to:string,subject:string,text:string,html:string,attachments:array} */
    public function prepare(\PDO $sif, array $row, ?\PDO $legacy = null): array
    {
        if (!in_array($row['STATUS'] ?? null, ['PENDING','SENDING'], true)
            || ($row['UUID_FACTURA'] ?? null) !== null
            || ($row['UUID_PAYMENT'] ?? null) !== null
            || ($row['TEMPLATE_VERSION'] ?? null) !== 'v1') {
            throw SifException::conflict('Denied-payment notification state invalid');
        }
        $code = (string) ($row['TEMPLATE_CODE'] ?? '');
        $type = RedsysDeniedPaymentNoticePolicy::typeFor($code);
        if (!in_array($type, ['PACK','GRUP','REGAL'], true)) {
            throw SifException::conflict('Wrong denied-payment mail composer');
        }
        $payload = json_decode((string) ($row['PAYLOAD_JSON'] ?? ''), true);
        if (!is_array($payload) || array_is_list($payload)
            || ($payload['source'] ?? null) !== 'SIGNED_REDSYS_SIF'
            || ($payload['event'] ?? null) !== 'DENIED'
            || ($payload['source_type'] ?? null) !== $type
            || !is_int($payload['source_bank_id'] ?? null)
            || (string) ($row['CORRELATION_ID'] ?? '') !==
               'REDSYS|' . (string) ($payload['ds_order'] ?? '')
            || ($row['IDEMPOTENCY_KEY'] ?? null) !==
                RedsysDeniedPaymentNoticePolicy::key(
                    $code, (string) ($payload['ds_order'] ?? '')
                )
        ) {
            throw SifException::conflict('Denied-payment outbox immutable identity differs');
        }
        $cutoff = trim((string) (getenv('SIF_COURSE_LEGACY_NOTICES_START_AT') ?: ''));
        if (!CourseLegacyNoticePolicy::validCutoff($cutoff)) {
            throw SifException::forbidden('Denied-payment notice cutoff is missing');
        }
        $bank = (new RedsysDeniedPaymentNoticeEvidence())->one(
            $sif, (string) $payload['ds_order'], $cutoff
        );
        if (!is_array($bank)
            || ($bank['SOURCE_TYPE'] ?? null) !== $type
            || (int) ($bank['BANK_ID'] ?? 0) !== $payload['source_bank_id']
            || !CourseLegacyNoticePolicy::createdAfterCutoff(
                $bank['INTENT_CREATED_AT'] ?? null, $cutoff
            )) {
            throw SifException::conflict('Denied-payment original bank evidence changed');
        }
        $snapshot = RedsysDeniedPaymentNoticePolicy::verifyBankRow($bank);
        $recipient = RedsysDeniedPaymentNoticePolicy::recipient(
            $code, $snapshot, (int) $bank['IDPAG'], (string) $bank['SOURCE_ID']
        );
        if ((string) ($row['RECIPIENT_TYPE'] ?? '') !== $recipient['type']
            || (string) ($payload['recipient_role'] ?? '') !== $recipient['type']
            || !hash_equals(
                (string) ($row['RECIPIENT_HASH'] ?? ''),
                hash('sha256', $recipient['email'])
            )) {
            throw SifException::conflict('Denied-payment original recipient hash mismatch');
        }
        if ($type === 'REGAL') {
            if ($legacy === null || !RedsysDeniedPaymentNoticePolicy::giftEnabled()) {
                throw SifException::forbidden('Denied REGAL mail disabled');
            }
            $links = new RedsysDeniedPaymentRetryLink();
            $retryUrl = null;
            if ($code === RedsysDeniedPaymentNoticePolicy::GIFT_RESGUARD) {
                // Separate internal copy: revalidate, but never mint a bearer link.
                $links->assertGiftUnpaid($sif,$legacy,$bank,$snapshot);
            } else {
                $retryUrl = $links->gift($sif,$legacy,$bank,$snapshot);
            }
            $rendered = OriginalPaymentMailTemplate::giftDenied($snapshot,
                (string)$bank['DS_ORDER'],(string)$bank['EXPECTED_AMOUNT'],
                (string)$bank['RESPONSE_CODE'],RedsysDeniedPaymentNoticePolicy::bankDateTime($bank),$retryUrl,$recipient['type']);
            return ['ready'=>true,'to'=>$recipient['email']] + $rendered + [
                'dev_qa_banner'=>'ORIGINAL_PAYMENT','attachments'=>[],'archive_payment_copy'=>false];
        }
        $retryUrl = $legacy !== null
            ? (new RedsysDeniedPaymentRetryLink())->issue(
                $sif, $legacy, $bank, $snapshot,
                (string) ($row['UUID_NOTIFICATION'] ?? '')
            ) : null;
        $rendered = OriginalPaymentMailTemplate::denied(
            $type,
            $snapshot,
            (string) $bank['DS_ORDER'],
            (string) $bank['EXPECTED_AMOUNT'],
            (string) $bank['RESPONSE_CODE'],
            (string) $recipient['type'],
            RedsysDeniedPaymentNoticePolicy::bankDateTime($bank),
            $retryUrl
        );
        return [
            'ready' => true,
            'to' => $recipient['email'],
            'subject' => $rendered['subject'],
            'text' => $rendered['text'],
            'html' => $rendered['html'],
            'dev_qa_banner' => 'ORIGINAL_PAYMENT',
            'attachments' => [],
        ];
    }
}
