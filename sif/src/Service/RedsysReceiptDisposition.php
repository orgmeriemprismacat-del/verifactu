<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Domain\PaymentStatusCalculator;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Repository\PaymentRepository;

/**
 * Independent terminal reconciliation of bank custody. Never changes the
 * append-only signed journal, opens a worker job, creates a CHARGE or returns
 * money. A captured receipt must already be fully booked by the SIF owner.
 */
final class RedsysReceiptDisposition
{
    private static function need(bool $ok):void
    {if (!$ok) throw new \DomainException('FAC044 independent disposition requires review');}

    private static function rows(PDO $db,string $sql,array $args):array
    {
        $q=$db->prepare($sql);
        if (!$q||!$q->execute($args)) throw new \RuntimeException('FAC044 disposition read failed');
        return $q->fetchAll(PDO::FETCH_ASSOC);
    }

    private static function key(string $purpose):array
    {
        $encoded=getenv('SIF_FAC044_DIRECT_'.$purpose.'_PUBLIC_KEY_B64');
        $pem=is_string($encoded)?base64_decode($encoded,true):false;
        self::need(is_string($pem)&&str_starts_with($pem,'-----BEGIN PUBLIC KEY-----'));
        $key=openssl_pkey_get_public($pem);
        self::need($key!==false);
        $d=openssl_pkey_get_details($key);
        self::need(is_array($d)&&$d['type']===OPENSSL_KEYTYPE_RSA&&$d['bits']>=2048);
        return [$key,$d['rsa']['n']];
    }

    /** Separate signature domain from direct monetary intake. Both original
     * independent authorities must explicitly approve this disposition. */
    public static function verify(array $pair,string $source,string $order,string $fingerprint):array
    {
        self::need(RedsysUnallocatedReceiptOwner::enabled()&&extension_loaded('openssl')
            && count($pair)===4&&strlen($source)>0&&strlen($source)<=4194304);
        foreach (['bank','bank_signature','commercial','commercial_signature'] as $k)
            self::need(is_string($pair[$k]??null)&&strlen($pair[$k])<=65536);
        [$bankKey,$n]=self::key('OWNERSHIP');[$commercialKey,$other]=self::key('REQUEST');
        self::need($n!==$other);
        foreach (['bank'=>$bankKey,'commercial'=>$commercialKey] as $k=>$key) {
            $sig=base64_decode($pair[$k.'_signature'],true);
            self::need($sig!==false&&openssl_verify("SIF/DEV/FAC044/CUSTODY/1/$k\n".$pair[$k],$sig,$key,OPENSSL_ALGO_SHA256)===1);
        }
        $b=json_decode($pair['bank'],true,16,JSON_THROW_ON_ERROR);
        $c=json_decode($pair['commercial'],true,16,JSON_THROW_ON_ERROR);
        self::need(is_array($b)&&is_array($c));
        foreach ([$b,$c] as $doc) self::need(is_int($doc['issued']??null)&&is_int($doc['expires']??null)
            && $doc['issued']<=time()&&$doc['expires']>time()&&$doc['expires']-$doc['issued']<=900
            && ($doc['ds_order']??null)===$order&&($doc['custody_fingerprint']??null)===$fingerprint);
        self::need(($b['schema']??null)==='FAC044_BANK_CUSTODY_DISPOSITION_V1'
            && ($c['schema']??null)==='FAC044_COMMERCIAL_CUSTODY_DISPOSITION_V1'
            && ($b['bank_source_sha256']??null)===hash('sha256',$source)
            && ($c['bank_sha256']??null)===hash('sha256',$pair['bank']));
        $facts=self::validateFacts($b,$c);
        return $facts+['bank_sha256'=>hash('sha256',$pair['bank']),
            'commercial_sha256'=>hash('sha256',$pair['commercial']),'source_sha256'=>$b['bank_source_sha256']];
    }

