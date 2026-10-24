<?php
declare(strict_types=1);
require_once __DIR__ . '/Domain.php';

/** HTTP dispatch independent of globals so every security path is testable. */
final class Uc130HttpController
{
    public function __construct(private object $service, private object $sources) {}

    public function dispatch(string $method, array $query, ?array $body, array $identity): array
    {
        if (!in_array($method, ['GET','POST'], true)) throw new RuntimeException('UC130_METHOD', 405);
        if (($identity['authorized'] ?? false) !== true || !is_string($identity['actor'] ?? null)
            || $identity['actor'] === '') throw new RuntimeException('UC130_SESSION_REQUIRED', 401);
        $actor = $identity['actor'];
        $action = $method === 'GET' ? ($query['action'] ?? 'search') : ($body['action'] ?? null);
        if (!is_string($action)) throw new RuntimeException('UC130_ACTION_INVALID', 422);
        $text = static function (array $v, string $key, bool $required = true): string {
            $value = $v[$key] ?? '';
            if (!is_string($value) || strlen($value) > 200 || ($required && trim($value) === ''))
                throw new RuntimeException('UC130_INPUT_INVALID', 422);
            return trim($value);
        };
        if ($method === 'GET') {
            $cursor = isset($query['cursor']) ? $text($query, 'cursor', false) : null;
            return match ($action) {
                'search' => $this->service->search($actor, $text($query, 'query', false), $cursor),
                'detail' => $this->service->detail($actor, $text($query,'group_id')),
                'history' => $this->service->history($actor, $text($query,'group_id'), $cursor),
                'journal' => $this->service->journal($actor, $text($query,'group_id',false), $text($query,'request_id')),
                'companies' => $this->companies($actor, $text($query,'query',false)),
                'enrollments' => $this->enrollments($actor, $query, $text),
                'payment' => $this->payment($actor, $text($query,'group_id')),
                default => throw new RuntimeException('UC130_ACTION_INVALID', 422),
            };
        }
        if ($body === null) throw new RuntimeException('UC130_JSON_REQUIRED', 422);
        // Actor, roles, prices, SIF state and service implementations never come
        // from the browser. Agreement cents are only a motivated draft proposal.
        foreach (['actor','authorized','roles','editor','source_hash','lines','current_cents','can_edit'] as $key) {
            if (array_key_exists($key, $body)) throw new RuntimeException('UC130_SERVER_FIELD', 422);
        }
        return match ($action) {
            'create' => $this->service->create($actor, $body),
            'stage' => $this->service->stage($actor, $body),
            'recalculate' => $this->service->recalculate($actor, $body),
            'agreement' => $this->service->agreement($actor, $body),
            'discard' => $this->service->discard($actor, $body),
            'confirm' => $this->service->confirm($actor, $body),
            default => throw new RuntimeException('UC130_ACTION_INVALID', 422),
        };
    }

    private function enrollments(string $actor, array $query, callable $text): array
    {
        $company = $text($query,'company_reference',false);
        if (isset($query['group_id'])) {
            $dto = $this->service->detail($actor, $text($query,'group_id'));
            $company = $dto['group']['company_reference'];
        }
        if ($company === '') throw new RuntimeException('UC130_COMPANY_REQUIRED', 422);
        return ['enrollments'=>$this->sources->enrollments($actor, $company, $text($query,'query',false))];
    }

    private function companies(string $actor, string $query): array
    {
        $rows = $this->sources->companies($actor, $query);
        return ['companies'=>array_map(static fn(array $row): array => [
            'company_reference'=>(string)($row['reference'] ?? $row['company_reference'] ?? $row['id']),
            'label'=>(string)$row['label'],
            'responsible_reference'=>(string)($row['responsible_reference'] ?? ''),
        ], array_slice($rows, 0, 50))];
    }

    private function payment(string $actor, string $id): array
    {
        $dto = $this->service->detail($actor, $id);
        $members = $dto['group']['members'];
        $ids = array_map(static fn(array $m): int => (int)$m['id_insc'], $members);
        return $this->sources->paymentContext($actor, $dto['group']['company_reference'], $ids, [
            'group_id'=>$id,'commercial_version'=>$dto['group']['commercial_version'], 'lines'=>$members,
        ]);
    }
}
