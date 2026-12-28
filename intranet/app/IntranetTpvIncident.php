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
        $fields=[
            'Destinatari operatiu'=>self::SUPPORT,'Referència incidència'=>$ref,'Data de comunicació'=>(new DateTimeImmutable('@'.$now))->setTimezone(new DateTimeZone('Europe/Madrid'))->format('d/m/Y H:i:s'),
            'Usuari Intranet'=>$actor,'Registre CSV'=>$r['record'],'Comanda Redsys'=>$r['order'],'Titular / DNI-NIE'=>$r['holder'],
            'Concepte'=>$r['concept'],'Data CSV'=>$r['source_date']??$r['date'],'Hora CSV'=>$r['source_time']??$r['time'],
            'Terminal'=>$r['terminal'],'Moneda'=>$r['currency'],'Tipus moviment'=>$r['source_type']??$r['type'],'Estat original Redsys'=>$r['source_status'],
            'Import EUR'=>$money($r['eur_cents']),'Import original (unitats menors)'=>$r['amount_cents'],'Import retornat (unitats menors)'=>$r['returned_cents'],
            'Resultat de l’anàlisi'=>$r['status'],'SIF'=>$r['sif_status'],'GESTIÓ històrica'=>$r['legacy_status'],
            'Moviments SIF'=>$r['sif_movement_count'],'Discrepància'=>$r['difference_code'],'Motius CSV'=>implode(', ',$r['reasons']),
            'Cobertura SIF'=>$batch['sif_available']?'Completa':'No disponible','Cobertura GESTIÓ'=>$batch['history_available']?'Completa':'No disponible',
            'Diagnòstic SIF'=>$diagnostic['code']??null,'HTTP SIF'=>$diagnostic['http_status']??null,
            'Referència consulta'=>$diagnostic['reference']??null,'Referència PAY'=>$diagnostic['pay_reference']??null,
            'Observacions de Secretaria'=>$notes,
        ];
        $e=static fn($v)=>nl2br(htmlspecialchars((string)($v===null||$v===''?'—':$v),ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8'));
        $html='<h2 style="color:#496baa">Incidència — Analitzador TPV</h2><p>Comunicació manual. No acredita cap cobrament ni modifica factures.</p><table style="border-collapse:collapse;width:100%">';
        foreach ($fields as $label=>$value) $html.='<tr><th style="text-align:left;padding:6px;border:1px solid #d6e0ef">'.$e($label).'</th><td style="padding:6px;border:1px solid #d6e0ef">'.$e($value).'</td></tr>';
        return ['recipient'=>self::SUPPORT,'subject'=>'Incidència Analitzador TPV · '.$ref,'html'=>$html.'</table>'];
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
                $auth=explode('|',(string)$raw,3);
                $next=$stmt->fetch();
                if ($next===true) return ['code'=>'SMTP_PROFILE_AMBIGUOUS'];
                if ($next!==null) return ['code'=>$stage];
                if (count($auth)!==3||trim($auth[2])===''||$auth[1]===''
                    ||MailConfig::domain(trim($auth[0]))!=='formacio.prisma.cat')
                    return ['code'=>'SMTP_PROFILE_INVALID'];
                return ['auth'=>[trim($auth[0]),$auth[1],trim($auth[2])]];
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
            if (MailConfig::domain($from)!=='formacio.prisma.cat'
                ||!MailConfig::configure($mailer,$from,$auth[1],$from)
                ||!$mailer->setFrom($from,$name)||!$mailer->addAddress($qa,'QA PrisMa'))
                return $blocked('SMTP_TRANSPORT');
            $mailer->Subject='[DEV QA] '.$message['subject'];
            $mailer->msgHTML($message['html']);
        } catch (Throwable $e) { return $blocked('SMTP_TRANSPORT'); }
        $state=MailConfig::sendTpvIncidentQa($mailer,$qa);
        return ['status'=>$state,'code'=>match($state){'blocked'=>'SMTP_POLICY','review'=>'SMTP_UNCERTAIN',default=>null}];
    }
}
