<?php

declare(strict_types=1);

// Run as: php sif/tests/run-uc086-worker-trace-no-db.php
// Only the audit-trail class, real UUID generator, and synthetic writer/PDO.
if (PHP_SAPI !== 'cli') { exit(2); }
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Repository\PaymentActionEventWriter;
use Prisma\Sif\Service\RedsysWorkerPaymentAuditTrail;

final class Uc086TracePdo extends PDO
{
    public bool $active = false;
    public function __construct() {}
    public function inTransaction(): bool { return $this->active; }
}
final class Uc086TraceEvents implements PaymentActionEventWriter
{
    public array $events = [];
    public bool $denyRequested = false;
    public bool $denyTerminal = false;
    public function append(PDO $db, array $event): string
    {
        if (($event['result'] ?? null) === 'REQUESTED' && $this->denyRequested) {
            throw new RuntimeException('request writer unavailable');
        }
        if (($event['result'] ?? null) !== 'REQUESTED' && $this->denyTerminal) {
            throw new RuntimeException('terminal writer unavailable');
        }
        $this->events[] = $event;
        return 'audit-event-' . count($this->events);
    }
}
function uc086Assert(bool $ok, string $message): void
{
    if (!$ok) { throw new RuntimeException($message); }
}
function uc086Throws(callable $fn, string $expected): void
{
    try { $fn(); } catch (Throwable $error) {
        uc086Assert($error instanceof $expected, 'Unexpected exception ' . get_class($error));
        return;
    }
    throw new RuntimeException('Missing exception ' . $expected);
}
function uc086Job(int $attempts = 1): array
{
    return ['UUID_JOB' => '11111111-1111-4111-8111-111111111111', 'ATTEMPTS' => $attempts,
        'DS_ORDER' => '991001234500', 'BANK_SIGNATURE' => 'never-persist'];
}
$cases = [
    'processed is causal and has no raw bank data' => static function (): void {
        $db = new Uc086TracePdo(); $events = new Uc086TraceEvents();
        $audit = new RedsysWorkerPaymentAuditTrail($events, 'test');
        $context = $audit->requested($db, uc086Job());
        $audit->completed($db, $context, ['ok' => true,
            'uuid_payment' => '22222222-2222-4222-8222-222222222222']);
        uc086Assert(count($events->events) === 2, 'Pair missing');
        $request = $events->events[0]; $terminal = $events->events[1];
        uc086Assert($request['result'] === 'REQUESTED' && $request['is_terminal'] === false, 'Request wrong');
        uc086Assert($terminal['result'] === 'SUCCEEDED' && $terminal['is_terminal'] === true, 'Terminal wrong');
        uc086Assert($terminal['causation_id'] === 'audit-event-1', 'Causation mismatch');
        uc086Assert(($terminal['uuid_payment'] ?? null) === '22222222-2222-4222-8222-222222222222', 'Payment identity missing');
        uc086Assert($request['actor_type'] === 'PROCESS' && $request['source_channel'] === 'REDSYS_WORKER', 'Trusted actor missing');
        uc086Assert($request['source_environment'] === 'TEST', 'Environment mismatch');
        uc086Assert($request['correlation_id'] === 'REDSYS:' . hash('sha256', '991001234500'), 'Callback and worker correlation differ');
        uc086Assert(!str_contains(json_encode($events->events), '991001234500'), 'Raw DS_ORDER leaked');
        uc086Assert(!str_contains(json_encode($events->events), 'never-persist'), 'Sensitive data leaked');
    },
    'repeated job has distinct causal attempts' => static function (): void {
        $db = new Uc086TracePdo(); $events = new Uc086TraceEvents(); $audit = new RedsysWorkerPaymentAuditTrail($events, 'production');
        for ($i=1;$i<=2;$i++) {
            $context = $audit->requested($db, uc086Job($i));
            $audit->completed($db, $context, ['ok' => false, 'status' => 'RETRY']);
        }
        uc086Assert($events->events[0]['request_id'] !== $events->events[2]['request_id'], 'Request ID reused');
        uc086Assert($events->events[1]['causation_id'] === 'audit-event-1', 'Causal attempt 1 missing');
        uc086Assert($events->events[3]['causation_id'] === 'audit-event-3', 'Causal attempt 2 missing');
        uc086Assert($events->events[0]['correlation_id'] === $events->events[2]['correlation_id'], 'Job correlation changed');
        uc086Assert($events->events[3]['changeset']['attempt'] === 2, 'Attempt not tracked');
    },
    'retry and incident never claim bank rollback' => static function (): void {
        foreach (['RETRY', 'INCIDENT'] as $status) {
            $db = new Uc086TracePdo(); $events = new Uc086TraceEvents();
            $audit = new RedsysWorkerPaymentAuditTrail($events, 'test');
            $context = $audit->requested($db, uc086Job());
            $audit->completed($db, $context, ['ok' => false, 'status' => $status,
                'uuid_payment' => '22222222-2222-4222-8222-222222222222']);
            uc086Assert($events->events[1]['result'] === 'PARTIAL', 'Wrong economic status');
            uc086Assert(($events->events[1]['uuid_payment'] ?? null) === null, 'Unverified payment attached');
            uc086Assert($events->events[1]['changeset']['queue_outcome'] === $status, 'Queue status lost');
        }
    },
    'invalid job fails before audit' => static function (): void {
        $db = new Uc086TracePdo(); $events = new Uc086TraceEvents(); $audit = new RedsysWorkerPaymentAuditTrail($events);
        foreach ([['UUID_JOB'=>'broken','ATTEMPTS'=>1], ['UUID_JOB'=>uc086Job()['UUID_JOB'],'ATTEMPTS'=>0,'DS_ORDER'=>'991001234500'], ['UUID_JOB'=>uc086Job()['UUID_JOB'],'ATTEMPTS'=>1,'DS_ORDER'=>'bad space']] as $bad) {
            uc086Throws(static fn()=> $audit->requested($db, $bad), UnexpectedValueException::class);
        }
        uc086Assert($events->events === [], 'Invalid audit persisted');
    },
    'nested request fails closed' => static function (): void {
        $db = new Uc086TracePdo(); $db->active = true;
        $events = new Uc086TraceEvents(); $audit = new RedsysWorkerPaymentAuditTrail($events);
        uc086Throws(static fn()=> $audit->requested($db, uc086Job()), LogicException::class);
        uc086Assert($events->events === [], 'Nested event persisted');
    },
    'missing REQUESTED prevents processing' => static function (): void {
        $db = new Uc086TracePdo(); $events = new Uc086TraceEvents(); $events->denyRequested = true;
        $audit = new RedsysWorkerPaymentAuditTrail($events); $called = false;
        uc086Throws(static function () use ($audit, $db, &$called): void {
            $audit->requested($db, uc086Job());
            $called = true;
        }, RuntimeException::class);
        uc086Assert(!$called && $events->events === [], 'Business ran without request');
    },
    'terminal failure leaves diagnosable orphan, not false outcome' => static function (): void {
        $db = new Uc086TracePdo(); $events = new Uc086TraceEvents();
        $audit = new RedsysWorkerPaymentAuditTrail($events);
        $context = $audit->requested($db, uc086Job()); $events->denyTerminal = true;
        uc086Throws(static fn()=> $audit->completed($db, $context, ['ok'=>true]), RuntimeException::class);
        uc086Assert(count($events->events) === 1 && $events->events[0]['result']==='REQUESTED', 'Inconsistent durable terminal');
    },
    'contradictory queue result fails closed' => static function (): void {
        $db = new Uc086TracePdo(); $events = new Uc086TraceEvents();
        $audit = new RedsysWorkerPaymentAuditTrail($events);
        $context = $audit->requested($db, uc086Job());
        foreach ([
            ['ok' => false, 'status' => 'PROCESSED'],
            ['ok' => true, 'status' => 'RETRY'],
            ['ok' => true, 'status' => 'INCIDENT'],
        ] as $invalid) {
            uc086Throws(static fn()=> $audit->completed($db, $context, $invalid), UnexpectedValueException::class);
        }
        uc086Assert(count($events->events) === 1, 'Contradictory terminal was persisted');
    },
    'unknown queue result is not a success event' => static function (): void {
        $db = new Uc086TracePdo(); $events = new Uc086TraceEvents();
        $audit = new RedsysWorkerPaymentAuditTrail($events);
        $context = $audit->requested($db, uc086Job());
        uc086Throws(static fn()=> $audit->completed($db, $context, ['status'=>'DONE']), UnexpectedValueException::class);
        uc086Assert(count($events->events) === 1, 'Unknown status accepted');
    },
    'interrupted attempt is PARTIAL and errors do not mask original' => static function (): void {
        $db = new Uc086TracePdo(); $events = new Uc086TraceEvents();
        $audit = new RedsysWorkerPaymentAuditTrail($events);
        $context = $audit->requested($db, uc086Job());
        $audit->interrupted($db, $context);
        uc086Assert($events->events[1]['result'] === 'PARTIAL' && $events->events[1]['changeset']['queue_outcome'] === 'UNKNOWN', 'Incomplete attempt not observed');
        $events->denyTerminal=true; $audit->interrupted($db, $context);
        uc086Assert(count($events->events)===2, 'Exception leaked from best effort interrupt');
    },
    'in-transaction interruption avoids nested write' => static function (): void {
        $db = new Uc086TracePdo(); $events = new Uc086TraceEvents();
        $audit = new RedsysWorkerPaymentAuditTrail($events);
        $context = $audit->requested($db, uc086Job()); $db->active=true;
        $audit->interrupted($db, $context);
        uc086Assert(count($events->events)===1, 'Audit wrote inside unknown transaction');
    },
];
$pass = $fail = 0;
foreach ($cases as $title=>$run) {
    try { $run(); echo "[PASS] $title\n"; $pass++; }
    catch (Throwable $error) { echo "[FAIL] $title: ".$error->getMessage()."\n"; $fail++; }
}
echo "$pass passed, $fail failed\n";
exit($fail===0 && $pass===count($cases) ? 0 : 1);
