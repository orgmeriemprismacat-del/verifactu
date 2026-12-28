<?php
declare(strict_types=1);

/**
 * CUR-010: the ordinary WEB transition and the agreed bulk cancellation are
 * different operations. No new operation or step journal is owned here.
 * Cancellation's existing service owners retain their records, keys and ACKs.
 * This private port must re-read the impact under its own shared fences,
 * bind the request to actor/edition and use the canonical cancellation circuit.
 * It must never directly run legacy SQL or send SMTP.
 */
interface IntranetCourseCancellationPort
{
    public function preview(array $command): array;
    // Empty fingerprint means no optional UI preview was requested. In both
    // cases the owner builds and validates a fresh internal plan under its fences.
    public function confirm(array $command, string $requestId, string $fingerprint): array;
}

final class IntranetCourseStateManager
{
    private const STATES = ['1'=>'ACTIU','P'=>'PENDENT','0'=>'ANUL·LAT'];
    // Candidate pairs implemented by the corresponding owners, not new policy.
    private const PAIRS = ['ACTIU>PENDENT','PENDENT>ACTIU','ACTIU>ANUL·LAT','PENDENT>ANUL·LAT',
        'ANUL·LAT>ACTIU','ANUL·LAT>PENDENT'];

    /**
     * Meriem 16/12: no atomic notice register for ordinary transitions.
     * deliverNotices runs only after a successful academic commit and receives
     * the in-memory selection, not a durable queue. A missing/failed sender
     * is reported separately. The ordinary path uses the local edition lock;
     * assertReady is an optional additional academic fence, never a notice
     * registry or a durable request-ID requirement.
     * No automatic replay of mail after an uncertain result.
     */
    public function __construct(
        private PDO $web,
        private ?Closure $deliverNotices = null,
        private ?Closure $assertReady = null,
        private ?IntranetCourseCancellationPort $cancellation = null
    ) {}

    /** Factory is optional for existing callers; resolve only after commit. */
    public static function communicationOwner(object $owner):object
    {
        $resolved=$owner instanceof Closure?$owner():$owner;
        if (!is_object($resolved)||$resolved instanceof Closure) throw new RuntimeException('CUR010_COMMUNICATION_OWNER_UNAVAILABLE',503);
        return $resolved;
    }

    /**
     * Compose the existing producer and shared mailer for the current DEV
     * request. No registry. Without an already approved QA transport, DEV
     * renders the original envelope but never performs SMTP.
     * PAY/transport dependencies are touched only after the academic commit.
     */
    public static function withCommunications(PDO $web,object $intranet,object $operator,
        ?Closure $readPayment=null,?Closure $resolvePaymentLink=null,?Closure $qaTransport=null,
        ?Closure $assertReady=null,?IntranetCourseCancellationPort $cancellation=null):self
    {
        $delivery=static function(PDO $db,array $command,array $notices)
            use($intranet,$operator,$readPayment,$resolvePaymentLink,$qaTransport,$assertReady):array {
            require_once __DIR__.'/Cur010ActivationNoticeSnapshot.php';
            require_once __DIR__.'/MailSMTPComvive.php';
            $prepare=static function(array $message) use($qaTransport):string {
                $envelope=MailSMTPComvive::prepareEnvelope($message);
                // No default SMTP transport, nor natural delivery in DEV.
                return $qaTransport===null?'not_sent':$qaTransport($envelope);
            };
            return Cur010ActivationNoticeSnapshot::deliverAfterCommit($db,$command,$notices,
                self::communicationOwner($intranet),$operator,'development',$readPayment,
                $resolvePaymentLink??static fn()=>throw new DomainException('CUR010_PAY_UNAVAILABLE'),
                $prepare,$assertReady);
        };
        return new self($web,$delivery,$assertReady,$cancellation);
    }

