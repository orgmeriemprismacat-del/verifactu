<?php
declare(strict_types=1);
require_once __DIR__.'/Template.php';

/** Amb $pay nul només genera esborranys. Enviament reservat al postcommit.
 * El transport resol bústies i signatura, i deduplica cada clau de lliurament.
 */
final class CanviCursMail
{
    // Template.php ja ha carregat el text. Només se substitueixen els camps.
    private static function omplir(string $text, array $data, array $blocks = [], bool $subject = false): string
    {
        $values = [];
        preg_match_all('/\[([A-Z_]+)\]/', $text, $fields);
        foreach ($fields[1] as $k) {
            if (isset($blocks[$k])) {
                $values['['.$k.']'] = $blocks[$k];
                continue;
            }
            if (!isset($data[$k]) || !is_string($data[$k])) throw new InvalidArgumentException($k);
            $values['['.$k.']'] = $subject ? $data[$k] : htmlspecialchars($data[$k], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        }
        $out = strtr($text, $values);
        if (trim($out)==='' || ($subject && preg_match('/[\r\n]/', $out))) throw new RuntimeException('CANVI_CURS_TEXT');
        return $out;
    }

    public static function avisTutor(string $estat, DateTimeImmutable $fi, DateTimeImmutable $ara): bool
    {
        $diff = $ara->diff($fi);
        return in_array($estat, ['M','1'], true) && (!$diff->invert || $diff->days <= 15);
    }

    // $pay retorna exclusivament la URL de correu verificada per a aquest canvi i destinatari.
    public static function preparar(
        string $canvi, array $d, string $estat, DateTimeImmutable $fi, DateTimeImmutable $ara,
        bool $enviarAlumne, int $tipus, int $preu, int $despeses, int $pagat,
        string $tractament, int $retorn, ?callable $pay, ?int $pagatDesti = null, int $despesesAnteriors = 0
    ): array {
        if (trim($canvi)==='' || min($preu,$despeses,$pagat,$retorn,$despesesAnteriors)<0
            ||$despesesAnteriors>$despeses) throw new InvalidArgumentException('Dades');
        $novesDespeses=$despeses-$despesesAnteriors;
        $total = $preu + $despeses;
        $pendent = $total - $pagat;
        // Preview keeps the historical estimate. A confirmed ordinary change
        // must describe the amount actually projected to the destination.
        $displayPaid = $pagatDesti ?? $pagat;
        if ($displayPaid<0 || $displayPaid>$pagat) throw new InvalidArgumentException('PAGAT_DESTI');
        $templates = new Template();
        $jobs = [];
        $add = static function (string $role, string $subject, string $body, ?string $url=null) use (&$jobs,$canvi,$pay) {
            $plain = html_entity_decode(strip_tags(str_replace(['</p>','</div>','<br>'], "\n", $body)), ENT_QUOTES | ENT_HTML5, 'UTF-8');
            $jobs[$canvi.':'.$role] = ['preview'=>$pay===null,'role'=>$role,'subject'=>$subject,'html'=>$body,'text'=>$plain.($url ? "\n".$url : '')];
        };
        if (self::avisTutor($estat,$fi,$ara)) {
            foreach (['TUTOR','AULA','INICI','ORIGEN'] as $k) {
                if (trim($d[$k] ?? '')==='') throw new InvalidArgumentException($k);
            }
            $d['ALUMNE'] = trim(($d['NOM'] ?? '').' '.($d['COGNOMS'] ?? ''));
            if ($d['ALUMNE']==='') throw new InvalidArgumentException('ALUMNE');
            $d['CURS'] = $d['ORIGEN'];
            $subject = self::omplir($templates->getTemplate_Secretaria_CanviCurs_AssumpteTutor(),$d,[],true);
            $body = self::omplir($templates->getTemplate_Secretaria_CanviCurs_Tutor(),$d);
            foreach (['tutor-origen','resguard-tutor'] as $role) $add($role,$subject,$body);
        }
        if (!$enviarAlumne) return $jobs;
        if (!filter_var($d['CORREU'] ?? '', FILTER_VALIDATE_EMAIL)) throw new InvalidArgumentException('CORREU');
        foreach (['TOTAL'=>$total,'PAGAT'=>$displayPaid,'DESPESES'=>$novesDespeses,'PENDENT'=>$pendent,
                  'EXCES'=>-$pendent,'RETORN'=>$retorn,'RESTA'=>-$pendent-$retorn] as $k=>$n) {
            $d[$k] = intdiv($n,100).','.sprintf('%02d',abs($n%100)).' €';
        }
        $terms = $novesDespeses ? self::omplir($templates->getTemplate_Secretaria_CanviCurs_Condicions('despeses'),$d) :
            (($pagat || !$preu) && in_array($tipus,[1,2,3],true) ? self::omplir($templates->getTemplate_Secretaria_CanviCurs_Condicions($tipus===1?'primer-canvi':'darrer-canvi'),$d) : '');
        if ($despesesAnteriors>0) {
            // Previous fees are included in TOTAL, not an additional charge.
            $terms.='<p>El total inclou '.intdiv($despesesAnteriors,100).','.sprintf('%02d',$despesesAnteriors%100).
                ' € de despeses de gestió de canvis anteriors.</p>';
        }
        $payment = $pagat && $pendent ? self::omplir($templates->getTemplate_Secretaria_CanviCurs_Pagament('resum-pagat'),$d) : '';
        $url = null;
        if ($pendent > 0) {
            $url = $pay === null ? null : $pay($canvi,$d['CORREU']);
            if ($pay !== null && (!is_string($url) || !filter_var($url,FILTER_VALIDATE_URL) || parse_url($url,PHP_URL_SCHEME)!=='https')) {
                throw new RuntimeException('PAY');
            }
            $payment .= self::omplir($templates->getTemplate_Secretaria_CanviCurs_Pagament($pagat ? 'fraccionat' : 'sense-pagament'),$d);
            $payment .= self::omplir($templates->getTemplate_Secretaria_CanviCurs_ManeresPagar(),$d,['URL_ATTR'=>$pay === null ? 'aria-disabled="true"' : 'href="'.htmlspecialchars($url,ENT_QUOTES,'UTF-8').'"']);
        } elseif ($pendent < 0) {
            $key = match ($tractament) {
                'reserva','decisio-pendent' => $retorn===0 ? $tractament : throw new InvalidArgumentException('RETORN'),
                'devolucio-total' => $retorn===-$pendent ? $tractament : throw new InvalidArgumentException('RETORN'),
                'reserva-vinculada' => $despeses>0 && $retorn===0 && $displayPaid===$total ? 'decisio-pendent' : throw new InvalidArgumentException('RESERVA'),
                'parcial-pendent' => $despeses>0 && $retorn>0 && $retorn<-$pendent ? 'decisio-pendent' : throw new InvalidArgumentException('RETORN'),
                'devolucio-parcial' => $retorn>0 && $retorn<-$pendent ? $tractament : throw new InvalidArgumentException('RETORN'),
                default => throw new InvalidArgumentException('Tractament')
            };
            $payment .= self::omplir($templates->getTemplate_Secretaria_CanviCurs_Pagament($key),$d);
            if ($tractament==='reserva-vinculada') {
                $payment.='<p>La reserva de '.$d['EXCES'].' queda vinculada a la nova inscripció. Es manté al cobrament original i no és un saldo disponible.</p>';
            }
            if ($tractament==='parcial-pendent') {
                $payment.='<p>De l’excés reservat a la inscripció d’origen, s’ha proposat retornar '.$d['RETORN'].
                    '. La devolució encara no s’ha efectuat. La resta, '.$d['RESTA'].', queda pendent de decisió.</p>';
            }
        }
        $body = self::omplir($templates->getTemplate_Secretaria_CanviCurs_Alumne(),$d,['PAGAMENT'=>$payment,'CONDICIONS'=>$terms]);
        $subject = self::omplir($templates->getTemplate_Secretaria_CanviCurs_AssumpteAlumne(),$d,[],true);
        foreach (['alumne','inscripcions','resguard-alumne'] as $role) $add($role,$subject,$body,$url);
        return $jobs;
    }

    /**
     * Canonical fingerprint for the original private approval producer and the
     * independent mail-data reader. This does not itself authorize anything.
     * Store only the hash as notice_data_sha256 in the original UC071 approval;
     * do not persist the personal fields in the SIF event or reconstruct later
     * from a modal preview. Dates are normalized as at the original decision.
     */
    public static function authorizedDataDigest(array $v):string
    {
        if (!is_bool($v['send_student']??null) || !in_array($v['kind']??null,[0,1,2,3,4],true)
            || !is_array($v['fields']??null) || !is_array($v['recipients']??null)
            || !(($v['end']??null) instanceof DateTimeImmutable)
            || !(($v['at']??null) instanceof DateTimeImmutable))
            throw new DomainException('REVIEW: missing approved notice data');
        $fields=$v['fields'];
        $recipients=$v['recipients'];
        $allowedFields=['NOM','COGNOMS','CORREU','TELEFON','DOCUMENT','TUTOR','AULA','ORIGEN',
            'DESTI','INICI','ARTICLE','DATES_ORIGEN','DATES_DESTI','CODI','MES'];
        $allowedRoles=['tutor-origen','resguard-tutor','alumne','inscripcions','resguard-alumne'];
        foreach ($fields as $key=>$value) {
            if (!in_array($key,$allowedFields,true) || !is_string($value))
                throw new DomainException('REVIEW: invalid approved notice field');
        }
        foreach ($recipients as $key=>$value) {
            if (!in_array($key,$allowedRoles,true) || !is_string($value)
                || !filter_var($value,FILTER_VALIDATE_EMAIL))
                throw new DomainException('REVIEW: invalid approved notice recipient');
        }
        ksort($fields,SORT_STRING);
        ksort($recipients,SORT_STRING);
        $zone=new DateTimeZone('Europe/Madrid');
        return hash('sha256',json_encode(['UC071_NOTICE_DATA_V1',$v['kind'],$v['send_student'],
            $v['end']->setTimezone($zone)->format('Y-m-d\\TH:i:s.uP'),
            $v['at']->setTimezone($zone)->format('Y-m-d\\TH:i:s.uP'),$fields,$recipients],
            JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES));
    }

    /** Private rendering of an independently reread, digest-bound approval.
     * No route, queue mutation or delivery. Validate every selected recipient
     * before requesting an authorized payment URL or generating any message.
     */
    public static function prepararConfirmat(array $context,array $v,callable $pay):array
    {
        $a=self::confirmedAmounts($context);
        foreach (['event','approval_sha256','projection_sha256','origin','destination','origin_idpag','destination_idpag'] as $k) {
            if (($v[$k]??null)!==$context[$k])
                throw new DomainException('REVIEW: approved notice scope differs');
        }
        if (($v['approved']??null)!==true || !is_string($context['notice_data_sha256']??null)
            || !hash_equals($context['notice_data_sha256'],self::authorizedDataDigest($v)))
            throw new DomainException('REVIEW: original notice approval differs');
        $zone=new DateTimeZone('Europe/Madrid');
        $end=$v['end']->setTimezone($zone);
        $at=$v['at']->setTimezone($zone);
        $roles=self::avisTutor($context['source_state'],$end,$at)?['tutor-origen','resguard-tutor']:[];
        if ($v['send_student']) {
            $roles=array_merge($roles,['alumne','inscripcions','resguard-alumne']);
            if (($v['recipients']['alumne']??null)!==($v['fields']['CORREU']??null))
                throw new DomainException('REVIEW: student recipient differs');
        }
        foreach ($roles as $role) {
            if (!isset($v['recipients'][$role]))
                throw new DomainException('REVIEW: missing approved recipient');
        }
        return self::preparar($context['event'],$v['fields'],$context['source_state'],$end,$at,$v['send_student'],
            $v['kind'],$a['price'],$a['fee'],$a['paid'],$a['treatment'],$a['refund'],$pay,$a['destination_paid'],$a['fee_prior']??0);
    }

    /** Validate the non-PII handoff without inferring authorization from it. */
    public static function confirmedAmounts(array $c):array
    {
        $unpaid=($c['schema']??null)==='UC071_UNPAID_NOTICE_CONTEXT_V1';
        $unpaidFiscal=($c['schema']??null)==='UC071_UNPAID_FISCAL_NOTICE_CONTEXT_V1';
        if ((!$unpaid&&!$unpaidFiscal&&($c['schema']??null)!=='UC071_TRANSITIONAL_NOTICE_CONTEXT_V1')
            ||!is_string($c['event']??null)||!preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/D',$c['event'])
            ||!in_array($c['source_state']??null,['0','1'],true))
            throw new DomainException('REVIEW: ordinary notice context required');
        foreach (['approval_sha256','projection_sha256'] as $k) {
            if (!is_string($c[$k]??null)||!preg_match('/^[a-f0-9]{64}$/D',$c[$k]))
                throw new DomainException('REVIEW: missing notice digest');
        }
        foreach (['origin','destination','origin_idpag','destination_idpag'] as $k) {
            if (!is_int($c[$k]??null)||$c[$k]<=0||$c[$k]>2147483647)
                throw new DomainException('REVIEW: invalid notice identity');
        }
        if ($c['origin']===$c['destination']||$c['origin_idpag']===$c['destination_idpag'])
            throw new DomainException('REVIEW: shared notice identity');
        foreach (['price_cents','fee_cents','original_paid_cents','destination_paid_cents',
                  'reserved_at_origin_cents','refund_cents'] as $k) {
            if (!is_int($c[$k]??null)||$c[$k]<0||$c[$k]>999999999999)
                throw new DomainException('REVIEW: invalid notice amount');
        }
        $price=$c['price_cents'];$fee=$c['fee_cents'];$paid=$c['original_paid_cents'];
        $destination_paid=$c['destination_paid_cents'];$reserved=$c['reserved_at_origin_cents'];
        $refund=$c['refund_cents'];$treatment=$c['treatment']??null;$surplus=$paid-$price-$fee;
        $prior=$c['fee_prior_cents']??0;$increment=$c['fee_increment_cents']??0;
        $feesValid=$fee===0
            ?!array_key_exists('fee_prior_cents',$c)&&!array_key_exists('fee_increment_cents',$c)
                &&!array_key_exists('fee_transfer_cents',$c)&&!array_key_exists('fee_course_first',$c)
            :(!$unpaid&&is_int($prior)&&$prior>=0&&is_int($increment)&&$increment>=0
                &&$prior+$increment===$fee
                &&$destination_paid===min($paid,$price+$fee)&&$reserved===max(0,$surplus)
                &&($unpaidFiscal
                    ?$paid===0&&!array_key_exists('fee_transfer_cents',$c)&&!array_key_exists('fee_course_first',$c)
                    :($surplus<0
                    ?(array_key_exists('fee_course_first',$c)
                        ?$c['fee_course_first']===true&&($c['fee_transfer_cents']??null)===max(0,$paid-$price)
                        :$paid>=$fee&&($c['fee_transfer_cents']??null)===$fee)
                    :!array_key_exists('fee_transfer_cents',$c)&&!array_key_exists('fee_course_first',$c))));
        $valid=match($treatment) {
            ''=>$surplus<=0&&$refund===0&&$reserved===0,
            'reserva'=>$surplus>0&&$refund===0&&$reserved===0,
            'decisio-pendent'=>$surplus>0&&$refund===0&&$reserved===$surplus,
            'devolucio-total'=>$surplus>0&&$refund===$surplus&&$reserved===$refund,
            'reserva-vinculada'=>$fee>0&&$surplus>0&&$refund===0&&$reserved===$surplus,
            'parcial-pendent'=>$fee>0&&$refund>0&&$refund<$surplus&&$reserved===$surplus,
            'devolucio-parcial'=>$refund>0&&$refund<$surplus&&$reserved===$refund,
            default=>false,
        };
        $case=$c['surplus_case_id']??null;
        if (!$valid||!$feesValid||$price<=0||(($unpaid||$unpaidFiscal)?($paid!==0||$destination_paid!==0||$reserved!==0||$refund!==0||$treatment!==''):($paid<=0||$destination_paid<=0))
            ||$destination_paid+$reserved!==$paid||!array_key_exists('surplus_case_id',$c)
            ||($reserved===0?$case!==null:(!is_string($case)||!preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/D',$case))))
            throw new DomainException('REVIEW: notice payment partition differs');
        return compact('price','fee','paid','destination_paid','treatment','refund')+($fee===0?[]:['fee_prior'=>$prior]);
    }

    public static function encuar(array $jobs, callable $queue): void
    {
        foreach ($jobs as $id=>$job) {
            if (($job['preview'] ?? true) !== false) throw new LogicException('PREVIEW_ONLY');
            if ($queue($id,$job)!==true) throw new RuntimeException('Enviament pendent · '.$id);
        }
    }
}
