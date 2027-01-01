<?php
declare(strict_types=1);
require_once __DIR__.'/Template.php';
require_once __DIR__.'/Text.php';
require_once __DIR__.'/MailSMTPComvive.php';

final class IntranetCancellationModal
{
    private static function h(mixed $v): string
    {
        return htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    public static function cents(mixed $v): ?int
    {
        if (!preg_match('/^([0-9]{1,10})(?:[.,]([0-9]{1,2})0*)?$/D', trim((string)$v), $m)) return null;
        return (int)$m[1]*100 + (int)str_pad($m[2] ?? '', 2, '0');
    }

    private static function money(?int $n): string
    {
        return $n === null ? '—' : number_format($n/100, 2, ',', '.').' €';
    }

    public static function day(string $raw): ?DateTimeImmutable
    {
        $day = DateTimeImmutable::createFromFormat('!Y-m-d', substr($raw,0,10), new DateTimeZone('Europe/Madrid'));
        return $day && $day->format('Y-m-d') === substr($raw,0,10) && $day->format('Y') !== '0000' ? $day : null;
    }

    public static function finished(string $end): bool
    {
        $day=self::day($end);
        return $day!==null && $day<=new DateTimeImmutable('today',new DateTimeZone('Europe/Madrid'));
    }

    public static function tutorDue(string $state, string $end, DateTimeImmutable $now): bool
    {
        $date = self::day($end);
        return $state === '1' && $date && $now < $date->modify('+16 days');
    }

    private static function mailFields(array $e, ?int $paid): array
    {
        $c = $e['course'] ?? [];
        $start = self::day((string)($c['DATAI'] ?? ''));
        if (!$start || empty($c['TITOL'])) throw new RuntimeException('Cal verificar l’edició.');
        $months = ['de gener','de febrer','de març','d’abril','de maig','de juny','de juliol','d’agost','de setembre','d’octubre','de novembre','de desembre'];
        $day = (int)$start->format('j');
        $fields = array_map([self::class,'h'], [
            '[NOM_ALUMNE]'=>$e['NOM'] ?? '', '[COG_ALUMNE]'=>$e['COGNOMS'] ?? '',
            '[CORREU_ALUMNE]'=>$e['CORREU'] ?? '', '[TITOL]'=>$c['TITOL'],
            '[AULA]'=>$e['Grup'] ?? '', '[NOM_TUTOR]'=>$c['TUTOR_NOM'] ?? '',
            '[PRONOM]'=>in_array($day,[1,8,11],true)?'l’':'el ',
            '[DATAI]'=>$day.' '.$months[(int)$start->format('n')-1].' de '.$start->format('Y'),
            '[PAY_ALUMNE]'=>self::money($paid),
        ]);
        $signature = !empty($e['author']) ? MailSMTPComvive::signatura(self::h($e['author']),self::h($e['department'] ?? ''))->get() : '';
        return [$fields,$signature];
    }

    /** Same private Template.php and signature for preview and the trusted QA consumer. */
    public static function message(array $e, ?int $paid, string $choice, ?int $refund, bool $tutor): array
    {
        [$fields,$signature]=self::mailFields($e,$paid);
        $templates=new Template();
        $subject=strtr($templates->getTemplate_Secretaria_BaixaCurs_Assumpte($tutor),
            ['[NOM_COMPLET]'=>trim(($e['NOM']??'').' '.($e['COGNOMS']??''))]);
        if ($tutor) {
            $body=$templates->getTemplate_Secretaria_BaixaCurs_Tutor();
            unset($fields['[CORREU_ALUMNE]'],$fields['[PAY_ALUMNE]']);
        } else {
            $body=$templates->getTemplate_Secretaria_BaixaCurs_Alumne($choice,$e['more']??false);
            $fields['[RETORN]']=$refund===null?'<span data-refund></span>':self::money($refund);
            $fields['[CONSERVAT]']=$refund===null && $choice!=='KEEP'?'<span data-rest></span>':self::money($paid-($refund??0));
        }
        if (trim($subject)==='' || preg_match('/[\x00-\x1f\x7f]/',$subject) || trim($body)==='') throw new RuntimeException('Missatge no vàlid');
        return ['subject'=>$subject,'body'=>strtr($body,$fields),'signature'=>$signature];
    }

    /** A specialist case may involve another payer or a fiscal review. The
     * student and internal copy must not imply a sum or promise a refund. */
    public static function specialistMessage(array $e,bool $tutor):array
    {
        if($tutor)return self::message($e,null,'REVIEW',null,true);
        [$fields,$signature]=self::mailFields($e,null);
        $subject='Baixa de curs · '.trim(($e['NOM']??'').' '.($e['COGNOMS']??''));
        if(preg_match('/[\\x00-\\x1f\\x7f]/',$subject))throw new RuntimeException('Missatge no vàlid');
        $body=strtr('<p>Hem tramitat la baixa de [NOM_ALUMNE] [COG_ALUMNE] del curs <b>[TITOL]</b> (aula [AULA]).</p>'
            .'<p>Si hi ha algun tràmit econòmic o fiscal pendent, es revisarà separadament. Aquest correu no confirma cap devolució.</p>',$fields);
        return ['subject'=>$subject,'body'=>$body,'signature'=>$signature];
    }

    private static function previews(array $e, ?int $paid, array $choices): string
    {
        if (!empty($e['previewIncomplete'])) {
            return '<p class="alert alert-warning" role="status">No s’han pogut comprovar les dades del curs o les altres inscripcions. Torna a obrir la baixa per veure els correus.</p>';
        }
        if (trim((string)($e['author']??''))==='') {
            return '<p class="alert alert-warning" role="status">No s’ha pogut verificar la signatura de l’operador. Revisa el perfil de la intranet i torna a obrir la baixa per veure els correus.</p>';
        }
        [$fields,$signature]=self::mailFields($e,$paid);
        $out = '';
        if ($paid !== null) {
            $out .= '<details data-student><summary>Previsualitza el correu a l’alumne/a</summary><p data-preview-warning hidden></p><div data-preview-content>';
            foreach ($choices as $key=>$label) {
                $mail=!empty($e['specialistWithdrawal'])
                    ? self::specialistMessage($e,false)
                    : self::message($e,$paid,$key,null,false);
                $out .= '<article hidden data-mail="'.$key.'"><b>'.self::h($mail['subject']).'</b>'.$mail['body'].'</article>';
            }
            $out .= $signature.'</div></details>';
        }
        $c=$e["course"]??[];
        $end = (string)($c['DATAF'] ?? '');
        if (($e['INSCRIT'] ?? '') == '1' && (!self::day($end) || (self::tutorDue('1',$end,new DateTimeImmutable()) && empty($c['TUTOR_NOM'])))) {
            return $out.'<p>Cal verificar la tutoria i la data de fi.</p>';
        }
        if (self::tutorDue((string)$e['INSCRIT'],$end,new DateTimeImmutable())) {
            $mail=self::message($e,$paid,'',null,true);
            $out .= '<p class="alert alert-info mt-2">En confirmar, s’avisarà el tutor/a '
                .self::h(trim($c['TUTOR_NOM'].' '.($c['TUTOR_COG'] ?? ''))).' (aula '.$fields['[AULA]'].'), amb còpia a Resguard.</p>'
                .'<details><summary>Previsualitza el correu al tutor/a</summary><b>'.self::h($mail['subject']).'</b>'.$mail['body'].$signature.'</details>';
        }
        return $out;
    }

    /** Balance evidence is for display, never a command projection. */
    public static function paymentDetail(int $id,string $dni,Usuari $user,callable $project): string
    {
        $failure=null;
        $reference='';
        $source='';
        $html=IntranetEnrollmentPaymentReader::read($id,$dni,$user,$project,null,
            static function(int $code,string $ref,string $origin='') use (&$failure,&$reference,&$source): void {
                $source=$origin;
                $failure=$code;
                $reference=$ref;
            });
        if ($failure===null) return $html;
        error_log('INTRA_CANCELLATION_METHODS status='.$failure.' ref='.$reference);
        $trace=$reference===''?'':'<p class="small">Referència de consulta SIF · '.self::h($reference).'</p>';
        $message=match($source) {
            'HISTORY'=>'Cal verificar la consulta dels rebuts històrics de GESTIÓ.',
            'WEB'=>'No s’ha pogut connectar amb WEB.',
            'RECEIPTS'=>'Cal verificar els rebuts directes i la matrícula.',
            'ATTRIBUTION'=>'Cal verificar l’atribució dels pagaments al SIF.',
            'VERSION'=>'La resposta de PAY no conté la comprovació completa de baixa. Revisa la versió desplegada.',
            default=>'No s’ha pogut completar la consulta econòmica a PAY.',
        };
        $trace.='<p class="small">'.self::h($message).'</p>';
        if (in_array($failure,[401,403],true)) return '<p>Sense accés a la consulta econòmica de la matrícula.</p>'.$trace;
        if ($failure===409) return '<p>Cal conciliar l’atribució dels pagaments de la matrícula.</p>'.$trace;
        if (!in_array($failure,[0,500,502,503,504],true)) return $html.$trace;
        try {
            require_once __DIR__.'/IntranetEnrollmentBalanceReader.php';
            $reply=IntranetEnrollmentBalanceReader::read($user,[$id],$dni);
            $balance=self::displayBalance($id,$reply);
            if ($balance!==null) {
                $project(['display_balance'=>$balance,'payment_warning'=>$message]);
                return '<p>No s’han pogut verificar els mètodes de pagament. Torna a obrir la baixa per repetir la comprovació.</p>'.$trace;
            }
        } catch (Throwable $error) {
            error_log('INTRA_CANCELLATION_PAYMENT stage=BALANCE class='.get_class($error).' code='.(int)$error->getCode());
        }
        return $html.$trace;
    }

    public static function displayBalance(int $id,array $reply): ?array
    {
        require_once __DIR__.'/IntranetEnrollmentBalanceReader.php';
        $row=IntranetEnrollmentBalanceReader::project($reply,[$id])['rows'][0];
        return in_array($row['status'],['WEB_ONLY','RECEIPTS_MATCHED'],true) ? $row : null;
    }

    public static function render(bool $active, array $e): string
    {
        $registered=($e['INSCRIT']??'')==='X';
        $p = $e['projection'] ?? [];
        $balance=$p['display_balance']??null;
        $paid = $balance===null ? self::cents($p['PAGAMENT'] ?? null) : null;
        $price = self::cents($p['A_PAGAR'] ?? null);
        $due = $paid === null || $price === null ? null : max(0,$price-$paid);
        $choices = $paid === null ? [] : ($paid === 0 ? ['NO_PAYMENT'=>'Sense pagament'] : [
            'KEEP'=>'Conservar els diners a la inscripció','REFUND_TOTAL'=>'Devolució total',
            'REFUND_PARTIAL'=>'Devolució parcial','REVIEW'=>'Deixar pendent de revisió econòmica']);
        // A partial return requires at least one cent on each side.
        if ($paid===1) unset($choices['REFUND_PARTIAL']);
        $specialist = !empty($e['specialistWithdrawal']);
        if ($specialist && $paid) $choices = ['REVIEW'=>$choices['REVIEW']];
        $metrics = ['Any'=>$e['ANY'] ?? '', 'Mes'=>$e['MES'] ?? '', 'Curs'=>$e['CURS'] ?? '',
            'A pagar'=>self::money($balance['total_cents']??$price),'Pagat'=>self::money($balance['paid_cents']??$paid),
            'Pendent'=>self::money($balance['pending_cents']??$due)];
        $name=trim(($e['NOM']??'').' '.($e['COGNOMS']??''));
        $state=match($e['INSCRIT']??''){'0'=>'No inscrit','1'=>'Inscrit','M'=>'Morositat','X'=>'Baixa',default=>''};
        $course=implode(' · ',array_filter([(string)($e['CURS']??''),$state],static fn(string $v):bool=>$v!==''));
        $context=implode(' / ',array_filter([$name,$course],static fn(string $v):bool=>$v!==''));
        $out = '<section class="pr-baixa"'.($specialist?' data-specialist="1"':'').' data-paid="'.($paid ?? '').'" data-baixa-heading="'.self::h($context).'"><div class="pr-baixa-course"><h3>'.self::h($e['course']['TITOL'] ?? $e['CURS'] ?? '').'</h3>'
            .'<p>'.self::h($name).' · Aula '.self::h($e['Grup'] ?? '').'</p><div class="pr-metrics">';
        foreach ($metrics as $label=>$value) {
            $out .= '<div><small>'.$label.'</small><b class="'.($label==='Pagat' && ($balance['paid_cents']??$paid)?'text-danger':'').'">'.self::h($value).'</b></div>';
        }
        $out .= '</div><p class="pr-document"'.(empty($p['FACTURA_RELACIONADA'])?' data-web-invoice-placeholder':'').'>'.(!empty($p['FACTURA_RELACIONADA'])
            ?'Referència WEB · '.self::h($p['FACTURA_RELACIONADA'])
            :(array_key_exists('FACTURA_RELACIONADA',$p)?'Sense referència de factura a WEB':'Referència de factura WEB no verificada')).'</p><div data-documents></div>';
        if ($balance!==null) {
            $source=$balance['status']==='RECEIPTS_MATCHED'?'Imports WEB amb rebuts contrastats al SIF':'Imports registrats a WEB';
            $out.='<p class="pr-debt">'.$source.'. Només consulta. No acrediten diners disponibles per retornar.</p>';
        }
        if ($balance!==null && !empty($p['payment_warning'])) {
            $out.='<p class="pr-debt" role="status">'.self::h($p['payment_warning']).'</p>';
        }
        $warnings='';
        if (($e['INSCRIT']??null)==='M') {
            $out .= '<p class="alert alert-warning">Curs acabat · Matrícula en estat de morositat. La baixa no cancel·la el deute acreditat.</p>';
        }
        if ($due) $warnings .= '<p class="pr-debt">Pendent segons WEB: '.self::money($due).'. Cal verificar el deute exigible, les fraccions i els enllaços de pagament. La baixa no extingeix deutes acreditats.</p>';
        if ($paid !== null && $price !== null && $paid > $price) {
            $warnings .= '<p class="pr-debt">Excés de pagament a WEB · '.self::money($paid-$price).'. Cal verificar les reserves al SIF.</p>';
        }
        $out .= '</div>';
        $financed=$specialist && isset($e['usocFinancingPaymentId']);
        if ($financed) {
            $out.='<div class="alert alert-info"><p>Finançament USOC. La baixa i les decisions de l’alumne i de l’entitat es tramiten a l’expedient USOC. Aquesta pantalla només permet consultar les quotes. Indica el motiu de baixa a l’expedient USOC.</p>';
            $out.=isset($e['usocWithdrawalUrl'])
                ? '<a class="btn btn-outline-primary" target="_blank" rel="noopener noreferrer" href="'.self::h($e['usocWithdrawalUrl']).'">Obre la baixa USOC en una pestanya nova</a>'
                : 'La tramitació USOC no està disponible en aquest entorn.';
            $out.='</div>';
        }
        if (!empty($e['OBSERVACIONS'])) $out .= '<details><summary>Observacions actuals</summary>'.self::h($e['OBSERVACIONS']).'</details>';
        if ($registered) {
            $out .= '<p class="mb-2"><strong>Baixa registrada a WEB</strong></p>';
            if (trim((string)($e['MOTIU_BAIXA']??''))!=='') {
                $out .= '<p>Motiu registrat · '.self::h($e['MOTIU_BAIXA']).'</p>';
            }
            // Never present a default economic choice as the recorded decision.
            $out .= '<div hidden data-registered-draft>';
        }
        $out .= '<div class="pr-draft"'.($financed?' hidden':'').'><fieldset'.($active?'':' disabled').'><legend>Dades baixa</legend>
            <label for="prisma-cancellation-reason">MOTIU BAIXA *</label>
            <textarea required maxlength="80" placeholder="Indica el motiu de la baixa" id="prisma-cancellation-reason" class="form-control" rows="2"></textarea>';
        if ($paid) {
            $out .= '<fieldset><legend>Tractament econòmic</legend><div class="pr-options">';
            foreach ($choices as $key=>$label) {
                $out .= '<label><input type="radio" name="prisma-baixa" value="'.$key.'"'.($key===array_key_first($choices)?' checked':'').'> '.$label.'</label>';
            }
            $out .= '</div></fieldset><label hidden data-partial>Import a retornar (€)
                <input type="text" placeholder="0,00" aria-describedby="pr-baixa-limit" id="prisma-cancellation-partial" inputmode="decimal" maxlength="13" class="form-control" disabled><span id="pr-baixa-limit" data-refund-limit class="small" hidden></span></label>';
        } else {
            $out .= $paid === 0 ? '<p>Sense pagament a WEB. No es prepara cap devolució.</p>' : '<p>Pagament no verificat. Tractament econòmic no disponible.</p>';
        }
        $out .= '<div role="status" data-info><p data-guidance></p><p class="pr-reserve" data-reserve hidden></p></div>'
            .'<button type="button" class="btn btn-outline-secondary" data-show-refunds hidden>Consulta Gestió de devolucions</button>'
            .$warnings.'<p class="pr-tax" data-tax hidden></p><label for="prisma-cancellation-observations">Observacions internes<span data-agreement-required hidden> *</span></label>
            <textarea id="prisma-cancellation-observations" class="form-control" rows="2" maxlength="1500" aria-describedby="prisma-cancellation-agreement"></textarea>
            <p id="prisma-cancellation-agreement" class="small" hidden>Si es conserven diners, indica l’acord, les condicions i la referència de l’evidència. Les observacions no substitueixen l’autorització econòmica segons els permisos de l’apartat ni la revisió fiscal.</p>
            <label><input type="checkbox" id="prisma-cancellation-notify"> No enviar correu a l’alumne/a</label>
            <p class="pr-copies">Resguard i Inscripcions rebran l’avís intern encara que marquis la casella. L’avís al tutor manté les condicions habituals.</p></fieldset>';
        if ($active && !$financed) {
            try { $out .= self::previews($e,$paid,$choices); }
            catch (Throwable $error) { $out .= '<p>Previsualització no disponible.</p>'; }
        }
        $out .= '</div>'.($registered?'</div>':'');
        if (class_exists(IntranetCancellationCommand::class,false) && IntranetCancellationCommand::enabled()
            && (($active && $paid !== null) || ($e['INSCRIT']??'')==='X')) {
            return $out.'<div data-commands class="mt-3">'
                .($active?'<button type="button" class="btn btn-primary" data-prepare'.($financed?' data-usoc-quotas':'').'>'.($financed?'Consulta les quotes USOC':'Desa i comprova la baixa').'</button> ':'')
                .'<button type="button" class="btn btn-outline-secondary" data-resume'.($financed?' hidden':'').'>'.($registered?'Recupera l’estat de la baixa':'Recupera la preparació').'</button>
                <div data-result tabindex="-1" role="status" class="mt-2">'.($financed
                    ? 'La consulta de quotes no registra la baixa ni envia avisos.'
                    : ($registered
                    ?'Comprova si queda algun pas pendent. Recuperar l’estat no inicia una nova baixa.'
                    :'Desar la preparació no tramita la baixa ni reserva diners.')).'</div>
                <button type="button" hidden class="btn btn-primary" data-confirm>Confirma la baixa</button></div></section>';
        }
        if ($registered || $financed) return $out.'</section>';
        return $out.'<p class="small mt-3">Mode transitori · Esborrany local. En tancar es perd. No es registra cap baixa ni s’envien correus.</p></section>';
    }
}

