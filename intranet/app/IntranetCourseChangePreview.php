<?php
declare(strict_types=1);
require_once __DIR__.'/CanviCursMail.php';
require_once __DIR__.'/IntranetCourseChangeFeeHistory.php';

/** #2007. No writes, tokens or outgoing messages. Never used to authorize execution. */
final class IntranetCourseChangePreview
{
    private static function check(bool $valid): void
    {
        if (!$valid) throw new RuntimeException('Revisa les dades i els imports del canvi', 422);
    }

    public static function amounts(array $p, array $d): array
    {
        // Ignore the obsolete payer-consent field from older clients entirely.
        // It is neither evidence nor part of the current draft contract.
        unset($d['consent']);
        $fields = ['kind','reason','notes','skip','price','fee','why','choice','partial','expected','paid'];
        self::check(count($d)===count($fields) && !array_diff($fields,array_keys($d))
            && ($p['status']??'')==='ESTIMATE_ONLY');
        foreach (['reason'=>500,'notes'=>1500,'why'=>180] as $k=>$max) {
            self::check(is_string($d[$k]) && mb_strlen($d[$k])<=$max);
        }
        self::check(trim($d['reason'])!=='' && in_array($d['kind'],[0,1,2,3,4],true)
            && is_bool($d['skip']));
        $auto=$p['target_price_cents']??null;
        $origin=$p['origin_price_cents']??null;
        $difference=$p['projected_difference_without_fee_cents']??null;
        self::check(is_int($auto) && $auto>=0 && $auto<=9999999999
            && is_int($origin) && $origin>=0 && $origin<=9999999999
            && is_int($difference) && $difference<=$auto && $difference>=$auto-9999999999);
        $paid=$auto-$difference;
        $prior=$p['origin_accumulated_fee_cents']??0;
        $increment=$d['kind']===4 ? ($p['origin_management_fee_cents']??null) : 0;
        self::check(is_int($prior)&&$prior>=0&&$prior<=$origin&&is_int($increment)&&$increment>=0
            &&$prior+$increment<=IntranetCourseChangeFeeHistory::MAX_CENTS
            &&($prior===0||(is_string($p['origin_fee_history_sha256']??null)
                &&preg_match('/^[a-f0-9]{64}$/D',$p['origin_fee_history_sha256'])===1
                &&($p['origin_course_price_cents']??null)===$origin-$prior))
            &&$d['expected']===[$auto,$prior+$increment,$origin] && $paid===$d['paid']);
        // The submitted fee is the accumulated total, not a new surcharge.
        // The existing draft contract is preserved; prior fees cannot be edited away.
        $fee=$d['fee']??($prior+$increment);
        $price=$d['price']??$auto;
        foreach ([$price,$fee,$d['partial']] as $v) self::check(is_int($v) && $v>=0 && $v<=9999999999);
        self::check($fee>=$prior&&$price+$fee<=IntranetCourseChangeFeeHistory::MAX_CENTS);
        $feeParts=IntranetCourseChangeFeeHistory::breakdown($prior,$fee-$prior);
        // A manual surcharge (including a waiver) needs the same durable
        // commercial justification as a manual course price. Never erase
        // historical fees or require any additional payer consent.
        if ($price!==$auto||$fee!==$prior+$increment) self::check(trim($d['why'])!=='');
        if ($price!==$auto) self::check(is_int($p['standard_cents']??null)
            && $price<=$p['standard_cents']);
        $due=$price+$fee-$paid;
        self::check(in_array($d['choice'],['KEEP','REFUND_ALL','REFUND_PART','REFUND_PART_HOLD','LINK_HOLD','DECIDE_LATER','NONE'],true));
        $choice=$due<0 ? $d['choice'] : 'NONE';
        $partialChoice=in_array($choice,['REFUND_PART','REFUND_PART_HOLD'],true);
        self::check(!in_array($choice,['REFUND_PART_HOLD','LINK_HOLD'],true)||$fee>0);
        self::check($partialChoice || $d['partial']===0);
        $treatment=match($choice) {
            'NONE'=>'','KEEP'=>'reserva','REFUND_ALL'=>'devolucio-total','REFUND_PART'=>'devolucio-parcial',
            'LINK_HOLD'=>'reserva-vinculada','REFUND_PART_HOLD'=>'parcial-pendent','DECIDE_LATER'=>'decisio-pendent',default=>throw new RuntimeException('Tractament invàlid',422)
        };
        self::check($due>=0 || $choice!=='NONE');
        // Consent is informational in a course change preview; keeping a remainder
        // does not transfer its ownership. Execution must validate funds separately.
        $refund=$choice==='REFUND_ALL'?-$due:($partialChoice?$d['partial']:0);
        if ($partialChoice) self::check($refund>0 && $refund<-$due);
        // Match FAC044's partition semantics for presentation only. The
        // origin retains the requested or undecided return; anything expressly
        // kept follows the receipt to the destination. Never a wallet.
        // None of these estimates proves an allocation or opens a case.
        $excess=max(0,-$due);
        $reserved_at_origin=in_array($choice,['DECIDE_LATER','REFUND_PART_HOLD','LINK_HOLD'],true)?$excess:$refund;
        $destination_paid=$paid-$reserved_at_origin;
        $kept_at_destination=$excess-$reserved_at_origin;
        $pending=max(0,$due);
        return compact('price','fee','paid','due','refund','treatment','destination_paid',
            'reserved_at_origin','kept_at_destination','pending','excess')+['adjustment'=>$auto-$price]
            +($fee===0?[]:$feeParts);
    }

