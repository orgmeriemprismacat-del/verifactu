<?php
declare(strict_types=1);

require_once __DIR__ . '/Uc002CreditApplicationInput.php';
require_once __DIR__ . '/SifPaymentCommandResult.php';

/** Session-owned orders; the SIF remains the sole financial writer. */
final class Uc029aCompensationWorkflow
{
    private array $state;

    public function __construct(private object $client, private string $actorId, private array $roles, array &$state, private ?\Closure $persist = null)
    {
        $this->state =& $state;
    }

    public function current(): array
    {
        if ($this->state === []) return ['ok' => true, 'draft' => null];
        if (($this->state['actor_id'] ?? null) !== $this->actorId) throw new RuntimeException('Ordre no autoritzada', 403);
        return ['ok' => true, 'draft' => [
            'id' => $this->state['id'], 'status' => $this->state['status'],
            'preview' => $this->state['preview'], 'result' => $this->state['result'] ?? null,
        ]];
    }

    public function prepare(array $input): array
    {
        $this->current();
        if (($this->state['status'] ?? null) === 'UNCERTAIN') {
            throw new RuntimeException('Cal reprendre la mateixa ordre abans de preparar-ne una altra', 409);
        }
        foreach (['uuid_credit', 'uuid_factura'] as $field) {
            if (is_string($input[$field] ?? null)) $input[$field] = strtolower(trim($input[$field]));
            if (!is_string($input[$field] ?? null) || preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[1-5][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/Di', $input[$field]) !== 1) {
                throw new InvalidArgumentException('Identificador SIF no vàlid', 422);
            }
        }
        if (!is_string($input['amount'] ?? null)
            || preg_match('/^([0-9]{1,10})(?:[.,]([0-9]{1,2}))?$/D', $input['amount'], $parts) !== 1
        ) throw new InvalidArgumentException('Import decimal no vàlid', 422);
        $amount = (string) (int) $parts[1] . '.' . str_pad($parts[2] ?? '', 2, '0');
        $bytes = random_bytes(16);
        $bytes[6] = chr((ord($bytes[6]) & 15) | 64); $bytes[8] = chr((ord($bytes[8]) & 63) | 128);
        $hex = bin2hex($bytes);
        $id = substr($hex, 0, 8) . '-' . substr($hex, 8, 4) . '-' . substr($hex, 12, 4) . '-' . substr($hex, 16, 4) . '-' . substr($hex, 20);
        $payment = Uc002CreditApplicationInput::build($input, $id, $amount);
        $preview = $this->client->previewCredit($this->actorId, $this->roles, $input['uuid_credit'], $input['uuid_factura'], $payment);
        if (($preview['_http_status'] ?? null) !== 200 || ($preview['ok'] ?? null) !== true
            || ($preview['mutation_performed'] ?? null) !== false
            || ($preview['uuid_credit'] ?? null) !== $input['uuid_credit']
            || ($preview['uuid_factura'] ?? null) !== $input['uuid_factura']
            || !is_bool($preview['review_required'] ?? null)
            || !is_string($preview['context_hash'] ?? null)
            || preg_match('/^[a-f0-9]{64}$/D', $preview['context_hash']) !== 1
            || !is_string($preview['amount'] ?? null)
            || $preview['amount'] !== $amount
            || !in_array($preview['movement_date'] ?? null, [$payment['movement_date'], $payment['movement_date'] . ' 00:00:00'], true)
            || ($preview['notes'] ?? null) !== trim((string) ($payment['notes'] ?? ''))
            || preg_match('/^[0-9]{1,10}\.[0-9]{2}$/D', $preview['amount']) !== 1
            || ($preview['target_enrollment_id'] ?? null) !== ($payment['target_enrollment_id'] ?? null)
            || ($preview['target_invoice_line_id'] ?? null) !== ($payment['target_invoice_line_id'] ?? null)
            || (isset($payment['target_invoice_line_id']) && ($preview['independent_target']['line']??null)!==$payment['target_invoice_line_id'])
        ) {
            throw new RuntimeException('El SIF no ha validat el saldo, la factura i el destí. Reviseu-ne les dades.', 422);
        }
        foreach (['holder_name', 'source_type', 'num_visible', 'import_disponible', 'invoice_outstanding'] as $field) {
            if (!is_string($preview[$field] ?? null) || trim($preview[$field]) === '') {
                throw new RuntimeException('Revisió del SIF incompleta', 502);
            }
        }
        $payment['amount'] = $preview['amount'];
        $payment['movement_date'] = $preview['movement_date'];
        $payment['expected_context_hash'] = $preview['context_hash'];
        $this->state = ['id' => $id, 'actor_id' => $this->actorId, 'status' => 'PREPARED',
            'prepared_at' => time(), 'uuid_credit' => $input['uuid_credit'], 'uuid_factura' => $input['uuid_factura'],
            'payment' => $payment, 'preview' => $preview];
        return $this->current();
    }

    public function confirm(string $id, bool $reviewConfirmed): array
    {
        $this->current(); // Revalidate actor even when invoking this class outside HTTP.
        if ($this->state === [] || !hash_equals($this->state['id'], $id)) throw new RuntimeException('Ordre absent o diferent', 409);
        if ($this->state['status'] === 'CONFIRMED') return $this->current();
        if ($this->state['status'] === 'REJECTED') throw new RuntimeException('Ordre rebutjada: torneu a revisar les dades', 409);
        $wasUncertain = $this->state['status'] === 'UNCERTAIN';
        if ($this->state['status'] === 'PREPARED') {
            if ($this->state['prepared_at'] < time() - 900) throw new RuntimeException('Revisió caducada: torneu a preparar l’ordre', 409);
            if ($this->state['preview']['review_required'] && !$reviewConfirmed) {
                throw new RuntimeException('Confirmeu la revisió del titular, origen i moviments del saldo', 422);
            }
            $this->state['payment']['credit_review_confirmed'] = $reviewConfirmed;
        }
        // Persist before dispatch. An interrupted call can only resume this exact payload.
        $this->state['status'] = 'UNCERTAIN';
        if ($this->persist !== null) ($this->persist)($this->state);
        $raw = null;
        $result = SifPaymentCommandResult::execute(function () use (&$raw): array {
            $response = $raw = $this->client->applyCredit($this->actorId, $this->roles,
                $this->state['uuid_credit'], $this->state['uuid_factura'], $this->state['payment']);
            if (($response['uuid_credit'] ?? null) !== $this->state['uuid_credit']
                || ($response['payment_idempotency_key'] ?? null) !== $this->state['payment']['idempotency_key']
                || ($response['independent_target']??null)!==($this->state['preview']['independent_target']??null)
            ) throw new RuntimeException('Resposta d’una altra ordre');
            return $response;
        }, null, true, $this->state['uuid_factura']);
        if (($result['command_confirmed'] ?? false) === true) {
            $this->state['status'] = 'CONFIRMED';
            $this->state['result'] = $result;
        } elseif (!$wasUncertain && is_array($raw) && ($raw['command_rejected'] ?? null) === true
            && ($raw['mutation_performed'] ?? null) === false
            && ($raw['payment_idempotency_key'] ?? null) === $this->state['payment']['idempotency_key']
            && is_int($raw['_http_status'] ?? null) && $raw['_http_status'] >= 400 && $raw['_http_status'] < 500
        ) {
            $this->state['status'] = 'REJECTED';
            $result = ['ok' => false, 'command_confirmed' => false, 'mutation_performed' => false,
                'recovery_required' => false, 'resolution' => 'CREDIT_COMPENSATION_REJECTED',
                '_http_status' => $raw['_http_status']];
        }
        if ($this->persist !== null) ($this->persist)($this->state);
        return $this->current() + ['command_result' => $result];
    }

    public function reset(): array
    {
        $this->current();
        if (($this->state['status'] ?? null) === 'UNCERTAIN') throw new RuntimeException('L’ordre pendent s’ha de reprendre amb la mateixa referència', 409);
        $this->state = [];
        return $this->current();
    }
}
