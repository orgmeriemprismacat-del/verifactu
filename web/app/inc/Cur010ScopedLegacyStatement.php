<?php
declare(strict_types=1);
require_once __DIR__.'/Cur010LegacyAdmissionSession.php';

/** Preserve the actual mysqli_stmt API / affected_rows. Bound references
 * can be populated AFTER bind_param in Intranet.php, so guard at execute,
 * never only at prepare/bind. Connection close releases the named locks. */
final class Cur010ScopedLegacyStatement extends mysqli_stmt
{
    private array $bound=[];
    private string $types='';
    public function __construct(private mysqli $owner,string $sql,private array $policy)
    {
        parent::__construct($owner);
        if (!parent::prepare($sql)) throw new RuntimeException('CUR010_LEGACY_PREPARE_FAILED',503);
    }
    public function prepare(string $query):bool
    {throw new LogicException('CUR010 legacy statement cannot be repurposed');}
    public function bind_param(string $types,mixed &...$vars):bool
    {
        if (!parent::bind_param($types,...$vars)) return false;
        $this->bound=$vars;$this->types=$types;return true;
    }
    public function execute(?array $params=null):bool
    {
        if ($params===null&&str_contains($this->types,'b')) throw new DomainException('CUR010_LEGACY_SCOPE',409);
        $values=$params??array_map(static fn($v)=>$v,$this->bound);
        Cur010LegacyAdmissionSession::assertWrite($this->owner,$this->policy,$values);
        return parent::execute($params);
    }
    public function reset():bool
    {
        $this->bound=[];$this->types='';
        return parent::reset();
    }
    public function send_long_data(int $param_num,string $data):bool
    {throw new DomainException('CUR010_LEGACY_SCOPE',409);}
}
