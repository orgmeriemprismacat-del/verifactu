<?php
declare(strict_types=1);
require_once __DIR__ . '/Domain.php';

/** HTTP dispatch independent of globals so every security path is testable. */
final class Uc130HttpController
{
    public function __construct(private object $service, private object $sources,
        private ?object $associations=null, private ?object $handoffs=null,private ?object $checkout=null) {}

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
                'associations' => $this->aux('associations')->pending($actor,$text($query,'group_id')),
                'payment_handoffs' => $this->aux('handoffs')->list($actor,$text($query,'group_id')),
                'payment_checkout' => $this->checkout===null?['enabled'=>false,'handoffs'=>[]]:$this->checkout->status($actor,$text($query,'group_id')),
                'continuation_journal' => $this->continuationJournal($actor,$query,$text),
                default => throw new RuntimeException('UC130_ACTION_INVALID', 422),
            };
        }
        if ($body === null) throw new RuntimeException('UC130_JSON_REQUIRED', 422);
        // Actor, roles, prices, SIF state and service implementations never come
        // from the browser. Agreement cents are only a motivated draft proposal.
        foreach (['actor','authorized','roles','editor','source_hash','lines','current_cents','can_edit',
            'recipient_bindings','recipient_reference','owner_snapshot','confirmed_billing','payment_authorized'] as $key) {
            if (array_key_exists($key, $body)) throw new RuntimeException('UC130_SERVER_FIELD', 422);
        }
        return match ($action) {
            'create' => $this->service->create($actor, $body),
            'stage' => $this->service->stage($actor, $body),
            'recalculate' => $this->service->recalculate($actor, $body),
            'agreement' => $this->service->agreement($actor, $body),
            'discard' => $this->service->discard($actor, $body),
            'confirm' => $this->service->confirm($actor, $body),
            'association_register' => $this->aux('associations')->register($actor,$body),
            'association_resume' => $this->aux('associations')->resume($actor,$body),
            'payment_prepare' => $this->aux('handoffs')->prepare($actor,$text($body,'group_id'),
                \Prisma\Intranet\Uc130\CommercialValue::ids($body['enrollment_ids']??null),[],
                $text($body,'request_id'),\Prisma\Intranet\Uc130\CommercialValue::integer($body['group_version']??null,1)),
            'payment_verify' => $this->aux('handoffs')->verifyOwnerIntent($actor,$text($body,'group_id'),
                $text($body,'handoff_id'),$text($body,'owner_intent_uuid'),$text($body,'request_id')),
            'payment_consent' => $this->aux('checkout')->confirmConsent($actor,$body),
            'payment_consume' => $this->aux('checkout')->consume($actor,$body),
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

    private function aux(string $name): object
    {
        $service=match($name){'associations'=>$this->associations,'checkout'=>$this->checkout,default=>$this->handoffs};
        if ($service===null) throw new RuntimeException('UC130_CONTINUATION_UNAVAILABLE',503);
        return $service;
    }

    private function continuationJournal(string $actor,array $query,callable $text): array
    {
        $group=$text($query,'group_id'); $request=$text($query,'request_id');
        $action=$text($query,'original_action');
        if (in_array($action,['association_register','association_resume'],true))
            return $this->aux('associations')->journal($actor,$group,$request,$action);
        if (in_array($action,['payment_prepare','payment_verify'],true))
            return $this->aux('handoffs')->requestStatus($actor,$group,$request,$action);
        if(in_array($action,['payment_consent','payment_consume'],true))
            return $this->aux('checkout')->requestStatus($actor,$group,$request,$action);
        throw new RuntimeException('UC130_ACTION_INVALID',422);
    }
}