    /** Public pure validator for testability; it does not verify signatures. */
    public static function validateFacts(array $b,array $c):array
    {
        $decision=$b['decision']??null;
        $payment=$b['uuid_payment']??null;$amount=$b['amount_cents']??null;
        $hash=$b['receipt_sha256']??null;$assignment=$c['assignment_sha256']??null;
        self::need(in_array($decision,['NO_CAPTURE','ACCOUNTED_NO_REFUND_DUE','FULL_RETURN_UNALLOCATED','CUSTODY_BALANCE_UNALLOCATED','ACCOUNTED_SPECIALIST_HANDOFF','ACCOUNTED_SPECIALIST_RESERVE','ACCOUNTED_GIFT_EXCESS_RETURN','ACCOUNTED_GIFT_PRINCIPAL_RETURN','ACCOUNTED_GIFT_PRINCIPAL_AUTHORIZE','ACCOUNTED_GIFT_PRINCIPAL_PART_RETURN','ACCOUNTED_GIFT_RESIDUAL_AUTHORIZE','ACCOUNTED_GIFT_RESIDUAL_PART_RETURN','CUSTODY_ASSIGN_GIFT_INVOICE','CUSTODY_ASSIGN_GIFT_REMAINDER','CUSTODY_ASSIGN_ENROLLMENT_INVOICE','CUSTODY_ASSIGN_ENROLLMENT_REMAINDER'],true)
            && ($c['decision']??null)===$decision && ($c['uuid_payment']??null)===$payment
            && ($c['amount_cents']??null)===$amount&&($c['receipt_sha256']??null)===$hash
            && is_bool($c['no_refund_due']??null)
            && (in_array($decision,['CUSTODY_BALANCE_UNALLOCATED','ACCOUNTED_SPECIALIST_HANDOFF','ACCOUNTED_SPECIALIST_RESERVE','ACCOUNTED_GIFT_EXCESS_RETURN','ACCOUNTED_GIFT_PRINCIPAL_RETURN','ACCOUNTED_GIFT_PRINCIPAL_AUTHORIZE','ACCOUNTED_GIFT_PRINCIPAL_PART_RETURN','ACCOUNTED_GIFT_RESIDUAL_AUTHORIZE','ACCOUNTED_GIFT_RESIDUAL_PART_RETURN'],true)||$c['no_refund_due']===true)
            && is_int($amount)&&$amount>=0&&$amount<=999999999999);
        $result=['decision'=>$decision,'uuid_payment'=>$payment,'amount_cents'=>$amount,
            'receipt_sha256'=>$hash,'assignment_sha256'=>$assignment];
        if ($decision==='NO_CAPTURE') self::need($payment===null&&$hash===null&&$assignment===null&&$amount===0);
        elseif (in_array($decision,['CUSTODY_ASSIGN_GIFT_INVOICE','CUSTODY_ASSIGN_ENROLLMENT_INVOICE'],true)) {
            self::need(CourseReceiptOwnershipJournal::uuid($payment)&&CourseReceiptOwnershipJournal::sha($hash)
                && CourseReceiptOwnershipJournal::sha($assignment)&&$amount>0&&$c['no_refund_due']===true
                && ($b['bank_balance_cents']??null)===$amount&&($c['bank_balance_cents']??null)===$amount
                && CourseReceiptOwnershipJournal::uuid($c['invoice_uuid']??null));
            $result+=['bank_balance_cents'=>$amount,'invoice_uuid'=>$c['invoice_uuid']];
        }
        elseif (in_array($decision,['CUSTODY_ASSIGN_GIFT_REMAINDER','CUSTODY_ASSIGN_ENROLLMENT_REMAINDER'],true)) {
            $balance=$b['bank_balance_cents']??null;$returned=$b['return_cents']??null;$returnsHash=$b['returns_sha256']??null;
            self::need(CourseReceiptOwnershipJournal::uuid($payment)&&CourseReceiptOwnershipJournal::sha($hash)
                && CourseReceiptOwnershipJournal::sha($assignment)&&$amount>0&&$c['no_refund_due']===true
                && is_int($balance)&&$balance>0&&$balance<$amount&&is_int($returned)&&$returned===$amount-$balance
                && CourseReceiptOwnershipJournal::sha($returnsHash)&&($c['bank_balance_cents']??null)===$balance
                && ($c['return_cents']??null)===$returned&&($c['returns_sha256']??null)===$returnsHash
                && CourseReceiptOwnershipJournal::uuid($c['invoice_uuid']??null));
            $result+=['bank_balance_cents'=>$balance,'return_cents'=>$returned,'returns_sha256'=>$returnsHash,
                'invoice_uuid'=>$c['invoice_uuid']];
        }
        elseif (in_array($decision,['ACCOUNTED_GIFT_PRINCIPAL_AUTHORIZE','ACCOUNTED_GIFT_PRINCIPAL_PART_RETURN','ACCOUNTED_GIFT_RESIDUAL_AUTHORIZE','ACCOUNTED_GIFT_RESIDUAL_PART_RETURN'],true)) {
            self::need(CourseReceiptOwnershipJournal::uuid($payment)&&CourseReceiptOwnershipJournal::sha($hash)
                &&CourseReceiptOwnershipJournal::sha($assignment)&&$amount>0&&$c['no_refund_due']===false);
            $keys=['assignment_sha256','invoice_uuid','rectification_invoice_uuid','classification_event_uuid',
                'entitlement_uuid','authorized_cents'];
            foreach (['invoice_uuid','rectification_invoice_uuid','classification_event_uuid','entitlement_uuid'] as $k)
                self::need(CourseReceiptOwnershipJournal::uuid($b[$k]??null));
            $authorized=$b['authorized_cents']??null;
            $residual=in_array($decision,['ACCOUNTED_GIFT_RESIDUAL_AUTHORIZE','ACCOUNTED_GIFT_RESIDUAL_PART_RETURN'],true);
            self::need($b['invoice_uuid']!==$b['rectification_invoice_uuid']&&is_int($authorized)&&$authorized>0
                &&($residual?$authorized<$amount:$authorized===$amount));
            if($residual){
                $keys=array_merge($keys,['redeemable_cents','preserve_original_gift_scope']);
                self::need(($b['redeemable_cents']??null)===$amount-$authorized&&($b['preserve_original_gift_scope']??null)===true);
            }
            if (in_array($decision,['ACCOUNTED_GIFT_PRINCIPAL_AUTHORIZE','ACCOUNTED_GIFT_RESIDUAL_AUTHORIZE'],true)) {
                $keys=array_merge($keys,['original_payer_confirmed','cancel_unused_entitlement']);
                self::need(($b['original_payer_confirmed']??null)===true&&($b['cancel_unused_entitlement']??null)===!$residual
                    &&!array_key_exists('return_provider_ref',$b)&&!array_key_exists('return_provider_ref',$c)
                    &&!array_key_exists('return_cents',$b)&&!array_key_exists('return_cents',$c));
            } else {
                $keys=array_merge($keys,['authorization_sha256','previous_confirmed_cents','return_cents','return_date','return_provider_ref','original_payer_returned']);
                $previous=$b['previous_confirmed_cents']??null;$returned=$b['return_cents']??null;
                self::need(CourseReceiptOwnershipJournal::sha($b['authorization_sha256']??null)
                    &&is_int($previous)&&$previous>=0&&$previous<$authorized&&is_int($returned)&&$returned>0&&$returned<=$authorized-$previous
                    &&self::validDate($b['return_date']??null)&&is_string($b['return_provider_ref']??null)
                    &&preg_match('/^[A-Za-z0-9._:-]{1,80}$/D',$b['return_provider_ref'])===1
                    &&($b['original_payer_returned']??null)===true);
            }
            foreach($keys as $k){
                self::need(array_key_exists($k,$b)&&array_key_exists($k,$c)&&$b[$k]===$c[$k]);
                $result[$k]=$b[$k];
            }
        }
        elseif ($decision==='ACCOUNTED_GIFT_PRINCIPAL_RETURN') {
            self::need(CourseReceiptOwnershipJournal::uuid($payment)&&CourseReceiptOwnershipJournal::sha($hash)
                &&CourseReceiptOwnershipJournal::sha($assignment)&&$amount>0&&$c['no_refund_due']===false);
            foreach (['assignment_sha256','invoice_uuid','rectification_invoice_uuid','classification_event_uuid',
                'entitlement_uuid','return_cents','return_date','return_provider_ref','original_payer_returned','cancel_unused_entitlement'] as $k)
                self::need(array_key_exists($k,$b)&&array_key_exists($k,$c)&&$b[$k]===$c[$k]);
            foreach (['invoice_uuid','rectification_invoice_uuid','classification_event_uuid','entitlement_uuid'] as $k)
                self::need(CourseReceiptOwnershipJournal::uuid($b[$k]));
            self::need($b['invoice_uuid']!==$b['rectification_invoice_uuid']&&$b['return_cents']===$amount
                &&self::validDate($b['return_date'])&&is_string($b['return_provider_ref'])
                &&preg_match('/^[A-Za-z0-9._:-]{1,80}$/D',$b['return_provider_ref'])===1
                &&$b['original_payer_returned']===true&&$b['cancel_unused_entitlement']===true);
            foreach (['invoice_uuid','rectification_invoice_uuid','classification_event_uuid','entitlement_uuid',
                'return_cents','return_date','return_provider_ref','original_payer_returned','cancel_unused_entitlement'] as $k)
                $result[$k]=$b[$k];
        }
        elseif ($decision==='ACCOUNTED_GIFT_EXCESS_RETURN') {
            self::need(CourseReceiptOwnershipJournal::uuid($payment)&&CourseReceiptOwnershipJournal::sha($hash)
                &&CourseReceiptOwnershipJournal::sha($assignment)&&$amount>0&&$c['no_refund_due']===false);
            foreach (['assignment_sha256','invoice_uuid','return_cents','return_date','return_provider_ref',
                'original_payer_returned','no_fiscal_document_required'] as $k)
                self::need(array_key_exists($k,$b)&&array_key_exists($k,$c)&&$b[$k]===$c[$k]);
            self::need(CourseReceiptOwnershipJournal::uuid($b['invoice_uuid'])&&is_int($b['return_cents'])
                &&$b['return_cents']>0&&$b['return_cents']<=$amount&&self::validDate($b['return_date'])
                &&is_string($b['return_provider_ref'])&&preg_match('/^[A-Za-z0-9._:-]{1,80}$/D',$b['return_provider_ref'])===1
                &&$b['original_payer_returned']===true&&$b['no_fiscal_document_required']===true);
            foreach (['invoice_uuid','return_cents','return_date','return_provider_ref','original_payer_returned','no_fiscal_document_required'] as $k)
                $result[$k]=$b[$k];
        }
        elseif ($decision==='ACCOUNTED_SPECIALIST_RESERVE') {
            self::need(CourseReceiptOwnershipJournal::uuid($payment)&&CourseReceiptOwnershipJournal::sha($hash)
                &&CourseReceiptOwnershipJournal::sha($assignment)&&$amount>0&&$c['no_refund_due']===false
                &&($c['remaining_assigned_reviewed']??null)===true);
            $reservation=RedsysSpecialistExcessReservation::selection($c['reservation']??null,$amount);
            self::need(RedsysSpecialistExcessReservation::selection($b['reservation']??null,$amount)===$reservation);
            $result+=['reservation'=>$reservation,'remaining_assigned_reviewed'=>true];
        }
        elseif ($decision==='ACCOUNTED_SPECIALIST_HANDOFF') {
            self::need(CourseReceiptOwnershipJournal::uuid($payment)&&CourseReceiptOwnershipJournal::sha($hash)
                && CourseReceiptOwnershipJournal::sha($assignment)&&$amount>0&&$c['no_refund_due']===false
                && ($c['remaining_assigned_reviewed']??null)===true
                && CourseReceiptOwnershipJournal::sha($c['handoff_sha256']??null));
            $result+=['handoff_sha256'=>$c['handoff_sha256'],'remaining_assigned_reviewed'=>true];
        }
        elseif ($decision==='CUSTODY_BALANCE_UNALLOCATED') {
            self::need($payment===null&&$assignment===null&&CourseReceiptOwnershipJournal::sha($hash)&&$amount>0);
            foreach (['capture_date','returns','original_payer_returned','no_fiscal_document_required','custody_only','bank_balance_cents'] as $k)
                self::need(array_key_exists($k,$b)&&array_key_exists($k,$c)&&$b[$k]===$c[$k]);
            $facts=RedsysCustodyBalance::facts($b);
            self::need($c['no_refund_due']===($facts['bank_balance_cents']===0));
            $result+=$facts;
        }
        elseif ($decision==='FULL_RETURN_UNALLOCATED') {
            self::need($payment===null&&$assignment===null&&CourseReceiptOwnershipJournal::sha($hash)&&$amount>0);
            foreach (['capture_date','return_date','return_provider_ref','return_cents','original_payer_returned','no_fiscal_document_required'] as $k)
                self::need(array_key_exists($k,$b)&&array_key_exists($k,$c)&&$b[$k]===$c[$k]);
            self::need($b['return_cents']===$amount&&$b['original_payer_returned']===true&&$b['no_fiscal_document_required']===true
                && is_string($b['return_provider_ref'])&&preg_match('/^[A-Za-z0-9._:-]{1,80}$/D',$b['return_provider_ref'])===1
                && self::validDate($b['capture_date'])&&self::validDate($b['return_date'])&&strcmp($b['capture_date'],$b['return_date'])<=0);
            foreach (['capture_date','return_date','return_provider_ref','return_cents','original_payer_returned','no_fiscal_document_required'] as $k)
                $result[$k]=$b[$k];
        } else self::need(CourseReceiptOwnershipJournal::uuid($payment)&&CourseReceiptOwnershipJournal::sha($hash)
            && CourseReceiptOwnershipJournal::sha($assignment)&&$amount>0);
        return $result;
    }

