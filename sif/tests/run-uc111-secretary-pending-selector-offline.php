<?php

declare(strict_types=1);

/**
 * No network, MySQL or SMTP. Actual selector with scripted PDO result source.
 * Run: php sif/tests/run-uc111-secretary-pending-selector-offline.php
 */
require __DIR__.'/../src/autoload.php';

use Prisma\Sif\Service\NoviceSecretaryPendingNotificationSelector as Selector;

final class Uc111SelectorStmt extends PDOStatement
{
    public function __construct(private mixed $answer, private bool $throwOnFetch = false, private string $statementError = '00000') {}
    public function errorCode(): ?string { return $this->statementError; }
    public function fetchColumn(int $column = 0): mixed
    {
        if ($this->throwOnFetch) throw new RuntimeException('private SELECT failure');
        return $this->answer;
    }
}
final class Uc111SelectorDb extends PDO
{
    public array $queries = [];
    public function __construct(
        private PDOStatement|false $reply,
        private bool $throwOnQuery = false
    ) {}
    public function query(string $query, ?int $fetchMode = null, mixed ...$fetchModeArgs): PDOStatement|false
    {
        $this->queries[] = $query;
        if ($this->throwOnQuery) throw new RuntimeException('private driver error');
        return $this->reply;
    }
}
$count = 0;
$ok = static function(bool $value, string $label) use (&$count): void {
    if (!$value) throw new RuntimeException('FAIL '.$label);
    ++$count;
};
$denied = static function(callable $fn, string $label) use (&$count): void {
    try { $fn(); } catch (RuntimeException $error) {
        if ($error->getCode() !== 503
            || $error->getMessage() !== 'UC111_SECRETARY_OUTBOX_SELECT_UNAVAILABLE') throw $error;
        ++$count;return;
    }
    throw new RuntimeException('Accepted '.$label);
};
$uuid='a981d09c-f820-4f54-93aa-e33a17ab2012';
$ok(Selector::normalizeSelectedId(false)==='', 'empty queue only for PDO false');
$ok(Selector::normalizeSelectedId($uuid)===$uuid,'lowercase identifier stable');
$ok(Selector::normalizeSelectedId(strtoupper($uuid))===$uuid,'uppercase row normalized');
foreach ([
    null, '', ' ', 0, 1, true, [], new stdClass(),
    ' a981d09c-f820-4f54-93aa-e33a17ab2012',
    'a981d09c-f820-4f54-93aa-e33a17ab2012 ',
    'a981d09c-f820-4f54-93aa-e33a17ab2012x',
    str_repeat('a',36), 'x',
] as $bad) {
    $denied(static fn()=>Selector::normalizeSelectedId($bad),'malformed DB identifier');
}
$db=new Uc111SelectorDb(new Uc111SelectorStmt($uuid));
$ok(Selector::next($db)===$uuid,'actual PDO selector read');
$ok(count($db->queries)===1,'one bounded SELECT');
$ok(str_contains($db->queries[0],"STATUS = 'PENDING'"),'PENDING only');
$ok(str_contains($db->queries[0],'NEXT_ATTEMPT_AT'),'only due attempts');
$ok(str_contains($db->queries[0],'ORDER BY CREATED_AT, ID LIMIT 1'),'one ordered notification');
$ok(str_contains($db->queries[0],'NOVICE_DECISION_REJECTED_SECRETARIA'),'four exact decision templates');
$db=new Uc111SelectorDb(new Uc111SelectorStmt(false));
$ok(Selector::next($db)==='','no pending row is IDLE');
$denied(static fn()=>Selector::next(new Uc111SelectorDb(false)),'failed SQL is not IDLE');
$denied(static fn()=>Selector::next(new Uc111SelectorDb(new Uc111SelectorStmt(false,false,'HY000'))),'silent failed fetch must not be IDLE');
$denied(static fn()=>Selector::next(new Uc111SelectorDb(new Uc111SelectorStmt($uuid,false,'HY000'))),'unexpected statement failure after UUID');
$denied(static fn()=>Selector::next(new Uc111SelectorDb(new Uc111SelectorStmt($uuid),true)),'query throw is not IDLE');
$denied(static fn()=>Selector::next(new Uc111SelectorDb(new Uc111SelectorStmt($uuid,true))),'fetch throw is not IDLE');
$denied(static fn()=>Selector::next(new Uc111SelectorDb(new Uc111SelectorStmt('not-a-uuid'))),'bad persisted UUID not IDLE');
echo "UC111 secretary pending selector: {$count} PASS / 0 FAIL (no DB/SMTP).\n";
