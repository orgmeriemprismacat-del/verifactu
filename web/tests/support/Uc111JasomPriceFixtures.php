<?php

declare(strict_types=1);

/** Actual price calculator -> durable outbox -> actual quote reader. No DB/network. */
if (class_exists('mysqli',false)) { fwrite(STDERR,"Requires php -n\n");exit(2); }
final class QuoteStatement {
    public int $num_rows;public int $affected_rows;public bool $closed=false;
    public array $inputs=[];private array $targets=[];
    public function __construct(private array $plan) {$this->num_rows=count($plan['rows']??[]);$this->affected_rows=$plan['affected']??0;}
    public function bind_param(string $type,&...$values):bool {$this->inputs=[$type,$values];return $this->plan['bind_ok']??true;}
    public function execute():bool {return $this->plan['execute_ok']??true;}
    public function store_result():bool {return $this->plan['store_ok']??true;}
    public function bind_result(&...$values):bool {foreach($values as &$v)$this->targets[]=&$v;return $this->plan['result_ok']??true;}
    public function fetch():?bool {
        if($this->plan['fetch_error']??false)return false;
        if(!isset($this->plan['rows'][0]))return null;
        foreach($this->plan['rows'][0] as $i=>$v)$this->targets[$i]=$v;return true;
    }
    public function close():void {$this->closed=true;}
}
if (!class_exists('mysqli',false)) {
class mysqli {
    public array $sql=[];public array $statements=[];
    public function __construct(private array $plans=[]) {}
    public function prepare(string $sql):QuoteStatement|false {
        $this->sql[]=$sql;$plan=array_shift($this->plans);
        if(!is_array($plan))throw new RuntimeException('Unexpected SQL');
        if(($plan['prepare_ok']??true)===false)return false;
        return $this->statements[]=new QuoteStatement($plan);
    }
}
}
