<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Domain\DecimalAmount;
use Prisma\Sif\Exception\SifException;

/** Reuses UC-074 evidence and the UC-005 preview/confirm boundary for each payer. */
final class UsocCourseChangeFiscalService
{
    public function __construct(
        private FiscalCorrectionDecisionResolver $decisions,
        private RectificationCommandService $commands,
        private InternalRectificationScopeResolver $scopes,
        private UsocCourseChangeIdempotency $keys
    ) {}

    public static function correction(string $requestId, string $actorId, string $role, array $invoice): array
    {
        $amount = $invoice['TOTAL'] ?? null;
        if (!is_string($amount) && !is_int($amount)) throw SifException::conflict('Invalid USOC source total');
        try { $cents = DecimalAmount::cents($amount); }
        catch (\InvalidArgumentException) { throw SifException::conflict('Invalid USOC source total'); }
        if ($cents <= 0) throw SifException::conflict('USOC source total must be positive');
        return [
            'amount' => DecimalAmount::format(-$cents), 'reason' => 'CANVI_CURS', 'mode' => 'DIFERENCIES',
            'reference' => (new UsocCourseChangeIdempotency())->key($requestId,$role,'RECTIFY_SOURCE'),
            'concept' => 'Canvi de curs USOC · ' . $role, 'detail' => 'Rectificació íntegra del curs origen per canvi USOC',
            'created_by' => $actorId,
        ];
    }

    public function prepare(\PDO $db, string $requestId, string $actorId, array $roles, array $invoices, array $events): array
    {
        if (array_diff(array_keys($events), ['student','entity']) !== []) throw SifException::validation('Unknown USOC fiscal payer');
        $result = []; $seen = [];
        foreach (['student','entity'] as $role) {
            $invoice = $invoices[$role] ?? null;
            if ($invoice === null) {
                if (!empty($events[$role])) throw SifException::validation('USOC approval supplied for an unissued source invoice');
                continue;
            }
            $event = $events[$role] ?? null;
            if (!is_string($event) || preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/Di',$event) !== 1) {
                throw SifException::validation('USOC ' . $role . ' needs its own UC-074 approval UUID');
            }
            $event = strtolower($event);
            if (isset($seen[$event])) throw SifException::conflict('USOC payer approvals cannot be shared');
            $seen[$event] = true;
            $actor = $this->scopes->resolve(['actor_id'=>$actorId,'roles'=>$roles,
                'request_id'=>$this->keys->key($requestId,$role,'RECTIFY_SOURCE'), 'source_channel'=>'INTERNAL_API']);
            $input = $this->correction($requestId,$actorId,$role,$invoice);
            $uuid = (string) $invoice['UUID_FACTURA'];
            $classification = $this->decisions->resolve($db,$event,$uuid,$input);
            if (preg_match('/^[a-f0-9]{64}$/D',(string)($classification['source_fingerprint'] ?? '')) !== 1) {
                throw SifException::conflict('USOC course change requires immutable UC-074 source evidence');
            }
            $input['type'] = $classification['invoice_type'];
            $preview = $this->commands->preview($actor,$uuid,$input,$classification,
                ['correlation_id'=>$this->keys->key($requestId,$role,'RECTIFY_SOURCE')]);
            $result[$role] = ['actor'=>$actor,'invoice_uuid'=>$uuid,'input'=>$input,
                'classification'=>$classification,'fingerprint'=>$preview['fingerprint']];
        }
        return $result;
    }

    public function confirm(array $approval): array
    {
        return $this->commands->confirm($approval['actor'],$approval['invoice_uuid'],$approval['input'],
            $approval['classification'],$approval['fingerprint'],['reject_previously_rectified_original'=>true]);
    }
}