    public static function validDate(mixed $v):bool
    {
        if (!is_string($v)) return false;
        $zone=new \DateTimeZone(getenv('SIF_BUSINESS_TIMEZONE')?:'Europe/Madrid');
        $dt=\DateTimeImmutable::createFromFormat('!Y-m-d H:i:s',$v,$zone);
        return $dt instanceof \DateTimeImmutable && $dt->format('Y-m-d H:i:s')===$v
            && $dt<=new \DateTimeImmutable('now',$zone);
    }

    /** The files are published by the existing independent owners, not by
     * an HTTP upload. Missing pair is ordinary waiting; a bad pair is review. */
    public static function published(string $order,string $fingerprint,string $scope='custody'):?array
    {
        $ref=self::dispositionPointer($order,$scope);
        if($ref===null)return null;
        [$dir,$pointer]=$ref;
        $encoded=RefundRegistrationEvidenceSource::readPrivateFile($dir.'/'.$pointer['pair_sha256'].'.json',262144);
        self::need(hash_equals($pointer['pair_sha256'],hash('sha256',$encoded)));
        $pair=json_decode($encoded,true,16,JSON_THROW_ON_ERROR);
        self::need(is_array($pair)&&is_string($pair['bank']??null));
        $bank=json_decode($pair['bank'],true,16,JSON_THROW_ON_ERROR);
        self::need(is_array($bank)&&CourseReceiptOwnershipJournal::sha($bank['bank_source_sha256']??null));
        $source=RefundRegistrationEvidenceSource::readPrivateFile($dir.'/'.$bank['bank_source_sha256'].'.source',4194304);
        return self::verify($pair,$source,$order,$fingerprint)+['pair_sha256'=>$pointer['pair_sha256']];
    }

