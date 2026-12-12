<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Repository\NotificationOutboxRepository;
use Prisma\Sif\Domain\PendingRefundCasePolicy as Policy;
use Prisma\Sif\Domain\TransitionalEnrollmentFundAvailability as Availability;
use Prisma\Sif\Repository\EnrollmentPaymentFlowLockRepository as Locks;

/** All changes join the caller's SIF transaction. No payment or fiscal writes here. */
final class PendingRefundCases
{
    private const EVENTS = [
        'start' => 'En tramitació',
        'incident' => 'Incidència comunicada',
        'resolve' => 'Incidència resolta',
        'retain' => 'Diners conservats',
        'authorize' => 'Retorn autoritzat',
    ];

    public function __construct(private PDO $db)
    {
        if ($db->getAttribute(PDO::ATTR_ERRMODE) !== PDO::ERRMODE_EXCEPTION) {
            throw new \LogicException('Exception mode required');
        }
    }

    private function query(string $sql, array $params): \PDOStatement
    {
        $q = $this->db->prepare($sql);
        $q->execute($params);
        return $q;
    }

    private static function requireValid(bool $ok): void
    {
        if (!$ok) throw new \DomainException('Pending refund conflict');
    }

    private function transactionRequired(): void
    {
        self::requireValid($this->db->inTransaction());
    }

