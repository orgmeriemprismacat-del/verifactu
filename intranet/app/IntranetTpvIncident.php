<?php
declare(strict_types=1);

/** FAC-001: manual report of a CSV row, never an accounting mutation. */
final class IntranetTpvIncident
{
    private const SLOT = 'tpv_incident_analysis';
    private const RATE = 'tpv_incident_attempts';
    public const SUPPORT = 'suport.informatic@prisma.cat';

    public static function clear(array &$session): void { unset($session[self::SLOT]); }

    public static function remember(array &$session, string $actor, array &$result, ?int $now=null): void
    {
        $items=[];
        foreach ($result['rows'] as &$row) {
            $token=bin2hex(random_bytes(16));
            $snapshot=[];
            foreach (['record','date','time','type','order','source_status','terminal','currency','source_date','source_time','source_type','amount_cents','eur_cents','returned_cents',
                'holder','concept','status','legacy_status','sif_status','sif_movement_count','difference_code'] as $field) {
                $v=$row[$field]??null;
                $snapshot[$field]=is_string($v)?self::bounded($v,$field==='concept'?4000:512):(is_int($v)?$v:null);
            }
            $snapshot['reasons']=array_map(static fn($v)=>self::bounded((string)$v,100),array_slice($row['reasons']??[],0,20));
            $items[$token]=['row'=>$snapshot,'state'=>'ready'];
            $row['incident_token']=$token;
        }
        unset($row);
        $session[self::SLOT]=['actor'=>$actor,'created_at'=>$now??time(),'session_binding'=>self::binding($session),'items'=>$items,
            'sif_available'=>($result['sif_available']??false)===true,
            'history_available'=>($result['history_available']??false)===true,'diagnostic'=>$result['sif_diagnostic']??null];
    }

    private static function binding(array $session): ?string
    {
        $csrf=$session['dev_csrf']??null;
        return is_string($csrf)&&$csrf!==''?hash('sha256',$csrf):null;
    }

    private static function bounded(string $s,int $max): string
    {
        if (strlen($s)<=$max) return $s;
        $s=substr($s,0,$max);
        while ($s!==''&&!preg_match('//u',$s)) $s=substr($s,0,-1);
        return $s.' [truncat]';
    }

    /** The snapshot lasts exactly as long as the authenticated session and
     * current analysis. Never extend authentication or reuse a replaced analysis.
     * The caller holds the session lock throughout delivery. A repeated POST
     * cannot send twice for the same analysis row, including uncertain SMTP. */
    public static function report(array &$session,string $actor,mixed $token,mixed $notes,callable $deliver,?int $now=null): array
    {
        $now??=time();
        $batch=$session[self::SLOT]??null;
        if (!is_string($token)||!preg_match('/^[a-f0-9]{32}$/D',$token)||!is_array($batch)
            ||($batch['actor']??null)!==$actor||self::binding($session)===null
            ||($batch['session_binding']??null)!==self::binding($session)||!isset($batch['items'][$token]))
            throw new RuntimeException('Aquesta anàlisi ja no està disponible a la sessió. Torna a analitzar el fitxer; conserva les observacions abans de fer-ho.',409);
        if (!is_string($notes)||strlen($notes)>8000||!preg_match('//u',$notes)||preg_match('/[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]/',$notes))
            throw new InvalidArgumentException('Observacions no vàlides (màxim 2.000 caràcters).',422);
        if (preg_match_all('/./us',$notes)>2000)
            throw new InvalidArgumentException('Observacions massa llargues (màxim 2.000 caràcters).',422);
        $item=&$session[self::SLOT]['items'][$token];
        if ($item['state']!=='ready') return ['status'=>$item['state'],'reference'=>$item['reference']];
        $attempts=array_values(array_filter($session[self::RATE]??[],static fn($t)=>is_int($t)&&$t>$now-60));
        if (count($attempts)>=10) throw new RuntimeException('Massa enviaments seguits. Espera un minut.',429);
        $attempts[]=$now;
        $session[self::RATE]=$attempts;
        $ref=bin2hex(random_bytes(8));
        $item['reference']=$ref;
        $item['state']='review';
        $mail=self::message($batch,$item['row'],$actor,trim($notes),$ref,$now);
        try { $delivery=$deliver($mail); } catch (Throwable $e) { $delivery='review'; }
        $state=is_array($delivery)?($delivery['status']??'review'):$delivery;
        $code=is_array($delivery)?($delivery['code']??null):null;
        $allowed=['SMTP_RUNTIME_DISABLED','SMTP_QA_RECIPIENT','SMTP_QA_RECIPIENT_MISSING','SMTP_QA_RECIPIENT_INVALID','SMTP_PROFILE','SMTP_PROFILE_CONNECTION','SMTP_PROFILE_QUERY','SMTP_PROFILE_MISSING','SMTP_PROFILE_AMBIGUOUS','SMTP_PROFILE_INVALID','SMTP_TRANSPORT','SMTP_LIBRARY','SMTP_POLICY','SMTP_UNCERTAIN'];
        $code=in_array($code,$allowed,true)?$code:null;
        if ($state==='blocked') $item['state']='ready'; // no SMTP call was made
        elseif ($state==='sent') $item['state']='sent';
        error_log('INTRA_TPV_INCIDENT ref='.$ref.' status='.($state==='blocked'?'blocked':$item['state']).' code='.($code??'-'));
        $response=['status'=>$state==='blocked'?'blocked':$item['state'],'reference'=>$ref];
        if ($code!==null) $response['diagnostic_code']=$code;
        return $response;
    }

