<?php

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

final class InvoiceBeforePaymentPayloadBuilder
{
    public function build(array $input): array
    {
        if (array_key_exists('payment', $input) && $input['payment'] !== null) {
            throw SifException::validation('Invoice before payment must not include initial payment block');
        }

        $payload = $input;
        $payload['idempotency_key'] = $this->idempotencyKey($input);
        $payload['source_channel'] = 'INTRANET';
        $payload['created_by'] = $this->optionalString(
            $input,
            ['created_by', 'user', 'usuari'],
            'intranet-factura-abans-cobrar'
        );
        $payload['emesa_abans_cobrament'] = 1;
        $payload['uc004_invoice_before_payment'] = 1;
        // An absent or unchecked marker is the historical ordinary payload.
        // Preserve its original hash; the checked marker is hashed, but does
        // not change the selection's idempotency key.
        if (self::electronicFlag($input) === 1) {
            $payload['e_fact'] = 1;
        } else {
            unset($payload['e_fact']);
        }
        $payload['relations'] = $this->originRelations($input);
        $payload = $this->applyUc004ExemptionClassification($payload);
        unset($payload['payment']);
        if (isset($payload['uc004_context']['line_schema'])) GroupedUc004Coverage::validate($payload);
        $context=$payload['uc004_context']??[];
        if (array_key_exists('responsible_contact',$context) || array_key_exists('responsible_contact_source',$context)) {
            $contact=InvoiceBeforePaymentHttpInputValidator::normalizeContact($context['responsible_contact']??null);
            if (($context['responsible_contact_source']??null)!=='OPERATOR_DECLARED'
                || !in_array($context['line_schema']??null,[GroupedUc004Coverage::SCHEMA,Uc004MultilineModel::SCHEMA],true)
                || ($payload['billing']['email']??null)!==$contact['email']
                || $context['responsible_contact']!==$contact) {
                throw SifException::validation('Invalid frozen UC004 responsible contact');
            }
        }

        return $payload;
    }

    public static function electronicFlag(array $input): int
    {
        if (!array_key_exists('e_fact', $input)) {
            return 0;
        }
        if (!in_array($input['e_fact'], [0, 1], true)) {
            throw SifException::validation('Invalid e_fact; expected integer 0 or 1');
        }
        return $input['e_fact'];
    }

    private function applyUc004ExemptionClassification(array $payload): array
    {
        if (isset($payload['totals']) && is_array($payload['totals'])) {
            $payload['totals'] = $this->applyUc004ExemptionToBlock(
                $payload['totals'],
                'totals'
            );
        }

        foreach ($payload['lines'] ?? [] as $index => $line) {
            if (!is_array($line)) {
                continue;
            }

            $payload['lines'][$index] = $this->applyUc004ExemptionToBlock(
                $line,
                'line ' . $index
            );
        }

        return $payload;
    }

    private function applyUc004ExemptionToBlock(array $block, string $label): array
    {
        if (strtoupper(trim((string) ($block['iva_regim'] ?? ''))) !== 'EXEMPT') {
            return $block;
        }

        // An exemption is a fiscal classification, not a fallback. The
        // authorized server assembler supplies E1 explicitly for eligible
        // UC004 training invoices; direct callers cannot invent it here.
        if (!is_string($block['exemption_reason'] ?? null)) {
            throw SifException::validation(
                'Invoice before payment exempt ' . $label
                . ' requires explicit exemption_reason E1 from the approved fiscal classification'
            );
        }
        $reason = strtoupper(trim($block['exemption_reason']));
        if ($reason === '') {
            throw SifException::validation(
                'Invoice before payment exempt ' . $label
                . ' requires explicit exemption_reason E1 from the approved fiscal classification'
            );
        }

        if ($reason !== 'E1') {
            throw SifException::validation(
                'Invoice before payment exempt ' . $label
                . ' requires exemption_reason E1 for the current training-course flow'
            );
        }

        $block['exemption_reason'] = 'E1';

        return $block;
    }

    private function originRelations(array $input): array
    {
        if (!isset($input['relations']) || !is_array($input['relations']) || $input['relations'] === []) {
            throw SifException::validation(
                'Invoice before payment requires at least one INSCRIPCIO origin relation'
            );
        }

        $relations = [];
        $seenSourceIds = [];

        foreach ($input['relations'] as $index => $relation) {
            if (!is_array($relation)) {
                throw SifException::validation("Invalid invoice before payment relation {$index}");
            }

            $sourceType = strtoupper(trim((string) ($relation['source_type'] ?? '')));
            if ($sourceType !== 'INSCRIPCIO') {
                throw SifException::validation(
                    'Invoice before payment origin relations must use source_type INSCRIPCIO'
                );
            }

            $sourceId = $relation['source_id'] ?? null;
            if (is_string($sourceId) && ctype_digit($sourceId)) {
                $sourceId = (int) $sourceId;
            }

            if (!is_int($sourceId) || $sourceId <= 0) {
                throw SifException::validation(
                    'Invoice before payment origin relations require a positive source_id'
                );
            }

            if (isset($seenSourceIds[$sourceId])) {
                throw SifException::validation(
                    "Duplicate invoice before payment INSCRIPCIO source_id {$sourceId}"
                );
            }
            $seenSourceIds[$sourceId] = true;

            $relation['source_type'] = 'INSCRIPCIO';
            $relation['source_id'] = $sourceId;
            $relation['relation_type'] = 'ORIGIN';
            $relations[] = $relation;
        }

        return $relations;
    }

    private function idempotencyKey(array $input): string
    {
        $explicit = $this->optionalString($input, ['idempotency_key']);
        if ($explicit !== null) {
            return $explicit;
        }

        $reference = $this->optionalString($input, [
            'reference',
            'referencia',
            'invoice_ref',
            'external_ref',
            'factura_relacionada',
        ]);

        if ($reference === null) {
            throw SifException::validation('Missing invoice before payment idempotency key or reference');
        }

        return 'INTRANET|FACTURA_ABANS_COBRAR|REF:' . $this->keyPart($reference);
    }

    private function optionalString(array $data, array $keys, ?string $default = null): ?string
    {
        foreach ($keys as $key) {
            if (!array_key_exists($key, $data)) {
                continue;
            }

            $string = trim((string) $data[$key]);

            return $string === '' ? $default : $string;
        }

        return $default;
    }

    private function keyPart(string $value): string
    {
        $part = trim($value);
        $part = preg_replace('/\s+/', '_', $part);

        if ($part === null || $part === '') {
            return 'NULL';
        }

        return $part;
    }
}
