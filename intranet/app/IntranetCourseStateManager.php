<?php
declare(strict_types=1);

/**
 * Private DEV orchestration contract. Handlers own business decisions.
 * All methods are called in a WEB transaction with the edition row locked.
 * plan() is read-only, deterministic, and includes a revision of ALL relevant
 * preconditions, a minimal immutable manifest and ordered, bounded step names.
 * advance() may write ONLY transactional WEB data or durable local intents;
 * no remote calls, SMTP, independent commit, DDL, or fiscal mutations.
 * External workers use the stable step key and return durable receipts.
 * WAITING/REVIEW must be safe to re-enter with the same key; DONE requires ACK.
 */
interface IntranetCourseStateHandler
{
    public function policyVersion(): string;
    public function plan(PDO $web, array $command): array;
    public function advance(PDO $web, array $command, array $plan, string $step, string $key): string;
}

final class IntranetCourseStateManager
{
    private const STATES = ['1'=>'ACTIU','P'=>'PENDENT','0'=>'ANUL·LAT'];
    // Candidate pairs only. Registration requires separately approved policy
    // and a handler. No registration = blocked. Never restore cancelled courses.
    private const PAIRS = ['ACTIU>PENDENT','PENDENT>ACTIU','ACTIU>ANUL·LAT','PENDENT>ANUL·LAT'];
    public function __construct(private PDO $web, private array $handlers = []) {}

    private static function fail(string $message, int $code): never
    { throw new RuntimeException($message, $code); }

    public static function edition(array $input): array
    {
        if (count($input)!==3 || array_diff(array_keys($input), ['any','mes','curs']) !== []
            || !is_string($input['any']) || !preg_match('/^20[0-9]{2}$/D',$input['any'])
            || !is_string($input['mes']) || !preg_match('/^(0[1-9]|1[0-2])$/D',$input['mes'])
            || !is_string($input['curs']) || !preg_match('/^[A-Za-z0-9_-]{1,40}$/D',$input['curs'])) {
            self::fail('Edició invàlida',422);
        }
        return ['any'=>$input['any'],'mes'=>$input['mes'],'curs'=>$input['curs']];
    }

    public static function transition(string $from, string $to): string
    {
        $pair=$from.'>'.$to;
        if (!in_array($pair,self::PAIRS,true)) self::fail('Transició bloquejada',409);
        return $pair;
    }

    private function handler(array $command): IntranetCourseStateHandler
    {
        $pair=self::transition($command['from'],$command['to']);
        $handler=$this->handlers[$pair]??null;
        if (!$handler instanceof IntranetCourseStateHandler) self::fail('Política no habilitada',503);
        if (!preg_match('/^[A-Za-z0-9._:-]{1,80}$/D',$handler->policyVersion())
            || (isset($command['policy_version']) && $command['policy_version']!==$handler->policyVersion()))
            self::fail('Versió de política no disponible: revisió',503);
        return $handler;
    }

    public static function stepKey(string $id,string $step): string
    { return hash('sha256','intra-course-state-v1|'.$id.'|'.$step); }

    private static function encode(array $value): string
    { return json_encode($value,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES); }

    public static function checkedPlan(array $plan): array
    {
        if (array_keys($plan)!==['revision','steps','summary','manifest']
            || !is_string($plan['revision']) || !preg_match('/^[a-f0-9]{64}$/D',$plan['revision'])
            || !is_array($plan['steps']) || !array_is_list($plan['steps'])
            || count($plan['steps'])<1 || count($plan['steps'])>32
            || !is_array($plan['summary']) || !is_array($plan['manifest'])) self::fail('Pla invàlid',503);
        $seen=[];
        foreach ($plan['steps'] as $step) {
            if (!is_string($step) || !preg_match('/^[a-z][a-z0-9_]{0,47}$/D',$step) || isset($seen[$step]))
                self::fail('Pas invàlid',503);
            $seen[$step]=true;
        }
        if (strlen(self::encode($plan))>262144) self::fail('Pla massa gran',503);
        return $plan;
    }

    private function sql(string $sql,array $args=[]): PDOStatement
    {
        $s=$this->web->prepare($sql);
        if (!$s || !$s->execute($args)) self::fail('Persistència no disponible',503);
        return $s;
    }

