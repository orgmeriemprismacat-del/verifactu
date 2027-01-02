<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Repository\CourseChangeRepository;

/** Private UC071 evidence capture, patterned on #2008's locked approval
 * context. It reads real receipts and documents and never approves a lot,
 * releases an obligation, requests consent or writes any business data. */
final class TransitionalCourseChangeEvidenceContext
{
    private static function check(bool $ok):void
    {
        if (!$ok) throw new \DomainException('REVIEW: course-change evidence context differs');
    }

    private static function one(PDO $db,string $sql,array $args):?array
    {
        $q=$db->prepare($sql);
        self::check($q!==false&&$q->execute($args));
        $rows=$q->fetchAll(PDO::FETCH_ASSOC);
        self::check(count($rows)<=1);
        return $rows[0]??null;
    }

    /** Bounded keyset discovery for the private evidence worker. Only
     * persisted, not-yet-attempted ordinary intents qualify by default;
     * paid renewal explicitly lists marked, unfinished original intents
     * by their confirmed paid amount, not the current WEB projection. This
     * listing authorizes nothing; capture() takes the real owner locks and
     * rereads every row independently, including the original actor/key. */
    public static function pending(PDO $web,int $after,int $limit,bool $preparation=false,bool $unpaidFiscal=false,bool $renewal=false,bool $paidRenewal=false):array
    {
        if (PHP_SAPI!=='cli'||getenv('SIF_ENV')!=='development'||$web->inTransaction()
            ||$web->getAttribute(PDO::ATTR_DRIVER_NAME)!=='mysql'
            ||$web->getAttribute(PDO::ATTR_ERRMODE)!==PDO::ERRMODE_EXCEPTION
            ||!in_array($web->getAttribute(PDO::ATTR_PERSISTENT),[false,0,'0'],true)
            ||$web->query('SELECT DATABASE()')->fetchColumn()!=='web_dev'
            ||$after<0||$after>2147483647||$limit<1||$limit>100)
            throw new \LogicException('Private bounded DEV evidence queue required');
        self::check((!$preparation||!$unpaidFiscal)&&(!$renewal||$unpaidFiscal)
            &&(!$paidRenewal||(!$preparation&&!$unpaidFiscal&&!$renewal)));
        $sql=$preparation
            ? "SELECT r.source_id,r.operation_key,r.actor FROM intra_course_change_request_2007 r
            JOIN inscripcions i ON i.ID=r.source_id AND i.IDPAG=r.source_idpag
            LEFT JOIN intra_course_change_2007 j ON j.source_id=r.source_id
            WHERE r.source_id>? AND r.sif_attempted_at IS NULL
              AND i.PAGAMENT>=0
              AND (j.source_id IS NULL OR (j.phase IN ('PAID_PREPARED','PAID_PAY_BLOCKED')
                   AND j.target_id IS NULL AND j.paid_preparation IS NOT NULL
                   AND j.actor=r.actor AND j.old_idpag=r.source_idpag)
                OR (j.phase IN ('PAY_PENDING','MOODLE_PENDING','UNPAID_MOODLE_ACKNOWLEDGED')
                   AND j.paid_preparation IS NULL AND j.unpaid_notice_context IS NOT NULL
                   AND i.PAGAMENT=0 AND JSON_EXTRACT(r.reviewed_amounts,'$.paid')=0
                   AND JSON_EXTRACT(r.reviewed_amounts,'$.fee')=0
                   AND j.actor=r.actor AND j.old_idpag=r.source_idpag))
            ORDER BY r.source_id LIMIT "
            : "SELECT r.source_id,r.operation_key,r.actor FROM intra_course_change_request_2007 r
            JOIN intra_course_change_2007 j ON j.source_id=r.source_id
            JOIN inscripcions i ON i.ID=r.source_id AND i.IDPAG=r.source_idpag
            WHERE r.source_id>? AND r.sif_attempted_at ".($paidRenewal?"IS NOT NULL":"IS NULL")." AND ".($unpaidFiscal
                  ?"i.PAGAMENT=0 AND JSON_UNQUOTE(JSON_EXTRACT(j.paid_preparation,'$.scope.schema'))='UNPAID_FISCAL_COURSE_CHANGE_PREPARATION_V1'":($paidRenewal
                    ?"JSON_EXTRACT(r.reviewed_amounts,'$.paid')>0":"i.PAGAMENT>0"))."
              AND j.phase ".(($renewal||$paidRenewal)?"IN ('PAID_DESTINATION_STAGED','PAID_MOODLE_PENDING','PAID_MOODLE_ACKNOWLEDGED')":"='PAID_DESTINATION_STAGED'")."
              AND j.target_id IS NOT NULL AND j.paid_stage IS NOT NULL AND j.actor=r.actor AND j.old_idpag=r.source_idpag
            ORDER BY r.source_id LIMIT ";
        $q=$web->prepare($sql.$limit);
        self::check($q!==false&&$q->execute([$after]));
        $rows=$q->fetchAll(PDO::FETCH_ASSOC);
        $next=$after;$work=[];
        self::check(count($rows)<=$limit);
        foreach ($rows as $row) {
            $id=(int)($row['source_id']??0);
            self::check($id>$next&&$id<=2147483647&&self::workIdentity($id,$row['operation_key']??null,$row['actor']??null));
            $work[]=['id'=>$id,'key'=>$row['operation_key'],'actor'=>$row['actor']];
            $next=$id;
        }
        // A later scan starts again at 0 to revisit transient REVIEW after
        // new evidence arrives. Never mutate the journal just to mark discovery.
        return ['work'=>$work,'next_after'=>$next,'full_page'=>count($work)===$limit];
    }

    public static function workIdentity(int $id,mixed $key,mixed $actor):bool
    {
        return $id>0&&$id<=2147483647&&is_string($key)&&preg_match('/^cc2007:[a-f0-9]{48}$/D',$key)===1
            &&is_string($actor)&&trim($actor)===$actor&&$actor!==''&&strlen($actor)<=120
            &&preg_match('/[\x00-\x1f\x7f]/',$actor)===0;
    }

    /** Recompute the same canonical command digest before collecting any
     * evidence. It is an intent, not an independent authorization. */
    public static function intent(array $request,int $origin,string $key,string $actor,bool $attempted=false):array
    {
        self::check($origin>0&&$origin<=2147483647&&trim($actor)!==''
            &&preg_match('/^cc2007:[a-f0-9]{48}$/D',$key)===1
            &&(int)($request['source_id']??0)===$origin&&($request['actor']??null)===$actor
            &&($request['operation_key']??null)===$key&&(int)($request['source_idpag']??0)>0
            &&array_key_exists('sif_attempted_at',$request)&&($attempted
                ?is_string($request['sif_attempted_at'])&&trim($request['sif_attempted_at'])!==''
                :$request['sif_attempted_at']===null));
        $input=json_decode((string)($request['reviewed_input']??''),true,16,JSON_THROW_ON_ERROR);
        $amounts=json_decode((string)($request['reviewed_amounts']??''),true,16,JSON_THROW_ON_ERROR);
        self::check(is_array($input)&&is_array($input['target']??null)&&is_array($input['draft']??null)&&is_array($amounts));
        $t=$input['target'];$d=$input['draft'];
        self::check(count($t)===3&&is_int($t['year']??null)&&is_string($t['month']??null)&&is_string($t['course']??null)
            &&is_array($d['expected']??null)&&count($d['expected'])===3
            &&is_int($d['expected'][2]??null)&&$d['expected'][2]>0);
        ksort($d,SORT_STRING);
        $hash=hash('sha256',json_encode(['UC071_REQUEST_V1',$actor,$origin,(int)$request['source_idpag'],
            ['target'=>['year'=>$t['year'],'month'=>$t['month'],'course'=>$t['course']],'draft'=>$d]],
            JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES));
        self::check(is_string($request['input_hash']??null)&&hash_equals($request['input_hash'],$hash));
        foreach (['price','fee','paid','destination_paid','reserved_at_origin','refund','pending','excess'] as $f)
            self::check(is_int($amounts[$f]??null)&&$amounts[$f]>=0&&$amounts[$f]<=9999999999);
        self::check($amounts['price']>0&&$amounts['price']===$d['price']&&$amounts['fee']===$d['fee']&&$amounts['paid']===$d['paid']
            &&$amounts['destination_paid']+$amounts['reserved_at_origin']===$amounts['paid']
            &&($amounts['due']??null)===$amounts['price']+$amounts['fee']-$amounts['paid']
            &&$amounts['pending']===max(0,$amounts['due'])&&$amounts['excess']===max(0,-$amounts['due']));
        return ['input'=>$input,'amounts'=>$amounts];
    }

    /** Materialize the exact academic and fiscal preparation facts for a
     * paid staged request. No grant, commercial approval, owner approval or
     * operation UUID is manufactured. All rows are read by capture under
     * the existing mutexes, and are not themselves included in the packet. */
    public static function paidStageFacts(array $packet,array $job,array $scope,array $from,array $to,string $noticeHash):array
    {
        $o=$packet['origin'];$d=$packet['destination'];$m=$packet['intent']['amounts'];
        $id=$o['enrollment_id'];$dest=$d['enrollment_id'];
        $reason=$packet['intent']['input']['draft']['reason']??null;
        $plan=json_decode((string)($job['moodle_plan']??''),true,16,JSON_THROW_ON_ERROR);
        self::check(($job['phase']??null)==='PAID_DESTINATION_STAGED'&&array_key_exists('paid_academic',$job)&&$job['paid_academic']===null
            &&($job['actor']??null)===$packet['actor']&&(int)$job['source_id']===$id&&(int)$job['target_id']===$dest
            &&(int)$job['old_idpag']===$o['idpag']&&(int)$job['new_idpag']===$d['idpag']
            &&in_array($scope['schema']??null,['PAID_COURSE_CHANGE_PREPARATION_V1','PAID_COURSE_CHANGE_PREPARATION_V2'],true)
            &&($scope['origin']??null)===$id&&($scope['actor']??null)===$packet['actor']
            &&($scope['operation_key']??null)===$packet['operation_key']&&($scope['source_idpag']??null)===$o['idpag']
            &&($scope['paid_cents']??null)===$o['payment_cents']&&$o['payment_cents']>0
            &&($scope['source_price_cents']??null)===$o['price_cents']
            &&($scope['destination_price_cents']??null)===$d['price_cents']&&$d['payment_cents']===0
            &&is_array($plan)&&is_string($reason)&&trim($reason)!==''&&strlen($reason)<=500
            &&preg_match('/[<>\x00-\x1f\x7f]/',$reason)===0&&preg_match('/^[a-f0-9]{64}$/D',$noticeHash)===1);
        $prepared=json_decode((string)($job['paid_preparation']??''),true,16,JSON_THROW_ON_ERROR);
        self::check(is_array($prepared)&&count($prepared)===2&&($prepared['scope']??null)===$scope
            &&($prepared['reserved_idpag']??null)===$d['idpag']);
        foreach (['approval_ref','fiscal_evidence_ref'] as $name) {
            $v=$scope[$name]??null;
            self::check(is_string($v)&&trim($v)===$v&&$v!==''&&strlen($v)<=160&&preg_match('/[\x00-\x1f\x7f]/',$v)===0);
        }
        foreach ([[$from,$o,$scope['source_edition']],[$to,$d,$scope['target_edition']]] as [$row,$enrollment,$edition]) {
            self::check((int)($row['ID']??0)===$enrollment['enrollment_id']&&(int)($row['IDPAG']??0)===$enrollment['idpag']
                &&[(int)$row['ANY'],(string)$row['MES'],(string)$row['CURS']]===$edition
                &&($row['state']??null)===$enrollment['state']&&is_string($row['DNI']??null)&&trim($row['DNI'])!==''
                &&array_key_exists('DATA_BAIXA',$row)&&$row['DATA_BAIXA']===null
                &&in_array((string)($row['CERTIFICAT']??''),['','0'],true));
        }
        self::check($from['DNI']===$to['DNI']&&$scope['source_edition']!==$scope['target_edition']
            &&in_array($from['state'],['0','1'],true)&&$to['state']==='0'
            &&(string)$to['FRACCIONAT']==='0'&&(string)$to['FRACCIO']==='0'
            &&(string)$to['PERENNE']==='0'
            &&TransitionalCourseChangeAcademicClosure::sourceFractionTerms($from,$o['payment_cents'],$o['price_cents'],
                $scope['source_fraction_sha256']??null));
        $academic=['source_state'=>$o['state'],'source_perenne'=>(string)$from['PERENNE'],
            'source_identity_sha256'=>TransitionalCourseChangeAcademicClosure::sourceIdentity($from),
            'destination_identity_sha256'=>TransitionalCourseChangeAcademicClosure::sourceIdentity($to),
            'moodle_plan_sha256'=>TransitionalCourseChangeAcademicClosure::digest($plan),
            'preparation_request_hash'=>$job['request_hash'],'preparation_snapshot_hash'=>$job['snapshot_hash'],
            'stage_sha256'=>$packet['stage_sha256'],'reason'=>$reason];
        $facts=['origin'=>$id,'destination'=>$dest,'actor'=>$packet['actor'],'operation_key'=>$packet['operation_key'],
            'request_input_hash'=>$packet['input_hash'],'source_edition'=>$scope['source_edition'],'target_edition'=>$scope['target_edition'],
            'approval_ref'=>$scope['approval_ref'],'fiscal_evidence_ref'=>$scope['fiscal_evidence_ref'],'requires_invoice_scope'=>($scope['requires_invoice_scope']??false)===true,
            'academic'=>$academic,'notice_data_sha256'=>$noticeHash,
            'baseline'=>[$id=>['idpag'=>$o['idpag'],'before_cents'=>$o['payment_cents']],
                $dest=>['idpag'=>$d['idpag'],'before_cents'=>0]]];
        foreach (['fiscal_plan','source_fraction_sha256','source_invoices','source_unfunded_invoices'] as $name)
            if (array_key_exists($name,$scope)) $facts[$name]=$scope[$name];
        if($scope['schema']==='PAID_COURSE_CHANGE_PREPARATION_V2') {
            self::check(($scope['fiscal_action']??null)==='RECTIFY_AND_REISSUE'
                &&($scope['requires_invoice_scope']??null)===true&&!array_key_exists('fiscal_plan',$scope));
            $facts['fiscal_action']='RECTIFY_AND_REISSUE';
        }
        TransitionalCourseChangeAcademicClosure::assertSource($facts,$from,false);
        TransitionalCourseChangeMoodleCheckpoint::assertRoomScope($facts,$from,TransitionalCourseChangeMoodleCheckpoint::receipt($plan));
        TransitionalCourseChangeAcademicClosure::assertStageProofScope($scope,$job,$dest,$d['idpag'],$packet['stage_sha256']);
        $facts['amounts']=array_intersect_key($m,array_flip(['price','fee','paid','due','refund','treatment','fee_prior','fee_increment']));
        return $facts;
    }

    /** Only the live inspection marks the single dedicated unpaid UC004
     * claim. It is not a receipt candidate and has no balance to transfer. */
    public static function nativeUnfundedOriginals(array $packet):array
    {
        $ids=[];
        foreach($packet['source_documents']??[] as $doc){
            if(($doc['native_unfunded_original']??null)!==true)continue;
            $id=$doc['uuid_factura']??null;
            self::check(CourseReceiptOwnershipJournal::uuid($id)&&count($ids)<64&&!in_array($id,$ids,true)
                &&($doc['historical']??null)===false&&($doc['issued_before_payment']??null)===true
                &&($doc['status']??null)==='BEFORE_PAYMENT_NO_CONFIRMED_CHARGE'
                &&array_key_exists('attributed_charge_cents',$doc)&&$doc['attributed_charge_cents']===null
                &&($doc['receipt_roots']??null)===[]&&($doc['document_line_status']??null)==='DIRECT_DOCUMENT_NET');
            $ids[]=$id;
        }
        sort($ids,SORT_STRING);
        return $ids;
    }

    /** Exact scope of the existing native fiscal producer. No new fiscal
     * classification: direct, fully allocated receipt roots, no historical
     * or shared document. First fees can use V4/V5 when fully funded, with an
     * exact separate line; no retained credit. The issuer rechecks all real
     * document/case/ownership constraints under its native writer locks. */
    public static function nativeFiscalGroups(array $packet,bool $partial=false,bool $mixed=false):array
    {
        $m=$packet['intent']['amounts']??null;$groups=$packet['receipt_fiscal_groups']??null;
        $docs=$packet['source_documents']??null;$origin=$packet['origin']['enrollment_id']??null;
        self::check(is_array($m)&&is_array($groups)&&array_is_list($groups)&&count($groups)>=1&&count($groups)<=64
            &&is_array($docs)&&array_is_list($docs)&&count($docs)<=64
            &&is_int($origin)&&$origin>0&&($packet['destination_documents']??null)===[]
            &&($packet['unresolved_lots']??null)===[]&&($packet['reservations']??null)===[]);
        if($partial) self::check(TransitionalCourseChangeFiscalResolution::partialMultiAmounts($m)
            &&count($groups)>=($mixed?1:2)&&count($docs)<=16&&($m['destination_paid']??null)===$m['paid']
            &&($m['reserved_at_origin']??null)===0);
        else TransitionalCourseChangeDriver::nativeAmountSplit($m);
        $unfunded=self::nativeUnfundedOriginals($packet);
        self::check(count($docs)===count($groups)+count($unfunded)&&(!$partial||($mixed?$unfunded!==[]:$unfunded===[])));
        if($partial&&$mixed){
            $net=0;$cap=$packet['origin']['price_cents']??null;
            self::check(is_int($cap)&&$m['paid']<$cap);
            foreach($docs as $doc){
                $n=$doc['document_line_net_cents']??null;self::check(is_int($n)&&$n>0&&$n<=$cap-$net);$net+=$n;
            }
        }
        $byDoc=[];$lots=[];$total=0;
        foreach($docs as $doc) {
            $id=$doc['uuid_factura']??null;
            if(in_array($id,$unfunded,true)) {self::check(($doc['native_unfunded_original']??null)===true);continue;}
            self::check(CourseReceiptOwnershipJournal::uuid($id)&&!isset($byDoc[$id])
                &&($doc['historical']??null)===false&&($doc['status']??null)==='ATTRIBUTED_CHARGE'
                &&($doc['document_line_status']??null)==='DIRECT_DOCUMENT_NET'
                &&is_int($doc['attributed_charge_cents']??null)&&is_array($doc['receipt_roots']??null));
            if($partial)self::check(($doc['issued_before_payment']??null)===false
                &&($doc['document_line_net_cents']??null)===$doc['attributed_charge_cents']);
            $byDoc[$id]=$doc;
        }
        $seen=[];
        foreach($groups as $g) {
            $id=$g['current_invoice_uuid']??null;
            self::check(is_string($id)&&isset($byDoc[$id])&&!isset($seen[$id])&&is_array($g['lots']??null)
                &&$g['lots']!==[]&&$g['cents']===$byDoc[$id]['attributed_charge_cents']);
            $seen[$id]=true;$sum=0;
            $actualRoots=array_column($byDoc[$id]['receipt_roots'],null,'root_movement_uuid');
            self::check(count($actualRoots)===count($byDoc[$id]['receipt_roots'])
                &&array_diff_key($actualRoots,$g['lots'])===[]&&array_diff_key($g['lots'],$actualRoots)===[]);
            foreach($g['lots'] as $lot=>$entry) {
                $r=$actualRoots[$lot];
                self::check(!isset($lots[$lot])&&($entry['root']??null)===$lot&&($entry['original_invoice']??null)===$id
                    &&($entry['original_enrollment']??null)===$origin&&($entry['payment']??null)===($r['uuid_payment']??null)
                    &&($entry['original_line']??null)===($r['line_id']??null)&&is_int($entry['cents']??null)
                    &&$entry['cents']>0&&$entry['cents']===($r['original_cents']??null));
                $lots[$lot]=$id;$sum+=$entry['cents'];
            }
            self::check($sum===$g['cents']);$total+=$sum;
        }
        self::check($total===$m['paid']&&array_diff_key($byDoc,$seen)===[]);
        ksort($lots,SORT_STRING);
        return $lots;
    }

    /** An unverified before-payment original must not fall through to a
     * single-funded-manual route. Existing rectifiers are not receipt sources. */
    public static function hasUnfundedCandidate(array $packet):bool
    {
        $funded=array_column($packet['receipt_fiscal_groups']??[],'current_invoice_uuid');
        foreach($packet['source_documents']??[] as $doc)
            if(($doc['issued_before_payment']??null)===true&&!in_array($doc['uuid_factura']??null,$funded,true))return true;
        return false;
    }

    public static function partialMultiDocumentIdentity(array $packet,bool $mixed):array
    {
        $funded=array_values(array_unique(array_values(self::nativeFiscalGroups($packet,true,$mixed))));
        $unfunded=self::nativeUnfundedOriginals($packet);
        $ids=array_merge($funded,$unfunded);sort($ids,SORT_STRING);
        return TransitionalCourseChangeFiscalResolution::partialMultiIdentity(
            ['fiscal_plan'=>$mixed?TransitionalCourseChangeFiscalResolution::PARTIAL_MIXED_MODE:TransitionalCourseChangeFiscalResolution::PARTIAL_MULTI_MODE,
                'source_invoices'=>$ids]+($mixed?['source_unfunded_invoices'=>$unfunded]:[]));
    }

    /** Native V2 execution plans must be independently signed. Bind every
     * planned lot to its actual invoice and the durable staged intent. */
    public static function assertNativeFiscalCandidate(array $packet,array $a):void
    {
        $facts=$packet['paid_original_candidate']??null;
        self::check(($packet['schema']??null)==='UC071_EVIDENCE_CONTEXT_V1'
            &&($packet['status']??null)==='INDEPENDENT_APPROVAL_REQUIRED'
            &&($packet['preparation_phase']??null)==='PAID_DESTINATION_STAGED'
            &&($packet['native_fiscal_intent']??null)===true&&is_array($facts));
        $lots=self::nativeFiscalGroups($packet);
        self::assertPaidFacts($facts,$a);
        TransitionalCourseChangeDriver::assertNativeAmounts($packet['intent']['amounts'],$a['parts']??[],$a['reserve_parts']??[]);
        TransitionalCourseChangeApprovedEvidence::assertEnvelope($a,$packet['origin']['price_cents']);
        $plan=TransitionalCourseChangeFiscalProducer::plan($a);
        TransitionalCourseChangeFiscalProducer::assertCollectibleReplacements($a,$plan);
        $combined=$a['parts'];
        foreach($a['reserve_parts']??[] as $lot=>$n)$combined[$lot]=($combined[$lot]??0)+$n;
        self::check(array_diff_key($lots,$combined)===[]&&array_diff_key($combined,$lots)===[]);
        foreach($packet['receipt_fiscal_groups'] as $group) foreach($group['lots'] as $lot=>$entry)
            self::check($combined[$lot]===$entry['cents']);
        foreach($plan['by_lot'] as $lot=>$pair)
            self::check(isset($lots[$lot])&&$pair['source_invoice']===$lots[$lot]&&$a['roots'][$lot]===$lot);
        foreach($plan['reserve_by_lot']??[] as $lot=>$invoice)
            self::check(isset($lots[$lot])&&$lots[$lot]===$invoice);
        $unfunded=self::nativeUnfundedOriginals($packet);
        self::check(TransitionalCourseChangeFiscalProducer::unfundedScope($plan)===$unfunded);
        $expected=array_unique(array_merge(array_values($lots),$unfunded));
        self::check(array_diff($expected,array_keys($plan['corrections']))===[]
            &&array_diff(array_keys($plan['corrections']),$expected)===[]);
    }

    /** All known original fragments are supplied to the independent producer.
     * Any surplus across multiple receipts requires its exact independent lot
     * selection; never choose FIFO or invent FAC044 grants. */
    public static function paidReceiptFacts(array $packet):array
    {
        $m=$packet['intent']['amounts'];$candidates=$packet['receipt_candidates'];
        self::check(is_array($candidates)&&count($candidates)>0&&count($candidates)<=200);
        $hashes=[];$parts=[];$roots=[];$reserved=[];$total=0;
        foreach ($candidates as $lot=>$entry) {
            $s=$entry['scope']??null;$hash=$entry['candidate_sha256']??null;
            self::check(is_string($lot)&&is_array($s)&&($s['lot_uuid']??null)===$lot
                &&is_string($hash)&&preg_match('/^[a-f0-9]{64}$/D',$hash)===1
                &&!array_key_exists('verified',$s)&&TransitionalCourseChangeApprovedEvidence::fingerprint($s+['verified'=>true])===$hash
                &&is_int($s['remaining_cents']??null)&&$s['remaining_cents']>0
                &&is_string($s['root_movement_uuid']??null));
            $total+=$s['remaining_cents'];$hashes[$lot]=$hash;
            if ($m['reserved_at_origin']===0||count($candidates)===1) {
                $part=$s['remaining_cents']-$m['reserved_at_origin'];
                self::check($part>0);
                $parts[$lot]=$part;$roots[$lot]=$s['root_movement_uuid'];
                if ($m['reserved_at_origin']>0) $reserved[$lot]=$m['reserved_at_origin'];
            }
        }
        self::check($total===$m['paid']);
        $facts=['receipt_scope_sha256'=>$hashes];
        if ($m['reserved_at_origin']===0||count($candidates)===1) {
            self::check(array_sum($parts)===$m['destination_paid']&&array_sum($reserved)===$m['reserved_at_origin']);
            $facts+=['parts'=>$parts,'roots'=>$roots,'reserve_parts'=>$reserved];
        }
        return $facts;
    }

    /** Build the original writer's read-only proposal when the independently
     * verified fiscal documents and unambiguous receipt parts are available.
     * Its REVIEW marker is intentionally preserved; no writer call here. */
    public static function paidFiscalFacts(array $packet,array $facts,array $fiscal):array
    {
        $m=$packet['intent']['amounts'];$coverage=$fiscal['coverage']??null;$proof=$fiscal['proof']??null;
        self::check(($facts['requires_invoice_scope']??null)===true&&is_array($coverage)&&is_array($proof)
            &&in_array($coverage['mode']??null,['FULL_OBLIGATION','RECEIVED_ONLY'],true));
        $out=['invoice_coverage_mode'=>$coverage['mode'],'manual_fiscal_resolution'=>$proof];
        if (array_key_exists('parts',$facts)) {
            $out['invoice_scope_proposal']=TransitionalEnrollmentInvoiceScopePlan::prepare(
                $facts['origin'],$facts['destination'],$fiscal['source_invoice'],$fiscal['destination_invoice'],
                $facts['operation_key'],$m['destination_paid'],$facts['parts'],$packet['receipt_attributions']);
        }
        return $out;
    }

    /** Compare fixed facts only. Independent identities, refs, grants and
     * ambiguous lot partitions are not manufactured by this reader. */
    public static function assertPaidFacts(array $facts,array $approval):void
    {
        self::check(is_array($facts['academic']??null)&&is_array($facts['receipt_scope_sha256']??null)
            &&!array_key_exists('approved',$facts));
        foreach ($facts as $name=>$value) {
            if ($name==='amounts') {
                $actual=$approval['amounts']??null;
                self::check(is_array($actual));
                foreach ($value as $key=>$v) self::check(array_key_exists($key,$actual)&&$actual[$key]===$v);
                continue;
            }
            $actual=$approval[$name]??($name==='reserve_parts'?[]:null);
            self::check(is_array($value)?(is_array($actual)&&TransitionalCourseChangeEventBinding::digest($actual)
                ===TransitionalCourseChangeEventBinding::digest($value)):$actual===$value);
        }
        foreach (['fiscal_plan','source_fraction_sha256','source_invoices','source_unfunded_invoices'] as $optional)
            self::check(array_key_exists($optional,$facts)===array_key_exists($optional,$approval));
    }

    /** Classify the exact candidate's ownership authority. The native
     * three-role domain uses a different digest from the original approval.
     * No certificate, payer or approving role may be substituted. */
    public static function nativeOwnershipHashes(array $packet):array
    {
        $facts=self::paidReceiptFacts($packet);
        $out=['receipt_scope_hashes'=>[],'accounting_scope_hashes'=>[]];
        foreach ($packet['receipt_candidates'] as $lot=>$entry) {
            $scope=$entry['scope']+['verified'=>true];
            $accounting=array_key_exists('accounting_certificate',$scope);
            self::check(in_array($scope['evidence_source']??null,['PROVIDER_VERIFIED','ACCOUNTING_APPROVED'],true)
                &&(!$accounting||(($scope['evidence_source']??null)==='ACCOUNTING_APPROVED'
                &&is_array($scope['accounting_certificate']))));
            $field=$accounting?'accounting_scope_hashes':'receipt_scope_hashes';
            self::check(isset($facts['receipt_scope_sha256'][$lot]));
            $out[$field][]=TransitionalCourseChangeApprovedRuntime::scopeHash($scope);
        }
        foreach ($out as &$hashes) sort($hashes,SORT_STRING);
        unset($hashes);
        return $out;
    }

    public static function assertNativeOwnership(array $packet,array $proof):void
    {
        foreach (self::nativeOwnershipHashes($packet) as $field=>$expected) {
            self::check(is_array($proof[$field]??null));
            foreach ($expected as $hash) self::check(in_array($hash,$proof[$field],true));
        }
    }

    /** A signer may only attest the exact materialized packet. Signature
     * verification is performed by OriginalApproval before publication;
     * execution repeats the original request, fiscal and receipt checks. */
    public static function assertSignedCandidate(array $packet,array $a):void
    {
        $source=$packet['origin']??null;$target=$packet['destination']??null;
        $amounts=$packet['intent']['amounts']??null;$input=$packet['intent']['input']??null;
        self::check(($packet['schema']??null)==='UC071_EVIDENCE_CONTEXT_V1'
            &&($packet['status']??null)==='INDEPENDENT_APPROVAL_REQUIRED'
            &&($packet['preparation_phase']??null)==='PAID_DESTINATION_STAGED'
            &&is_array($source)&&is_array($target)&&is_array($amounts)&&is_array($input)
            &&($source['payment_cents']??0)>0
            &&($packet['unresolved_lots']??null)===[]&&($packet['reservations']??null)===[]
            &&($a['origin']??null)===$source['enrollment_id']&&($a['destination']??null)===$target['enrollment_id']
            &&($a['actor']??null)===$packet['actor']&&($a['operation_key']??null)===$packet['operation_key']
            &&($a['request_input_hash']??null)===$packet['input_hash']
            &&($a['academic']['stage_sha256']??null)===$packet['stage_sha256']
            &&($a['target_edition']??null)===[$input['target']['year'],$input['target']['month'],$input['target']['course']]);
        self::check(is_array($packet['paid_original_candidate']??null));
        self::assertPaidFacts($packet['paid_original_candidate'],$a);
        $baseline=[$source['enrollment_id']=>['idpag'=>$source['idpag'],'before_cents'=>$source['payment_cents']],
            $target['enrollment_id']=>['idpag'=>$target['idpag'],'before_cents'=>$target['payment_cents']]];
        self::check(is_array($a['baseline']??null)
            &&TransitionalCourseChangeEventBinding::digest($a['baseline'])===TransitionalCourseChangeEventBinding::digest($baseline));
        foreach (['price','fee','paid','due','refund','treatment'] as $field)
            self::check(array_key_exists($field,$a['amounts']??[])&&$a['amounts'][$field]===$amounts[$field]);
        $candidates=$packet['receipt_candidates']??null;
        self::check(is_array($candidates)&&$candidates!==[]&&is_array($a['receipt_scope_sha256']??null));
        $hashes=array_map(static fn(array $candidate)=>$candidate['candidate_sha256'],$candidates);
        self::check(TransitionalCourseChangeEventBinding::digest($hashes)===
            TransitionalCourseChangeEventBinding::digest($a['receipt_scope_sha256']));
        $p=TransitionalCourseChangeEventBinding::preflight($a,$packet['actor'],$source['enrollment_id'],$target['enrollment_id']);
        TransitionalCourseChangeApprovedEvidence::assertEnvelope($a,$source['price_cents']);
        self::check(array_sum($p['parts'])===$amounts['destination_paid']&&array_sum($p['reserve_parts'])===$amounts['reserved_at_origin']);
        foreach (['fee_prior','fee_increment'] as $field)
            self::check(array_key_exists($field,$amounts)===array_key_exists($field,$a['amounts'])
                &&($a['amounts'][$field]??null)===($amounts[$field]??null));
        TransitionalCourseChangeFiscalResolution::assertPaidCandidate($packet,$a,$p);
    }

    /** Acquires existing UC071 mutexes on disposable DEV sessions. Packet
     * contains only private internal IDs/digests and the confirmed intent;
     * independent signers must still validate their own evidence. */
    public static function capture(PDO $sif,PDO $web,int $origin,string $key,string $actor,bool $preparation=false,
        bool $unpaidFiscal=false,?array $unpaidApproval=null,?array $historical=null,?array $paidHistorical=null,?array $nativeHistorical=null):array
    {
        if (PHP_SAPI!=='cli'||getenv('SIF_ENV')!=='development'||$sif===$web
            ||$sif->inTransaction()||$web->inTransaction()) throw new \LogicException('Private fresh DEV context required');
        self::check((!$preparation||!$unpaidFiscal)&&($unpaidApproval===null||$unpaidFiscal)
            &&($historical===null||($unpaidFiscal&&$unpaidApproval===null))
            &&($paidHistorical===null||(!$preparation&&!$unpaidFiscal&&$historical===null))
            &&($nativeHistorical===null||(!$preparation&&!$unpaidFiscal&&$historical===null&&$paidHistorical===null)));
        $sessions=PendingRefundRegistration::devSessionIdentity($sif,$web);
        $locks=[];
        $take=static function(PDO $db,string $name)use(&$locks):void {
            $r=self::one($db,'SELECT IS_USED_LOCK(?) AS owner',[$name]);
            self::check($r!==null&&$r['owner']===null);
            // Record an uncertain acquisition for cleanup, never borrow.
            $locks[]=[$db,$name];
            $r=self::one($db,'SELECT GET_LOCK(?,0) AS ok',[$name]);
            if (in_array($r['ok']??null,[0,'0'],true)) {array_pop($locks);throw new \DomainException('Course change busy');}
            self::check(in_array($r['ok']??null,[1,'1'],true));
        };
        try {
            $take($web,'intra-cc-command-2007:'.$origin);
            $request=self::one($web,'SELECT * FROM intra_course_change_request_2007 WHERE source_id=?',[$origin]);
            self::check($request!==null);
            $intent=self::intent($request,$origin,$key,$actor,$paidHistorical!==null
                ||($nativeHistorical!==null&&$request['sif_attempted_at']!==null));
            $job=self::one($web,'SELECT * FROM intra_course_change_2007 WHERE source_id=?',[$origin]);
            $destination=(int)($job['target_id']??0);
            if ($destination>0) $plan=TransitionalCourseChangeOwner::lockPlan($origin,$destination);
            else $plan=[['sif',TransitionalProjectionIngress::lockName($origin)],['sif','sif:uc014:course:'.$origin],
                ['web','intra-cancel-2008:'.$origin]];
            foreach ($plan as [$side,$name]) $take($side==='sif'?$sif:$web,$name);
            self::check($sif->beginTransaction()&&$web->beginTransaction());
            $checkpoint=static function()use($sif,$web,$sessions,&$locks):void {
                self::check($sif->inTransaction()&&$web->inTransaction());
                PendingRefundRegistration::assertDevSessionIdentity($sif,$web,$sessions);
                foreach ($locks as [$db,$name]) {
                    $r=self::one($db,'SELECT COALESCE(IS_USED_LOCK(?)=CONNECTION_ID(),0) AS ok',[$name]);
                    self::check((int)($r['ok']??0)===1);
                }
            };
            $checkpoint();
            $ids=$destination>0?[$origin,$destination]:[$origin];sort($ids,SORT_NUMERIC);
            SensitiveDiscountPaymentFence::lockAndAssertIds($sif,$ids);
            // Terminal reconciliation may follow a legitimate new destination payment.
            // Renewal checks the pending-projection fence in the original nonterminal branch.
            if ($historical===null&&$paidHistorical===null&&$nativeHistorical===null) (new TransitionalEnrollmentPaymentProjection())->assertNoPending($sif,$ids);
            $repo=new CourseChangeRepository(new UuidGenerator());
            if ($historical!==null||$paidHistorical!==null||$nativeHistorical!==null) foreach ($ids as $i) $repo->lockEnrollment($sif,$i);
            $event=$repo->findByIdempotencyKey($sif,$key,true);
            self::check(self::one($web,'SELECT * FROM intra_course_change_request_2007 WHERE source_id=? FOR UPDATE',[$origin])===$request
                &&self::one($web,'SELECT * FROM intra_course_change_2007 WHERE source_id=? FOR UPDATE',[$origin])===$job);
            if ($nativeHistorical!==null) {
                self::check($job!==null&&$destination>0&&is_array($nativeHistorical['approval']??null));
                $out=TransitionalCourseChangeFiscalProducer::renewalContext($sif,$web,$request,$job,$nativeHistorical['approval'],$event);
                $checkpoint();
                return $out;
            }
            if ($paidHistorical!==null) {
                self::check($event!==null&&$job!==null&&$destination>0);
                $out=TransitionalCourseChangePaidRenewal::captureLocked($sif,$web,$request,$job,$intent,$event,$paidHistorical);
                $checkpoint();
                return $out;
            }
            if ($historical!==null) {
                self::check($event!==null&&$job!==null&&$destination>0);
                $out=TransitionalCourseChangeUnpaidFiscalOwner::renewalContext($sif,$web,$request,$job,$intent,$event,$historical);
                $checkpoint();
                return $out;
            }
            self::check($event===null);
            $source=TransitionalEnrollmentCommercialEvidence::lockedIndividual($web,$origin);
            $amounts=$intent['amounts'];
            $noDocRecovery=$preparation&&$job!==null&&$job['paid_preparation']===null
                &&in_array($job['phase'],['PAY_PENDING','MOODLE_PENDING','UNPAID_MOODLE_ACKNOWLEDGED'],true);
            $closedRecovery=$noDocRecovery&&$job['phase']!=='PAY_PENDING';
            self::check($source['idpag']===(int)$request['source_idpag']
                &&in_array($source['state'],$closedRecovery?['C']:['0','1'],true)
                &&$source['payment_cents']===$amounts['paid']
                &&$source['price_cents']===$intent['input']['draft']['expected'][2]);
            $sourceEvent=$intent['input']['draft']['source_event_scope']??null;
            if ($sourceEvent!==null) {
                $eventRow=self::one($web,'SELECT ANY,MES,CURS,PERENNE,GENERAT,CERTIFICAT FROM inscripcions
                    WHERE ID=? FOR UPDATE',[$origin]);
                self::check(is_string($sourceEvent)&&$eventRow!==null&&$source['state']==='0'
                    &&(string)$eventRow['PERENNE']==='0'&&(string)$eventRow['GENERAT']==='0'
                    &&in_array((string)$eventRow['CERTIFICAT'],['','0'],true)
                    &&$source['payment_cents']>0&&$amounts['fee']===0&&($amounts['adjustment']??null)===0
                    &&$amounts['price']===$intent['input']['draft']['expected'][0]);
                CourseCancellationIngressFence::courseChangeSourceEvent($web,
                    [(int)$eventRow['ANY'],(string)$eventRow['MES'],(string)$eventRow['CURS']],$sourceEvent);
            }
            // Capture the real original/target editions and fraction history
            // only for the pre-staging approval. Never parse FRACCIO as money
            // or send the raw fraction history or student's identity to a signer.
            $prep=[];
            if ($preparation) {
                self::check(($destination===0||$closedRecovery)&&$source['payment_cents']>=0
                    &&($job===null||$noDocRecovery||in_array($job['phase'],['PAID_PREPARED','PAID_PAY_BLOCKED'],true)));
                if($noDocRecovery) self::check($amounts['paid']===0&&$amounts['fee']===0
                    &&$job['paid_stage']===null&&$job['unpaid_notice_ack']===null
                    &&($closedRecovery?($destination>0&&$destination!==$origin):$job['target_id']===null));
                $row=self::one($web,'SELECT ID,IDPAG,DNI,ANY,MES,CURS,Grup,usuari,QUI_BAIXA,FRACCIONAT,FRACCIO,DATA_BAIXA,CERTIFICAT,PERENNE,
                    FACTURA_RELACIONADA,`DATA PAG` AS paid_at FROM inscripcions WHERE ID=? FOR UPDATE',[$origin]);
                $t=$intent['input']['target'];
                $edition=[$t['year'],$t['month'],$t['course']];
                $targetRow=self::one($web,'SELECT ANY,MES,CURS,ID_PREU,ESTAT,DATAI,DATAF FROM curs
                    WHERE ANY=? AND MES=? AND CURS=? LIMIT 2 FOR UPDATE',$edition);
                $marker=$intent['input']['draft']['event_scope']??null;
                if ($marker!==null) {
                    self::check($targetRow===null&&is_string($marker)&&$source['payment_cents']>0);
                    $targetRow=CourseCancellationIngressFence::courseChangeEvent($web,$edition,$marker);
                }
                self::check($row!==null&&$targetRow!==null
                    &&($closedRecovery?($row['DATA_BAIXA']!==null&&$row['QUI_BAIXA']===$actor&&(string)$row['PERENNE']==='X'):
                        ($row['DATA_BAIXA']===null&&in_array((string)$row['PERENNE'],['0','1'],true)))
                    &&in_array((string)$row['CERTIFICAT'],['','0'],true)
                    &&($marker!==null||($targetRow['ESTAT']!==null&&(string)$targetRow['ESTAT']!=='0'
                    &&[(int)$targetRow['ANY'],(string)$targetRow['MES'],(string)$targetRow['CURS']]===$edition)));
                $old=[(int)$row['ANY'],(string)$row['MES'],(string)$row['CURS']];
                $fraction=TransitionalCourseChangeAcademicClosure::sourceFractionDigest($row);
                self::check($old!==$edition&&$fraction!==null
                    &&TransitionalCourseChangeAcademicClosure::sourceFractionTerms($row,$source['payment_cents'],$source['price_cents'],$fraction));
                $scope=null;$reserved=null;
                if ($noDocRecovery) {
                    $reserved=(int)$job['new_idpag'];
                    $c=json_decode((string)$job['unpaid_notice_context'],true,16,JSON_THROW_ON_ERROR);
                    self::check($reserved>0&&$reserved<=2147483647&&$reserved!==$source['idpag']
                        &&$job['actor']===$actor&&(int)$job['old_idpag']===$source['idpag']
                        &&($c['schema']??null)==='UC071_UNPAID_WEB_V1'&&$c['origin']===$origin
                        &&$c['operation_key']===$key&&$c['input_hash']===$request['input_hash']
                        &&$c['origin_idpag']===$source['idpag']&&$c['destination_idpag']===$reserved
                        &&$c['source_price']===$source['price_cents']&&$c['price']===$amounts['price']
                        &&$c['request_hash']===$job['request_hash']&&$c['snapshot_hash']===$job['snapshot_hash']);
                } elseif ($job!==null) {
                    $stored=json_decode((string)($job['paid_preparation']??''),true,16,JSON_THROW_ON_ERROR);
                    self::check(is_array($stored)&&count($stored)===2&&is_array($stored['scope']??null)
                        &&($stored['reserved_idpag']??null)===(int)$job['new_idpag']
                        &&$stored['reserved_idpag']>0&&$stored['reserved_idpag']<=2147483647
                        &&$stored['reserved_idpag']!==$source['idpag']
                        &&$job['actor']===$actor&&(int)$job['old_idpag']===$source['idpag']
                        &&$job['target_id']===null);
                    $scope=$stored['scope'];$reserved=$stored['reserved_idpag'];
                    self::check(($job['request_hash']??null)===TransitionalCourseChangeEventBinding::digest($scope));
                }
                $prep=['source_edition'=>$old,'target_edition'=>$edition,
                    'target_edition_sha256'=>TransitionalCourseChangeEventBinding::digest($targetRow),
                    'source_identity_sha256'=>TransitionalCourseChangeAcademicClosure::sourceIdentity($row),
                    'source_fraction_sha256'=>$fraction,
                    'source_fraction_requires_attestation'=>!TransitionalCourseChangeAcademicClosure::sourceFractionTerms(
                        $row,$source['payment_cents'],$source['price_cents']),
                    'preparation_scope'=>$scope,'reserved_idpag'=>$reserved];
            }
            $target=null;
            if ($destination>0) {
                self::check(($closedRecovery||($job['phase']==='PAID_DESTINATION_STAGED'&&is_string($job['paid_stage'])))
                    &&$job['actor']===$actor&&(int)$job['old_idpag']===$source['idpag']);
                $target=TransitionalEnrollmentCommercialEvidence::lockedIndividual($web,$destination);
                self::check($target['idpag']===(int)$job['new_idpag']&&$target['idpag']!==$source['idpag']
                    &&$target['state']==='0'&&$target['payment_cents']===0
                    &&$target['price_cents']===$amounts['price']+$amounts['fee']);
                if($closedRecovery){
                    $destRow=self::one($web,'SELECT DNI,ANY,MES,CURS,DATA_BAIXA,FACTURA_RELACIONADA,`DATA PAG` AS paid_at
                        FROM inscripcions WHERE ID=? FOR UPDATE',[$destination]);
                    self::check($destRow!==null&&$destRow['DNI']===$row['DNI']
                        &&[(int)$destRow['ANY'],(string)$destRow['MES'],(string)$destRow['CURS']]===$edition
                        &&$destRow['DATA_BAIXA']===null&&$destRow['paid_at']===null
                        &&in_array((string)$destRow['FACTURA_RELACIONADA'],['','0'],true));
                    // Private evidence for renewal. The PREPARE signature
                    // still contains no destination or fiscal event.
                    $prep['unpaid_recovery_destination']=$target;
                }
            }
            if ($unpaidFiscal) {
                self::check($job!==null&&$target!==null&&$source['payment_cents']===0&&$amounts['fee']>=0);
                $prep=TransitionalCourseChangeUnpaidFiscalPacket::staged($job,$request,$intent,$source,$target);
                $s=$prep['unpaid_preparation_scope'];
                $rows=[];
                foreach ([$origin,$destination] as $i) {
                    $r=self::one($web,'SELECT ID,IDPAG,DNI,ANY,MES,CURS,Grup,usuari,PERENNE,CERTIFICAT,
                        `INSC CURS` AS state,FRACCIONAT,FRACCIO,FACTURA_RELACIONADA,
                        `DATA PAG` AS paid_at,DATA_BAIXA FROM inscripcions WHERE ID=? FOR UPDATE',[$i]);
                    self::check($r!==null&&$r['paid_at']===null&&$r['DATA_BAIXA']===null
                        &&TransitionalCourseChangeAcademicClosure::sourceFractionTerms($r,0,
                            $i===$origin?$source['price_cents']:$target['price_cents'],
                            $i===$origin?($s['source_fraction_sha256']??null):null));
                    $rows[$i]=$r;
                }
                $row=$rows[$origin];
                self::check([(int)$row['ANY'],(string)$row['MES'],(string)$row['CURS']]===$s['source_edition']
                    &&[(int)$rows[$destination]['ANY'],(string)$rows[$destination]['MES'],(string)$rows[$destination]['CURS']]===$s['target_edition']);
                if ($s['source_invoice']===null)
                    self::check(in_array((string)$row['FACTURA_RELACIONADA'],['','0'],true));
                self::check(is_string($row['DNI'])&&trim($row['DNI'])!==''&&$row['DNI']===$rows[$destination]['DNI']);
                $plan=json_decode((string)($job['moodle_plan']??''),true,16,JSON_THROW_ON_ERROR);
                self::check(is_array($plan)&&is_string($intent['input']['draft']['reason']??null));
                $academic=['source_state'=>$source['state'],'source_perenne'=>(string)$row['PERENNE'],
                    'source_identity_sha256'=>TransitionalCourseChangeAcademicClosure::sourceIdentity($row),
                    'destination_identity_sha256'=>TransitionalCourseChangeAcademicClosure::sourceIdentity($rows[$destination]),
                    'moodle_plan_sha256'=>TransitionalCourseChangeAcademicClosure::digest($plan),
                    'preparation_request_hash'=>$job['request_hash'],'preparation_snapshot_hash'=>$job['snapshot_hash'],
                    'reason'=>$intent['input']['draft']['reason']];
                $academicApproval=['origin'=>$origin,'actor'=>$actor,'academic'=>$academic];
                TransitionalCourseChangeAcademicClosure::assertSource($academicApproval,$row,false);
                TransitionalCourseChangeMoodleCheckpoint::assertRoomScope($academicApproval,$row,
                    TransitionalCourseChangeMoodleCheckpoint::receipt($plan));
                // No raw DNI, room membership or recipient data in the
                // packet. The final signature binds their canonical digests.
                $prep['unpaid_academic']=$academic;
                $prep['notice_data_sha256']=TransitionalCourseChangePaidNoticeRuntime::originalDigest($web,$request);
            }
            $candidates=[];$missing=[];
            $snapshot=new TransitionalEnrollmentFundSnapshot();
            $funds=$snapshot->read($sif,$origin,static function(PDO $db,int $id,array $roots,?int $dest)
                use($sif,$web,$source,$origin,$checkpoint,&$candidates,&$missing):array {
                    self::check($db===$sif&&$id===$origin&&$dest===null&&count($roots)<=200);
                    $captureReceipt=static function(PDO $s,PDO $w,array $scope)use($sif,$web,$checkpoint,&$candidates):bool {
                        $checkpoint();self::check($s===$sif&&$w===$web);
                        // Candidate fingerprint of the REAL scope. Remove
                        // the verification marker from the candidate itself.
                        $hash=TransitionalCourseChangeApprovedEvidence::fingerprint($scope);
                        unset($scope['verified']);
                        $candidates[$scope['lot_uuid']]=['scope'=>$scope,'candidate_sha256'=>$hash];
                        return false; // NEVER attest ownership in discovery
                    };
                    // Read either certified rail, not only TPV. Capture is
                    // read-only and cannot approve either independent owner.
                    $reader=TransitionalCourseChangeReceiptEvidence::reader($captureReceipt,$captureReceipt);
                    foreach ($roots as $lot=>$root) {
                        $checkpoint();self::check($reader($db,$web,$lot,$root,$source)===[]);
                        if (!isset($candidates[$lot])) $missing[]=$lot;
                    }
                    return ['web_cents'=>$source['payment_cents'],'protected_cents'=>null,'verified_lots'=>[]];
                });
            self::check($funds['ledger_cents']===$source['payment_cents']&&$funds['owner_verified']===($source['payment_cents']===0)
                &&$funds['receipts_verified']===true&&array_sum($funds['eligible_lots'])===$source['payment_cents']);
            $documents=$snapshot->inspectInvoiceReceipts($sif,$origin);
            $expectedUnfunded=[];
            if(!$preparation&&$job!==null&&is_string($job['paid_preparation']??null)){
                $stored=json_decode($job['paid_preparation'],true,16,JSON_THROW_ON_ERROR);
                if(TransitionalCourseChangeFiscalResolution::isPartialMixed($stored['scope']??[]))
                    $expectedUnfunded=TransitionalCourseChangeFiscalResolution::partialMultiUnfunded($stored['scope']);
            }
            if ($source['payment_cents']>0) foreach($documents as &$doc) {
                if (($doc['historical']??null)!==false||($doc['status']??null)!=='BEFORE_PAYMENT_NO_CONFIRMED_CHARGE'
                    ||($doc['document_line_status']??null)!=='DIRECT_DOCUMENT_NET')continue;
                try {
                    TransitionalCourseChangeFiscalHandoff::assertUnfundedOriginalLocked($sif,$doc['uuid_factura'],$origin,in_array($doc['uuid_factura'],$expectedUnfunded,true),$source['idpag']);
                    $doc['native_unfunded_original']=true;
                } catch (\DomainException|\Prisma\Sif\Exception\SifException) {
                    // Unknown is never unpaid, and never acceptable as a native source.
                }
            }
            unset($doc);
            $destinationDocuments=$destination>0?$snapshot->inspectInvoiceReceipts($sif,$destination):[];
            $reservations=(new PendingRefundCases($sif))->reservations($origin);
            if (($preparation||$unpaidFiscal)&&$source['payment_cents']===0) {
                // A zero projection or zero residual does not prove that no
                // receipt ever existed. This separate fiscal route never
                // consumes a historical/reversed receipt or a FAC044 reserve.
                self::check($row['paid_at']===null&&$candidates===[]&&$missing===[]&&$reservations===[]
                    &&self::one($sif,'SELECT UUID_PAYMENT FROM payment_transaction WHERE IDPAG=? LIMIT 1 FOR UPDATE',
                        [$source['idpag']])===null
                    &&self::one($sif,'SELECT UUID_MOVEMENT FROM enrollment_fund_movement
                        WHERE ID_INSC_ORIGEN=? OR ID_INSC_DESTI=? LIMIT 1 FOR UPDATE',[$origin,$origin])===null);
                $prep['unpaid_no_money']=true;
                $prep['unpaid_legacy_invoice_present']=!in_array((string)$row['FACTURA_RELACIONADA'],['','0'],true);
                if($preparation&&$amounts['fee']===0&&$documents===[]&&!$prep['unpaid_legacy_invoice_present']){
                    self::check($destinationDocuments===[]&&!array_key_exists('event_scope',$intent['input']['draft'])
                        &&!array_key_exists('source_event_scope',$intent['input']['draft']));
                    $identities=[$origin=>$source['idpag']];
                    if($closedRecovery)$identities[$destination]=$target['idpag'];
                    TransitionalCourseChangeNativeUnpaid::assertNoMoneyLocked($sif,$identities);
                } elseif($noDocRecovery) self::check(false);
                // Before independently signing a new multi preparation,
                // re-read the real dedicated F1s and their total under the
                // same locks. A line diagnostic alone does not qualify.
                if ($preparation&&count($documents)>1) {
                    [$mode,$ids]=TransitionalCourseChangePreparationPacket::unpaidPlan([
                        'intent'=>$intent,'origin'=>$source,'source_documents'=>$documents]+$prep);
                    self::check($mode==='MANUAL_UNPAID_MULTI_REPLACEMENT');
                    TransitionalCourseChangeFiscalResolution::multiUnpaidSourcesLocked($sif,[
                        'fiscal_plan'=>$mode,'source_invoice'=>$ids,'origin'=>$origin,'source_idpag'=>$source['idpag'],
                        'source_price_cents'=>$source['price_cents'],'paid_cents'=>0]);
                }
            }
            if ($unpaidFiscal) {
                $prep['destination_reservations']=(new PendingRefundCases($sif))->reservations($destination);
                self::check($prep['destination_reservations']===[]
                    &&self::one($sif,'SELECT UUID_PAYMENT FROM payment_transaction WHERE IDPAG=? LIMIT 1 FOR UPDATE',
                        [$target['idpag']])===null
                    &&self::one($sif,'SELECT UUID_MOVEMENT FROM enrollment_fund_movement
                        WHERE ID_INSC_ORIGEN=? OR ID_INSC_DESTI=? LIMIT 1 FOR UPDATE',[$destination,$destination])===null);
                // Give the independent signer real document/line IDs and
                // cent amounts; no recipient NIF or free-text concepts leave
                // the fiscal connection. The final verifier re-reads them.
                $prep['unpaid_document_lines']=[];
                foreach (array_merge($documents,$destinationDocuments) as $doc) {
                    $uuid=$doc['uuid_factura'];
                    if (isset($prep['unpaid_document_lines'][$uuid])) continue;
                    $q=$sif->prepare('SELECT ID,TOTAL,DESC_IMPORT,SOURCE_TYPE,SOURCE_ID FROM factura_linia
                        WHERE UUID_FACTURA=? ORDER BY ID LIMIT 22 FOR UPDATE');
                    self::check($q!==false&&$q->execute([$uuid]));
                    $lines=$q->fetchAll(PDO::FETCH_ASSOC);
                    self::check(count($lines)<=21);
                    $prep['unpaid_document_lines'][$uuid]=$lines;
                }
                // Discovery is exact and read-only; the producer no longer
                // has to obtain undisclosed document/audit IDs elsewhere.
                $discovered=TransitionalCourseChangeFiscalResolution::discoverUnpaidLocked($sif,$s,$destination,$target['idpag'],$fiscalWait);
            }
            $checkpoint();
            $packet=['schema'=>'UC071_EVIDENCE_CONTEXT_V1',
                'status'=>$missing===[]&&$reservations===[]?'INDEPENDENT_APPROVAL_REQUIRED':'REVIEW',
                'operation_key'=>$key,'actor'=>$actor,'origin'=>$source,'destination'=>$closedRecovery?null:$target,
                'input_hash'=>$request['input_hash'],'intent'=>$intent,
                'preparation_phase'=>$job['phase']??null,'stage_sha256'=>$destination>0&&!$closedRecovery
                    ?TransitionalCourseChangeEventBinding::digest(json_decode($job['paid_stage'],true,16,JSON_THROW_ON_ERROR)):null,
                'receipt_candidates'=>$candidates,'unresolved_lots'=>$missing,'receipt_attributions'=>$funds['receipt_attributions_by_lot'],
                'source_documents'=>$documents,'destination_documents'=>$destinationDocuments,'reservations'=>$reservations]+$prep;
            if ($source['payment_cents']>0) {
                $groups=TransitionalCourseChangeFiscalResolution::receiptScopes($funds['eligible_lots'],
                    $funds['receipt_attributions_by_lot'],$source['payment_cents']);
                $packet['receipt_fiscal_groups']=$groups;
                $packet['paid_fiscal_candidate']=null;
                // Multiple current documents may only use the established native
                // V2 fiscal plan, not the single-invoice manual contract.
                $nativeEligible=false;
                try {self::nativeFiscalGroups($packet);$nativeEligible=true;}catch (\DomainException) {}
                $partialEligible=false;
                $mixed=self::nativeUnfundedOriginals($packet)!==[];
                if($preparation&&(count($groups)>1||$mixed)&&TransitionalCourseChangeFiscalResolution::partialMultiAmounts($amounts)
                    &&$packet['status']==='INDEPENDENT_APPROVAL_REQUIRED'){
                    try {
                        $identity=self::partialMultiDocumentIdentity($packet,$mixed);
                        $partialScope=$identity+['fiscal_plan'=>$mixed?TransitionalCourseChangeFiscalResolution::PARTIAL_MIXED_MODE:TransitionalCourseChangeFiscalResolution::PARTIAL_MULTI_MODE,
                            'origin'=>$origin,'source_idpag'=>$source['idpag'],'paid_cents'=>$source['payment_cents'],
                            'source_price_cents'=>$source['price_cents'],'destination_price_cents'=>$amounts['price']+$amounts['fee'],
                            'fee_prior_cents'=>0,'fee_increment_cents'=>$amounts['fee']];
                        TransitionalCourseChangeFiscalResolution::multiPaidSourcesLocked($sif,$partialScope);
                        $packet['partial_multi_originals']=$identity['source_invoices'];
                        if($mixed)$packet['partial_multi_unfunded_originals']=$identity['source_unfunded_invoices'];
                        $partialEligible=true;
                    } catch(\DomainException|\Prisma\Sif\Exception\SifException) {}
                }
                // During recovery the independently signed scope, not the
                // original no-destination-document eligibility test, decides.
                $partialRecovery=!$preparation&&TransitionalCourseChangeFiscalResolution::partialMultiAmounts($amounts);
                if ((count($groups)!==1||(self::hasUnfundedCandidate($packet)&&TransitionalCourseChangeFiscalResolution::partialMultiAmounts($amounts)))&&!$nativeEligible&&!$partialEligible&&!$partialRecovery) {
                    $packet['status']='REVIEW_MULTIPLE_INVOICE_SCOPE';
                } elseif (!$preparation&&$packet['status']==='INDEPENDENT_APPROVAL_REQUIRED') {
                    self::check($job!==null&&$target!==null);
                    $stored=json_decode((string)($job['paid_preparation']??''),true,16,JSON_THROW_ON_ERROR);
                    $scope=$stored['scope']??null;
                    self::check(is_array($stored)&&count($stored)===2&&is_array($scope)
                        &&($stored['reserved_idpag']??null)===$target['idpag']
                        &&($scope['operation_key']??null)===$key&&($scope['actor']??null)===$actor
                        &&($scope['origin']??null)===$origin&&($scope['source_idpag']??null)===$source['idpag']
                        &&($scope['paid_cents']??null)===$source['payment_cents']
                        &&($scope['source_price_cents']??null)===$source['price_cents']
                        &&($scope['destination_price_cents']??null)===$target['price_cents']
                        &&($scope['target_edition']??null)===[$intent['input']['target']['year'],
                            $intent['input']['target']['month'],$intent['input']['target']['course']]
                        &&($job['request_hash']??null)===TransitionalCourseChangeEventBinding::digest($scope));
                    $rows=[];
                    foreach ([$origin,$destination] as $i) {
                        $row=self::one($web,'SELECT ID,IDPAG,DNI,ANY,MES,CURS,Grup,usuari,PERENNE,CERTIFICAT,
                            `INSC CURS` AS state,FRACCIONAT,FRACCIO,DATA_BAIXA FROM inscripcions WHERE ID=? FOR UPDATE',[$i]);
                        self::check($row!==null);$rows[$i]=$row;
                    }
                    $packet['native_ownership_hashes']=self::nativeOwnershipHashes($packet);
                    $packet['paid_original_candidate']=self::paidStageFacts($packet,$job,$scope,$rows[$origin],
                        $rows[$destination],TransitionalCourseChangePaidNoticeRuntime::originalDigest($web,$request))
                        +self::paidReceiptFacts($packet);
                    $scoped=($scope['requires_invoice_scope']??false)===true;
                    if(($scope['schema']??null)==='PAID_COURSE_CHANGE_PREPARATION_V2') {
                        self::check($nativeEligible&&$scoped&&($scope['fiscal_action']??null)==='RECTIFY_AND_REISSUE');
                        $packet['native_fiscal_intent']=true;
                        if($amounts['fee']>0)
                            $packet['native_fiscal_plan_schemas']=[self::nativeUnfundedOriginals($packet)===[]
                                ?TransitionalCourseChangeFiscalProducer::FEE_SCHEMA:TransitionalCourseChangeFiscalProducer::FEE_UNFUNDED_SCHEMA];
                        elseif(self::nativeUnfundedOriginals($packet)!==[])
                            $packet['native_fiscal_plan_schemas']=[TransitionalCourseChangeFiscalProducer::UNFUNDED_SCHEMA];
                        elseif ($amounts['reserved_at_origin']>0&&count($groups)>1)
                            $packet['native_fiscal_plan_schemas']=[TransitionalCourseChangeFiscalProducer::SCHEMA,
                                TransitionalCourseChangeFiscalProducer::RESERVE_SCHEMA];
                    } elseif (TransitionalCourseChangeFiscalResolution::isPartialMulti($scope)) {
                        self::check($partialRecovery&&$scoped);
                        $ids=TransitionalCourseChangeFiscalResolution::partialMultiOriginals($scope);
                        $filtered=$packet;
                        $filtered['destination_documents']=[];
                        $filtered['source_documents']=array_values(array_filter($documents,static fn(array $doc):bool=>in_array($doc['uuid_factura'],$ids,true)));
                        $actual=self::partialMultiDocumentIdentity($filtered,TransitionalCourseChangeFiscalResolution::isPartialMixed($scope));
                        self::check($actual===TransitionalCourseChangeFiscalResolution::partialMultiIdentity($scope));
                        $fiscal=TransitionalCourseChangeFiscalResolution::discoverPartialMultiLocked($sif,$scope,$amounts,$destination,$target['idpag'],$fiscalWait);
                        if($fiscal===null){
                            $packet['status']='AWAITING_FISCAL_DOCUMENTS';$packet['fiscal_document_wait']=$fiscalWait;
                            TransitionalCourseChangeFiscalResolution::pendingCaptureStatus($packet);
                        }else{
                            $packet['paid_fiscal_candidate']=$fiscal;
                            $packet['paid_original_candidate']+=$fiscal;
                        }
                    } elseif (count($groups)!==1||(self::hasUnfundedCandidate($packet)&&TransitionalCourseChangeFiscalResolution::partialMultiAmounts($amounts))) {
                        $packet['status']='REVIEW_MULTIPLE_INVOICE_SCOPE';
                    } elseif ($scoped) {
                        TransitionalCourseChangeFiscalResolution::requireReceiptScope($groups,true);
                        $fiscal=TransitionalCourseChangeFiscalResolution::discoverPaidLocked($sif,$scope,$amounts,
                            $destination,$target['idpag'],$groups,$fiscalWait);
                        if ($fiscal===null) {
                            $packet['status']='AWAITING_FISCAL_DOCUMENTS';
                            $packet['fiscal_document_wait']=$fiscalWait;
                            TransitionalCourseChangeFiscalResolution::pendingCaptureStatus($packet);
                        }
                        else {
                            $packet['paid_fiscal_candidate']=$fiscal;
                            $packet['paid_original_candidate']+=self::paidFiscalFacts($packet,$packet['paid_original_candidate'],$fiscal);
                        }
                    } else TransitionalCourseChangeFiscalResolution::requireReceiptScope($groups,false);
                }
                $checkpoint();
            }
            if ($unpaidFiscal) {
                if ($discovered===null) {
                    self::check($unpaidApproval===null);
                    $packet['status']='AWAITING_FISCAL_DOCUMENTS';
                    $packet['unpaid_fiscal_candidate']=null;
                    $packet['fiscal_document_wait']=$fiscalWait;
                    TransitionalCourseChangeFiscalResolution::pendingCaptureStatus($packet);
                } else {
                    $packet['unpaid_fiscal_candidate']=TransitionalCourseChangeUnpaidFiscalPacket::unsignedCandidate(
                        $packet,$discovered['proof']);
                    $packet['verified_fiscal']=$discovered['fiscal'];
                    if ($unpaidApproval!==null) TransitionalCourseChangeUnpaidFiscalPacket::assertFinal($packet,$unpaidApproval);
                }
                $checkpoint();
            }
            return $packet;
        } finally {
            $clean=true;
            foreach ([$web,$sif] as $db) {
                try {if ($db->inTransaction()&&(!$db->rollBack()||$db->inTransaction())) $clean=false;}
                catch (\Throwable) {$clean=false;}
            }
            if ($clean) {
                PendingRefundRegistration::assertDevSessionIdentity($sif,$web,$sessions);
                foreach (array_reverse($locks) as [$db,$name]) {
                    try {
                        $r=self::one($db,'SELECT COALESCE(IS_USED_LOCK(?)=CONNECTION_ID(),0) AS ok',[$name]);
                        if ((int)($r['ok']??0)===1) {
                            $r=self::one($db,'SELECT RELEASE_LOCK(?) AS ok',[$name]);$clean=$clean&&(int)($r['ok']??0)===1;
                        } else $clean=false;
                    } catch (\Throwable) {$clean=false;}
                }
            }
            if (!$clean) throw new \RuntimeException('Evidence context cleanup uncertain; discard sessions');
        }
    }
}
