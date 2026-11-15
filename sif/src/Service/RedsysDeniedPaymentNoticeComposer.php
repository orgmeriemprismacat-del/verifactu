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
    public function prepare(\PDO $sif, array $row): array
    {
        if (!in_array($row['STATUS'] ?? null, ['PENDING','SENDING'], true)
            || ($row['UUID_FACTURA'] ?? null) !== null
            || ($row['UUID_PAYMENT'] ?? null) !== null
            || ($row['TEMPLATE_VERSION'] ?? null) !== 'v1') {
            throw SifException::conflict('Denied-payment notification state invalid');
        }
        $code = (string) ($row['TEMPLATE_CODE'] ?? '');
        $type = RedsysDeniedPaymentNoticePolicy::typeFor($code);
        if (!in_array($type, ['PACK','GRUP'], true)) {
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
        $context = RedsysDeniedPaymentNoticePolicy::subjectContext($type, $snapshot);
        $order = (string) $bank['DS_ORDER'];
        $amount = (string) $bank['EXPECTED_AMOUNT'];
        $response = (string) $bank['RESPONSE_CODE'];
        $subject = 'Pagament denegat - ' . $type . ' - ' . $order;
        if ($recipient['type'] === 'GESTIO') {
            $intro = 'Avís intern de pagament TPV denegat.';
        } elseif ($recipient['type'] === 'RESGUARD') {
            $intro = 'Còpia interna del correu de pagament denegat.';
        } else {
            $intro = 'Hem rebut una notificació del banc que indica que el pagament amb targeta ha estat denegat.';
        }
        $text = $intro . "\n\n"
            . $context['label'] . ': ' . $context['title'] . "\n"
            . 'N. de comanda: ' . $order . "\n"
            . 'Import intentat: ' . $amount . " €\n"
            . 'Resultat bancari: Denegat (' . $response . ")\n\n"
            . "Aquest intent no té cap cobrament confirmat ni genera factura.\n"
            . "Per tornar a intentar el pagament, accedeix al circuit oficial de PrisMa i comprova que el teu banc permet compres segures.\n"
            . "Si necessites ajuda amb el pagament, escriu a suport.informatic@prisma.cat.\n\n"
            . 'PrisMa';
        $html = '<p>' . nl2br(
            htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'), false
        ) . '</p>';
        return [
            'ready' => true, 'to' => $recipient['email'],
            'subject' => $subject, 'text' => $text,
            'html' => $html, 'attachments' => [],
        ];
    }
}