    private static function message(array $batch,array $r,string $actor,string $notes,string $ref,int $now): array
    {
        $money=static fn($v)=>is_int($v)?number_format($v/100,2,',','.').' €':'—';
        $diagnostic=$batch['diagnostic']??[];
        // The labels and tones match the analyser, not a new accounting judgement.
        $statuses=[
            'MATCHED'=>['Registrat al SIF','Registrat al SIF','#21664f','#e9f5ee','El moviment ja consta registrat al SIF.'],
            'REGISTERED_EVIDENCE_PENDING'=>['Registrat · evidència TPV pendent','Evidència pendent','#21664f','#e9f5ee','Cobrament registrat i assignat a factures. Notificació TPV no validada.'],
            'HISTORICAL'=>['Només a GESTIÓ','Només a GESTIÓ','#7a5a18','#fff6df','Consta a GESTIÓ històrica; no s’ha localitzat al SIF.'],
            'POSSIBLE_MATCH'=>['Possible coincidència','Possible coincidència','#7a5a18','#fff6df','Possible coincidència a GESTIÓ per titular, import i data; sense coincidència al SIF.'],
            'MISSING_SOURCE'=>['No registrat','No registrat','#994b20','#fff1e0','No s’ha trobat cap registre corresponent.'],
            'PENDING'=>['Pendent','Pendent','#7a5a18','#fff6df','El moviment està pendent de confirmar.'],
            'CONFLICT'=>['Discrepància','Discrepància','#903e39','#faeae9','Les dades no coincideixen o la coincidència és dubtosa.'],
            'DUPLICATE'=>['Duplicat','Duplicat','#903e39','#faeae9','Hi ha més d’una coincidència o una operació repetida.'],
            'SIF_UNAVAILABLE'=>['SIF no consultat','No comprovat','#7a5a18','#fff6df','No s’ha pogut completar la comprovació.'],
            'INCOMPLETE'=>['Consulta incompleta','No comprovat','#7a5a18','#fff6df','Falta informació per completar la comprovació.'],
            'REVIEW'=>['Per revisar','Per revisar','#903e39','#faeae9','Cal revisar les dades del fitxer.'],
            'IGNORED'=>['Ignorat','Ignorat','#525d6d','#eff1f4','Operació que no requereix registre.'],
        ];
        $legacy=['ORDER_CANDIDATE'=>'Coincidència per comanda','HOLDER_CANDIDATE'=>'Possible coincidència per titular',
            'AMOUNT_CONFLICT'=>'Import discrepant','AMBIGUOUS'=>'Diverses coincidències','NOT_FOUND'=>'No localitzat','NOT_CHECKED'=>'No consultat'];
        $reasonLabels=[
            'NOT_AUTHORIZED'=>'Operació no autoritzada',
            'UNKNOWN_STATUS'=>'Estat Redsys desconegut',
            'UNKNOWN_TYPE'=>'Tipus d’operació desconegut',
            'COLUMN_COUNT'=>'Nombre de columnes incorrecte',
            'INVALID_ORDER'=>'Número de comanda no vàlid',
            'INVALID_AMOUNT'=>'Import no vàlid',
            'INVALID_EUR'=>'Import EUR no vàlid',
            'INVALID_RETURNED'=>'Import retornat no vàlid',
            'INVALID_DATE'=>'Data no vàlida',
            'INVALID_TIME'=>'Hora no vàlida',
            'MISSING_HOLDER'=>'Titular no indicat',
            'DUPLICATE_CSV_MOVEMENT'=>'Operació repetida al CSV',
            'MULTIPLE_SIF_MOVEMENTS'=>'Diversos moviments SIF compatibles amb la comanda',
            'SIF_AMOUNT_OR_DATE_MISMATCH'=>'L’import o la data no coincideix amb el SIF',
            'SIF_MOVEMENT_TYPE_MISMATCH'=>'Tipus de moviment discrepant',
            'SIF_ORDER_CASE_MISMATCH'=>'Comanda SIF amb format discrepant',
            'AMBIGUOUS_REDSYS_EVIDENCE'=>'Evidències Redsys ambigües',
            'INVALID_REDSYS_NOTIFICATION'=>'Notificació Redsys no vàlida',
            'REDSYS_AMOUNT_MISMATCH'=>'Import de la notificació Redsys discrepant',
            'SIGNED_EVIDENCE_MISMATCH'=>'Evidències Redsys contradictòries',
            'REDSYS_MOVEMENT_NOT_REGISTERED'=>'Evidència Redsys sense moviment registrat',
            'NO_SIF_MOVEMENT'=>'No hi ha moviment corresponent al SIF',
            'SIF_METHOD_MISMATCH'=>'Mètode de pagament discrepant',
            'SIF_MOVEMENT_NOT_CONFIRMED'=>'Moviment SIF no confirmat',
            'SIF_INVALID_ALLOCATION'=>'Assignació fiscal no vàlida',
            'SIF_ALLOCATION_AMOUNT_MISMATCH'=>'Assignacions a factures inexistents o amb import discrepant',
            'SIF_CHARGE_WITH_UNCONFIRMED_SOURCE'=>'Cobrament confirmat i assignat a factures; falta una notificació Redsys validada',
            'SIF_HISTORICAL_NO_TPV_EVIDENCE'=>'Cobrament importat de la migració històrica; no disposa d’evidència TPV original',
            'SIF_INSPECTION_UNAVAILABLE'=>'No s’ha pogut consultar el SIF',
            'ORDER_CANDIDATE'=>'Coincidència per comanda',
            'HOLDER_CANDIDATE'=>'Possible coincidència per titular',
            'AMOUNT_CONFLICT'=>'Import discrepant',
            'AMBIGUOUS'=>'Diverses coincidències',
            'NOT_FOUND'=>'No localitzat',
            'NOT_CHECKED'=>'No consultat',
        ];
        [$status,$subjectStatus,$color,$background,$explanation]=$statuses[$r['status']]??$statuses['REVIEW'];
        $codes=array_values(array_unique(array_filter(array_merge([$r['difference_code']],$r['reasons']),static fn($v)=>is_string($v)&&$v!=='')));
        $reasons=[];
        foreach ($codes as $code) if (isset($reasonLabels[$code])) $reasons[]=$reasonLabels[$code];
        $sifLabel=$r['sif_status']==='MISSING_SOURCE'?'Moviment no localitzat':
            ($statuses[$r['sif_status']][0]??($r['sif_status']==='NOT_CHECKED'?'No consultat':$r['sif_status']));
        $legacyLabel=$legacy[$r['legacy_status']]??$r['legacy_status'];
        $movement=['AUTHORIZATION'=>'Cobrament','REFUND'=>'Devolució'][$r['type']]??$r['source_type']??$r['type'];
        $date=(new DateTimeImmutable('@'.$now))->setTimezone(new DateTimeZone('Europe/Madrid'))->format('d/m/Y H:i:s');
        $e=static fn($v)=>nl2br(htmlspecialchars((string)($v===null||$v===''?'—':$v),ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8'));
        $section=static fn($title)=>'<h2 style="margin:22px 0 10px;color:#294a83;font-size:16px;line-height:1.4">'.$e($title).'</h2>';
        $table=static function(array $fields)use($e):string {
            $out='<table width="100%" cellspacing="0" cellpadding="0" style="border-collapse:collapse;table-layout:fixed;width:100%;font-size:13px">';
            foreach ($fields as $label=>$value) $out.='<tr><th scope="row" width="35%" style="text-align:left;vertical-align:top;padding:9px 10px;background:#f4f6fa;color:#4b5c72;border-bottom:1px solid #e1e6ee;font-weight:600;overflow-wrap:anywhere">'.$e($label).'</th><td style="vertical-align:top;padding:9px 10px;color:#24354a;border-bottom:1px solid #e1e6ee;overflow-wrap:anywhere;word-break:break-word">'.$e($value).'</td></tr>';
            return $out.'</table>';
        };
        $html='<div style="background:#edf1f5;padding:20px 8px;font-family:Arial,Helvetica,sans-serif;color:#24354a;line-height:1.5">'
            .'<table role="presentation" align="center" width="100%" cellspacing="0" cellpadding="0" style="max-width:680px;background:#ffffff;border:1px solid #dce3ed;border-collapse:separate;border-radius:12px;overflow:hidden">'
            .'<tr><td style="background:#294a83;padding:22px 24px;color:#ffffff"><p style="font-size:12px;margin:0 0 6px;letter-spacing:1px;color:#dce7fa">PRISMA · SUPORT INFORMÀTIC</p><h1 style="font-size:23px;margin:0;line-height:1.25">Incidència d’Analitzador TPV</h1><p style="font-size:12px;margin:8px 0 0;color:#e3ecff">Ref. '.$e($ref).' · '.$e($date).'</p></td></tr>'
            .'<tr><td style="padding:20px 24px">'
            .'<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="background:'.$background.';border-left:4px solid '.$color.';border-radius:6px"><tr><td style="padding:14px 16px"><strong style="font-size:17px;color:'.$color.'">'.$e($status).'</strong><p style="font-size:14px;margin:5px 0 0">'.$e($explanation).'</p>';
        if ($reasons!==[]) $html.='<p style="font-size:14px;margin:9px 0 0"><strong>Motiu:</strong> '.$e(implode(' · ',$reasons)).'</p>';
        $html.='</td></tr></table>'
            .$section('Observacions de Secretaria')
            .'<div style="background:#f4f6fa;border:1px solid #dce3ed;border-radius:6px;padding:12px 14px;font-size:14px;overflow-wrap:anywhere">'.$e($notes!==''?$notes:'No s’han afegit observacions.').'</div>'
            .$section('Operació comunicada')
            .$table(['Comanda Redsys'=>$r['order'],'Import EUR'=>$money($r['eur_cents']),'Tipus de moviment'=>$movement,'Titular / DNI-NIE'=>$r['holder'],
                'Concepte'=>$r['concept'],'Data i hora del CSV'=>trim((string)($r['source_date']??$r['date']).' '.(string)($r['source_time']??$r['time']))])
            .$section('Comprovacions')
            .$table(['SIF'=>$sifLabel,'GESTIÓ històrica'=>$legacyLabel,'Moviments SIF'=>$r['sif_movement_count'],
                'Cobertura SIF'=>$batch['sif_available']?'Completa':'No disponible','Cobertura GESTIÓ'=>$batch['history_available']?'Completa':'No disponible'])
            .$section('Informació tècnica per a suport')
            .$table(['Usuari Intranet'=>$actor,'Destinatari operatiu'=>self::SUPPORT,'Registre CSV'=>$r['record'],
                'Terminal'=>$r['terminal'],'Moneda'=>$r['currency'],'Tipus original Redsys'=>$r['source_type']??$r['type'],'Estat original Redsys'=>$r['source_status'],
                'Import original (unitats menors)'=>$r['amount_cents'],'Import retornat (unitats menors)'=>$r['returned_cents'],
                'Codi resultat'=>$r['status'],'Codi SIF'=>$r['sif_status'],'Codi GESTIÓ'=>$r['legacy_status'],
                'Discrepància'=>$r['difference_code'],'Motius CSV'=>implode(', ',$r['reasons']),
                'Diagnòstic SIF'=>$diagnostic['code']??null,'HTTP SIF'=>$diagnostic['http_status']??null,
                'Referència consulta'=>$diagnostic['reference']??null,'Referència PAY'=>$diagnostic['pay_reference']??null])
            .'</td></tr><tr><td style="padding:14px 24px;background:#f4f6fa;border-top:1px solid #dce3ed;color:#526174;font-size:12px">Comunicació manual de l’analitzador TPV. No acredita cap cobrament ni modifica factures.</td></tr></table></div>';
        return ['recipient'=>self::SUPPORT,'subject'=>'Incidència Analitzador TPV · '.$subjectStatus.' · '.$ref,'html'=>$html];
    }

    /** No new credential source or grant; never return profile data to HTTP/logs. */
    private static function readSecretariatProfile(callable $reader):array
    {
        $stage='SMTP_PROFILE_CONNECTION';
        try {
            $db=$reader();
            $db->connectarBD();
            try {
                $stage='SMTP_PROFILE_QUERY';
                $stmt=$db->prepare('SELECT VALOR FROM params WHERE TIPUS=? AND DATAI<=CURRENT_TIMESTAMP AND (DATAF IS NULL OR DATAF>=CURRENT_TIMESTAMP)');
                $key='autentificacioSecretaria';
                if (!$stmt||!$stmt->bind_param('s',$key)||!$stmt->execute()||!$stmt->bind_result($raw))
                    return ['code'=>$stage];
                $first=$stmt->fetch();
                if ($first===null) return ['code'=>'SMTP_PROFILE_MISSING'];
                if ($first!==true) return ['code'=>$stage];
                $auth=MailConfig::normalizeSmtpProfile((string)$raw);
                $next=$stmt->fetch();
                if ($next===true) return ['code'=>'SMTP_PROFILE_AMBIGUOUS'];
                if ($next!==null) return ['code'=>$stage];
                if ($auth===null) return ['code'=>'SMTP_PROFILE_INVALID'];
                return ['auth'=>$auth];
            } finally { $db->desconectarBD(); }
        } catch (Throwable) {return ['code'=>$stage];}
    }

    /** The dedicated, manually requested internal QA channel keeps the
     * existing runtime gate and never calls the generic legacy sender. */
    public static function deliver(array $message): array
    {
        require_once __DIR__.'/MailConfig.php';
        $blocked=static fn(string $code):array=>['status'=>'blocked','code'=>$code];
        if (getenv('SIF_ENV')!=='development'||getenv('SIF_NOTIFICATION_SMTP_ENABLED')!=='1')
            return $blocked('SMTP_RUNTIME_DISABLED');
        $qa=MailConfig::tpvIncidentQaRecipient();
        if ($qa===null) return $blocked(MailConfig::tpvIncidentQaDiagnostic());
        if (($message['recipient']??null)!==self::SUPPORT) return $blocked('SMTP_POLICY');
        // Same WEB params key as the original Intranet::getAuthSMTP_Secretaria,
        // but via the existing selected-schema reader, not the legacy writer
        // whose economic fence may reject its unrelated write capabilities.
        $profile=self::readSecretariatProfile(static function () {
            require_once __DIR__.'/ConnexioWeb.php';
            return new ConnexioWeb();
        });
        if (isset($profile['code'])) return $blocked($profile['code']);
        $auth=$profile['auth'];
        try {
            require_once __DIR__.'/IntranetPrivateDependencies.php';
            $mailer=IntranetPrivateDependencies::newMailer();
        } catch (Throwable $e) { return $blocked('SMTP_LIBRARY'); }
        try {
            $mailer->CharSet='UTF-8';
            $mailer->Timeout=15;
            $from=trim($auth[0]); $name=trim($auth[2]);
            if (!MailConfig::configureTpvIncidentQa($mailer,$from,$auth[1],$from,$qa)
                ||!$mailer->setFrom($from,$name)||!$mailer->addAddress($qa,'QA PrisMa'))
                return $blocked('SMTP_TRANSPORT');
            $mailer->Subject='[DEV QA] '.$message['subject'];
            $mailer->msgHTML($message['html']);
        } catch (Throwable $e) { return $blocked('SMTP_TRANSPORT'); }
        $state=MailConfig::sendTpvIncidentQa($mailer,$qa);
        return ['status'=>$state,'code'=>match($state){'blocked'=>'SMTP_POLICY','review'=>'SMTP_UNCERTAIN',default=>null}];
    }
}