    /** Compose the exact signed PAY consumer with the existing ordinary owner.
     * The endpoint owner and actor-bound transport must be supplied by the
     * authorized composition; no direct HTTP dispatch or credentials here.
     */
    public static function withPaymentOwner(PDO $web,object $intranet,object $operator,
        Closure $readOwner,?Closure $qaTransport=null,?Closure $assertReady=null,
        ?IntranetCourseCancellationPort $cancellation=null):self
    {
        require_once __DIR__.'/Cur010ActivationPaymentAdapter.php';
        $payment=new Cur010ActivationPaymentAdapter($readOwner);
        return self::withCommunications($web,$intranet,$operator,
            $payment->read(...),$payment->resolve(...),$qaTransport,$assertReady,$cancellation);
    }

    /**
     * Private runtime composition for the authenticated operator, using the
     * canonical HMAC client and the shared DEV QA mail transport. The public
     * confirmation route is intentionally NOT registered here. A caller must
     * provide the authoritative current academic fence; no implicit approval.
     */
    public static function withSignedPaymentClient(PDO $web,object $intranet,object $operator,
        SifInternalApiClient $client,Closure $assertReady,
        ?IntranetCourseCancellationPort $cancellation=null):self
    {
        require_once __DIR__.'/SifAuthenticatedActor.php';
        // MailSMTPComvive is loaded only inside the post-commit delivery callback.
        [$actor,$roles]=SifAuthenticatedActor::fromUser($operator);
        $ready=static function(PDO $db,array $command) use($actor,$assertReady):bool {
            return ($command['actor']??null)===$actor && $assertReady($db,$command)===true;
        };
        return self::withPaymentOwner($web,$intranet,$operator,
            static fn(array $request):array=>$client->readCourseActivationNotice($actor,$roles,$request),
            static fn(array $envelope):string=>MailSMTPComvive::sendQaEnvelope($envelope,self::communicationOwner($intranet)),
            $ready,$cancellation);
    }

    private static function fail(string $message, int $code): never
    { throw new RuntimeException($message,$code); }

    public static function edition(array $input): array
    {
        if (count($input)!==3 || array_diff(array_keys($input),['any','mes','curs'])!==[]
            || !is_string($input['any']) || !preg_match('/^20[0-9]{2}$/D',$input['any'])
            || !is_string($input['mes']) || !preg_match('/^(0[1-9]|1[0-2])$/D',$input['mes'])
            || !is_string($input['curs']) || !preg_match('/^[A-Za-z0-9_-]{1,50}$/D',$input['curs']))
            self::fail('Edició invàlida',422);
        return ['any'=>$input['any'],'mes'=>$input['mes'],'curs'=>$input['curs']];
    }

    /** Resolve the spelling from the real WEB parent before deriving any
     * request/edition lock. Never uppercase a stored identity or choose one
     * of several case-equivalent editions. */
    public static function canonicalEdition(PDO $web,array $input):array
    {
        $edition=self::edition($input);
        if ($web->query('SELECT DATABASE()')->fetchColumn()!=='web_dev')
            self::fail('CUR010_WEB_SCHEMA_UNAVAILABLE',503);
        $q=$web->prepare('SELECT `ANY`,MES,CURS FROM curs WHERE `ANY`=? AND MES=? AND UPPER(CURS)=UPPER(?) LIMIT 2');
        if (!$q||!$q->execute(array_values($edition))) self::fail('CUR010_WEB_SCHEMA_UNAVAILABLE',503);
        return self::canonicalEditionRow($edition,$q->fetchAll(PDO::FETCH_ASSOC));
    }

    /** Exact row identity, case-insensitive ASCII comparison only at input. */
    public static function canonicalEditionRow(array $input,array $rows):array
    {
        $input=self::edition($input);
        if (count($rows)!==1||!is_array($rows[0]??null))
            self::fail('CUR010_EDITION_IDENTITY_UNVERIFIED',409);
        $row=$rows[0];
        $found=['any'=>(string)($row['ANY']??''),'mes'=>str_pad((string)($row['MES']??''),2,'0',STR_PAD_LEFT),'curs'=>(string)($row['CURS']??'')];
        if ($found['any']!==$input['any']||$found['mes']!==$input['mes']
            || !preg_match('/^[A-Za-z0-9_-]{1,50}$/D',$found['curs'])
            || strcasecmp($found['curs'],$input['curs'])!==0)
            self::fail('CUR010_EDITION_IDENTITY_UNVERIFIED',409);
        return $found;
    }