    private static function date(string $value): DateTimeImmutable
    {
        $iso=substr($value,0,10);
        $date=DateTimeImmutable::createFromFormat('!Y-m-d',$iso,new DateTimeZone('Europe/Madrid'));
        if (!$date || $date->format('Y-m-d')!==$iso || (int)$date->format('Y')<1) throw new RuntimeException('Data no disponible',409);
        return $date;
    }

    private static function long(DateTimeImmutable $d,bool $year=true): string
    {
        $months=[1=>'gener','febrer','març','abril','maig','juny','juliol','agost','setembre','octubre','novembre','desembre'];
        $m=(int)$d->format('n');
        return $d->format('j').(in_array($m,[4,8,10],true)?' d’':' de ').$months[$m].($year?' de '.$d->format('Y'):'');
    }

    private static function dates(array $course): string
    {
        $a=self::date((string)$course['start']);
        $b=self::date((string)$course['end']);
        $first=$a->format('Y-m')===$b->format('Y-m')?$a->format('j'):self::long($a,$a->format('Y')!==$b->format('Y'));
        return (in_array($a->format('j'),['1','11'],true)?'de l’':'del ').$first.
            (in_array($b->format('j'),['1','11'],true)?' a l’':' al ').self::long($b);
    }

    /** Same formatting for the informational preview and the independently
     * verified notice data. No recipient addressing or authorization here. */
    public static function noticeFields(array $person,array $source,array $target,string $group,?string $tutor):array
    {
        $start=self::date((string)$source['start']);
        return ['NOM'=>(string)$person['NOM'],'COGNOMS'=>(string)$person['COGNOMS'],
            'CORREU'=>(string)$person['CORREU'],'TELEFON'=>(string)$person['TELEFON'],
            'DOCUMENT'=>(string)$person['DNI'],'TUTOR'=>$tutor??'','AULA'=>$group,
            'ORIGEN'=>$source['title'],'DESTI'=>$target['title'],'INICI'=>self::long($start),
            'ARTICLE'=>in_array($start->format('j'),['1','11'],true)?'l’':'el ',
            'DATES_ORIGEN'=>self::dates($source),'DATES_DESTI'=>self::dates($target),
            'CODI'=>$target['course'],'MES'=>$target['month']];
    }

    public static function make(array $result,array $d,string $dni): array
    {
        $s=$result['source']; $a=$s['original_context']; $t=$result['target'];
        self::check(!$a['legacy_debtor_alert'] && in_array($s['change_progress']??null,[null,'UNAVAILABLE'],true));
        $out=self::amounts($result['commercial_preview'],$d)+['mail'=>[],'notice'=>[]];
        $stage='CONTACT';
        try {
            // This read is never part of the dedicated command connection.
            require_once __DIR__.'/ConnexioWeb.php';
            $db=new ConnexioWeb();
            $db->connectarBD();
            try {
                $stmt=$db->prepareIndependent('SELECT NOM,COGNOMS,CORREU,TELEFON FROM inscripcions WHERE ID=? AND BINARY DNI=BINARY ? LIMIT 2');
                if (!$stmt) throw new RuntimeException();
                try {
                    if (!$stmt->bind_param('is',$s['id'],$dni) || !$stmt->execute() || !$stmt->store_result()
                        || $stmt->num_rows!==1 || !$stmt->bind_result($name,$surname,$email,$phone) || !$stmt->fetch()) throw new RuntimeException();
                } finally { $stmt->close(); }
            } finally { $db->desconectarBD(); }
            $stage='FIELDS';
            $end=self::date((string)($a['end']??''));
            $now=new DateTimeImmutable('now',new DateTimeZone('Europe/Madrid'));
            $tutor=CanviCursMail::avisTutor($s['state'],$end,$now);
            $state=$s['state'];
            if ($tutor && (empty($a['tutor']) || trim($s['group'])==='')) {
                $out['notice'][]='No es pot identificar la tutoria d’origen.';
                $state='0'; // preview only, keep the student copy independently
            }
            $skip=$d['skip'];
            if (!$skip && !filter_var($email,FILTER_VALIDATE_EMAIL)) {
                $out['notice'][]='Falta una adreça de correu vàlida de l’alumne.';
                $skip=true;
            }
            $fields=self::noticeFields(['NOM'=>$name,'COGNOMS'=>$surname,'CORREU'=>$email,
                'TELEFON'=>$phone,'DNI'=>$dni],$a,$t,$s['group'],$a['tutor']??null);
            $stage='TEMPLATE';
            $jobs=CanviCursMail::preparar('preview',$fields,$state,$end,$now,!$skip,$d['kind'],$out['price'],
                $out['fee'],$out['paid'],$out['treatment'],$out['refund'],null,$out['destination_paid'],$out['fee_prior']??0);
            foreach ($jobs as $job) {
                if (in_array($job['role'],['alumne','tutor-origen'],true)) {
                    $out['mail'][]=array_intersect_key($job,array_flip(['role','subject','html']))+[
                        // Display only the verified WEB student address or
                        // canonical tutor name, not a guessed tutor address.
                        'recipient'=>$job['role']==='alumne'?$email:$a['tutor'],
                    ];
                }
            }
        } catch (Throwable $error) {
            error_log('INTRA_UC071_PREVIEW_MAIL stage='.$stage.' code='.(int)$error->getCode());
            $out['notice'][]=match($stage) {
                'CONTACT'=>'No s’han pogut llegir les dades de contacte de la matrícula d’origen.',
                'FIELDS'=>'No s’ha pogut preparar el correu. Revisa les dates i les dades de les dues edicions.',
                default=>'No s’ha pogut generar el correu. Cal revisar les plantilles de Canvi de curs i els destinataris.',
            };
        }
        return $out;
    }
}
