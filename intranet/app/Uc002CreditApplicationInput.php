<?php
declare(strict_types=1);

require_once __DIR__ . '/Uc002PaymentInputFields.php';

/**
 * UC-002 intranet adapter only. Normalizes the UC-006 credit command before
 * dispatch; it never selects a credit, moves funds or claims fiscal ownership.
 */
final class Uc002CreditApplicationInput
{
    public static function build(array $input, string $commandId, string $amount): array
    {
        if (preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D', $commandId) !== 1) {
            throw new InvalidArgumentException('command_id ha de ser UUIDv4', 422);
        }
        if (!is_string($input['movement_date'] ?? null) || trim($input['movement_date']) === '') {
            throw new InvalidArgumentException('Data del moviment no vàlida', 422);
        }

        $notes = Uc002PaymentInputFields::extract($input, ['notes']);
        $payload = [
            'idempotency_key' => 'INTRANET|COMPENSACIO|COMMAND:' . $commandId,
            'amount' => $amount,
            'movement_date' => $input['movement_date'],
            'notes' => $notes['notes'] ?? '',
            'correlation_id' => $commandId,
        ];

        if (isset($input['target_invoice_line_id']) && $input['target_invoice_line_id'] !== '') {
            $raw=$input['target_invoice_line_id'];
            $line=filter_var($raw,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
            if((!is_string($raw)&&!is_int($raw))||!preg_match('/^[1-9][0-9]*$/D',(string)$raw)||$line===false||!empty($input['target_enrollment_id']))
                throw new InvalidArgumentException('Indica una única línia fiscal o matrícula de compensació',422);
            $payload['target_invoice_line_id']=$line;
        }
        if (!array_key_exists('target_enrollment_id', $input) || $input['target_enrollment_id'] === '') {
            return $payload;
        }
        $raw = $input['target_enrollment_id'];
        if (is_int($raw)) {
            if ($raw <= 0) throw new InvalidArgumentException('Matrícula de compensació no vàlida', 422);
            $id = $raw;
        } elseif (is_string($raw) && preg_match('/^[1-9][0-9]*$/D', $raw) === 1
            && (strlen($raw) < strlen((string) PHP_INT_MAX)
                || (strlen($raw) === strlen((string) PHP_INT_MAX)
                    && strcmp($raw, (string) PHP_INT_MAX) <= 0))
        ) {
            $id = (int) $raw;
        } else {
            throw new InvalidArgumentException('Matrícula de compensació no vàlida', 422);
        }

        $payload['target_enrollment_id'] = $id;
        return $payload;
    }
}