    public static function transition(string $from,string $to): string
    {
        $pair=$from.'>'.$to;
        if (!in_array($pair,self::PAIRS,true)) self::fail('Transició sense handler disponible',409);
        return $pair;
    }

    private static function command(string $actor,array $edition,string $from,string $to,string $reason): array
    {
        self::transition($from,$to);
        if ($actor==='' || strlen($actor)>190 || strlen($reason)>320 || !preg_match('//u',$reason)
            || preg_match('/[\x00-\x1f\x7f]/',$reason))
            self::fail('Actor o motiu invàlid',422);
        // Preserve the established mass-cancellation reason. No individual
        // financial decision or new mandatory justification is introduced.
        return ['actor'=>$actor,'edition'=>self::edition($edition),'from'=>$from,'to'=>$to,
            'reason'=>$to==='ANUL·LAT'?'CURS ANUL·LAT':trim($reason)];
    }

    public static function requestId(string $id): string
    {
        if (!preg_match('/^[a-f0-9]{32}$/D',$id)) self::fail('Identificador invàlid',422);
        return $id;
    }

    private function sql(string $sql,array $args=[]): PDOStatement
    {
        $s=$this->web->prepare($sql);
        if (!$s || !$s->execute($args)) self::fail('WEB no disponible',503);
        return $s;
    }

    private function assertDev(): void
    {
        if ($this->web->inTransaction() || $this->web->getAttribute(PDO::ATTR_DRIVER_NAME)!=='mysql'
            || $this->web->getAttribute(PDO::ATTR_ERRMODE)!==PDO::ERRMODE_EXCEPTION
            || $this->web->query('SELECT DATABASE()')->fetchColumn()!=='web_dev')
            self::fail('Connexió WEB DEV no acreditada',503);
    }

    private function state(array $edition): string
    {
        $rows=$this->sql('SELECT '.chr(96).'ANY'.chr(96).',MES,CURS,ESTAT FROM curs WHERE '.chr(96).'ANY'.chr(96).'=? AND MES=? AND CURS=? FOR UPDATE',array_values($edition))->fetchAll(PDO::FETCH_ASSOC);
        if (count($rows)!==1 || [(string)$rows[0]['ANY'],(string)$rows[0]['MES'],(string)$rows[0]['CURS']]!==array_values($edition)
            || !isset(self::STATES[(string)$rows[0]['ESTAT']]))
            self::fail('Edició absent, ambigua o estat desconegut',409);
        return self::STATES[(string)$rows[0]['ESTAT']];
    }

