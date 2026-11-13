<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/**
 * Exceptional UC087/UC076 recipient identification for an AEAT-rejected alta.
 *
 * The AEAT 1239 error alone DOES NOT establish that a NIF is uncensused. This
 * boundary requires an independently documented human review of BOTH the
 * recipient identity and the AEAT census outcome, tied to the proven terminal
 * response. It never modifies the frozen SIF invoice or the original record.
 */
final class FiscalRecipientNonCensado07Correction
{
    public const REASON = 'RECIPIENT_NOT_CENSADO_07';

    public static function assertReview(array $business): void
    {
        if (($business['reason'] ?? null) !== self::REASON
            || ($business['recipient_identity_review'] ?? null) !== 'NIF_AND_NAME_CONFIRMED'
            || ($business['census_review_result'] ?? null) !== 'NOT_CENSUSED_CONFIRMED'
            || !is_string($business['census_review_reference'] ?? null)
            || trim($business['census_review_reference']) === ''
            || strlen($business['census_review_reference']) > 120
            || preg_match('/[\x00-\x1F\x7F<>]/', $business['census_review_reference']) === 1
            || !is_string($business['census_review_date'] ?? null)
        ) {
            throw SifException::validation('IDType 07 requires a documented identity and census review');
        }

        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $business['census_review_date']);
        if (!$date || $date->format('Y-m-d') !== $business['census_review_date']
            || $date > new \DateTimeImmutable('today')) {
            throw SifException::validation('Invalid IDType 07 census review date');
        }
    }

    /**
     * Replace only Destinatarios.IDDestinatario[0] NIF with ES/07 on a new
     * subsanation record. The original AEAT source and invoice remain immutable.
     */
    public static function apply(
        array $fields,
        array $frozenBilling,
        array $previous,
        array $aeatState,
        array $business
    ): array {
        self::assertReview($business);

        $proof = $aeatState['latest_terminal'] ?? null;
        if (($business['subsanation_kind'] ?? null) !== 'SIN_REGISTRO_PREVIO'
            || !is_array($proof)
            || ($aeatState['remote_presence'] ?? null) !== 'ABSENT'
            || ($proof['status'] ?? null) !== 'REJECTED'
            || ($proof['queue_status'] ?? null) !== 'DEAD_LETTER'
            || ($proof['duplicate'] ?? null) !== false
            || ($previous['ESTAT_AEAT'] ?? null) !== 'REJECTED'
            || ($previous['QUEUE_STATUS'] ?? null) !== 'DEAD_LETTER') {
            throw SifException::conflict('IDType 07 requires a proved rejected, absent AEAT registration');
        }

        // Read the very response certified by FiscalSubsanationAeatState.
        // A bare 1239 never authorizes IDType 07 without the human review above.
        try {
            $response = json_decode(
                (string) ($previous['AEAT_RESPONSE_JSON'] ?? ''),
                true,
                64,
                JSON_THROW_ON_ERROR
            );
        } catch (\JsonException) {
            throw SifException::conflict('IDType 07 has no authoritative AEAT rejection response');
        }
        $hashes = new PayloadIdempotencyValidator();
        if (!is_array($response) || array_is_list($response)
            || (string) ($response['error_code'] ?? '') !== '1239'
            || ($response['estado_registro'] ?? null) !== 'Incorrecto'
            || !is_string($proof['response_json_sha256'] ?? null)
            || !hash_equals($proof['response_json_sha256'], $hashes->calculateHash($response))) {
            throw SifException::conflict('IDType 07 rejection must match the certified AEAT 1239 response');
        }

        $recipients = $fields['Destinatarios']['IDDestinatario'] ?? null;
        $recipient = is_array($recipients) && array_is_list($recipients) && count($recipients) === 1
            ? $recipients[0] : null;
        if (!in_array($fields['TipoFactura'] ?? null, ['F1', 'R1', 'R3', 'R4'], true)
            || !is_array($recipient) || count($recipient) !== 2
            || !is_string($recipient['NIF'] ?? null)
            || !is_string($recipient['NombreRazon'] ?? null)
            || !is_string($frozenBilling['nif'] ?? null)
            || !is_string($frozenBilling['name'] ?? null)
            || !hash_equals($recipient['NIF'], $frozenBilling['nif'])
            || !hash_equals($recipient['NombreRazon'], $frozenBilling['name'])) {
            throw SifException::conflict('IDType 07 requires the exact original frozen Spanish recipient');
        }

        $identifier = FiscalRecipientIdentificationBoundary::toAeatNonCensado07Identifier(
            $recipient['NIF']
        );
        $fields['Destinatarios']['IDDestinatario'][0] = [
            'NombreRazon' => $recipient['NombreRazon'],
            ...$identifier,
        ];

        return $fields;
    }
}
