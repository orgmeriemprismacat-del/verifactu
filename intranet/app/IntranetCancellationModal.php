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

    public static function tutorDue(string $state, string $end, DateTimeImmutable $now): bool
    {
        $date = self::day($end);
        return $state === '1' && $date && $now < $date->modify('+16 days');
    }

    private static function previews(array $e, ?int $paid, array $choices): string
    {
        $c = $e['course'] ?? [];
        $start = self::day((string)($c['DATAI'] ?? ''));
        if (!$start || empty($c['TITOL'])) return '<p>Cal verificar l’edició i la tutoria per previsualitzar els correus.</p>';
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
        $templates = new Template();
        $signature = !empty($e['author']) ? MailSMTPComvive::signatura(self::h($e['author']),self::h($e['department'] ?? ''))->get() : '';
        $out = '';
        if ($paid !== null) {
            $out .= '<details data-student><summary>Previsualitza el correu a l’alumne/a</summary><b>Confirmació de baixa de curs</b>';
            foreach ($choices as $key=>$label) {
                $values = $fields + ['[RETORN]'=>'<span data-refund></span>',
                    '[CONSERVAT]'=>$key==='KEEP'?self::money($paid):'<span data-rest></span>'];
                $body = $templates->getTemplate_Secretaria_BaixaCurs_Alumne($key, $e['more'] ?? false);
                $out .= '<article hidden data-mail="'.$key.'">'.strtr($body,$values).'</article>';
            }
            $out .= $signature.'</details>';
        }
        $end = (string)($c['DATAF'] ?? '');
        if (($e['INSCRIT'] ?? '') == '1' && (!self::day($end) || (self::tutorDue('1',$end,new DateTimeImmutable()) && empty($c['TUTOR_NOM'])))) {
            return $out.'<p>Cal verificar la tutoria i la data de fi.</p>';
        }
        if (self::tutorDue((string)$e['INSCRIT'],$end,new DateTimeImmutable())) {
            $out .= '<p class="alert alert-info mt-2">En confirmar, s’avisarà el tutor/a '
                .self::h(trim($c['TUTOR_NOM'].' '.($c['TUTOR_COG'] ?? ''))).' (aula '.$fields['[AULA]'].'), amb còpia a Resguard.</p>'
                .'<details><summary>Previsualitza el correu al tutor/a</summary><b>Baixa d’un alumne/a: '
                .$fields['[NOM_ALUMNE]'].' '.$fields['[COG_ALUMNE]'].'</b>'
                .strtr($templates->getTemplate_Secretaria_BaixaCurs_Tutor(),$fields).$signature.'</details>';
        }
        return $out;
    }

    public static function render(bool $active, array $e): string
    {
        $p = $e['projection'] ?? [];
        $paid = self::cents($p['PAGAMENT'] ?? null);
        $price = self::cents($p['A_PAGAR'] ?? null);
        $due = $paid === null || $price === null ? null : max(0,$price-$paid);
        $choices = $paid === null ? [] : ($paid === 0 ? ['NO_PAYMENT'=>'Sense pagament'] : [
            'KEEP'=>'Conservar els diners a la inscripció','REFUND_TOTAL'=>'Devolució total',
            'REFUND_PARTIAL'=>'Devolució parcial','REVIEW'=>'Deixar pendent de revisió econòmica']);
        $metrics = ['Any'=>$e['ANY'] ?? '', 'Mes'=>$e['MES'] ?? '', 'Curs'=>$e['CURS'] ?? '',
            'A pagar'=>self::money($price),'Pagat'=>self::money($paid),'Pendent'=>self::money($due)];
        $out = '<section class="pr-baixa" data-paid="'.($paid ?? '').'"><h3>'.self::h($e['course']['TITOL'] ?? $e['CURS'] ?? '').'</h3>'
            .'<p>'.self::h(trim(($e['NOM'] ?? '').' '.($e['COGNOMS'] ?? ''))).' · Aula '.self::h($e['Grup'] ?? '').'</p><div class="pr-metrics">';
        foreach ($metrics as $label=>$value) {
            $out .= '<div><small>'.$label.'</small><b class="'.($label==='Pagat' && $paid?'text-danger':'').'">'.self::h($value).'</b></div>';
        }
        $out .= '</div><p class="small">Projecció WEB · Imports pendents de conciliació.</p>';
        if (!empty($p['FACTURA_RELACIONADA'])) {
            $out .= '<p>Referència WEB · '.self::h($p['FACTURA_RELACIONADA']).'. Cal verificar la cobertura al SIF. Si correspon, es generarà la factura rectificativa en confirmar la baixa.</p>';
        }
        if ($due) $out .= '<p>Cal revisar el deute, les fraccions i els enllaços de pagament.</p>';
        if (!empty($e['OBSERVACIONS'])) $out .= '<details><summary>Observacions actuals</summary>'.self::h($e['OBSERVACIONS']).'</details>';
        $out .= '<fieldset'.($active?'':' disabled').'><legend>Dades de la baixa</legend>
            <label for="prisma-cancellation-reason">Motiu de baixa *</label>
            <textarea required maxlength="80" id="prisma-cancellation-reason" class="form-control" rows="2"></textarea>';
        if ($paid) {
            $out .= '<fieldset><legend>Tractament econòmic</legend><div class="pr-options">';
            foreach ($choices as $key=>$label) {
                $out .= '<label><input type="radio" name="prisma-baixa" value="'.$key.'"'.($key==='KEEP'?' checked':'').'> '.$label.'</label>';
            }
            $out .= '</div></fieldset><label hidden data-partial>Import a retornar (€)
                <input id="prisma-cancellation-partial" inputmode="decimal" maxlength="13" class="form-control" disabled></label>';
        } else {
            $out .= $paid === 0 ? '<p>Sense pagament a WEB. No es prepara cap devolució.</p>' : '<p>Pagament no verificat. Tractament econòmic no disponible.</p>';
        }
        $out .= '<p role="status" data-info></p><label for="prisma-cancellation-observations">Observacions internes</label>
            <textarea id="prisma-cancellation-observations" class="form-control" rows="2" maxlength="1500"></textarea>
            <label><input type="checkbox" id="prisma-cancellation-notify"> No enviar correu a l’alumne/a</label>
            <p class="small">Es mantenen els avisos a Resguard i Inscripcions.</p></fieldset>';
        if ($active) {
            try { $out .= self::previews($e,$paid,$choices); }
            catch (Throwable $error) { $out .= '<p>Previsualització no disponible.</p>'; }
        }
        if (class_exists(IntranetCancellationCommand::class,false) && IntranetCancellationCommand::enabled()
            && $paid !== null && ($active || ($e['INSCRIT']??'')==='X')) {
            return $out.'<div data-commands class="mt-3">'
                .($active?'<button type="button" class="btn btn-info" data-prepare>Desa i comprova la baixa</button> ':'')
                .'<button type="button" class="btn btn-outline-secondary" data-resume>Recupera la preparació</button>
                <p data-result role="status" class="mt-2">Desar la preparació no tramita la baixa ni reserva diners.</p>
                <button type="button" hidden class="btn btn-primary" data-confirm>Confirma la baixa</button></div></section>';
        }
        return $out.'<p class="small mt-3">Mode transitori · Esborrany local. En tancar es perd. No es registra cap baixa ni s’envien correus.</p></section>';
    }
}