    private function ordinary(array $command,string $requestId): array
    {
        // A missing mail integration does not block the academic operation.
        if (!is_file(__DIR__.'/Cur010ActivationPendingEffects.php'))
            self::fail('Servei acadèmic pendent d’integració',503);
        require_once __DIR__.'/Cur010ActivationPendingEffects.php';
        $this->assertDev();
        $engines=$this->sql("SELECT TABLE_NAME,ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN ('curs','cursos','aula','inscripcions')")->fetchAll(PDO::FETCH_KEY_PAIR);
        foreach (['curs','cursos','aula','inscripcions'] as $name)
            if (($engines[$name]??null)!=='InnoDB') self::fail('Taules acadèmiques no transaccionals',503);
        if (!$this->web->beginTransaction()) self::fail('Transacció no disponible',503);
        try {
            $edition=$command['edition'];
            $state=$this->state($edition);
            if ($state!==$command['from']) {
                // A matching target is not proof of this request's ACK.
                // Reload actual data; never send notices or repeat the write.
                $this->web->rollBack();
                return ['status'=>$state===$command['to']?'ALREADY_TARGET':'STALE_EDITION','state'=>$state,'changed'=>false];
            }
            if (($this->assertReady!==null && ($this->assertReady)($this->web,$command+['request_id'=>$requestId])!==true)
                || !$this->web->inTransaction()) self::fail('Bloqueig acadèmic no acreditat',503);
            $states=array_flip(self::STATES);
            $notices=[];
            $result=Cur010ActivationPendingEffects::stage(
                $this->web,$requestId,(int)$edition['any'],$edition['mes'],$edition['curs'],
                (string)$states[$command['from']],(string)$states[$command['to']],
                static function(PDO $tx,array $notice) use (&$notices):void {
                    // In-memory selection only: no I/O, persistence or SMTP.
                    if (!$tx->inTransaction()) self::fail('Transacció acadèmica no disponible',503);
                    $notices[]=$notice;
                }
            );
            if (($result['changed']??null)!==true || !is_int($result['notices']??null)
                || $result['notices']!==count($notices) || $this->state($edition)!==$command['to'])
                self::fail('Canvi acadèmic no acreditat',409);
            if ($this->assertReady!==null && ($this->assertReady)($this->web,$command+['request_id'=>$requestId])!==true)
                self::fail('Bloqueig acadèmic perdut abans del commit',503);
            if (!$this->web->inTransaction() || !$this->web->commit()) self::fail('Commit no acreditat',503);
        } catch (Throwable $e) {
            if ($this->web->inTransaction()) $this->web->rollBack();
            throw $e;
        }
        // Outside the write transaction: an SMTP/PAY failure cannot undo the
        // committed state or turn this result into a failed academic command.
        $communication=['selected'=>count($notices),'accepted'=>0,'qa'=>0,
            'review'=>0,'not_sent'=>count($notices)];
        if (count($notices)===1 && $notices[0]['type']==='ARCHIVE_PENDING') $communication['archive_only']=true;
        if ($notices!==[] && $this->deliverNotices!==null) {
            try {
                $report=($this->deliverNotices)($this->web,$command+['request_id'=>$requestId],$notices);
                if (!is_array($report) || $this->web->inTransaction())
                    throw new RuntimeException('Invalid postcommit report');
                $counts=[];
                foreach (['accepted','qa','review','not_sent'] as $field) {
                    if (!is_int($report[$field]??null) || $report[$field]<0
                        || $report[$field]>count($notices)) throw new RuntimeException('Invalid postcommit counts');
                    $counts[$field]=$report[$field];
                }
                if (array_sum($counts)!==count($notices)) throw new RuntimeException('Incomplete postcommit report');
                $communication=array_replace($communication,$counts);
            } catch (Throwable $e) {
                if ($this->web->inTransaction()) $this->web->rollBack();
                // Unknown/partial transport acceptance is not a safe retry.
                $communication['review']=count($notices);
                $communication['not_sent']=0;
            }
        }
        return ['status'=>'ACADEMIC_APPLIED','state'=>$command['to'],'changed'=>true,
            'communications'=>$communication,'request_id'=>$requestId];
    }

    /** Optional read-only visualization; never a prerequisite to save. */
    public function previewCancellation(string $actor,array $edition,string $from): array
    {
        $command=self::command($actor,$edition,$from,'ANUL·LAT','');
        if ($this->cancellation===null) self::fail('Circuit d’anul·lació pendent d’integració',503);
        $this->assertDev();
        return $this->cancellation->preview($command);
    }

    /** One explicit confirmation, not a sequence of generic user operations. */
    public function confirm(string $actor,array $edition,string $from,string $to,
        string $reason,string $requestId,?string $fingerprint): array
    {
        $command=self::command($actor,$edition,$from,$to,$reason);
        $requestId=self::requestId($requestId);
        if ($to==='ANUL·LAT') {
            if ($fingerprint!==null && !preg_match('/^[a-f0-9]{64}$/D',$fingerprint))
                self::fail('Fingerprint invàlid',422);
            if ($this->cancellation===null) self::fail('Circuit d’anul·lació pendent d’integració',503);
            $this->assertDev();
            // The cancellation owner checks the real edition, fingerprint,
            // locks, idempotency and recovery of canonical services. No
            // wrapping remote commits in an unrelated WEB transaction here.
            return $this->cancellation->confirm($command,$requestId,$fingerprint??'');
        }
        if ($fingerprint!==null) self::fail('Camp no aplicable',422);
        return $this->ordinary($command,$requestId);
    }
}