    /** Only for recognizing an already committed pair, never authorization. */
    public static function pointerHash(string $order,string $scope='custody'):?string
    {
        $ref=self::dispositionPointer($order,$scope);
        return $ref===null?null:$ref[1]['pair_sha256'];
    }

    private static function dispositionPointer(string $order,string $scope):?array
    {
        RedsysUnallocatedReceiptOwner::identity($order);
        self::need(in_array($scope,['custody','gift-principal'],true));
        $dir=dirname(__DIR__,2).'/private/fac044-intake/'.($scope==='custody'?'disposition':'gift-principal-disposition');
        if (!file_exists($dir)&&!is_link($dir)) return null;
        $dir=RefundRegistrationEvidenceSource::assertPrivateDirectory($dir);
        $path=$dir.'/'.$order.'.json';
        if (!file_exists($path)&&!is_link($path)) return null;
        $pointer=json_decode(RefundRegistrationEvidenceSource::readPrivateFile($path,4096),true,8,JSON_THROW_ON_ERROR);
        self::need(is_array($pointer)&&count($pointer)===1&&CourseReceiptOwnershipJournal::sha($pointer['pair_sha256']??null));
        return [$dir,$pointer];
    }

    /** Current no-capture evidence: never resolve over a recorded payment,
     * a queued or processing job, or a processed canonical receipt. */
    public static function assertNoCapture(PDO $db,string $order):void
    {
        self::need($db->inTransaction());
        $repo=new PaymentRepository(new UuidGenerator(),new PaymentStatusCalculator());
        self::need($repo->findByExternalReceipt($db,['ds_order'=>$order],true)===null);
        $jobs=self::rows($db,"SELECT q.ID FROM redsys_callback_queue q LEFT JOIN redsys_payment_intent i ON i.UUID_INTENT=q.UUID_INTENT
            LEFT JOIN redsys_notifications n ON n.ID=q.NOTIFICATION_ID
            WHERE (BINARY i.DS_ORDER=BINARY ? OR BINARY n.DS_ORDER=BINARY ?) AND q.STATUS NOT IN ('INCIDENT') LIMIT 1 FOR UPDATE",[$order,$order]);
        self::need($jobs===[]);
    }

    /** Read actual payment, fiscal allocations, original receipt roots and
     * immutable source. No source-specific fiscal rule is invented. For
     * REGAL there is no beneficiary cash lot: require the actual fiscal
     * relation and no enrollment root. */
    public static function assignment(PDO $db,string $order,string $hash,bool $readHandoff=false):array
    {
        self::need($db->inTransaction()&&CourseReceiptOwnershipJournal::sha($hash));
        $rows=self::rows($db,RedsysUnallocatedReceiptReview::receiptSql().
            ' WHERE BINARY i.DS_ORDER=BINARY ? AND BINARY n.PAYLOAD_HASH=BINARY ? LIMIT 2 FOR UPDATE',[$order,$hash]);
        self::need(count($rows)===1);
        $r=$rows[0];$s=json_decode($r['SIGNED_PAYLOAD_JSON'],true,16,JSON_THROW_ON_ERROR);
        self::need($r['QUEUE_STATUS']==='PROCESSED'&&$r['NOTIFICATION_STATUS']==='VALIDATED'
            && (int)$r['SIGNATURE_VALID']===1&&$r['DS_ORDER']===$order&&$r['PAYLOAD_HASH']===$hash
            && in_array($r['CUSTODY_STATUS'],['CAPTURED','REVIEW_REQUIRED'],true)
            && $r['IMPORT']===$r['CUSTODY_AMOUNT']&&$r['IMPORT']===$r['EXPECTED_AMOUNT']
            && $r['RESPONSE_CODE']===$r['CUSTODY_RESPONSE']&&ctype_digit($r['RESPONSE_CODE'])&&(int)$r['RESPONSE_CODE']<=99
            && is_array($s)&&($s['ds_order']??null)===$order&&($s['currency']??null)==='EUR'
            && ($s['amount']??null)===$r['IMPORT']&&($s['response_code']??null)===$r['RESPONSE_CODE']
            && ($s['signed_parameters_sha256']??null)===$hash&&is_string($s['merchant_parameters']??null)
            && hash_equals($hash,hash('sha256',$s['merchant_parameters']))
            && $r['CURRENCY']==='EUR'&&(string)$r['TERMINAL']===(string)($s['terminal']??'')
            && $r['NOTIFICATION_IDPAG']===$r['IDPAG']);
        $scope=RedsysUnallocatedReceiptOwner::specialistScope($r);
        $members=[];
        if (in_array($r['SOURCE_TYPE'],['PACK','GRUP'],true)) {
            $snapshot=json_decode($r['SNAPSHOT_JSON'],true,32,JSON_THROW_ON_ERROR);
            self::need(count($snapshot['items'])<=300);
            foreach ($snapshot['items'] as $item) {
                $id=(string)($item['inscription']['ID']??'');
                self::need(preg_match('/^[1-9][0-9]{0,15}$/D',$id)===1&&!isset($members[$id]));
                $members[$id]=true;
            }
        }
        $repo=new PaymentRepository(new UuidGenerator(),new PaymentStatusCalculator());
        $p=$repo->findByExternalReceipt($db,['ds_order'=>$order],true);
        self::need(is_array($p)&&CourseReceiptOwnershipJournal::uuid($r['UUID_PAYMENT']));
        $uuid=$r['UUID_PAYMENT'];$gross=self::cents($r['IMPORT']);
        $a=self::rows($db,"SELECT a.UUID_FACTURA,a.IMPORT_ASSIGNAT,a.TIPUS_ASSIGNACIO,f.NUM_VISIBLE,f.TIPUS_FACTURA
            FROM payment_allocation a JOIN factura f ON f.UUID_FACTURA=a.UUID_FACTURA
            WHERE a.UUID_PAYMENT=? ORDER BY a.UUID_FACTURA,a.TIPUS_ASSIGNACIO LIMIT 301 FOR UPDATE",[$uuid]);
        self::need(count($a)>0&&count($a)<=300);
        $fiscal=[];$total=0;
        foreach ($a as $x) {
            self::need(CourseReceiptOwnershipJournal::uuid($x['UUID_FACTURA'])&&is_string($x['NUM_VISIBLE'])&&$x['NUM_VISIBLE']!==''
                && in_array($x['TIPUS_ASSIGNACIO'],['INVOICE_PAYMENT','INSTALLMENT_PAYMENT'],true));
            $amount=self::cents($x['IMPORT_ASSIGNAT']);$total+=$amount;
            $doc=$x['UUID_FACTURA'];$fiscal[$doc]=($fiscal[$doc]??0)+$amount;
        }
        self::need($total===$gross&&RedsysUnallocatedReceiptReview::settled($r,$p,['N'=>count($a),'TOTAL'=>$r['IMPORT']]));
        // Logical original roots include independently checked historical
        // attribution overlays. Do not repair or overwrite the legacy root.
        $roots=(new \Prisma\Sif\Repository\EnrollmentFundMovementRepository(new UuidGenerator()))
            ->findLogicalExternalAllocationsForPayment($db,$uuid,true);
        usort($roots,static fn(array $a,array $b):int=>strcmp($a['UUID_MOVEMENT'],$b['UUID_MOVEMENT']));
        self::need(count($roots)<=300);
        if ($r['SOURCE_TYPE']==='REGAL') {
            self::need($roots===[]&&count($fiscal)===1);
            // The original gift fiscal relation, not the redeemed student's ID.
            $rel=self::rows($db,"SELECT UUID_FACTURA FROM fact_rels WHERE UUID_FACTURA=? AND SOURCE_TYPE='REGAL'
                AND SOURCE_ID=? AND RELATION_TYPE='ORIGIN' LIMIT 2 FOR UPDATE",[array_key_first($fiscal),(string)$r['SOURCE_ID']]);
            self::need(count($rel)===1);
        } else {
            $fund=[];$seen=[];
            foreach ($roots as $x) {
                self::need(CourseReceiptOwnershipJournal::uuid($x['UUID_MOVEMENT'])&&!isset($seen[$x['UUID_MOVEMENT']])
                    && isset($fiscal[$x['UUID_FACTURA']])&&$x['UUID_PAYMENT']===$uuid&&$x['MOVEMENT_TYPE']==='EXTERNAL_ALLOCATION'
                    && (int)$x['ID_FACTURA_LINIA']>0&&(int)$x['ID_INSC_DESTI']>0&&$x['CURRENCY']==='EUR');
                $line=self::rows($db,'SELECT UUID_FACTURA FROM factura_linia WHERE ID=? FOR UPDATE',[$x['ID_FACTURA_LINIA']]);
                self::need(count($line)===1&&$line[0]['UUID_FACTURA']===$x['UUID_FACTURA']);
                if (in_array($r['SOURCE_TYPE'],['CURS','USOC_ALUMNE'],true))
                    self::need((string)$x['ID_INSC_DESTI']===(string)$r['SOURCE_ID']);
                if ($members!==[]) self::need(isset($members[(string)$x['ID_INSC_DESTI']]));
                $seen[$x['UUID_MOVEMENT']]=true;$doc=$x['UUID_FACTURA'];$fund[$doc]=($fund[$doc]??0)+self::cents($x['IMPORT']);
            }
            ksort($fund,SORT_STRING);ksort($fiscal,SORT_STRING);
            self::need($fund===$fiscal);
        }
        // A no-refund disposition must not bypass a native monetary case or
        // a family owner's independently reserved original fund lot.
        foreach ($roots as $root) {
            $lot=$root['UUID_MOVEMENT'];
            if (!$readHandoff) self::need(self::rows($db,"SELECT c.case_id FROM pending_refund_lot l JOIN pending_refund_case c ON c.case_id=l.case_id
                WHERE l.lot_uuid=? AND (c.reserved_cents>0 OR c.authorized_cents>c.confirmed_cents) LIMIT 1 FOR UPDATE",[$lot])===[]);
            self::need(self::rows($db,'SELECT UUID_MOVEMENT FROM uc090_family_payer_lot_reservation WHERE UUID_MOVEMENT=? LIMIT 1 FOR UPDATE',[$lot])===[]);
        }
        $graph=self::fiscalGraph($db,array_keys($fiscal));
        return ['uuid_payment'=>$uuid,'receipt_sha256'=>$hash,'amount_cents'=>$gross,
            'source_type'=>$r['SOURCE_TYPE'],'source_id'=>$r['SOURCE_ID'],'source_scope_sha256'=>$scope,
            'assignment_sha256'=>hash('sha256',json_encode([$scope,$uuid,$hash,$a,$roots,$graph],JSON_THROW_ON_ERROR))];
    }

    /** A signed commercial authority may acknowledge several existing
     * monetary owners instead of conflating their fiscal lines/participants.
     * This is ONLY a read of canonical reservations; not a new authorization. */
    public static function specialistHandoff(PDO $db,string $order,string $hash):array
    {
        $assignment=self::assignment($db,$order,$hash,true);
        self::need(in_array($assignment['source_type'],['CURS','PACK','GRUP','USOC_ALUMNE'],true));
        $roots=(new \Prisma\Sif\Repository\EnrollmentFundMovementRepository(new UuidGenerator()))
            ->findLogicalExternalAllocationsForPayment($db,$assignment['uuid_payment'],true);
        $rootMap=[];$cases=[];$total=0;
        foreach ($roots as $root) {
            $lot=$root['UUID_MOVEMENT'];
            self::need(!isset($rootMap[$lot]));$rootMap[$lot]=$root;
            $rows=self::rows($db,"SELECT l.case_id,l.enrollment_id,l.reserved_cents
                FROM pending_refund_lot l JOIN pending_refund_case c ON c.case_id=l.case_id
                WHERE l.lot_uuid=? AND l.reserved_cents>0 ORDER BY l.case_id LIMIT 101 FOR UPDATE",[$lot]);
            self::need(count($rows)<=100);$reserved=0;
            foreach ($rows as $row) {
                self::need(CourseReceiptOwnershipJournal::uuid($row['case_id'])
                    && (int)$row['enrollment_id']===(int)$root['ID_INSC_DESTI']
                    && (int)$row['reserved_cents']>0);
                $reserved+=(int)$row['reserved_cents'];$cases[$row['case_id']]=true;
            }
            self::need($reserved<=self::cents($root['IMPORT']));$total+=$reserved;
        }
        self::need($cases!==[]&&count($cases)<=100&&$total>0&&$total<=$assignment['amount_cents']);
        $journal=[];
        foreach (array_keys($cases) as $id) {
            $r=self::rows($db,"SELECT c.case_id,HEX(c.input_hash) AS input_sha,c.state,c.version,
                c.requested_cents,c.authorized_cents,c.confirmed_cents,c.reserved_cents,c.display_json,
                e.action_name,SHA2(COALESCE(e.allocation_json,''),256) AS event_hash
                FROM pending_refund_case c JOIN pending_refund_event e ON e.case_id=c.case_id AND e.version=1
                WHERE c.case_id=? FOR UPDATE",[$id]);
            self::need(count($r)===1);$r=$r[0];
            $view=json_decode($r['display_json'],true,16,JSON_THROW_ON_ERROR);
            self::need(($view['unallocated_receipt']??false)!==true
                && in_array($r['state'],['DECISION_REQUIRED','AUTHORIZED','IN_PROGRESS','PARTIAL','REVIEW'],true)
                && in_array($r['action_name'],['decision','authorized'],true)
                && (int)$r['reserved_cents']>0);
            \Prisma\Sif\Domain\PendingRefundCasePolicy::project($r['state'],(int)$r['requested_cents'],
                (int)$r['authorized_cents'],(int)$r['confirmed_cents'],(int)$r['reserved_cents']);
            $lots=self::rows($db,'SELECT lot_uuid,enrollment_id,reserved_cents FROM pending_refund_lot WHERE case_id=? ORDER BY lot_uuid LIMIT 301 FOR UPDATE',[$id]);
            self::need($lots!==[]&&count($lots)<=300&&array_sum(array_map('intval',array_column($lots,'reserved_cents')))===(int)$r['reserved_cents']);
            $parts=[];
            foreach ($lots as $lot) {
                if (!isset($rootMap[$lot['lot_uuid']])) continue; // case can own other receipts
                $root=$rootMap[$lot['lot_uuid']];
                self::need((int)$lot['enrollment_id']===(int)$root['ID_INSC_DESTI']);
                if ((int)$lot['reserved_cents']>0) $parts[]=$lot;
            }
            self::need($parts!==[]);
            unset($r['display_json']); // no PII in signable digest or event
            $journal[$id]=['case'=>$r,'lots'=>$lots,'receipt_parts'=>$parts];
        }
        ksort($journal,SORT_STRING);
        return $assignment+['monetary_case_ids'=>array_keys($journal),'receipt_reserved_cents'=>$total,
            'handoff_sha256'=>hash('sha256',json_encode([$assignment,$journal],JSON_THROW_ON_ERROR))];
    }

    public static function checkSpecialistHandoff(PDO $db,string $order,array $disposition):array
    {
        self::need(($disposition['decision']??null)==='ACCOUNTED_SPECIALIST_HANDOFF'
            && ($disposition['remaining_assigned_reviewed']??null)===true);
        $actual=self::specialistHandoff($db,$order,$disposition['receipt_sha256']);
        foreach (['uuid_payment','receipt_sha256','amount_cents','assignment_sha256','handoff_sha256'] as $k)
            self::need($actual[$k]===$disposition[$k]);
        return $disposition+$actual;
    }

    /** Bound the complete connected fiscal family, including substitutions,
     * all lines and other payments. A signature for the old invoice graph
     * cannot approve a different current graph. No calculation of rights. */
    private static function fiscalGraph(PDO $db,array $ids):array
    {
        sort($ids,SORT_STRING);$seen=array_fill_keys($ids,true);$docs=[];$edges=[];
        self::need(count($ids)<=100);
        for ($i=0;$i<count($ids);$i++) {
            $id=$ids[$i];
            $head=self::rows($db,'SELECT UUID_FACTURA,TIPUS_FACTURA,ESTAT_FACTURA,TOTAL FROM factura WHERE UUID_FACTURA=? FOR UPDATE',[$id]);
            $lines=self::rows($db,'SELECT ID,SOURCE_TYPE,SOURCE_ID,TOTAL FROM factura_linia WHERE UUID_FACTURA=? ORDER BY ID LIMIT 301 FOR UPDATE',[$id]);
            $payments=self::rows($db,'SELECT ID,UUID_PAYMENT,IMPORT_ASSIGNAT,TIPUS_ASSIGNACIO FROM payment_allocation WHERE UUID_FACTURA=? ORDER BY ID LIMIT 301 FOR UPDATE',[$id]);
            self::need(count($head)===1&&count($lines)>0&&count($lines)<=300&&count($payments)<=300);
            $docs[$id]=['header'=>$head[0],'lines'=>$lines,'payments'=>$payments];
            $links=self::rows($db,'SELECT UUID_FACTURA_RECTIFICADA,UUID_FACTURA_RECTIFICATIVA,MODE_RECTIFICACIO
                FROM factura_rectificacio WHERE UUID_FACTURA_RECTIFICADA=? OR UUID_FACTURA_RECTIFICATIVA=?
                ORDER BY UUID_FACTURA_RECTIFICADA,UUID_FACTURA_RECTIFICATIVA LIMIT 301 FOR UPDATE',[$id,$id]);
            self::need(count($links)<=300);
            foreach ($links as $v) {
                $a=$v['UUID_FACTURA_RECTIFICADA'];$b=$v['UUID_FACTURA_RECTIFICATIVA'];
                self::need(CourseReceiptOwnershipJournal::uuid($a)&&CourseReceiptOwnershipJournal::uuid($b)&&$a!==$b&&($id===$a||$id===$b));
                $k=$a.'|'.$b;
                if (isset($edges[$k])) self::need($edges[$k]===$v);else $edges[$k]=$v;
                foreach ([$a,$b] as $n) if (!isset($seen[$n])) {$seen[$n]=true;$ids[]=$n;}
                self::need(count($ids)<=100&&count($edges)<=300);
            }
        }
        ksort($docs,SORT_STRING);ksort($edges,SORT_STRING);
        return ['documents'=>$docs,'rectifications'=>$edges];
    }

    /** FLOW-held UC071 reads the immutable terminal event and current
     * custody rows. Any new hash or changed canonical assignment re-blocks.
     * This never releases the Redsys worker quarantine barrier. */
    public static function resolvedForCourseChange(PDO $db,string $order):bool
    {
        try {
            $proof=RedsysQuarantinedReceiptOwner::currentProof($db,$order,false);
            $fp=RedsysQuarantinedReceiptOwner::display($proof)['quarantine_fingerprint'];
            $id=RedsysUnallocatedReceiptOwner::identity($order);
            $r=self::rows($db,"SELECT c.case_id,c.display_json,c.state,c.requested_cents,c.authorized_cents,c.confirmed_cents,c.reserved_cents,
                e.action_name,e.allocation_json FROM pending_refund_case c
                JOIN pending_refund_event e ON e.case_id=c.case_id AND e.version=c.version
                WHERE c.origin_key=? LIMIT 2 FOR UPDATE",[hash('sha256',$id['origin_key'],true)]);
            if (count($r)!==1) return false;
            $r=$r[0];$d=json_decode($r['display_json'],true,16,JSON_THROW_ON_ERROR);
            $e=json_decode($r['allocation_json']??'null',true,16,JSON_THROW_ON_ERROR);
            // The quarantine fence can acknowledge an attributed receipt
            // only after the actual root and (if needed) causal WEB ACK.
            // This does not certify the payer or authorize UC071's transfer.
            if($r['action_name']==='custody_enrollment_assigned'){
                $signed=$e['disposition']??null;
                if($r['case_id']!==$id['case_id']||$r['state']!=='CANCELLED'
                    ||(int)$r['requested_cents']!==0||(int)$r['authorized_cents']!==0
                    ||(int)$r['confirmed_cents']!==0||(int)$r['reserved_cents']!==0
                    ||($d['unallocated_receipt']??false)!==true||($d['allocation_status']??null)!=='CUSTODY_ENROLLMENT_ASSIGNED'
                    ||($d['quarantine_fingerprint']??null)!==$fp||($e['previous']['custody_fingerprint']??null)!==$fp
                    ||($d['custody_balance_cents']??null)!==0||($e['ds_order']??null)!==$order||!is_array($signed)
                    ||self::rows($db,'SELECT lot_uuid FROM pending_refund_lot WHERE case_id=? LIMIT 1 FOR UPDATE',[$id['case_id']])!==[])return false;
                foreach(['bank_sha256','commercial_sha256','source_sha256','pair_sha256'] as $k)
                    if(!CourseReceiptOwnershipJournal::sha($signed[$k]??null))return false;
                return RedsysCustodyEnrollmentAssignment::verifyFinal($db,$order,$e);
            }
            if ($r['case_id']!==$id['case_id']||$r['state']!=='CANCELLED'
                || (int)$r['requested_cents']!==0||(int)$r['authorized_cents']!==0||(int)$r['confirmed_cents']!==0||(int)$r['reserved_cents']!==0
                || ($d['unallocated_receipt']??false)!==true
                || ($d['quarantine_fingerprint']??null)!==$fp||($e['custody_fingerprint']??null)!==$fp
                || ($e['ds_order']??null)!==$order
                || !CourseReceiptOwnershipJournal::sha($e['bank_sha256']??null)
                || !CourseReceiptOwnershipJournal::sha($e['commercial_sha256']??null)
                || !CourseReceiptOwnershipJournal::sha($e['source_sha256']??null)
                || !CourseReceiptOwnershipJournal::sha($e['pair_sha256']??null)
                || self::rows($db,'SELECT lot_uuid FROM pending_refund_lot WHERE case_id=? LIMIT 1 FOR UPDATE',[$id['case_id']])!==[]) return false;
            if ($r['action_name']==='custody_balance_settled'&&($d['allocation_status']??null)==='CUSTODY_BALANCE_SETTLED')
                return ($d['custody_balance_cents']??null)===0&&($d['custody_returned_cents']??null)===($e['return_cents']??null)
                    && RedsysCustodyBalance::verify($db,$order,$e,true);
            if ($r['action_name']==='custody_returned'&&($d['allocation_status']??null)==='CUSTODY_RETURNED')
                return ($d['custody_returned_cents']??null)===($e['return_cents']??null)&&RedsysUnallocatedReturn::verifyTerminal($db,$order,$e);
            if ($r['action_name']!=='custody_disposition'||($d['allocation_status']??null)!=='CUSTODY_RESOLVED'
                || ($e['schema']??null)!=='FAC044_CUSTODY_DISPOSITION_EVENT_V1'
                || !in_array($e['decision']??null,['NO_CAPTURE','ACCOUNTED_NO_REFUND_DUE'],true)) return false;
            // Keep the prior disposition gate restricted to actual quarantine.
            RedsysQuarantinedReceiptOwner::currentProof($db,$order);
            self::check($db,$order,$proof,$e);
            return true;
        } catch (\DomainException|\JsonException) {return false;}
    }

    private static function cents(mixed $v):int
    {
        self::need(is_string($v)&&preg_match('/^[0-9]{1,10}\.[0-9]{2}$/D',$v)===1);
        $n=(int)str_replace('.','',$v);self::need($n>0);return $n;
    }

    public static function check(PDO $db,string $order,array $proof,array $disposition):array
    {
        if ($disposition['decision']==='NO_CAPTURE') {
            self::need(($disposition['amount_cents']??null)===0&&array_key_exists('uuid_payment',$disposition)&&$disposition['uuid_payment']===null
                && array_key_exists('receipt_sha256',$disposition)&&$disposition['receipt_sha256']===null
                && array_key_exists('assignment_sha256',$disposition)&&$disposition['assignment_sha256']===null);
            self::assertNoCapture($db,$order);
            return $disposition;
        }
        self::need(($disposition['decision']??null)==='ACCOUNTED_NO_REFUND_DUE');
        $matches=array_filter($proof['evidence']??[],static fn(array $e):bool=>
            $e['sha256']===$disposition['receipt_sha256']&&(int)$e['response']<=99&&$e['reported_cents']===$disposition['amount_cents']);
        self::need(count($matches)===1);
        $actual=self::assignment($db,$order,$disposition['receipt_sha256']);
        foreach (['uuid_payment','receipt_sha256','amount_cents','assignment_sha256'] as $k)
            self::need($actual[$k]===$disposition[$k]);
        return $disposition+['source_type'=>$actual['source_type'],'source_scope_sha256'=>$actual['source_scope_sha256']];
    }
}