    /** For #1986 consumers, under the same enrollment lock as the ledger debit. */
    public function reservations(int $enrollment): array
    {
        $this->transactionRequired();
        (new Locks())->lockInscription($this->db, $enrollment);
        $lots = [];
        foreach ($this->query('SELECT lot_uuid,reserved_cents FROM pending_refund_lot
            WHERE enrollment_id=? AND reserved_cents>0 ORDER BY lot_uuid,case_id FOR UPDATE', [$enrollment]) as $r) {
            $id = $r['lot_uuid'];
            $lots[$id] = ($lots[$id] ?? 0) + (int)$r['reserved_cents'];
        }
        return $lots;
    }

    /**
     * Trusted producer only (#2006/#2007/#2008). No HTTP creation from a browser.
     * snapshot re-reads reconciled owner, UC090 exclusions, funds and locked provenance
     * per enrollment, before subtracting this queue. Never accept a browser balance.
     */
    public function reserve(string $id, string $originKey, string $actor, string $name,
        array $display, array $lots, array $grants, bool $decision, callable $snapshot): string
    {
        $this->transactionRequired();
        self::requireValid($originKey !== '' && $actor !== '' && trim($name) !== '' && $grants !== [] && $lots !== []);
        foreach (['reference','student','dni','course','course_code','origin'] as $k) {
            self::requireValid(is_string($display[$k] ?? null) && trim($display[$k]) !== '');
        }
        foreach (['invoices','charges'] as $k) self::requireValid(is_array($display[$k] ?? null) && array_is_list($display[$k]));
        $display = array_intersect_key($display, array_flip(['reference','student','dni','course','course_code','origin','invoices','charges']));
        foreach (['charges'=>['reference','owner','method','cents'],'invoices'=>['number','type','related','cents']] as $group=>$keys) {
            foreach ($display[$group] as $idx=>$row) {
                self::requireValid(is_array($row) && is_int($row['cents']??null));
                foreach ($keys as $field) {
                    if ($field!=='cents' && $field!=='related') self::requireValid(is_string($row[$field]??null));
                }
                $display[$group][$idx]=array_intersect_key($row,array_flip($keys));
            }
        }
        $byEnrollment = [];
        $amount = 0;
        ksort($lots);
        foreach ($lots as $lot => $part) {
            self::requireValid(is_string($lot) && preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/D', $lot) === 1
                && is_int($part['enrollment_id']) && $part['enrollment_id']>0 && is_int($part['cents']) && $part['cents']>0);
            $byEnrollment[$part['enrollment_id']][$lot] = $part['cents'];
            $amount += $part['cents'];
        }
        $display['enrollment_ids']=array_keys($byEnrollment);
        $state = $decision ? 'DECISION_REQUIRED' : 'AUTHORIZED';
        $authorized = $decision ? 0 : $amount;
        Policy::totals([['case_id'=>$id,'state'=>$state,'requested_cents'=>$amount,
            'authorized_cents'=>$authorized,'confirmed_cents'=>0,'reserved_cents'=>$amount]]);
        if (!class_exists(Availability::class)) throw new \LogicException('Missing #2182 availability policy');
        $key = hash('sha256', $originKey, true);
        $hash = hash('sha256', json_encode([$actor,$display,$lots,$decision], JSON_THROW_ON_ERROR), true);
        ksort($byEnrollment, SORT_NUMERIC);
        foreach (array_keys($byEnrollment) as $enrollment) (new Locks())->lockInscription($this->db, $enrollment);
        $old = $this->query('SELECT case_id,input_hash FROM pending_refund_case WHERE origin_key=? FOR UPDATE', [$key])->fetch(PDO::FETCH_ASSOC);
        if ($old) {
            self::requireValid(hash_equals($old['input_hash'], $hash));
            return $old['case_id'];
        }
        foreach ($byEnrollment as $enrollment => $parts) {
            $held = $this->reservations($enrollment);
            $s = $snapshot($this->db, $enrollment);
            $view = Availability::calculate($s['ledger_cents'],$s['web_cents'],$s['protected_cents'],
                array_sum($held),$s['receipts_verified'],$s['owner_verified']);
            self::requireValid($view['status']==='CALCULATED' && array_sum($parts)<=$view['available_cents']);
            foreach ($parts as $lot => $n) {
                $free = $s['eligible_lots'][$lot] ?? null;
                self::requireValid(is_int($free) && $n <= $free - ($held[$lot] ?? 0));
            }
        }
        self::requireValid($this->db->inTransaction());
        $this->query('INSERT INTO pending_refund_case
            (case_id,origin_key,input_hash,display_json,state,requested_cents,authorized_cents,reserved_cents)
            VALUES (?,?,?,?,?,?,?,?)', [$id,$key,$hash,json_encode($display,JSON_THROW_ON_ERROR),$state,$amount,$authorized,$amount]);
        foreach ($lots as $lot=>$p) {
            $this->query('INSERT INTO pending_refund_lot(case_id,enrollment_id,lot_uuid,reserved_cents) VALUES(?,?,?,?)',
                [$id,$p['enrollment_id'],$lot,$p['cents']]);
        }
        foreach ($grants as $grant) {
            self::requireValid(is_string($grant['actor_id']) && trim($grant['actor_id']) !== '');
            $this->query('INSERT INTO pending_refund_access(case_id,actor_id,can_manage,can_decide) VALUES(?,?,?,?)',
                [$id,$grant['actor_id'],(int)($grant['manage']===true),(int)($grant['decide']===true)]);
        }
        $this->event($id,1,$actor,$name,$decision?'decision':'authorized','');
        return $id;
    }

    private function event(string $id,int $version,string $actor,string $name,string $action,string $reason): void
    {
        $this->query('INSERT INTO pending_refund_event(case_id,version,actor_id,actor_name,action_name,reason)
            VALUES(?,?,?,?,?,?)',[$id,$version,$actor,$name,$action,$reason]);
        if ($action==='incident') {
            // The sender must re-read the event and check current grants. Do not copy
            // the subject, reason, student or operator into a transport payload.
            $outbox = new NotificationOutboxRepository(new UuidGenerator());
            foreach (self::INCIDENT_TARGETS as $target=>$address) {
                $outbox->enqueue($this->db,[
                    'template_code'=>$target==='intranet'?'REFUND_INCIDENT_INTRA':'REFUND_INCIDENT_EMAIL',
                    'template_version'=>'FAC044-v1',
                    'correlation_id'=>$id,
                    'recipient_type'=>'REFUND_OPERATOR',
                    'recipient_hash'=>hash('sha256',$address),
                    'idempotency_key'=>hash('sha256',"FAC044|$id|$version|$target"),
                    'payload'=>['case_id'=>$id,'version'=>$version,'target'=>$target],
                ]);
            }
        }
    }

    public const INCIDENT_TARGETS = [
        'secretaria'=>'secretaria@prisma.cat',
        'gestio'=>'gestio@prisma.cat',
        'suport'=>'suport.informatic@prisma.cat',
        'intranet'=>'FAC044_AUTHORIZED_OPERATORS',
    ];

    public static function next(string $state,string $action,int $confirmed): string
    {
        return match (true) {
            $state==='AUTHORIZED' && $action==='start' => 'IN_PROGRESS',
            in_array($state,['AUTHORIZED','IN_PROGRESS','PARTIAL'],true) && $action==='incident' => 'REVIEW',
            $state==='REVIEW' && $action==='resolve' => $confirmed > 0 ? 'PARTIAL' : 'IN_PROGRESS',
            $state==='DECISION_REQUIRED' && $action==='retain' => 'CANCELLED',
            $state==='DECISION_REQUIRED' && $action==='authorize' => 'AUTHORIZED',
            default => throw new \DomainException('Invalid transition'),
        };
    }

    public function transition(string $actor,string $name,string $id,int $version,string $action,string $reason): void
    {
        $this->transactionRequired();
        $reason = trim($reason);
        self::requireValid(isset(self::EVENTS[$action]) && $version>0 && trim($name)!==''
            && mb_strlen($reason)<=1000 && ($action==='start'||$reason!==''));
        $r = $this->query('SELECT c.*,a.can_manage,a.can_decide FROM pending_refund_case c
            JOIN pending_refund_access a ON a.case_id=c.case_id WHERE c.case_id=? AND a.actor_id=? FOR UPDATE',
            [$id,$actor])->fetch(PDO::FETCH_ASSOC);
        $decision = in_array($action,['retain','authorize'],true);
        self::requireValid($r && (int)$r[$decision?'can_decide':'can_manage']===1);
        if ((int)$r['version']!==$version) {
            $prior = $this->query('SELECT actor_id,action_name,reason FROM pending_refund_event WHERE case_id=? AND version=?',
                [$id,$version+1])->fetch(PDO::FETCH_ASSOC);
            self::requireValid($prior && $prior['actor_id']===$actor && $prior['action_name']===$action && $prior['reason']===$reason);
            return;
        }
        $confirmed = (int)$r['confirmed_cents'];
        $reserved = (int)$r['reserved_cents'];
        $amount = (int)$r['requested_cents'];
        $authorized = (int)$r['authorized_cents'];
        Policy::project($r['state'],$amount,$authorized,$confirmed,$reserved);
        $state = self::next($r['state'],$action,$confirmed);
        if ($action==='resolve') {
            $last = $this->query('SELECT action_name FROM pending_refund_event WHERE case_id=? AND version=?',[$id,$version])->fetchColumn();
            self::requireValid($last==='incident');
        }
        if ($decision) {
            $locked=$this->query('SELECT reserved_cents FROM pending_refund_lot WHERE case_id=? ORDER BY lot_uuid FOR UPDATE',[$id]);
            self::requireValid($reserved===$amount && array_sum($locked->fetchAll(PDO::FETCH_COLUMN))===$reserved);
        }
        if ($action==='authorize') $authorized=$reserved;
        if ($action==='retain') {
            $this->query('UPDATE pending_refund_lot SET reserved_cents=0 WHERE case_id=?',[$id]);
            $reserved=0;
        }
        Policy::project($state,$amount,$authorized,$confirmed,$reserved);
        $this->query('UPDATE pending_refund_case SET state=?,authorized_cents=?,reserved_cents=?,version=version+1 WHERE case_id=? AND version=?',
            [$state,$authorized,$reserved,$id,$version]);
        $this->event($id,$version+1,$actor,$name,$action,$reason);
    }

    /**
     * Private UC028 recovery hook. The registration ID comes from the trusted
     * workflow, never from an operator entering an amount or a receipt filename.
     * Does not call registerPayment, touch WEB or enqueue a second UC028 notice.
     */
    public function reconcile(string $id, string $registration, string $actor, string $name, array $config, bool $apply=true): void
    {
        $this->transactionRequired();
        self::requireValid(trim($name)!=='' && preg_match('/^[0-9a-f]{64}$/D',$registration)===1);
        $ids=$this->query('SELECT DISTINCT enrollment_id FROM pending_refund_lot WHERE case_id=? ORDER BY enrollment_id',
            [$id])->fetchAll(PDO::FETCH_COLUMN);
        self::requireValid($ids!==[]);
        foreach ($ids as $enrollment) (new Locks())->lockInscription($this->db,(int)$enrollment);
        $r=$this->query('SELECT c.* FROM pending_refund_case c JOIN pending_refund_access a ON c.case_id=a.case_id
            WHERE c.case_id=? AND a.actor_id=? AND a.can_manage=1 FOR UPDATE',[$id,$actor])->fetch(PDO::FETCH_ASSOC);
        self::requireValid((bool)$r);
        $prior=$this->query('SELECT case_id FROM pending_refund_settlement WHERE registration_id=? FOR UPDATE',
            [$registration])->fetchColumn();
        if ($prior!==false) {
            self::requireValid($prior===$id);
            return;
        }
        self::requireValid(in_array($r['state'],['AUTHORIZED','IN_PROGRESS','PARTIAL'],true));
        $journal=(new RefundRegistrationJournal())->load($this->db,$registration);
        self::requireValid(($journal['state']??null)==='COMPLETED'
            && ($journal['input']['decision_ref']??null)==='FAC044:'.$id);
        $verified=(new RefundRegistrationEvidenceSource($config))->load($journal['input']['evidence_id']);
        self::requireValid(hash_equals($journal['evidence_hash'],(new RefundRegistrationJournal())->hash($verified)));
        $workflow=new RefundRegistrationWorkflow($this->db,$config);
        // Supplied by #2180. Remain unavailable on older SIF installations.
        if (!method_exists($workflow,'verifiedTransitionalProjectionPlan')) {
            throw new \LogicException('UC028 transitional projection unavailable');
        }
        $plan=$workflow->verifiedTransitionalProjectionPlan($registration);
        $n=$plan['refund_cents'];
        self::requireValid($plan['case_id']===$registration && $plan['currency']==='EUR'
            && is_int($n) && $n>0 && $n<=(int)$r['reserved_cents']);
        $consumption=[];
        foreach ($plan['enrollments'] as $entry) {
            $part=0;
            foreach ($entry['movement_uuids'] as $movement) {
                $sources=$this->query("SELECT UUID_SOURCE_MOVEMENT,IMPORT FROM enrollment_fund_movement_provenance
                    WHERE UUID_MOVEMENT=? AND RELATION_TYPE='CONSUMES' ORDER BY ORDRE FOR UPDATE",[$movement]);
                foreach ($sources as $source) {
                    $lot=$source['UUID_SOURCE_MOVEMENT'];
                    $cents=RefundRegistrationSourceResolver::cents($source['IMPORT']);
                    self::requireValid($cents>0);
                    $part+=$cents;
                    $consumption[$entry['enrollment_id']][$lot]=($consumption[$entry['enrollment_id']][$lot]??0)+$cents;
                }
            }
            self::requireValid($part===$entry['refund_cents']);
        }
        $locked=$this->query('SELECT enrollment_id,lot_uuid,reserved_cents FROM pending_refund_lot
            WHERE case_id=? ORDER BY enrollment_id,lot_uuid FOR UPDATE',[$id]);
        $available=[];
        $sum=0;
        foreach ($locked as $lot) {
            $available[(int)$lot['enrollment_id']][$lot['lot_uuid']]=(int)$lot['reserved_cents'];
            $sum+=(int)$lot['reserved_cents'];
        }
        self::requireValid($sum===(int)$r['reserved_cents']);
        $allocated=0;
        foreach ($consumption as $enrollment=>$parts) {
            foreach ($parts as $lot=>$cents) {
                self::requireValid(($available[$enrollment][$lot]??0)>=$cents);
                $allocated+=$cents;
            }
        }
        self::requireValid($allocated===$n);
        $remaining=(int)$r['reserved_cents']-$n;
        $confirmed=(int)$r['confirmed_cents']+$n;
        $state=$remaining===0?'COMPLETED':'PARTIAL';
        Policy::project($state,(int)$r['requested_cents'],(int)$r['authorized_cents'],$confirmed,$remaining);
        if (!$apply) return;
        foreach ($consumption as $enrollment=>$parts) {
            foreach ($parts as $lot=>$cents) {
                $changed=$this->query('UPDATE pending_refund_lot SET reserved_cents=reserved_cents-?
                    WHERE case_id=? AND enrollment_id=? AND lot_uuid=? AND reserved_cents>=?',
                    [$cents,$id,$enrollment,$lot,$cents]);
                self::requireValid($changed->rowCount()===1);
            }
        }
        $version=(int)$r['version']+1;
        $this->query('UPDATE pending_refund_case SET state=?,confirmed_cents=?,reserved_cents=?,version=? WHERE case_id=?',
            [$state,$confirmed,$remaining,$version,$id]);
        $this->event($id,$version,$actor,$name,$state,RefundRegistrationSourceResolver::amount($n).' EUR · '
            .$verified['method'].' · '.substr($verified['settled_at'],0,10).' · Justificant verificat');
        $this->query('INSERT INTO pending_refund_settlement(registration_id,uuid_payment,case_id,version,cents)
            VALUES(?,?,?,?,?)',[$registration,$plan['uuid_payment'],$id,$version,$n]);
    }

    /**
     * Match only a completed UC028 journal entry. The browser never supplies a
     * registration ID, operator identity, payment, allocation or remaining balance.
     */
    public function matchReceipt(string $actor, string $name, array $cmd, array $config, bool $apply): array
    {
        $this->transactionRequired();
        $id=$cmd['case_id'];
        self::requireValid(is_string($id) && preg_match('/^[a-f0-9]{64}$/D',$cmd['digest'])===1
            && is_int($cmd['version']) && is_int($cmd['cents']) && $cmd['cents']>0
            && in_array($cmd['method'],['REDSYS','TRANSFERENCIA'],true));
        $ids=$this->query('SELECT DISTINCT l.enrollment_id FROM pending_refund_lot l
            JOIN pending_refund_access a ON a.case_id=l.case_id
            WHERE l.case_id=? AND a.actor_id=? AND a.can_manage=1 ORDER BY l.enrollment_id',
            [$id,$actor])->fetchAll(PDO::FETCH_COLUMN);
        self::requireValid($ids!==[]);
        foreach ($ids as $enrollment) (new Locks())->lockInscription($this->db,(int)$enrollment);
        $row=$this->query('SELECT c.version,c.state,c.reserved_cents FROM pending_refund_case c
            JOIN pending_refund_access a ON a.case_id=c.case_id
            WHERE c.case_id=? AND a.actor_id=? AND a.can_manage=1 FOR UPDATE',[$id,$actor])->fetch(PDO::FETCH_ASSOC);
        self::requireValid($row && (int)$row['version']===$cmd['version']
            && in_array($row['state'],['AUTHORIZED','IN_PROGRESS','PARTIAL'],true)
            && $cmd['cents']<=(int)$row['reserved_cents']);
        $matches=$this->query("SELECT DISTINCT RESOURCE_ID FROM sif_audit_event
            WHERE RESOURCE_TYPE='REFUND_REGISTRATION_CASE'
            AND JSON_UNQUOTE(JSON_EXTRACT(CHANGESET_JSON,'$.case.state'))='COMPLETED'
            AND JSON_UNQUOTE(JSON_EXTRACT(CHANGESET_JSON,'$.case.input.decision_ref'))=?
            AND JSON_UNQUOTE(JSON_EXTRACT(CHANGESET_JSON,'$.case.evidence.source_evidence_sha256'))=?
            LIMIT 2",['FAC044:'.$id,$cmd['digest']])->fetchAll(PDO::FETCH_COLUMN);
        self::requireValid(count($matches)===1);
        $registration=$matches[0];
        $journal=new RefundRegistrationJournal();
        $case=$journal->load($this->db,$registration);
        self::requireValid(($case['state']??null)==='COMPLETED'
            && ($case['input']['decision_ref']??null)==='FAC044:'.$id);
        $evidence=$case['evidence'];
        self::requireValid(hash_equals($case['evidence_hash'],$journal->hash($evidence))
            && hash_equals($evidence['source_evidence_sha256'],$cmd['digest'])
            && $evidence['method']===$cmd['method']
            && $evidence['reference']===$cmd['reference']
            && substr($evidence['settled_at'],0,10)===$cmd['date']
            && RefundRegistrationSourceResolver::cents($evidence['amount'])===$cmd['cents']);
        self::requireValid(!$this->query('SELECT 1 FROM pending_refund_settlement WHERE registration_id=? FOR UPDATE',
            [$registration])->fetchColumn());
        $this->reconcile($id,$registration,$actor,$name,$config,$apply);
        return ['remaining'=>(int)$row['reserved_cents']-$cmd['cents'],
            'beneficiary'=>$evidence['beneficiary']['name']];
    }

    public function inbox(string $actor): array
    {
        $rows = $this->query('SELECT c.*,a.can_manage,a.can_decide,DATEDIFF(CURRENT_DATE,c.created_at) age_days
            FROM pending_refund_case c JOIN pending_refund_access a ON a.case_id=c.case_id
            WHERE a.actor_id=? ORDER BY c.created_at,c.case_id LIMIT 1001',[$actor])->fetchAll(PDO::FETCH_ASSOC);
        self::requireValid(count($rows)<=1000);
        $out=[];
        $labels = self::EVENTS + ['PARTIAL'=>'Retorn parcial','COMPLETED'=>'Retorn completat','decision'=>'Decisió pendent','authorized'=>'Retorn autoritzat'];
        foreach ($rows as $r) {
            $c=json_decode($r['display_json'],true,16,JSON_THROW_ON_ERROR);
            foreach (['case_id','state'] as $key) $c[$key]=$r[$key];
            foreach (['version','age_days','requested_cents','authorized_cents','confirmed_cents','reserved_cents'] as $key) $c[$key]=(int)$r[$key];
            $c['manage']=(bool)$r['can_manage'];
            $c['decide']=(bool)$r['can_decide'];
            $c['history']=[];
            $c['can_resolve']=false;
            $events=$this->query('SELECT * FROM pending_refund_event WHERE case_id=? AND version<=? ORDER BY version DESC',[$r['case_id'],$r['version']]);
            foreach ($events as $e) {
                if ((int)$e['version']===$c['version'] && $e['action_name']==='incident') $c['can_resolve']=true;
                $c['history'][]=['date'=>$e['created_at'],'actor'=>$e['actor_name'],
                    'event'=>$labels[$e['action_name']].($e['reason']===''?'':' · '.$e['reason'])];
            }
            $out[]=$c;
        }
        Policy::totals($out);
        return $out;
    }
}