    private function transaction(array $edition, Closure $work): array
    {
        if ($this->web->inTransaction() || $this->web->getAttribute(PDO::ATTR_DRIVER_NAME)!=='mysql'
            || $this->web->getAttribute(PDO::ATTR_ERRMODE)!==PDO::ERRMODE_EXCEPTION
            || $this->web->query('SELECT DATABASE()')->fetchColumn()!=='web_dev')
            self::fail('Connexió WEB DEV no acreditada',503);
        $engines=$this->sql("SELECT TABLE_NAME,ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN ('curs','intra_course_state_operation','intra_course_state_step_log')")->fetchAll(PDO::FETCH_KEY_PAIR);
        if (($engines['curs']??null)!=='InnoDB' || ($engines['intra_course_state_operation']??null)!=='InnoDB' || ($engines['intra_course_state_step_log']??null)!=='InnoDB')
            self::fail('Esquema transaccional no disponible',503);
        if (!$this->web->beginTransaction()) self::fail('Transacció no disponible',503);
        try {
            $result=$work($this->lockState($edition));
            if (!$this->web->inTransaction() || !$this->web->commit()) self::fail('Commit no acreditat',503);
            return $result;
        } catch (Throwable $e) {
            if ($this->web->inTransaction()) $this->web->rollBack();
            throw $e;
        }
    }

    private function lockState(array $edition): string
    {
        $rows=$this->sql('SELECT '.chr(96).'ANY'.chr(96).',MES,CURS,ESTAT FROM curs WHERE '.chr(96).'ANY'.chr(96).'=? AND MES=? AND CURS=? FOR UPDATE',array_values($edition))->fetchAll(PDO::FETCH_ASSOC);
        if (count($rows)!==1 || [(string)$rows[0]['ANY'],(string)$rows[0]['MES'],(string)$rows[0]['CURS']]!==array_values($edition)
            || !isset(self::STATES[(string)$rows[0]['ESTAT']])) self::fail('Edició absent, ambigua o estat desconegut',409);
        return self::STATES[(string)$rows[0]['ESTAT']];
    }

    private static function editionKey(array $edition): string
    { return hash('sha256',self::encode($edition)); }

    private function generation(string $key): string
    {
        $id=$this->sql("SELECT operation_id FROM intra_course_state_operation WHERE edition_key=? AND confirmed_at IS NOT NULL ORDER BY seq DESC LIMIT 1",[$key])->fetchColumn();
        return $id===false?'':(string)$id;
    }

    private function active(string $key): bool
    { return $this->sql('SELECT operation_id FROM intra_course_state_operation WHERE active_key=?',[$key])->fetchColumn()!==false; }

    private function row(string $key,string $id,string $actor): array
    {
        if (!preg_match('/^[a-f0-9]{32}$/D',$id)) self::fail('Identificador invàlid',422);
        $row=$this->sql('SELECT * FROM intra_course_state_operation WHERE operation_id=? AND edition_key=? FOR UPDATE',[$id,$key])->fetch(PDO::FETCH_ASSOC);
        if (!$row || !hash_equals((string)$row['actor'],$actor)) self::fail('Operació no disponible',404);
        return $row;
    }

    private function view(array $row): array
    {
        $plan=json_decode($row['plan_json'],true,32,JSON_THROW_ON_ERROR);
        return ['operation_id'=>$row['operation_id'],'status'=>$row['status'],
            'completed_steps'=>(int)$row['next_step'],'total_steps'=>count($plan['steps']),
            'summary'=>$plan['summary']];
    }

    public function prepare(string $actor,array $edition,string $from,string $to,string $reason): array
    {
        $edition=self::edition($edition);
        if ($actor==='' || strlen($actor)>190 || strlen($reason)>320 || !preg_match('//u',$reason)
            || preg_match('/[\x00-\x1f\x7f]/',$reason) || ($to==='ANUL·LAT' && trim($reason)===''))
            self::fail('Actor o motiu invàlid',422);
        $command=['edition'=>$edition,'from'=>$from,'to'=>$to,'reason'=>trim($reason),'actor'=>$actor];
        $handler=$this->handler($command);
        $command['policy_version']=$handler->policyVersion();
        return $this->transaction($edition,function(string $state) use($edition,$actor,$command,$handler): array {
            $key=self::editionKey($edition);
            if ($state!==$command['from'] || $this->active($key)) self::fail('Estat canviat o operació pendent',409);
            $plan=self::checkedPlan($handler->plan($this->web,$command));
            $id=bin2hex(random_bytes(16));
            $this->sql("INSERT INTO intra_course_state_operation(operation_id,edition_key,actor,command_json,plan_json,generation,status,expires_at) VALUES(?,?,?,?,?,?,'PREPARED',UTC_TIMESTAMP()+INTERVAL 15 MINUTE)",
                [$id,$key,$actor,self::encode($command),self::encode($plan),$this->generation($key)]);
            return ['operation_id'=>$id,'status'=>'PREPARED','from'=>$command['from'],'to'=>$command['to'],'summary'=>$plan['summary'],'expires_in'=>900];
        });
    }

    public function confirm(string $actor,array $edition,string $id): array
    {
        $edition=self::edition($edition);
        return $this->transaction($edition,function(string $state) use($edition,$actor,$id): array {
            $key=self::editionKey($edition);
            $row=$this->row($key,$id,$actor);
            if ($row['status']!=='PREPARED') return $this->view($row);
            $command=json_decode($row['command_json'],true,32,JSON_THROW_ON_ERROR);
            $handler=$this->handler($command);
            if ($state!==$command['from'] || $this->active($key) || $row['generation']!==$this->generation($key))
                self::fail('Confirmació obsoleta',409);
            $plan=self::checkedPlan($handler->plan($this->web,$command));
            if (!hash_equals($row['plan_json'],self::encode($plan))) self::fail('El pla ha canviat',409);
            $s=$this->sql("UPDATE intra_course_state_operation SET status='RUNNING',active_key=?,confirmed_at=UTC_TIMESTAMP() WHERE operation_id=? AND status='PREPARED' AND expires_at>UTC_TIMESTAMP()",[$key,$id]);
            if ($s->rowCount()!==1) self::fail('Confirmació caducada',409);
            return $this->view($this->row($key,$id,$actor));
        });
    }

    // One bounded step per call; no automatic recovery of ambiguous remote ACK.
    public function resume(string $actor,array $edition,string $id): array
    {
        $edition=self::edition($edition);
        return $this->transaction($edition,function(string $state) use($edition,$actor,$id): array {
            $key=self::editionKey($edition);
            $row=$this->row($key,$id,$actor);
            if ($row['status']==='DONE') return $this->view($row);
            if (!in_array($row['status'],['RUNNING','WAITING','REVIEW'],true) || $row['active_key']!==$key)
                self::fail('Operació no confirmada',409);
            $command=json_decode($row['command_json'],true,32,JSON_THROW_ON_ERROR);
            $plan=self::checkedPlan(json_decode($row['plan_json'],true,32,JSON_THROW_ON_ERROR));
            $handler=$this->handler($command);
            $index=(int)$row['next_step'];
            if (!isset($plan['steps'][$index]) || !in_array($state,[$command['from'],$command['to']],true))
                self::fail('Estat incompatible: revisió manual',409);
            $step=$plan['steps'][$index];
            $result=$handler->advance($this->web,$command,$plan,$step,self::stepKey($id,$step));
            if (!in_array($result,['DONE','WAITING','REVIEW'],true)) self::fail('ACK invàlid',503);
            if ($result==='DONE') ++$index;
            $finished=$index===count($plan['steps']);
            if ($finished && $this->lockState($edition)!==$command['to'])
                self::fail('Estat final no confirmat',409);
            $status=$finished?'DONE':($result==='DONE'?'RUNNING':$result);
            $this->sql('UPDATE intra_course_state_operation SET status=?,next_step=?,active_key=?,updated_at=UTC_TIMESTAMP() WHERE operation_id=?',[$status,$index,$finished?null:$key,$id]);
            $this->sql('INSERT INTO intra_course_state_step_log(operation_id,step_name,step_key,result) VALUES(?,?,?,?)',[$id,$step,self::stepKey($id,$step),$result]);
            return $this->view($this->row($key,$id,$actor));
        });
    }

    public function status(string $actor,array $edition,string $id): array
    {
        $edition=self::edition($edition);
        return $this->transaction($edition,fn(string $state):array=>$this->view($this->row(self::editionKey($edition),$id,$actor)));
    }
}
